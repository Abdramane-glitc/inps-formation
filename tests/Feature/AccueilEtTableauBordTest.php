<?php

namespace Tests\Feature;

use App\Enums\StatutBesoin;
use App\Models\Agent;
use App\Models\FormationDiplomante;
use App\Models\Service;
use App\Models\Stage;
use App\Services\BesoinService;
use App\Services\InscriptionService;
use Tests\TestCase;

/**
 * 29/11/2026 : accueil du responsable de structure, tableau de bord RH complété (budget du plan, stages, immersions,
 * formations diplômantes) et menu à rubriques repliables.
 */
class AccueilEtTableauBordTest extends TestCase
{
    private function agent(string $m, ?int $service = null): Agent
    {
        $s = $service ?? $this->service1->id;

        return Agent::create(['matricule' => $m, 'nom' => 'AGENT', 'prenom' => $m, 'service_id' => $s, 'direction_id' => Service::find($s)->direction_id]);
    }

    public function test_accueil_du_responsable_de_structure(): void
    {
        $this->travelTo('2026-11-29 09:00');
        $chef = $this->utilisateur('chef_service');
        $a = $this->agent('ACC-1');
        $b = app(BesoinService::class)->creer(['intitule' => 'Excel', 'contexte' => 'X'], $chef, [$a->id]);
        $b->forceFill(['statut' => StatutBesoin::ACompleter->value])->save();
        app(BesoinService::class)->creer(['intitule' => 'Word', 'contexte' => 'X'], $chef, [$a->id]);

        // Formation à venir avec un agent de son service
        $rh = $this->utilisateur('responsable_drh');
        $s = $this->nouvelleFormation($rh, ['intitule' => 'Archivage', 'date_debut' => '2026-12-10', 'date_fin' => '2026-12-11']);
        app(InscriptionService::class)->inscrire($s, [$a->id], $rh);

        // Immersion accueillie dans son service
        $imm = $this->agent('IMM-9', $this->service2->id);
        $this->actingAs($rh)->post(route('stages.store'), ['type' => 'immersion', 'date_programme' => '2026-11-29', 'agents' => [$imm->id],
            'affectations' => [['service_id' => $this->service1->id, 'date_debut' => '2026-12-01', 'date_fin' => '2026-12-12', 'encadreur' => 'M. Diarra']]])->assertRedirect();

        $this->actingAs($chef)->get('/')->assertOk()->assertSee('Bonjour')->assertSee('Demandes à compléter')->assertSee('Compléter la demande')
            ->assertSee('Archivage')->assertSee('Immersions accueillies')->assertSee('IMM-9')->assertSee('Demander une formation')
            ->assertSee('Accueil'); // entrée du menu
        // Une autre structure ne voit pas l'immersion ni la formation
        $autre = $this->utilisateur('chef_service', $this->service2);
        $this->actingAs($autre)->get('/')->assertOk()->assertDontSee('Archivage')->assertDontSee('Compléter la demande');

        // La RH garde son tableau de bord ; un agent garde son espace
        $this->actingAs($rh)->get('/')->assertRedirect(route('tableau-bord'));
    }

    public function test_tableau_de_bord_rh_complete(): void
    {
        $this->travelTo('2026-11-29 09:00');
        $rh = $this->utilisateur('responsable_drh');
        (new Stage(['type' => 'stage', 'nom' => 'X', 'prenom' => 'Y', 'date_demande' => '2026-11-20']))->forceFill(['reference' => 'STG-2026-0001'])->save();
        $agent = $this->agent('DIP-1');
        (new FormationDiplomante(['agent_id' => $agent->id, 'niveau' => 'master', 'intitule' => 'GRH', 'etablissement' => 'U', 'annee_debut' => 2025,
            'mode' => 'presentiel', 'prise_en_charge' => 'inps_partielle', 'situation' => 'en_cours', 'cout_total' => 1000000, 'prise_en_charge_inps' => 400000]))
            ->forceFill(['reference' => 'DIP-2025-0001'])->save();

        $this->actingAs($rh)->get(route('tableau-bord'))->assertOk()->assertSee('Budget du plan 2026')->assertSee('Stages')->assertSee('Demandes à traiter')
            ->assertSee('Immersions des agents')->assertSee('Formations diplômantes')->assertSee(fcfa(400000, false));

        // Le menu est en rubriques repliables ; la rubrique de la page en cours est ouverte
        $this->actingAs($rh)->get(route('stages.index'))->assertOk()->assertSee('data-section-bascule', false)->assertSee('data-active="1"', false);
    }
}
