<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ReferentielInitialSeeder;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Rôles simplifiés (11/11/2026) : droits → rôles → utilisateurs, un seul rôle par personne, rôles gérés par la DSI. */
class RolesSimplifiesTest extends TestCase
{
    public function test_la_dsi_cree_modifie_et_supprime_un_role(): void
    {
        $dsi = $this->utilisateur('dsi', attributs: ['service_id' => null]);
        $this->actingAs($dsi)->get(route('admin.roles.create'))->assertOk()->assertSee('Droits du rôle')->assertDontSee('Gérer les comptes utilisateurs');

        $this->actingAs($dsi)->post(route('admin.roles.store'), ['nom' => 'Assistante RH', 'description' => 'Aide la RH',
            'droits' => ['actions.voir', 'besoins.voir_tous', 'rapports.voir']])->assertRedirect(route('admin.roles.index'));
        $role = Role::where('nom', 'Assistante RH')->firstOrFail();
        $this->assertSame('assistante_rh', $role->code);
        $this->assertDatabaseHas('audit_logs', ['action' => 'role.creation']);
        $this->actingAs($dsi)->post(route('admin.roles.store'), ['nom' => 'Assistante RH'])->assertSessionHasErrors('nom');

        // Attribué à un compte : le compte a exactement ces droits
        $this->actingAs($dsi)->post(route('admin.utilisateurs.store'), ['name' => 'Awa', 'email' => 'awa@exemple.invalid', 'role_id' => $role->id])->assertRedirect();
        $u = User::where('email', 'awa@exemple.invalid')->firstOrFail();
        $this->assertTrue($u->aPermission('rapports.voir'));
        $this->assertFalse($u->aPermission('actions.gerer'));

        // Modifier le rôle change aussitôt les droits du compte
        $this->actingAs($dsi)->put(route('admin.roles.update', $role), ['nom' => 'Assistante RH', 'droits' => ['actions.voir', 'actions.gerer']])->assertRedirect();
        $u = $u->fresh();
        $this->assertTrue($u->aPermission('actions.gerer'));
        $this->assertFalse($u->aPermission('rapports.voir'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'role.modification']);

        // Un rôle encore attribué ne se supprime pas
        $this->actingAs($dsi)->delete(route('admin.roles.destroy', $role))->assertSessionHas('erreur', fn ($m) => str_contains($m, 'encore attribué'));
        $this->actingAs($dsi)->put(route('admin.utilisateurs.update', $u), ['name' => $u->name, 'email' => $u->email, 'role_id' => $this->role('responsable_drh')->id])->assertSessionHas('succes');
        $this->actingAs($dsi)->delete(route('admin.roles.destroy', $role))->assertSessionHas('succes');
        $this->assertDatabaseMissing('roles', ['id' => $role->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'role.suppression']);
    }

    public function test_une_mise_a_jour_ne_recree_pas_un_role_supprime(): void
    {
        $dsi = $this->utilisateur('dsi', attributs: ['service_id' => null]);
        $this->actingAs($dsi)->delete(route('admin.roles.destroy', $this->role('responsable_drh')))->assertSessionHas('succes');
        $this->seed(ReferentielInitialSeeder::class);
        $this->assertDatabaseMissing('roles', ['code' => 'responsable_drh']);
        $this->assertDatabaseHas('roles', ['code' => 'agent']);
    }

    public function test_les_roles_dsi_et_agent_sont_verrouilles(): void
    {
        $dsi = $this->utilisateur('dsi', attributs: ['service_id' => null]);
        foreach (['dsi', 'agent'] as $code) {
            $r = $this->role($code);
            $this->actingAs($dsi)->get(route('admin.roles.edit', $r))->assertOk()->assertSee('Ce rôle ne se modifie pas.');
            $this->actingAs($dsi)->put(route('admin.roles.update', $r), ['nom' => 'X', 'droits' => []])->assertForbidden();
            $this->actingAs($dsi)->delete(route('admin.roles.destroy', $r))->assertForbidden();
        }
        $this->assertTrue($dsi->fresh()->aPermission('utilisateurs.gerer'));
    }

    public function test_un_role_de_service_exige_un_service(): void
    {
        $dsi = $this->utilisateur('dsi', attributs: ['service_id' => null]);
        $this->actingAs($dsi)->post(route('admin.roles.store'), ['nom' => 'Chef de division', 'droits' => ['agents.voir_service', 'actions.voir']]);
        $role = Role::where('nom', 'Chef de division')->firstOrFail();
        $this->actingAs($dsi)->post(route('admin.utilisateurs.store'), ['name' => 'B', 'email' => 'b@exemple.invalid', 'role_id' => $role->id])
            ->assertSessionHasErrors('service_id');
        $this->actingAs($dsi)->post(route('admin.utilisateurs.store'), ['name' => 'B', 'email' => 'b@exemple.invalid', 'role_id' => $role->id, 'service_id' => $this->service1->id])
            ->assertRedirect();
    }

    public function test_reprise_des_droits_personnalises_et_des_roles_multiples(): void
    {
        $perm = fn (string $c) => Permission::where('code', $c)->value('id');
        // Droits personnalisés : un droit ajouté et un droit retiré au rôle Responsable de structure
        $chef = $this->utilisateur('chef_service');
        DB::table('permission_user')->insert([['user_id' => $chef->id, 'permission_id' => $perm('rapports.voir'), 'accorde' => true],
            ['user_id' => $chef->id, 'permission_id' => $perm('evaluations.froid'), 'accorde' => false]]);
        // Deux rôles : RH + Auditeur (ancien rôle)
        $double = $this->utilisateur('responsable_drh');
        $double->roles()->attach($this->role('auditeur')->id);
        // DSI + autre rôle : reste DSI
        $dsi = $this->utilisateur('dsi');
        $dsi->roles()->attach($this->role('chef_service')->id);
        // Personnalisation qui retombe exactement sur un rôle existant : on prend ce rôle
        $commeRh = $this->utilisateur('chef_service');
        foreach (array_diff($this->role('responsable_drh')->permissions()->pluck('code')->all(), $this->role('chef_service')->permissions()->pluck('code')->all()) as $c) {
            DB::table('permission_user')->insert(['user_id' => $commeRh->id, 'permission_id' => $perm($c), 'accorde' => true]);
        }
        foreach (array_diff($this->role('chef_service')->permissions()->pluck('code')->all(), $this->role('responsable_drh')->permissions()->pluck('code')->all()) as $c) {
            DB::table('permission_user')->insert(['user_id' => $commeRh->id, 'permission_id' => $perm($c), 'accorde' => false]);
        }
        $avant = ['chef' => $chef->permissionCodes(), 'double' => array_merge($double->permissionCodes())];
        $this->role('admin_fonctionnel'); // ancien rôle jamais attribué : sera supprimé

        (require database_path('migrations/2026_11_11_003000_roles_simplifies.php'))->up();

        $chef = $chef->fresh();
        $this->assertCount(1, $chef->roles);
        $this->assertStringStartsWith('Sur mesure', $chef->roles->first()->nom);
        $this->assertTrue($chef->aPermission('rapports.voir'));
        $this->assertFalse($chef->aPermission('evaluations.froid'));
        $this->assertTrue($chef->aPermission('besoins.creer'));

        $double = $double->fresh();
        $this->assertCount(1, $double->roles);
        $this->assertTrue($double->aPermission('audit.voir') && $double->aPermission('actions.gerer'), 'Addition des deux rôles conservée.');
        $this->assertSame(['dsi'], $dsi->fresh()->roles->pluck('code')->all());
        $this->assertSame(['responsable_drh'], $commeRh->fresh()->roles->pluck('code')->all(), 'Rôle existant identique réutilisé.');

        $this->assertSame(0, DB::table('permission_user')->count());
        $this->assertDatabaseMissing('roles', ['code' => 'admin_fonctionnel']);
        $this->assertDatabaseHas('roles', ['code' => 'responsable_drh', 'nom' => 'RH']);
        $this->assertSame(0, DB::table('role_user')->select('user_id')->groupBy('user_id')->havingRaw('count(*) > 1')->get()->count(), 'Un seul rôle par compte.');
        $this->assertDatabaseHas('audit_logs', ['action' => 'migration.roles_simplifies']);
    }
}
