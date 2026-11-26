<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Profil DSI (10/11/2026) : la DSI a tous les droits et elle seule gère les comptes et décide des droits ;
 * la RH garde les formations, sans les comptes ni les droits.
 */
class ProfilDsiTest extends TestCase
{
    public function test_seule_la_dsi_gere_les_comptes_et_les_droits(): void
    {
        $dsi = $this->utilisateur('dsi', attributs: ['service_id' => null]);
        $rh = $this->utilisateur('responsable_drh');

        foreach (['utilisateurs.gerer', 'roles.gerer', 'actions.gerer', 'besoins.instruire', 'attestations.emettre', 'systeme.superviser', 'audit.voir', 'parametres.gerer'] as $p) {
            $this->assertTrue($dsi->aPermission($p), "DSI : $p");
        }
        $this->assertFalse($rh->aPermission('utilisateurs.gerer'));
        $this->assertFalse($rh->aPermission('roles.gerer'));
        $this->assertTrue($rh->aPermission('actions.gerer') && $rh->aPermission('attestations.emettre'));

        $this->actingAs($rh)->get(route('admin.utilisateurs.index'))->assertForbidden();
        $this->actingAs($rh)->get(route('admin.utilisateurs.create'))->assertForbidden();
        $this->actingAs($dsi)->get(route('admin.utilisateurs.create'))->assertOk()->assertSee('Administrateur')->assertSee('Tous les droits');

        // La DSI peut donner le profil DSI à un autre compte (la personne peut changer)
        $this->actingAs($dsi)->post(route('admin.utilisateurs.store'), ['name' => 'Autre DSI', 'email' => 'dsi2@exemple.invalid', 'role_id' => $this->role('dsi')->id])->assertRedirect();
        $this->assertSame(['dsi'], User::where('email', 'dsi2@exemple.invalid')->firstOrFail()->roles->pluck('code')->all());

        // « Gérer les comptes » ne se coche dans aucun autre rôle
        $this->actingAs($dsi)->put(route('admin.roles.update', $this->role('responsable_drh')), ['nom' => 'RH', 'droits' => ['actions.gerer', 'utilisateurs.gerer']])
            ->assertSessionHasErrors('droits.1');
        $this->assertFalse($rh->fresh()->aPermission('utilisateurs.gerer'));
    }

    public function test_le_dernier_compte_dsi_est_protege(): void
    {
        $dsi = $this->utilisateur('dsi', attributs: ['service_id' => null]);
        $autre = $this->utilisateur('dsi', attributs: ['service_id' => null]);
        // Deux DSI : l'un peut retirer le profil DSI à l'autre (la personne en charge peut changer)
        $this->actingAs($dsi)->put(route('admin.utilisateurs.update', $autre), ['name' => $autre->name, 'email' => $autre->email, 'role_id' => $this->role('responsable_drh')->id])->assertSessionHas('succes');
        $this->assertSame(['responsable_drh'], $autre->fresh()->roles->pluck('code')->all());

        // Il ne reste qu'un DSI actif : il ne peut être ni désactivé ni privé de son profil
        $r = Role::create(['code' => 'gestion_comptes', 'nom' => 'Gestion des comptes seulement']);
        $r->permissions()->sync(Permission::where('code', 'utilisateurs.gerer')->pluck('id'));
        $gest = $this->utilisateur('gestion_comptes');
        $this->actingAs($gest)->post(route('admin.utilisateurs.activation', $dsi), ['actif' => 0])->assertStatus(422);
        $this->assertTrue($dsi->fresh()->actif);
        $this->actingAs($dsi)->post(route('admin.utilisateurs.activation', $dsi), ['actif' => 0])->assertSessionHas('erreur');
        $this->assertSame(1, User::where('actif', true)->whereHas('roles', fn ($q) => $q->where('code', 'dsi'))->count());
    }

    public function test_reprise_des_comptes_existants(): void
    {
        $admin = $this->role('admin_technique')->id;
        $reel = $this->utilisateur('responsable_drh', attributs: ['email' => 'abdramane@inps.example']);
        $reel->roles()->attach($admin);
        $essai = $this->utilisateur('responsable_drh');
        $essai->roles()->attach($admin);
        $chef = $this->utilisateur('chef_service');
        DB::table('permission_user')->insert(['user_id' => $chef->id, 'permission_id' => Permission::where('code', 'utilisateurs.gerer')->value('id'), 'accorde' => true]);

        (require database_path('migrations/2026_11_10_002800_profil_dsi.php'))->up();

        $this->assertSame(['dsi'], $reel->fresh()->roles->pluck('code')->all(), 'Le compte réel qui gérait les comptes devient DSI.');
        $this->assertSame(['responsable_drh'], $essai->fresh()->roles->pluck('code')->all(), 'Le compte d\'essai reste RH, sans l\'administration.');
        $this->assertFalse($chef->fresh()->aPermission('utilisateurs.gerer'), 'Droit « gérer les comptes » accordé à la main retiré.');
        $this->assertDatabaseHas('audit_logs', ['action' => 'migration.profil_dsi']);
    }

    public function test_sans_compte_reel_rien_n_est_retire(): void
    {
        $admin = $this->role('admin_technique')->id;
        $essai = $this->utilisateur('responsable_drh');
        $essai->roles()->attach($admin);

        (require database_path('migrations/2026_11_10_002800_profil_dsi.php'))->up();

        $this->assertTrue($essai->fresh()->aPermission('utilisateurs.gerer'), 'Personne ne perd l\'accès aux comptes.');
    }

    /** 26/11/2026 : le rôle « DSI » s'appelle « Administrateur » ; le code technique « dsi » ne change pas. */
    public function test_le_role_dsi_s_appelle_administrateur(): void
    {
        $this->assertSame('Administrateur', $this->role('dsi')->nom);

        // Base mise à jour depuis une version précédente : la migration renomme le rôle
        $this->role('dsi')->forceFill(['nom' => 'DSI'])->save();
        (require database_path('migrations/2026_11_26_003500_role_dsi_devient_administrateur.php'))->up();
        $this->assertSame('Administrateur', $this->role('dsi')->fresh()->nom);

        // Un rôle renommé autrement par l'administrateur n'est pas touché
        $this->role('dsi')->forceFill(['nom' => 'Super administrateur'])->save();
        (require database_path('migrations/2026_11_26_003500_role_dsi_devient_administrateur.php'))->up();
        $this->assertSame('Super administrateur', $this->role('dsi')->fresh()->nom);
    }
}
