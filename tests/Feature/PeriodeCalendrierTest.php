<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\BesoinFormation;
use Tests\TestCase;

/** 11/11/2026 : période souhaitée de la demande choisie dans un calendrier (dates « du … au … »). */
class PeriodeCalendrierTest extends TestCase
{
    public function test_la_periode_souhaitee_se_choisit_dans_un_calendrier(): void
    {
        $chef = $this->utilisateur('chef_service');
        $rh = $this->utilisateur('responsable_drh');
        $ag = Agent::create(['matricule' => 'P1', 'nom' => 'KONE', 'prenom' => 'Awa', 'service_id' => $this->service1->id]);
        $this->actingAs($chef)->get(route('besoins.create'))->assertOk()
            ->assertSee('name="date_debut_souhaitee"', false)->assertSee('type="date"', false)->assertDontSee('name="periode_souhaitee"', false);

        $base = $this->analyse() + ['intitule' => 'Excel', 'contexte' => 'X', 'agents' => [$ag->id]];
        // La fin ne peut pas précéder le début ; une fin sans début est refusée
        $this->actingAs($chef)->post('/besoins', $base + ['date_debut_souhaitee' => '2027-03-10', 'date_fin_souhaitee' => '2027-03-01'])->assertSessionHasErrors('date_fin_souhaitee');
        $this->actingAs($chef)->post('/besoins', $base + ['date_fin_souhaitee' => '2027-03-01'])->assertSessionHasErrors('date_debut_souhaitee');
        $this->actingAs($chef)->post('/besoins', $base + ['date_debut_souhaitee' => '2027-03-10', 'date_fin_souhaitee' => '2027-03-14'])->assertRedirect();

        $b = BesoinFormation::firstOrFail();
        $this->assertSame('du 10/03/2027 au 14/03/2027', $b->periodeSouhaiteeLisible());
        // La RH voit la période et retrouve les dates déjà remplies pour programmer, et mars 2027 pour le plan
        $this->actingAs($rh)->get(route('besoins.show', $b))->assertOk()
            ->assertSee('du 10/03/2027 au 14/03/2027')->assertSee('value="2027-03-10"', false)->assertSee('value="2027-03-14"', false)
            ->assertSee('<option value="M03" selected', false)->assertSee('<option selected>2027</option>', false);

        // Un seul jour ; et une ancienne demande garde son texte libre
        $b->forceFill(['date_fin_souhaitee' => null])->save();
        $this->assertSame('le 10/03/2027', $b->fresh()->periodeSouhaiteeLisible());
        $b->forceFill(['date_debut_souhaitee' => null, 'periode_souhaitee' => 'Avant juin'])->save();
        $this->assertSame('Avant juin', $b->fresh()->periodeSouhaiteeLisible());
    }
}
