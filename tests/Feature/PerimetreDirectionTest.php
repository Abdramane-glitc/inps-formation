<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Direction;
use App\Models\Service;
use Tests\TestCase;

/**
 * 11/11/2026 : tant que les agents ne sont pas rattachés à un service, le responsable de structure voit aussi
 * les agents de sa direction qui n'ont pas de service ; ceux rattachés à un autre service restent invisibles.
 */
class PerimetreDirectionTest extends TestCase
{
    public function test_le_responsable_voit_les_agents_sans_service_de_sa_direction(): void
    {
        $chef = $this->utilisateur('chef_service');
        $dir = $this->service1->direction_id;
        $autreDir = Direction::create(['code' => 'AUTRE-DIR', 'nom' => 'Autre direction']);
        $voisin = Service::create(['code' => 'VOISIN', 'nom' => 'Service voisin', 'direction_id' => $dir]);

        $mien = Agent::create(['matricule' => 'P-MIEN', 'nom' => 'MIEN', 'prenom' => 'A', 'service_id' => $this->service1->id, 'direction_id' => $dir]);
        $sansService = Agent::create(['matricule' => 'P-SANS', 'nom' => 'SANSSERVICE', 'prenom' => 'B', 'direction_id' => $dir]);
        $voisinAgent = Agent::create(['matricule' => 'P-VOISIN', 'nom' => 'VOISIN', 'prenom' => 'C', 'service_id' => $voisin->id, 'direction_id' => $dir]);
        $ailleurs = Agent::create(['matricule' => 'P-AILLEURS', 'nom' => 'AILLEURS', 'prenom' => 'D', 'direction_id' => $autreDir->id]);

        $this->assertEqualsCanonicalizing([$mien->id, $sansService->id], Agent::visiblesPar($chef)->pluck('id')->all());
        $this->actingAs($chef)->get(route('agents.index'))->assertOk()->assertSee('P-MIEN')->assertSee('P-SANS')
            ->assertDontSee('P-VOISIN')->assertDontSee('P-AILLEURS');
        $this->actingAs($chef)->get(route('agents.show', $sansService))->assertOk();
        $this->actingAs($chef)->get(route('agents.show', $voisinAgent))->assertForbidden();
        $this->actingAs($chef)->get(route('agents.show', $ailleurs))->assertForbidden();

        // Rattaché plus tard à un autre service : il sort du périmètre, sans rien retoucher
        $sansService->update(['service_id' => $voisin->id]);
        $this->assertEqualsCanonicalizing([$mien->id], Agent::visiblesPar($chef)->pluck('id')->all());
    }
}
