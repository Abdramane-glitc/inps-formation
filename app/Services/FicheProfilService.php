<?php

namespace App\Services;

use App\Exceptions\RegleMetierException;
use App\Models\Agent;
use App\Models\FicheProfil;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Règles de la fiche individuelle de profil professionnel (14/12/2026).
 *  - l'agent enregistre un brouillon ou envoie sa fiche (contrôles complets à l'envoi seulement) ;
 *  - à l'envoi, la RH (droit profils.gerer) est prévenue ; la fiche est « À vérifier » ;
 *  - la RH donne son avis sur chaque diplôme, puis marque la fiche vérifiée, ou la renvoie à l'agent avec un commentaire ;
 *  - l'agent peut toujours mettre sa fiche à jour : elle repasse « en cours de saisie » puis « à vérifier » quand il la renvoie.
 */
class FicheProfilService
{
    public function __construct(private NotificationService $notifications) {}

    /** Enregistre la fiche de l'agent (brouillon) ou l'envoie à la RH ($envoyer). */
    public function enregistrer(Agent $agent, array $donnees, bool $envoyer, User $par): FicheProfil
    {
        $fiche = FicheProfil::where('agent_id', $agent->id)->first() ?? new FicheProfil;
        $fiche->agent_id = $agent->id;
        $avant = $fiche->exists ? $fiche->lignes('diplomes') : [];
        $fiche->fill([
            'localite' => $donnees['localite'] ?? null, 'service_division' => $donnees['service_division'] ?? null,
            'categorie_grade' => $donnees['categorie_grade'] ?? null, 'contact' => $donnees['contact'] ?? null,
            'date_entree_inps' => $donnees['date_entree_inps'] ?? null, 'date_prise_fonction' => $donnees['date_prise_fonction'] ?? null,
        ]);
        foreach (array_keys(FicheProfil::LISTES) as $liste) {
            $fiche->{$liste} = $this->nettoyer($liste, $donnees[$liste] ?? []);
        }
        // L'avis de la RH sur un diplôme est gardé s'il n'a pas changé ; un diplôme modifié redevient « à vérifier »
        $fiche->diplomes = array_map(function ($d) use ($avant) {
            foreach ($avant as $a) {
                if (($a['avis'] ?? null) && $this->memeDiplome($a, $d)) {
                    return $d + ['avis' => $a['avis']];
                }
            }

            return $d;
        }, $fiche->diplomes);

        if ($envoyer) {
            $this->controlerEnvoi($fiche, (bool) ($donnees['confirmation'] ?? false));
        }
        $premierEnvoi = $envoyer && ! $fiche->envoyee_le;
        DB::transaction(function () use ($fiche, $envoyer) {
            $fiche->statut = $envoyer ? 'envoyee' : 'brouillon';
            if ($envoyer) {
                $fiche->envoyee_le = now();
                $fiche->commentaire_rh = null;
            }
            $fiche->save();
            Audit::enregistrer($envoyer ? 'profil.envoi' : 'profil.brouillon', $fiche,
                ($envoyer ? 'Fiche de profil envoyée' : 'Fiche de profil enregistrée').' : '.$fiche->agent->matricule);
        });
        if ($envoyer) {
            $this->notifications->notifierPermission('profils.gerer', 'fiche_profil',
                $premierEnvoi ? 'Nouvelle fiche de profil' : 'Fiche de profil mise à jour',
                "{$agent->nom_complet} ({$agent->matricule}) a ".($premierEnvoi ? 'envoyé sa fiche de profil professionnel' : 'mis à jour sa fiche de profil professionnel').' : elle est à vérifier.',
                route('profils.show', $agent));
        }

        return $fiche;
    }

    /** La RH a contrôlé la fiche : avis sur chaque diplôme (index => reconnu | non_reconnu), fiche vérifiée. */
    public function verifier(FicheProfil $fiche, array $avis, User $par): void
    {
        $this->exiger(in_array($fiche->statut, ['envoyee', 'verifiee'], true), 'Seule une fiche envoyée par l\'agent peut être vérifiée.');
        $diplomes = $fiche->lignes('diplomes');
        foreach ($diplomes as $i => $d) {
            $v = $avis[$i] ?? null;
            $diplomes[$i]['avis'] = array_key_exists($v, FicheProfil::AVIS) ? $v : null;
            $this->exiger($diplomes[$i]['avis'] !== null, 'Indiquez pour chaque diplôme s\'il est reconnu ou non.');
        }
        DB::transaction(function () use ($fiche, $diplomes, $par) {
            $fiche->forceFill(['diplomes' => $diplomes, 'statut' => 'verifiee', 'verifiee_le' => now(), 'verifiee_par' => $par->id, 'commentaire_rh' => null])->save();
            Audit::enregistrer('profil.verification', $fiche, 'Fiche de profil vérifiée : '.$fiche->agent->matricule);
        });
        $this->prevenirAgent($fiche, 'Fiche de profil vérifiée', 'La DRH a vérifié votre fiche de profil professionnel.');
    }

    /** La RH renvoie la fiche à l'agent pour correction, avec un commentaire. */
    public function renvoyer(FicheProfil $fiche, string $commentaire, User $par): void
    {
        $this->exiger(in_array($fiche->statut, ['envoyee', 'verifiee'], true), 'Seule une fiche envoyée par l\'agent peut lui être renvoyée.');
        DB::transaction(function () use ($fiche, $commentaire) {
            $fiche->forceFill(['statut' => 'a_corriger', 'commentaire_rh' => $commentaire])->save();
            Audit::enregistrer('profil.renvoi', $fiche, 'Fiche de profil renvoyée à l\'agent pour correction : '.$fiche->agent->matricule);
        });
        $this->prevenirAgent($fiche, 'Fiche de profil à corriger', 'La DRH vous demande de corriger votre fiche de profil professionnel : '.$commentaire);
    }

    /** Lignes non vides d'une liste, avec seulement les champs connus, coupés à une longueur raisonnable. */
    private function nettoyer(string $liste, array $lignes): array
    {
        $champs = FicheProfil::LISTES[$liste];
        $principal = FicheProfil::CHAMP_PRINCIPAL[$liste];
        $res = [];
        foreach ($lignes as $l) {
            if (! is_array($l)) {
                continue;
            }
            $ligne = [];
            foreach ($champs as $c) {
                if ($c === 'avis') {
                    continue; // l'avis est réservé à la RH
                }
                $v = trim((string) ($l[$c] ?? ''));
                if ($v !== '') {
                    $ligne[$c] = mb_substr($v, 0, $c === 'missions' || $c === 'exemple' || $c === 'tache' ? 2000 : 190);
                }
            }
            if (($ligne[$principal] ?? '') !== '') {
                $res[] = $ligne;
            }
        }

        return $res;
    }

    private function memeDiplome(array $a, array $b): bool
    {
        foreach (['rubrique', 'intitule', 'niveau', 'specialite', 'etablissement', 'pays', 'annee', 'reference'] as $c) {
            if (($a[$c] ?? null) !== ($b[$c] ?? null)) {
                return false;
            }
        }

        return true;
    }

    /** Contrôles faits seulement à l'envoi (un brouillon peut rester incomplet). */
    private function controlerEnvoi(FicheProfil $fiche, bool $confirme): void
    {
        $erreurs = [];
        if (! $fiche->localite) {
            $erreurs['localite'] = 'Indiquez votre localité.';
        }
        foreach ($fiche->lignes('diplomes') as $i => $d) {
            foreach (['niveau', 'specialite', 'etablissement', 'pays', 'annee'] as $c) {
                if (empty($d[$c])) {
                    $erreurs['diplomes'] = 'Pour chaque diplôme, indiquez le niveau, la spécialité, l\'établissement, le pays et l\'année d\'obtention.';
                }
            }
            if (! empty($d['annee']) && ! preg_match('/^(19|20)\d\d$/', $d['annee'])) {
                $erreurs['diplomes'] = 'L\'année d\'obtention d\'un diplôme s\'écrit avec 4 chiffres (exemple : 2015).';
            }
        }
        if ($fiche->lignes('experiences') === []) {
            $erreurs['experiences'] = 'Décrivez au moins votre poste actuel dans votre parcours professionnel.';
        }
        if ($fiche->lignes('competences') === []) {
            $erreurs['competences'] = 'Indiquez au moins une compétence.';
        }
        foreach ($fiche->lignes('competences') as $c) {
            if (empty($c['niveau'])) {
                $erreurs['competences'] = 'Indiquez votre niveau pour chaque compétence.';
            }
        }
        if (! $confirme) {
            $erreurs['confirmation'] = 'Cochez la case pour confirmer l\'exactitude des renseignements.';
        }
        if ($erreurs) {
            throw ValidationException::withMessages($erreurs);
        }
    }

    private function prevenirAgent(FicheProfil $fiche, string $titre, string $message): void
    {
        if ($compte = $fiche->agent->user) {
            $this->notifications->notifier($compte, 'fiche_profil', $titre, $message, route('espace.profil'));
        }
    }

    private function exiger(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new RegleMetierException($message);
        }
    }
}
