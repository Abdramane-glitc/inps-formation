<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Stage;
use App\Support\Personnalisation;
use Tests\TestCase;

/**
 * Immersion des agents de l'INPS (27/11/2026) : un type de stage dont le stagiaire est un agent. La RH coche un ou
 * plusieurs agents et saisit une seule fois la rotation ; une immersion par agent, directement programmée ; rapport et
 * évaluation facultatifs ; attestation de fin d'immersion dès la fin ; visible sur la fiche de l'agent et dans Mon espace.
 */
class ImmersionsTest extends TestCase
{
    private function agent(string $matricule, string $nom): Agent
    {
        return Agent::create(['matricule' => $matricule, 'nom' => $nom, 'prenom' => 'Awa', 'civilite' => 'Mme', 'fonction' => 'Gestionnaire',
            'telephone_pro' => '76 00 00 00', 'service_id' => $this->service1->id, 'direction_id' => $this->service1->direction_id]);
    }

    private function rotation(string $debut = '2026-12-01'): array
    {
        return ['affectations' => [
            ['direction_id' => $this->service1->direction_id, 'service_id' => $this->service1->id, 'date_debut' => $debut, 'date_fin' => '2026-12-15', 'encadreur' => 'M. Coulibaly'],
            ['service_id' => $this->service2->id, 'date_debut' => '2026-12-16', 'date_fin' => '2026-12-31', 'encadreur' => 'Mme Sanogo'],
        ]];
    }

    private function immersion(): Stage
    {
        $this->actingAs($this->utilisateur('responsable_drh'))->post(route('stages.store'),
            ['type' => 'immersion', 'date_programme' => '2026-11-27', 'agents' => [$this->agent('IMM-001', 'Traore')->id]] + $this->rotation())->assertRedirect();

        return Stage::where('type', 'immersion')->firstOrFail();
    }

    public function test_programmer_une_immersion_pour_plusieurs_agents(): void
    {
        $this->travelTo('2026-11-27 09:00');
        $rh = $this->utilisateur('responsable_drh');
        $a1 = $this->agent('IMM-001', 'Traore');
        $a2 = $this->agent('IMM-002', 'Diallo');

        $this->actingAs($rh)->get(route('stages.index'))->assertOk()->assertSee('Nouvelle immersion');
        $this->actingAs($rh)->get(route('stages.create', ['type' => 'immersion']))->assertOk()->assertSee('Nouvelle immersion')
            ->assertSee('Rotation dans les structures')->assertSee('IMM-001')->assertDontSee('École ou université');
        // La demande de stage classique ne propose pas l'immersion
        $this->actingAs($rh)->get(route('stages.create'))->assertOk()->assertDontSee('<option value="immersion"', false);

        // Agents et structures obligatoires
        $this->actingAs($rh)->post(route('stages.store'), ['type' => 'immersion', 'date_programme' => '2026-11-27'] + $this->rotation())->assertSessionHasErrors('agents');
        $this->actingAs($rh)->post(route('stages.store'), ['type' => 'immersion', 'date_programme' => '2026-11-27', 'agents' => [$a1->id]])->assertSessionHasErrors('affectations');
        $this->assertSame(0, Stage::count());

        // Deux agents, une seule rotation : deux immersions, directement programmées
        $this->actingAs($rh)->post(route('stages.store'), ['type' => 'immersion', 'date_programme' => '2026-11-27', 'agents' => [$a1->id, $a2->id]] + $this->rotation())
            ->assertRedirect(route('stages.index', ['type' => 'immersion']))->assertSessionHas('succes', fn ($m) => str_contains($m, '2 immersions programmées'));
        $immersions = Stage::where('type', 'immersion')->orderBy('reference')->get();
        $this->assertCount(2, $immersions);
        foreach ($immersions as $s) {
            $this->assertSame('acceptee', $s->statut);
            $this->assertMatchesRegularExpression('/^IMM-2026-000[12]$/', $s->reference);
            $this->assertCount(2, $s->affectations);
            $this->assertSame(['2026-12-01', '2026-12-31'], [$s->date_debut->toDateString(), $s->date_fin->toDateString()]);
            $this->assertSame('a_venir', $s->etape());
        }
        $traore = $immersions->firstWhere('agent_id', $a1->id);
        $this->assertSame(['TRAORE', 'Awa', 'Mme', '76 00 00 00'], [mb_strtoupper($traore->nom), $traore->prenom, $traore->civilite, $traore->telephone], 'Repris de la fiche de l\'agent.');

        // Fiche : pas d'acceptation ni de refus ; programme d'immersion imprimable
        $this->actingAs($rh)->get(route('stages.show', $traore))->assertOk()->assertSee('Programmée')->assertSee('IMM-001')
            ->assertSee('Programme d\'immersion (PDF)')->assertDontSee('Accepter')->assertSee('facultatif');
        $this->actingAs($rh)->post(route('stages.accepter', $traore), ['date_programme' => '2026-11-27'])->assertSessionHasErrors('stage');
        $this->actingAs($rh)->post(route('stages.refuser', $traore), ['motif' => 'Non'])->assertSessionHasErrors('stage');
        $this->actingAs($rh)->get(route('stages.pdf.programme', $traore))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // Recherche par matricule et filtre par type
        $this->actingAs($rh)->get(route('stages.index', ['q' => 'IMM-002']))->assertOk()->assertSee('DIALLO')->assertDontSee('TRAORE');
        $this->actingAs($rh)->get(route('stages.index', ['type' => 'immersion']))->assertOk()->assertSee('DIALLO')->assertSee('TRAORE');
        $this->actingAs($rh)->get(route('stages.export', ['type' => 'immersion']))->assertOk();
    }

    public function test_etapes_et_attestation_sans_rapport(): void
    {
        $this->travelTo('2026-11-27 09:00');
        $rh = $this->utilisateur('responsable_drh');
        $s = $this->immersion();

        // Avant la fin : pas d'attestation
        $this->actingAs($rh)->post(route('stages.attestation', $s))->assertSessionHasErrors('stage');
        $this->travelTo('2026-12-10 09:00');
        $this->assertSame('en_cours', $s->fresh()->etape());

        // Après la fin : « Immersion terminée », jamais « rapport en retard », même longtemps après
        $this->travelTo('2027-06-01 09:00');
        $this->assertSame('immersion_terminee', $s->fresh()->etape());
        $this->assertSame(1, Stage::query()->etape('immersion_terminee')->count());
        $this->assertSame(0, Stage::query()->etape('rapport_retard')->count());
        $this->assertSame(0, Stage::query()->etape('rapport_attendu')->count());

        // Attestation de fin d'immersion sans rapport
        $this->actingAs($rh)->get(route('stages.show', $s))->assertOk()->assertSee('Délivrer l&#039;attestation de fin d&#039;immersion', false);
        $this->actingAs($rh)->post(route('stages.attestation', $s))->assertSessionHasNoErrors();
        $s->refresh();
        $this->assertMatchesRegularExpression('/^ATI-2026-0001$/', $s->attestation_reference);
        $this->assertSame('attestation', $s->etape());
        $this->actingAs($rh)->get(route('stages.pdf.attestation', $s))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame('ATTESTATION DE FIN D\'IMMERSION', Personnalisation::simple('immersion.attestation_titre'));
    }

    public function test_modifier_annuler_reprogrammer_et_supprimer(): void
    {
        $this->travelTo('2026-11-27 09:00');
        $rh = $this->utilisateur('responsable_drh');
        $s = $this->immersion();
        $agentId = $s->agent_id;

        // Modification : la rotation change, l'agent reste le même
        $this->actingAs($rh)->get(route('stages.edit', $s))->assertOk()->assertSee('Modifier l&#039;immersion', false)->assertSee('IMM-001');
        $this->actingAs($rh)->put(route('stages.update', $s), ['type' => 'immersion', 'date_programme' => '2026-11-28', 'agents' => [999],
            'affectations' => [['service_id' => $this->service2->id, 'date_debut' => '2027-01-04', 'date_fin' => '2027-01-29', 'encadreur' => 'Mme Sanogo']]])->assertRedirect();
        $s->refresh();
        $this->assertSame($agentId, $s->agent_id);
        $this->assertCount(1, $s->affectations);
        $this->assertSame('2027-01-29', $s->date_fin->toDateString());

        // Annulée puis reprogrammée (pas de « demande reçue » pour une immersion)
        $this->actingAs($rh)->post(route('stages.annuler', $s), ['motif' => 'Mutation'])->assertRedirect();
        $this->assertSame('annulee', $s->fresh()->statut);
        $this->actingAs($rh)->post(route('stages.rouvrir', $s))->assertRedirect();
        $this->assertSame('acceptee', $s->fresh()->statut);

        // Une immersion saisie par erreur se supprime tant que rien n'est délivré
        $this->actingAs($rh)->delete(route('stages.destroy', $s))->assertRedirect(route('stages.index'));
        $this->assertSame(0, Stage::count());
    }

    public function test_fiche_de_l_agent_et_mon_espace(): void
    {
        $this->travelTo('2026-11-27 09:00');
        $rh = $this->utilisateur('responsable_drh');
        $s = $this->immersion();
        $agent = $s->agent;

        $this->actingAs($rh)->get(route('agents.show', $agent))->assertOk()->assertSee('Immersions')->assertSee($s->reference)->assertSee('Programmer une immersion');

        $compte = $this->utilisateur('agent', attributs: ['service_id' => null, 'agent_id' => $agent->id]);
        $this->actingAs($compte)->get(route('espace.index'))->assertOk()->assertSee('Mes immersions')->assertSee($s->reference)
            ->assertSee('M. Coulibaly')->assertSee('Service test 2');

        // Les stages des personnes extérieures ne changent pas : le type « immersion » est refusé dans une demande de stage
        $this->actingAs($rh)->post(route('stages.store'), ['type' => 'perfectionnement', 'prenom' => 'Sira', 'nom' => 'Diakite', 'date_demande' => '2026-11-20'])->assertRedirect();
        $stage = Stage::where('type', 'perfectionnement')->firstOrFail();
        $this->assertSame('recue', $stage->statut);
        $this->actingAs($rh)->put(route('stages.update', $stage), ['type' => 'immersion', 'prenom' => 'Sira', 'nom' => 'Diakite', 'date_demande' => '2026-11-20'])
            ->assertSessionHasErrors('type');
    }
}
