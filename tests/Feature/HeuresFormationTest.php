<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\BesoinFormation;
use App\Services\ConvocationService;
use App\Services\InscriptionService;
use Tests\TestCase;

/** 10/11/2026 : heures souhaitées dans la demande, horaires exigés à la programmation et avant toute convocation. */
class HeuresFormationTest extends TestCase
{
    public function test_les_heures_de_la_demande_deviennent_les_horaires_de_la_formation(): void
    {
        $chef = $this->utilisateur('chef_service');
        $rh = $this->utilisateur('responsable_drh');
        $ag = Agent::create(['matricule' => 'H1', 'nom' => 'DIARRA', 'prenom' => 'Oumar', 'service_id' => $this->service1->id]);
        $this->actingAs($chef)->get(route('besoins.create'))->assertSee('Heure de début')->assertSee('Heure de fin');
        $this->actingAs($chef)->post('/besoins', $this->analyse() + ['intitule' => 'Excel', 'contexte' => 'X', 'agents' => [$ag->id],
            'heure_debut_souhaitee' => '14:00', 'heure_fin_souhaitee' => '10:00'])->assertSessionHasErrors('heure_fin_souhaitee');
        $this->actingAs($chef)->post('/besoins', $this->analyse() + ['intitule' => 'Excel', 'contexte' => 'X', 'agents' => [$ag->id],
            'heure_debut_souhaitee' => '08:30', 'heure_fin_souhaitee' => '12:30'])->assertRedirect();
        $b = BesoinFormation::firstOrFail();
        $this->actingAs($rh)->get(route('besoins.show', $b))->assertSee('de 08:30 à 12:30')->assertSee('value="08:30"', false);

        // La RH confirme (ou change) les horaires en programmant : ils sont obligatoires
        $this->actingAs($rh)->post(route('besoins.accepter', $b), ['date_debut' => '2026-12-07', 'date_fin' => '2026-12-07', 'convoquer' => 0])
            ->assertSessionHasErrors(['heure_debut', 'heure_fin']);
        $this->actingAs($rh)->post(route('besoins.accepter', $b), ['date_debut' => '2026-12-07', 'date_fin' => '2026-12-07', 'heure_debut' => '09:00', 'heure_fin' => '12:30', 'convoquer' => 0])
            ->assertRedirect();
        $s = $b->fresh()->formation->session;
        $this->assertSame(['09:00', '12:30'], [substr($s->heure_debut, 0, 5), substr($s->heure_fin, 0, 5)]);
    }

    public function test_pas_de_convocation_sans_horaires(): void
    {
        $rh = $this->utilisateur('responsable_drh');
        $ag = Agent::create(['matricule' => 'H2', 'nom' => 'GUIROU', 'prenom' => 'Alice', 'service_id' => $this->service1->id]);
        $s = $this->nouvelleFormation($rh, ['heure_debut' => null, 'heure_fin' => null, 'date_debut' => today()->addDays(10)->toDateString(), 'date_fin' => today()->addDays(10)->toDateString()]);
        app(InscriptionService::class)->inscrire($s, [$ag->id], $rh);
        $this->actingAs($rh)->post(route('formations.convoquer', $s->action))->assertSessionHas('erreur', fn ($m) => str_contains($m, 'horaires'));
        $this->assertNull($s->inscriptions()->first()->convoque_le);

        $s->update(['heure_debut' => '08:30', 'heure_fin' => '16:00']);
        $this->assertSame(1, app(ConvocationService::class)->convoquer($s->fresh(), $rh)['convoques']);
        $this->actingAs($rh)->get(route('formations.edit', $s->action))->assertSee('Obligatoire avant de convoquer les participants.');
    }
}
