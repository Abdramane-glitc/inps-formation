<?php

use App\Support\CataloguePermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Rôles simplifiés (décision de l'utilisateur du 11/11/2026) : droits → rôles → utilisateurs, un seul rôle par personne.
 * Reprise des données, sans rien perdre (chaque compte garde exactement ses droits) :
 *  1. les rôles de départ prennent leurs noms simples (DSI, RH, Responsable de structure, Agent) ;
 *  2. un compte qui avait des droits personnalisés ou plusieurs rôles reçoit le rôle existant qui a exactement
 *     ses droits, sinon un rôle « Sur mesure — nom du compte » créé pour lui (un compte DSI reste DSI) ;
 *  3. les anciens rôles plus attribués à personne sont supprimés ;
 *  4. les droits personnalisés (table permission_user) sont vidés : ils sont désormais portés par les rôles.
 * Tout est journalisé.
 */
return new class extends Migration
{
    public function up(): void
    {
        $maintenant = now();
        foreach (CataloguePermissions::ROLES as $code => [$nom, $description]) {
            DB::table('roles')->where('code', $code)->update(['nom' => $nom, 'description' => $description, 'updated_at' => $maintenant]);
        }
        DB::table('permissions')->where('code', 'roles.gerer')->update(['libelle' => CataloguePermissions::PERMISSIONS['roles.gerer'][1], 'updated_at' => $maintenant]);
        $dsi = DB::table('roles')->where('code', 'dsi')->value('id');
        $droitsDuRole = fn ($roleId) => DB::table('permission_role')->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
            ->where('role_id', $roleId)->pluck('permissions.code')->sort()->values()->all();

        $aReprendre = DB::table('users')->where(fn ($q) => $q->whereIn('id', DB::table('permission_user')->select('user_id'))
            ->orWhereIn('id', DB::table('role_user')->select('user_id')->groupBy('user_id')->havingRaw('count(*) > 1')))->get(['id', 'name', 'email']);
        $repris = [];
        foreach ($aReprendre as $u) {
            $roles = DB::table('role_user')->where('user_id', $u->id)->pluck('role_id')->all();
            if ($dsi && in_array($dsi, $roles)) {
                $cible = $dsi; // la DSI a déjà tous les droits
            } else {
                // Droits effectifs d'avant : ceux des rôles, plus les droits ajoutés, moins les droits retirés
                $codes = collect($roles)->flatMap($droitsDuRole)->unique();
                $ecarts = DB::table('permission_user')->join('permissions', 'permissions.id', '=', 'permission_user.permission_id')
                    ->where('user_id', $u->id)->pluck('permission_user.accorde', 'permissions.code');
                foreach ($ecarts as $code => $accorde) {
                    $codes = $accorde ? $codes->push($code) : $codes->reject(fn ($c) => $c === $code);
                }
                $codes = $codes->unique()->sort()->values()->all();
                $cible = DB::table('roles')->pluck('id')->first(fn ($id) => $droitsDuRole($id) === $codes);
                if (! $cible) {
                    $code = 'sur_mesure_'.$u->id;
                    $cible = DB::table('roles')->where('code', $code)->value('id') ?? DB::table('roles')->insertGetId(['code' => $code,
                        'nom' => 'Sur mesure — '.mb_substr($u->name, 0, 120), 'description' => 'Créé le 11/11/2026 pour garder les droits personnalisés de '.$u->email.'.',
                        'systeme' => false, 'created_at' => $maintenant, 'updated_at' => $maintenant]);
                    DB::table('permission_role')->where('role_id', $cible)->delete();
                    DB::table('permission_role')->insert(DB::table('permissions')->whereIn('code', $codes)->pluck('id')
                        ->map(fn ($p) => ['role_id' => $cible, 'permission_id' => $p])->all());
                }
            }
            DB::table('role_user')->where('user_id', $u->id)->delete();
            DB::table('role_user')->insert(['user_id' => $u->id, 'role_id' => $cible, 'attribue_le' => $maintenant]);
            $repris[] = $u->email.' → '.DB::table('roles')->where('id', $cible)->value('nom');
        }
        DB::table('permission_user')->delete();

        // Anciens rôles plus attribués : supprimés
        $anciens = DB::table('roles')->whereIn('code', array_keys(CataloguePermissions::ANCIENS_ROLES))
            ->whereNotIn('id', DB::table('role_user')->select('role_id'))->pluck('id', 'code');
        DB::table('permission_role')->whereIn('role_id', $anciens->values())->delete();
        DB::table('roles')->whereIn('id', $anciens->values())->delete();

        DB::table('audit_logs')->insert([
            'action' => 'migration.roles_simplifies',
            'description' => 'Rôles simplifiés (un rôle par compte) : '.count($repris).' compte(s) repris'.($repris ? ' ('.implode(' ; ', $repris).')' : '')
                .' ; anciens rôles supprimés : '.($anciens->isEmpty() ? 'aucun' : $anciens->keys()->implode(', ')).'.',
            'created_at' => $maintenant,
        ]);
    }

    public function down(): void
    {
        // Pas de retour automatique : les rôles se règlent ensuite depuis Administration › Rôles et droits.
    }
};
