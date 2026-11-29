<?php

namespace Tests\Feature;

use App\Enums\StatutAction;
use App\Enums\StatutBesoin;
use App\Models\ActionFormation;
use App\Models\Agent;
use App\Models\BesoinFormation;
use App\Models\Parametre;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\BesoinService;
use App\Services\RapportService;
use App\Support\Roles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Organisation retenue par l'INPS : la RH gère tout, le responsable de structure déclare les besoins.
 * Parcours simplifié (1.3.0) : demande → acceptée → formation organisée, sans plan annuel.
 */
class OrganisationDeuxProfilsTest extends TestCase
{
    /** Compte qui gère les comptes : DSI depuis le 10/11/2026 (avant : RH = Responsable DRH + Administrateur technique). */
    private function compteRh(): User
    {
        return $this->utilisateur('dsi')->fresh();
    }

    public function test_le_referentiel_initial_ne_comporte_plus_de_plan_annuel(): void
    {
        $this->assertSame(0, Permission::where('code', 'like', 'plans.%')->count());
        $this->assertNull(Parametre::where('cle', 'plans.interdire_auto_validation')->first());
        $this->assertFalse(Route::has('plans.index'));
        $this->assertFalse(Route::has('admin.circuits.index'));
        foreach (['actions.gerer', 'besoins.instruire', 'parametres.gerer', 'rapports.voir'] as $code) {
            $this->assertTrue($this->utilisateur('responsable_drh')->aPermission($code), $code);
        }
        $rh = $this->compteRh();
        $this->actingAs($rh)->get('/plans')->assertNotFound();
        $this->actingAs($rh)->get(route('tableau-bord'))->assertOk()->assertDontSee('Plans annuels')->assertSee('demandes à organiser');
    }

    public function test_la_rh_organise_seule_la_formation_demandee(): void
    {
        $rh = $this->compteRh();
        $chef = $this->utilisateur('chef_service');
        $ag = Agent::create(['matricule' => 'ODP-1', 'nom' => 'ACCUEIL', 'prenom' => 'A', 'service_id' => $this->service1->id]);
        $b = app(BesoinService::class)->creer(['intitule' => 'Accueil des assurés', 'contexte' => 'Réclamations'], $chef, [$ag->id]);
        $this->actingAs($rh)->get(route('besoins.show', $b))->assertOk()->assertSee('Accepter et programmer')->assertDontSee('Organiser la formation');
        $this->actingAs($rh)->post(route('besoins.accepter', $b), ['heure_debut' => '08:30', 'heure_fin' => '16:00', 'date_debut' => '2026-11-02', 'date_fin' => '2026-11-03'])->assertRedirect();
        $this->assertSame(StatutBesoin::Organisee, $b->fresh()->statut);
        $a = ActionFormation::firstOrFail();
        $this->assertSame($b->id, $a->besoin_id);
        $this->assertSame([$ag->id], $a->session->participantsActifs()->pluck('agent_id')->all());
    }

    public function test_la_rh_administre_et_l_application_ne_gere_plus_d_argent(): void
    {
        $rh = $this->compteRh();
        $this->actingAs($rh)->get(route('admin.utilisateurs.index'))->assertOk();
        $this->actingAs($rh)->get(route('admin.parametres.index'))->assertOk();
        $this->actingAs($rh)->get(route('admin.systeme.index'))->assertOk();
        $this->actingAs($rh)->post(route('admin.utilisateurs.store'), ['name' => 'Chef Pensions', 'email' => 'chef.pensions@exemple.invalid',
            'service_id' => $this->service1->id, 'role_id' => $this->role('chef_service')->id])->assertRedirect();
        $this->assertTrue(User::where('email', 'chef.pensions@exemple.invalid')->firstOrFail()->aRole('chef_service'));

        // Plus de budget ni de dépenses : ni menu, ni route, ni permission, ni montant à l'écran
        $this->assertSame(0, Permission::where('code', 'like', 'finances.%')->count());
        $this->assertNull(Role::where('code', 'gestionnaire_financier')->first());
        $this->assertFalse(Route::has('depenses.index') || Route::has('depenses.create'));
        $this->actingAs($rh)->get('/finances')->assertNotFound();
        $a = $this->nouvelleFormation($rh, ['intitule' => 'Sans coût'])->action;
        // 29/11/2026 : le tableau de bord affiche le budget du plan de formation (prévu / programmé / réalisé) : il n'est plus vérifié ici
        foreach ([route('formations.show', $a), route('formations.create'), route('besoins.create'), route('rapports.index')] as $url) {
            $this->actingAs($rh)->get($url)->assertOk()->assertDontSee('FCFA')->assertDontSee('Dépense')->assertDontSee('Budget')->assertDontSee('Finances');
        }
        $this->assertArrayNotHasKey('budget', RapportService::RAPPORTS);
        $this->assertArrayNotHasKey('cout_moyen', RapportService::RAPPORTS);
    }

    public function test_creation_du_premier_compte_rh_en_console(): void
    {
        $this->artisan('inps:creer-admin', ['--email' => 'rh@exemple.invalid', '--nom' => 'Responsable RH', '--drh' => true])
            ->expectsQuestion('Mot de passe (saisie masquée)', 'Rh-Solide-2026!')
            ->expectsQuestion('Confirmation du mot de passe', 'Rh-Solide-2026!')
            ->assertSuccessful();
        $u = User::where('email', 'rh@exemple.invalid')->firstOrFail();
        $this->assertTrue($u->aRole('dsi'), '« --drh » est sans effet depuis le 10/11/2026 : le compte DSI a tous les droits.');
        $this->assertTrue($u->aPermission('utilisateurs.gerer') && $u->aPermission('actions.gerer') && $u->aPermission('besoins.instruire'));
    }

    public function test_le_chef_de_service_ne_fait_que_les_demandes(): void
    {
        $chef = $this->utilisateur('chef_service');
        $this->actingAs($chef)->get(route('besoins.create'))->assertOk();
        $this->actingAs($chef)->get(route('formations.index'))->assertOk(); // il suit les formations
        foreach (['formations.create', 'admin.utilisateurs.index', 'admin.parametres.index', 'tableau-bord'] as $route) {
            $this->actingAs($chef)->get(route($route))->assertForbidden();
        }
        $this->actingAs($chef)->post(route('formations.store'), ['intitule' => 'X', 'type' => 'interne', 'modalite' => 'presentiel',
            'date_debut' => '2026-11-02', 'date_fin' => '2026-11-02', 'places' => 5])->assertForbidden();
        $this->assertEqualsCanonicalizing(['agents.voir_service', 'besoins.voir_service', 'besoins.creer', 'actions.voir', 'evaluations.froid'],
            Role::where('code', 'chef_service')->firstOrFail()->permissions()->pluck('code')->all(), 'Le responsable de structure ne saisit pas de présences ; il évalue la mise en pratique (1.9.0).');
    }

    /**
     * 29/11/2026 : les tables de l'ancien plan à circuit de validation (reprises par la migration de la 1.3.0, testée jusqu'ici
     * ici) sont retirées ; on vérifie maintenant que leur contenu est archivé avant suppression.
     */
    public function test_le_retrait_des_tables_inutilisees_archive_leur_contenu(): void
    {
        \Illuminate\Support\Facades\Storage::fake('prive');
        $rh = $this->utilisateur('responsable_drh');
        $migration = require database_path('migrations/2026_11_29_003900_retrait_des_tables_inutilisees.php');
        foreach (['plans_formation', 'depenses', 'evaluations_satisfaction', 'plan_versions', 'plan_actions', 'circuits_validation', 'etapes_validation', 'presence_corrections'] as $t) {
            $this->assertFalse(Schema::hasTable($t), "Table retirée : $t");
        }
        $this->assertFalse(Schema::hasColumn('actions_formation', 'plan_id'));

        // Base plus ancienne : une table encore présente et non vide est archivée puis supprimée
        Schema::create('depenses', function ($t) {
            $t->id();
            $t->string('libelle');
        });
        DB::table('depenses')->insert(['libelle' => 'Pause-café (ancienne donnée)']);
        $migration->up();
        $this->assertFalse(Schema::hasTable('depenses'));
        $fichier = 'archives/tables-retirees-'.now()->format('Ymd').'/depenses.json';
        \Illuminate\Support\Facades\Storage::disk('prive')->assertExists($fichier);
        $this->assertStringContainsString('Pause-café', \Illuminate\Support\Facades\Storage::disk('prive')->get($fichier));
        $this->assertNotNull($rh);
    }

    public function test_la_migration_1_4_0_simplifie_sans_rien_supprimer(): void
    {
        $chef = $this->utilisateur('chef_service');
        $id = DB::table('besoins_formation')->insertGetId(['reference' => 'BES-2026-0950', 'annee' => 2026, 'service_id' => $this->service1->id,
            'intitule' => 'En examen', 'statut' => 'en_examen', 'cout_previsionnel' => 1000, 'auteur_id' => $chef->id, 'created_at' => now(), 'updated_at' => now()]);
        $perm = DB::table('permissions')->insertGetId(['code' => 'finances.voir', 'module' => 'Finances', 'libelle' => 'X', 'sensible' => true, 'created_at' => now(), 'updated_at' => now()]);
        $roleFin = DB::table('roles')->insertGetId(['code' => 'gestionnaire_financier', 'nom' => 'Gestionnaire financier', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('permission_role')->insert(['role_id' => $roleFin, 'permission_id' => $perm]);
        DB::table('parametres')->insert(['cle' => 'besoins.statut_en_examen_actif', 'valeur' => '1', 'type' => 'bool', 'groupe' => 'besoins', 'libelle' => 'X', 'created_at' => now(), 'updated_at' => now()]);

        (require database_path('migrations/2026_10_22_001000_demandes_simplifiees_sans_finances.php'))->up();

        $this->assertSame('soumise', DB::table('besoins_formation')->where('id', $id)->value('statut'));
        $this->assertEquals(1000, DB::table('besoins_formation')->where('id', $id)->value('cout_previsionnel'), 'Les montants saisis restent en base.');
        $this->assertDatabaseMissing('permissions', ['code' => 'finances.voir']);
        $this->assertDatabaseMissing('roles', ['code' => 'gestionnaire_financier']);
        $this->assertDatabaseMissing('parametres', ['cle' => 'besoins.statut_en_examen_actif']);
        $this->assertFalse(Schema::hasTable('depenses'), 'Table retirée le 29/11/2026 (contenu archivé).');
        $this->assertDatabaseHas('audit_logs', ['action' => 'migration.demandes_simplifiees']);
    }

    public function test_la_migration_1_5_0_remet_les_formations_en_cours_a_programmees_sans_rien_supprimer(): void
    {
        $rh = $this->utilisateur('responsable_drh');
        $a = DB::table('actions_formation')->insertGetId(['reference' => 'ACT-2026-0960', 'annee' => 2026, 'intitule' => 'En cours', 'type' => 'interne', 'statut' => 'en_cours',
            'cree_par' => $rh->id, 'created_at' => now(), 'updated_at' => now()]);
        $sid = fn (string $c, string $st) => DB::table('sessions_formation')->insertGetId(['action_id' => $a, 'code' => 'ACT-2026-0960-'.$c, 'date_debut' => '2026-10-05',
            'date_fin' => '2026-10-05', 'places' => 5, 'statut' => $st, 'created_at' => now(), 'updated_at' => now()]);
        $enCours = $sid('S01', 'en_cours');
        $confirmee = $sid('S02', 'confirmee');
        $terminee = $sid('S03', 'terminee');
        $perm = DB::table('permissions')->insertGetId(['code' => 'presences.saisir', 'module' => 'Présences', 'libelle' => 'X', 'sensible' => false, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('permission_role')->insert(['role_id' => Role::where('code', 'chef_service')->value('id'), 'permission_id' => $perm]);
        DB::table('permissions')->insert(['code' => 'evaluations.saisir', 'module' => 'Évaluations', 'libelle' => 'X', 'sensible' => false, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('parametres')->insert(['cle' => 'regles.seuil_achevement', 'valeur' => '80', 'type' => 'int', 'groupe' => 'regles', 'libelle' => 'X', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('permissions')->where('code', 'inscriptions.gerer')->update(['libelle' => 'Gérer les inscriptions']);

        (require database_path('migrations/2026_10_22_001100_formation_en_trois_etapes.php'))->up();

        $this->assertSame('planifiee', DB::table('sessions_formation')->where('id', $enCours)->value('statut'));
        $this->assertSame('planifiee', DB::table('sessions_formation')->where('id', $confirmee)->value('statut'));
        $this->assertSame('terminee', DB::table('sessions_formation')->where('id', $terminee)->value('statut'), 'Les formations terminées ne changent pas.');
        $this->assertSame('planifiee', DB::table('actions_formation')->where('id', $a)->value('statut'));
        $this->assertDatabaseMissing('permissions', ['code' => 'presences.saisir']);
        $this->assertDatabaseMissing('permissions', ['code' => 'evaluations.saisir']);
        $this->assertDatabaseMissing('permission_role', ['permission_id' => $perm]);
        $this->assertDatabaseMissing('parametres', ['cle' => 'regles.seuil_achevement']);
        $this->assertSame('Gérer les participants des formations', DB::table('permissions')->where('code', 'inscriptions.gerer')->value('libelle'));
        $this->assertTrue(Schema::hasTable('presences'), 'Les données de présence restent en base.'); // evaluations_satisfaction : retirée le 29/11/2026
        $this->assertDatabaseHas('audit_logs', ['action' => 'migration.formation_trois_etapes']);
    }

    public function test_creation_d_un_compte_rh_avec_un_seul_role(): void
    {
        $rh = $this->compteRh();
        $this->actingAs($rh)->get(route('admin.utilisateurs.create'))->assertOk()->assertSee('Responsable de structure')->assertSee('Gère les formations')->assertSee('Tous les droits')
            ->assertDontSee('Auditeur')->assertDontSee('Autorité de validation')->assertDontSee('Personnaliser');
        $this->actingAs($rh)->post(route('admin.utilisateurs.store'), ['name' => 'Deuxième RH', 'email' => 'rh2@exemple.invalid', 'role_id' => $this->role('responsable_drh')->id])->assertRedirect();
        $u = User::where('email', 'rh2@exemple.invalid')->firstOrFail();
        $this->assertSame(['responsable_drh'], $u->roles->pluck('code')->all());
        $this->assertFalse($u->aPermission('utilisateurs.gerer'), 'Depuis le 10/11/2026, la RH ne gère plus les comptes (DSI).');
        $this->assertSame('RH', Roles::affichage($u));
        // Le rôle « Agent » ne s'attribue pas depuis Utilisateurs (comptes créés depuis Personnel)
        $this->actingAs($rh)->post(route('admin.utilisateurs.store'), ['name' => 'X', 'email' => 'x@exemple.invalid', 'role_id' => $this->role('agent')->id])->assertSessionHasErrors('role_id');
        // Changer de rôle remplace l'ancien : toujours un seul rôle
        $this->actingAs($rh)->put(route('admin.utilisateurs.update', $u), ['name' => $u->name, 'email' => $u->email, 'role_id' => $this->role('chef_service')->id, 'service_id' => $this->service1->id])
            ->assertSessionHas('succes');
        $this->assertSame(['chef_service'], $u->fresh()->roles->pluck('code')->all());
    }
}
