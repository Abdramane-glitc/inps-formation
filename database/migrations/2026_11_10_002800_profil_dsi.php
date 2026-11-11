<?php

use App\Support\CataloguePermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Profil DSI (décision de l'utilisateur du 10/11/2026) : la DSI a tous les droits et elle seule gère les comptes
 * et décide des droits de chacun ; la RH garde la gestion des formations, sans les comptes ni les droits.
 *
 * Reprise des comptes existants (rien n'est supprimé, tout est journalisé) :
 *  - un compte RÉEL et actif qui avait « Administrateur technique » devient DSI (rôle « dsi » seul) ;
 *  - les comptes d'essai (@exemple.invalid) perdent « Administrateur technique » et restent RH ;
 *  - par sécurité, si aucun compte réel actif ne devient DSI, rien n'est retiré (personne ne perd l'accès aux comptes) ;
 *  - les droits « gérer les comptes » et « décider des droits » accordés un par un à un compte non DSI sont retirés.
 */
return new class extends Migration
{
    public function up(): void
    {
        $maintenant = now();
        foreach (CataloguePermissions::PERMISSIONS as $code => [$module, $libelle, $sensible]) {
            DB::table('permissions')->updateOrInsert(['code' => $code], ['module' => $module, 'libelle' => $libelle, 'sensible' => $sensible, 'updated_at' => $maintenant]);
        }
        $dsi = DB::table('roles')->where('code', 'dsi')->value('id');
        if (! $dsi) {
            [$nom, $description] = CataloguePermissions::ROLES['dsi'];
            $dsi = DB::table('roles')->insertGetId(['code' => 'dsi', 'nom' => $nom, 'description' => $description, 'systeme' => true,
                'created_at' => $maintenant, 'updated_at' => $maintenant]);
        }
        $tous = DB::table('permissions')->whereIn('code', CataloguePermissions::tousLesDroits())->pluck('id');
        DB::table('permission_role')->where('role_id', $dsi)->delete();
        DB::table('permission_role')->insert($tous->map(fn ($p) => ['role_id' => $dsi, 'permission_id' => $p])->all());

        $admin = DB::table('roles')->where('code', 'admin_technique')->value('id');
        $drh = DB::table('roles')->where('code', 'responsable_drh')->value('id');
        $comptes = $admin ? DB::table('users')->join('role_user', 'role_user.user_id', '=', 'users.id')
            ->where('role_user.role_id', $admin)->select('users.id', 'users.email', 'users.actif')->get() : collect();
        $reels = $comptes->filter(fn ($u) => $u->actif && ! str_ends_with(strtolower($u->email), '@exemple.invalid'));
        $devenusDsi = [];
        if ($reels->isNotEmpty()) {
            foreach ($reels as $u) {
                DB::table('role_user')->where('user_id', $u->id)->whereIn('role_id', array_filter([$admin, $drh]))->delete();
                DB::table('role_user')->insertOrIgnore(['user_id' => $u->id, 'role_id' => $dsi, 'attribue_le' => $maintenant]);
                $devenusDsi[] = $u->id;
            }
            // Comptes d'essai et comptes désactivés : « Administrateur technique » retiré (ils gardent leurs autres rôles).
            DB::table('role_user')->where('role_id', $admin)->delete();
        }

        $reserves = DB::table('permissions')->whereIn('code', CataloguePermissions::RESERVES_DSI)->pluck('id');
        $nonDsi = DB::table('users')->whereNotIn('id', DB::table('role_user')->where('role_id', $dsi)->select('user_id'))->pluck('id');
        $retires = DB::table('permission_user')->whereIn('permission_id', $reserves)->where('accorde', true)->whereIn('user_id', $nonDsi)->delete();

        DB::table('audit_logs')->insert([
            'action' => 'migration.profil_dsi',
            'description' => 'Profil DSI : '.count($devenusDsi).' compte(s) réel(s) devenu(s) DSI ; « Administrateur technique » retiré des autres comptes'
                .($reels->isEmpty() ? ' (non : aucun compte réel actif, rien n\'a été retiré)' : '').' ; '.$retires.' droit(s) réservé(s) DSI retiré(s).',
            'created_at' => $maintenant,
        ]);
    }

    public function down(): void
    {
        // Retour en arrière : les comptes DSI redeviennent RH (Responsable DRH + Administrateur technique).
        $dsi = DB::table('roles')->where('code', 'dsi')->value('id');
        $admin = DB::table('roles')->where('code', 'admin_technique')->value('id');
        $drh = DB::table('roles')->where('code', 'responsable_drh')->value('id');
        if (! $dsi) {
            return;
        }
        foreach (DB::table('role_user')->where('role_id', $dsi)->pluck('user_id') as $id) {
            foreach (array_filter([$admin, $drh]) as $r) {
                DB::table('role_user')->insertOrIgnore(['user_id' => $id, 'role_id' => $r, 'attribue_le' => now()]);
            }
        }
        DB::table('role_user')->where('role_id', $dsi)->delete();
        DB::table('permission_role')->where('role_id', $dsi)->delete();
        DB::table('roles')->where('id', $dsi)->delete();
    }
};
