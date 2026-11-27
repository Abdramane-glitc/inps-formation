<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\BesoinFormation;
use App\Models\Direction;
use App\Models\Service;
use App\Models\User;
use App\Services\BesoinService;
use Tests\TestCase;

/**
 * Demandes et comptes « de direction » (26/11/2026) :
 *  - une demande peut venir de toute une direction (service vide) ;
 *  - un compte rattaché à une direction sans service (un directeur) voit et demande pour toute sa direction ;
 *  - un compte rattaché à un service garde exactement la règle d'avant (son service seulement).
 */
class StructureDirectionTest extends TestCase
{
    private Direction $dir;

    private Direction $autreDir;

    private Service $serviceAilleurs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = $this->service1->direction;
        $this->autreDir = Direction::create(['code' => 'T-DIR2', 'nom' => 'Autre direction', 'actif' => true]);
        $this->serviceAilleurs = Service::create(['direction_id' => $this->autreDir->id, 'code' => 'T-S3', 'nom' => 'Service ailleurs', 'actif' => true]);
    }

    private function directeur(): User
    {
        return $this->utilisateur('chef_service', attributs: ['service_id' => null, 'direction_id' => $this->dir->id]);
    }

    private function agent(?int $serviceId, ?int $directionId = null): int
    {
        return Agent::create(['matricule' => 'SD'.uniqid(), 'nom' => 'AGENT', 'prenom' => 'P', 'service_id' => $serviceId, 'direction_id' => $directionId])->id;
    }

    private function champs(array $plus = []): array
    {
        return array_merge($this->analyse(), ['intitule' => 'Formation', 'contexte' => 'Problème constaté'], $plus);
    }

    public function test_la_rh_fait_une_demande_pour_toute_une_direction(): void
    {
        $rh = $this->utilisateur('responsable_drh');
        $a = $this->agent($this->service1->id);

        // Ni direction ni service : refusé
        $this->actingAs($rh)->post(route('besoins.store'), $this->champs(['agents' => [$a]]))->assertSessionHasErrors('service_id');

        $this->actingAs($rh)->get(route('besoins.create'))->assertOk()->assertSee('Direction demandeuse')->assertSee('— Toute la direction —');
        $this->actingAs($rh)->post(route('besoins.store'), $this->champs(['intitule' => 'Toute la direction', 'direction_id' => $this->dir->id, 'agents' => [$a]]))->assertRedirect();
        $b = BesoinFormation::where('intitule', 'Toute la direction')->firstOrFail();
        $this->assertNull($b->service_id);
        $this->assertSame($this->dir->id, $b->direction_id);
        $this->assertTrue($b->estDeTouteLaDirection());
        $this->assertSame('Direction de test (toute la direction)', $b->demandeur);

        // Un service choisi fixe la direction, même si une autre direction est envoyée
        $this->actingAs($rh)->post(route('besoins.store'), $this->champs(['intitule' => 'Un service', 'direction_id' => $this->autreDir->id, 'service_id' => $this->service2->id, 'agents' => [$a]]))->assertRedirect();
        $s = BesoinFormation::where('intitule', 'Un service')->firstOrFail();
        $this->assertSame([$this->service2->id, $this->dir->id], [$s->service_id, $s->direction_id]);

        // Pages qui affichent le demandeur : aucune erreur avec une demande sans service
        $this->actingAs($rh)->get(route('besoins.index'))->assertOk()->assertSee('Direction de test (toute la direction)');
        $this->actingAs($rh)->get(route('besoins.index', ['direction_id' => $this->dir->id]))->assertOk()->assertSee($b->reference)->assertSee($s->reference);
        $this->actingAs($rh)->get(route('besoins.index', ['direction_id' => $this->autreDir->id]))->assertOk()->assertDontSee($b->reference);
        $this->actingAs($rh)->get(route('besoins.show', $b))->assertOk()->assertSee('Direction de test (toute la direction)');
        $this->actingAs($rh)->get(route('recherche', ['q' => 'Toute la direction']))->assertOk();
    }

    public function test_un_responsable_de_service_ne_demande_que_pour_son_service(): void
    {
        $chef = $this->utilisateur('chef_service');
        $a = $this->agent($this->service1->id);

        // Pas de choix du demandeur dans son formulaire : c'est son service
        $this->actingAs($chef)->get(route('besoins.create'))->assertOk()->assertDontSee('— Toute la direction —');
        $this->actingAs($chef)->post(route('besoins.store'), $this->champs(['agents' => [$a]]))->assertRedirect();
        $this->assertSame($this->service1->id, BesoinFormation::firstOrFail()->service_id);

        // Toute la direction : refusé
        $this->actingAs($chef)->post(route('besoins.store'), $this->champs(['intitule' => 'Direction', 'direction_id' => $this->dir->id, 'agents' => [$a]]))->assertSessionHas('erreur');
        $this->assertDatabaseMissing('besoins_formation', ['intitule' => 'Direction']);

        // Il ne voit pas une demande de toute sa direction (règle inchangée : son service seulement)
        $b = app(BesoinService::class)->creer(['intitule' => 'De la direction', 'contexte' => 'X', 'direction_id' => $this->dir->id], $this->utilisateur('responsable_drh'), [$a]);
        $this->assertFalse($chef->can('view', $b));
    }

    public function test_un_directeur_voit_et_demande_pour_toute_sa_direction(): void
    {
        $directeur = $this->directeur();
        $this->assertTrue($directeur->estRattacheADirection());
        $rh = $this->utilisateur('responsable_drh');
        $a1 = $this->agent($this->service1->id);
        $a2 = $this->agent($this->service2->id);
        $sansService = $this->agent(null, $this->dir->id);
        $ailleurs = $this->agent($this->serviceAilleurs->id, $this->autreDir->id);

        // Agents : toute sa direction, rien d'une autre direction
        $this->assertEqualsCanonicalizing([$a1, $a2, $sansService], Agent::visiblesPar($directeur)->pluck('id')->all());
        $this->actingAs($directeur)->get(route('agents.show', $a2))->assertOk();
        $this->actingAs($directeur)->get(route('agents.show', $ailleurs))->assertForbidden();

        // Sans choix : la demande vient de toute sa direction
        $this->actingAs($directeur)->get(route('besoins.create'))->assertOk()->assertSee('— Toute la direction —')->assertDontSee('T-DIR2 — Autre direction');
        $this->actingAs($directeur)->post(route('besoins.store'), $this->champs(['intitule' => 'Par défaut', 'agents' => [$a1, $a2]]))->assertRedirect();
        $d = BesoinFormation::where('intitule', 'Par défaut')->firstOrFail();
        $this->assertSame([null, $this->dir->id], [$d->service_id, $d->direction_id]);

        // Un service de sa direction : accepté ; un service d'une autre direction : refusé
        $this->actingAs($directeur)->post(route('besoins.store'), $this->champs(['intitule' => 'Service 2', 'direction_id' => $this->dir->id, 'service_id' => $this->service2->id, 'agents' => [$a2]]))->assertRedirect();
        $this->assertDatabaseHas('besoins_formation', ['intitule' => 'Service 2', 'service_id' => $this->service2->id]);
        $this->actingAs($directeur)->post(route('besoins.store'), $this->champs(['intitule' => 'Ailleurs', 'service_id' => $this->serviceAilleurs->id, 'agents' => [$a1]]))->assertSessionHas('erreur');
        $this->assertDatabaseMissing('besoins_formation', ['intitule' => 'Ailleurs']);

        // Demandes : celles de tous les services de sa direction et de toute la direction, pas celles d'une autre direction
        $duService1 = app(BesoinService::class)->creer(['intitule' => 'Du service 1', 'contexte' => 'X'], $this->utilisateur('chef_service'), [$a1]);
        $dAilleurs = app(BesoinService::class)->creer(['intitule' => 'Autre direction', 'contexte' => 'X', 'service_id' => $this->serviceAilleurs->id], $rh, [$ailleurs]);
        $visibles = BesoinFormation::visiblesPar($directeur)->pluck('intitule')->all();
        $this->assertEqualsCanonicalizing(['Par défaut', 'Service 2', 'Du service 1'], $visibles);
        $this->assertTrue($directeur->can('view', $duService1));
        $this->assertFalse($directeur->can('view', $dAilleurs));
        $this->actingAs($directeur)->get(route('besoins.index'))->assertOk()->assertSee('Demandes de votre direction')->assertSee('Du service 1')->assertDontSee('Autre direction');
        $this->actingAs($directeur)->get(route('besoins.show', $dAilleurs))->assertForbidden();
    }

    public function test_compte_rattache_a_une_direction_sans_service(): void
    {
        $admin = $this->utilisateur('dsi', attributs: ['service_id' => null]);
        $role = $this->role('chef_service');

        // Rôle « de son service » sans direction ni service : refusé
        $this->actingAs($admin)->post(route('admin.utilisateurs.store'), ['name' => 'Sans structure', 'email' => 'sans@exemple.invalid', 'role_id' => $role->id])
            ->assertSessionHasErrors('service_id');

        // Direction seule : accepté (un directeur)
        $this->actingAs($admin)->get(route('admin.utilisateurs.create'))->assertOk()->assertSee('— Toute la direction —');
        $this->actingAs($admin)->post(route('admin.utilisateurs.store'), ['name' => 'Directeur', 'email' => 'directeur@exemple.invalid', 'role_id' => $role->id, 'direction_id' => $this->dir->id])
            ->assertRedirect();
        $u = User::where('email', 'directeur@exemple.invalid')->firstOrFail();
        $this->assertSame([null, $this->dir->id], [$u->service_id, $u->direction_id]);
        $this->assertSame('Direction de test (toute la direction)', $u->libelleStructure());
        $this->actingAs($admin)->get(route('admin.utilisateurs.index'))->assertOk()->assertSee('Direction de test (toute la direction)');

        // Avec un service : la direction est celle du service, quelle que soit la direction envoyée
        $this->actingAs($admin)->put(route('admin.utilisateurs.update', $u), ['name' => 'Directeur', 'email' => 'directeur@exemple.invalid', 'role_id' => $role->id,
            'direction_id' => $this->autreDir->id, 'service_id' => $this->service2->id])->assertRedirect();
        $this->assertSame([$this->service2->id, $this->dir->id], [$u->fresh()->service_id, $u->fresh()->direction_id]);
    }
}
