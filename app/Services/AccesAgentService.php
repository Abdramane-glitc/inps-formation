<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\Role;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Accès des agents à l'application, et mot de passe provisoire de tous les comptes.
 *
 * Depuis le 29/11/2026, une seule façon d'entrer pour tout le monde (agents, responsables, RH…) :
 *  - le service informatique donne un **mot de passe provisoire de 6 chiffres** (colonne `code_activation`, chiffrée) :
 *    « Accès des agents » pour les agents, « Comptes utilisateurs » pour les autres ;
 *  - la personne se connecte sur la page habituelle avec son identifiant (matricule ou e-mail) et ces 6 chiffres,
 *    puis l'application lui fait choisir son mot de passe, sans lui demander l'ancien ;
 *  - le mot de passe provisoire sert une seule fois, expire au bout de JOURS_VALIDITE jours et est annulé après
 *    ESSAIS_MAX essais erronés ; il n'est jamais écrit dans le journal.
 * Avant (2.4.0), l'agent passait par une page séparée « Activer mon compte » : elle renvoie désormais à la connexion.
 */
class AccesAgentService
{
    public const JOURS_VALIDITE = 15;

    public const ESSAIS_MAX = 5;

    /**
     * Prépare l'accès des agents : compte créé s'il n'existe pas, code d'activation attribué s'ils n'en ont pas de valable
     * (ou toujours un nouveau avec $nouveau = true). Un agent inactif est ignoré.
     *
     * @param  list<int>  $agentIds
     * @return array{comptes:int, codes:int}
     */
    public function genererCodes(array $agentIds, ?User $acteur = null, bool $nouveau = false): array
    {
        $role = Role::where('code', 'agent')->firstOrFail();
        $agents = Agent::whereIn('id', $agentIds)->where('actif', true)->with('user')->orderBy('nom')->get();
        $comptes = 0;
        $codes = 0;
        DB::transaction(function () use ($agents, $role, $acteur, $nouveau, &$comptes, &$codes) {
            foreach ($agents as $ag) {
                $u = $ag->user;
                if (! $u) {
                    $email = $ag->email_pro && filter_var($ag->email_pro, FILTER_VALIDATE_EMAIL) && ! User::where('email', $ag->email_pro)->exists() ? $ag->email_pro : null;
                    // Mot de passe aléatoire inconnu de tous : l'agent choisit le sien à l'activation
                    $u = new User(['name' => $ag->nom_complet, 'email' => $email, 'password' => Str::password(32), 'agent_id' => $ag->id,
                        'service_id' => $ag->service_id, 'direction_id' => $ag->direction_id]);
                    $u->actif = true;
                    $u->doit_changer_mot_de_passe = false;
                    $u->save();
                    $u->roles()->attach($role->id, ['attribue_le' => now(), 'attribue_par' => $acteur?->id]);
                    $comptes++;
                }
                if (! $u->actif && Roles::estAgent($u->loadMissing('roles'))) {
                    $u->actif = true; // agent de nouveau actif : son accès aussi
                }
                if ($nouveau || ! $u->aCodeValide()) {
                    $u->forceFill(['code_activation' => $this->code(), 'code_activation_expire_le' => now()->addDays(self::JOURS_VALIDITE)->endOfDay(),
                        'code_activation_essais' => 0])->save();
                    $codes++;
                } elseif ($u->isDirty()) {
                    $u->save();
                }
            }
        });
        if ($comptes || $codes) {
            Audit::enregistrer('utilisateur.codes_activation', 'user', "Accès des agents : {$comptes} compte(s) créé(s), {$codes} code(s) d'activation attribué(s)",
                ['matricules' => $agents->pluck('matricule')->all()]); // jamais les codes eux-mêmes
        }

        return ['comptes' => $comptes, 'codes' => $codes];
    }

    /**
     * Mot de passe provisoire d'un compte (29/11/2026) : 6 chiffres, valables JOURS_VALIDITE jours, une seule fois.
     * Le mot de passe actuel n'est pas touché : il reste valable tant que le provisoire n'a pas servi.
     * Renvoie les 6 chiffres, à afficher une fois à l'administrateur.
     */
    public function attribuerProvisoire(User $u): string
    {
        $code = $this->code();
        $u->forceFill(['code_activation' => $code, 'code_activation_expire_le' => now()->addDays(self::JOURS_VALIDITE)->endOfDay(),
            'code_activation_essais' => 0])->save();

        return $code;
    }

    /**
     * Connexion avec le mot de passe provisoire (page de connexion habituelle). Vrai si les 6 chiffres sont bons :
     * le provisoire est alors consommé et le compte devra choisir son mot de passe. Un essai erroné est compté ;
     * au bout de ESSAIS_MAX, le provisoire est annulé.
     */
    public function connexionProvisoire(User $u, string $saisi): bool
    {
        $saisi = preg_replace('/\s/', '', $saisi); // « 482 913 » ou « 482913 »
        if (! preg_match('/^\d{6}$/', $saisi)) {
            return false; // ce n'est pas un mot de passe provisoire : rien n'est compté
        }
        $ok = DB::transaction(function () use ($u, $saisi) {
            $v = User::whereKey($u->id)->lockForUpdate()->first();
            if (! $v || ! $v->actif || ! $v->aCodeValide()) {
                return null;
            }
            if (! hash_equals((string) $v->code_activation, $saisi)) {
                $v->increment('code_activation_essais');

                return $v->code_activation_essais >= self::ESSAIS_MAX ? 'bloque' : false;
            }
            $v->forceFill(['code_activation' => null, 'code_activation_expire_le' => null, 'code_activation_essais' => 0,
                'doit_changer_mot_de_passe' => true, 'active_le' => $v->active_le ?? now()])->save();

            return true;
        });
        if ($ok === 'bloque') {
            Audit::enregistrer('securite.code_activation_bloque', $u, 'Mot de passe provisoire annulé après '.self::ESSAIS_MAX.' essais erronés');
        }
        if ($ok === true) {
            $u->refresh();
        }

        return $ok === true;
    }

    /** 6 chiffres, sans suite trop évidente (111111, 123456, 654321…). */
    private function code(): string
    {
        do {
            $c = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        } while (count(array_unique(str_split($c))) < 3 || str_contains('01234567890', $c) || str_contains('09876543210', $c));

        return $c;
    }
}
