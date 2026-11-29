<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Création sécurisée du premier administrateur technique (aucun compte ni mot de passe par défaut).
 * Le mot de passe est saisi de manière masquée et doit respecter la politique en vigueur.
 */
class CreerAdministrateur extends Command
{
    // --drh : conservé pour les anciennes procédures ; sans effet depuis le 10/11/2026 (le rôle Administrateur a déjà tous les droits).
    protected $signature = 'inps:creer-admin {--email=} {--nom=} {--drh : sans effet (le compte Administrateur a déjà tous les droits)}';

    protected $description = 'Créer un compte Administrateur : tous les droits, gestion des comptes et des droits (saisie masquée du mot de passe)';

    public function handle(): int
    {
        $role = Role::where('code', 'dsi')->first();
        if (! $role) {
            $this->error('Rôle « dsi » absent : exécutez d\'abord « php artisan migrate » puis « php artisan db:seed --class=ReferentielInitialSeeder ».');

            return self::FAILURE;
        }
        $email = $this->option('email') ?: text('Adresse e-mail professionnelle', required: true);
        $nom = $this->option('nom') ?: text('Nom complet', required: true);
        $mdp = password('Mot de passe (saisie masquée)', required: true);
        $confirmation = password('Confirmation du mot de passe', required: true);

        $v = Validator::make(['email' => $email, 'name' => $nom, 'password' => $mdp, 'password_confirmation' => $confirmation], [
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'name' => ['required', 'string', 'max:190'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);
        if ($v->fails()) {
            foreach ($v->errors()->all() as $e) {
                $this->error($e);
            }

            return self::FAILURE;
        }
        DB::transaction(function () use ($email, $nom, $mdp, $role) {
            $u = new User(['name' => $nom, 'email' => $email, 'password' => $mdp]);
            $u->actif = true;
            $u->mot_de_passe_modifie_le = now();
            $u->save();
            $u->roles()->attach($role->id, ['attribue_le' => now()]);
            Audit::enregistrer('utilisateur.creation_admin_console', $u, "Création du compte Administrateur {$email} en console", ['roles' => $u->roles()->pluck('code')->all()]);
        });
        $this->info('Compte Administrateur créé : '.$email);

        return self::SUCCESS;
    }
}
