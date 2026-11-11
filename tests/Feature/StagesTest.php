<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Direction;
use App\Models\Stage;
use App\Models\StageEvaluation as E;
use App\Services\ExportService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** 11/11/2026 : gestion des stages (demande → programme → stage → rapport → évaluation → attestation). */
class StagesTest extends TestCase
{
    private function base(array $plus = []): array
    {
        return $plus + ['type' => 'perfectionnement', 'civilite' => 'Mme', 'prenom' => 'Sira Aminata', 'nom' => 'Diakite', 'telephone' => '84 30 12 62',
            'niveau_etude' => 'DUT', 'filiere' => 'Marketing', 'etablissement' => 'IUG Bamako', 'date_demande' => today()->subDays(20)->toDateString()];
    }

    private function deuxStructures(string $debut = '2026-04-14'): array
    {
        $d = Carbon::parse($debut);

        return ['affectations' => [
            ['direction_id' => $this->service1->direction_id, 'service_id' => $this->service1->id, 'date_debut' => $d->toDateString(), 'date_fin' => $d->copy()->addDays(31)->toDateString(), 'encadreur' => 'M. Traoré'],
            ['structure' => 'Agence principale Commune VI', 'date_debut' => $d->copy()->addDays(32)->toDateString(), 'date_fin' => $d->copy()->addDays(64)->toDateString(), 'encadreur' => 'Mme Keita'],
            ['direction_id' => '', 'service_id' => '', 'structure' => '', 'date_debut' => '', 'date_fin' => '', 'encadreur' => ''],
        ]];
    }

    public function test_acces_reserve_a_la_gestion_des_stages(): void
    {
        $this->actingAs($this->utilisateur('chef_service'))->get(route('stages.index'))->assertForbidden();
        $this->actingAs($this->utilisateur('responsable_drh'))->get(route('stages.index'))->assertOk()
            ->assertSee('Nouvelle demande de stage')->assertSee('Rapport en retard');
    }

    public function test_parcours_complet_jusqu_a_l_attestation(): void
    {
        $rh = $this->utilisateur('responsable_drh');
        // Demande reçue, sans structure : on ne peut pas encore accepter
        $this->actingAs($rh)->post(route('stages.store'), $this->base())->assertRedirect();
        $s = Stage::firstOrFail();
        $this->assertSame('recue', $s->statut);
        $this->assertMatchesRegularExpression('/^STG-\d{4}-0001$/', $s->reference);
        $this->actingAs($rh)->post(route('stages.accepter', $s), ['date_programme' => '2026-04-10'])->assertSessionHasErrors('stage');

        // Structures d'accueil : la période et la durée se calculent
        $this->actingAs($rh)->put(route('stages.update', $s), $this->base($this->deuxStructures()))->assertRedirect();
        $s->refresh();
        $this->assertCount(2, $s->affectations);
        $this->assertSame('2026-04-14', $s->date_debut->toDateString());
        $this->assertSame('2026-06-17', $s->date_fin->toDateString());
        $this->assertSame('deux (2) mois', $s->dureeLisible());

        $this->actingAs($rh)->post(route('stages.accepter', $s), ['date_programme' => '2026-04-10'])->assertSessionHasNoErrors();
        $s->refresh();
        $this->assertSame('acceptee', $s->statut);

        // Programme de stage et fiche vierge
        $this->actingAs($rh)->get(route('stages.pdf.programme', $s))->assertOk()->assertHeader('content-type', 'application/pdf');
        $html = view('pdf.stage-programme', ['s' => $s->load('affectations'), 'institution' => app(ExportService::class)->institution()])->render();
        $this->assertStringContainsString('PROGRAMME DE STAGE DE PERFECTIONNEMENT', $html);
        $this->assertStringContainsString('Madame Sira Aminata DIAKITE', $html);
        $this->assertStringContainsString('Agence principale Commune VI : du 16/05/2026 au 17/06/2026', $html);
        $this->assertStringContainsString('au plus tard 30 jours après la fin de stage', $html);
        $this->actingAs($rh)->get(route('stages.pdf.evaluation', $s))->assertOk();

        // Pas d'attestation sans rapport
        $this->actingAs($rh)->post(route('stages.attestation', $s))->assertSessionHasErrors('stage');
        $this->actingAs($rh)->post(route('stages.rapport', $s), ['rapport_depose_le' => today()->addDay()->toDateString()])->assertSessionHasErrors('rapport_depose_le');
        $this->actingAs($rh)->post(route('stages.rapport', $s), ['rapport_depose_le' => '2026-07-01'])->assertSessionHasNoErrors();
        $this->assertSame('rapport_depose', $s->fresh()->etape());

        $this->actingAs($rh)->post(route('stages.attestation', $s))->assertSessionHasNoErrors();
        $s->refresh();
        $this->assertSame('ATS-2026-0001', $s->attestation_reference);
        $this->assertSame('attestation', $s->etape());
        $this->actingAs($rh)->post(route('stages.attestation', $s))->assertSessionHasErrors('stage'); // pas deux fois
        $this->actingAs($rh)->get(route('stages.pdf.attestation', $s))->assertOk()->assertHeader('content-type', 'application/pdf');
        $att = view('pdf.stage-attestation', ['s' => $s, 'institution' => app(ExportService::class)->institution()])->render();
        $this->assertStringContainsString('<strong>MADAME Sira Aminata DIAKITE</strong>, DUT en Marketing (IUG Bamako), a effectué un stage de perfectionnement', $att);
        $this->assertStringContainsString('du 14 avril 2026 au 17 juin 2026', $att);
        $this->assertStringContainsString('ATTESTATION DE STAGE', $att);

        $this->assertSame(['stage.creation', 'stage.modification', 'stage.acceptation', 'stage.rapport', 'stage.attestation', 'stage.attestation'],
            AuditLog::where('action', 'like', 'stage.%')->orderBy('id')->pluck('action')->all());
    }

    public function test_controle_des_structures_d_accueil(): void
    {
        $rh = $this->utilisateur('responsable_drh');
        $autre = Direction::create(['code' => 'T-D2', 'nom' => 'Autre direction', 'actif' => true]);
        $this->actingAs($rh)->post(route('stages.store'), $this->base(['affectations' => [
            ['structure' => 'DIGA', 'date_debut' => '2026-05-10', 'date_fin' => '2026-05-01'],
            ['date_debut' => '2026-05-10', 'date_fin' => '2026-06-01'],
            ['direction_id' => $autre->id, 'service_id' => $this->service1->id, 'date_debut' => '2026-05-10', 'date_fin' => '2026-06-01'],
            ['structure' => 'SAMO', 'date_debut' => '2026-05-10'],
        ]]))->assertSessionHasErrors(['affectations.0.date_fin', 'affectations.1.structure', 'affectations.2.service_id', 'affectations.3.date_debut']);
        $this->assertSame(0, Stage::count());
    }

    public function test_refus_annulation_et_reouverture(): void
    {
        $rh = $this->utilisateur('responsable_drh');
        $this->actingAs($rh)->post(route('stages.store'), $this->base($this->deuxStructures()));
        $s = Stage::firstOrFail();
        $this->actingAs($rh)->post(route('stages.refuser', $s), ['motif' => ''])->assertSessionHasErrors('motif');
        $this->actingAs($rh)->post(route('stages.refuser', $s), ['motif' => 'Plus de place en 2026'])->assertSessionHasNoErrors();
        $this->assertSame('refusee', $s->fresh()->etape());
        $this->actingAs($rh)->post(route('stages.rouvrir', $s))->assertSessionHasNoErrors();
        $this->actingAs($rh)->post(route('stages.accepter', $s), ['date_programme' => '2026-04-10']);
        $this->actingAs($rh)->post(route('stages.annuler', $s), ['motif' => 'Désistement'])->assertSessionHasNoErrors();
        $this->assertSame('annulee', $s->fresh()->statut);
        // Un stage annulé ne se supprime pas ; une demande refusée oui
        $this->actingAs($rh)->delete(route('stages.destroy', $s))->assertSessionHasErrors('stage');
    }

    public function test_etapes_selon_les_dates_et_filtre_identique(): void
    {
        Carbon::setTestNow('2026-09-15');
        $rh = $this->utilisateur('responsable_drh');
        $cas = ['a_venir' => '2026-10-01', 'en_cours' => '2026-08-20', 'rapport_attendu' => '2026-06-20', 'rapport_retard' => '2026-04-01'];
        foreach ($cas as $attendu => $debut) {
            $this->actingAs($rh)->post(route('stages.store'), $this->base(['nom' => 'Cas'.$attendu, 'date_demande' => '2026-01-10'] + $this->deuxStructures($debut)));
            $s = Stage::where('nom', 'Cas'.$attendu)->firstOrFail();
            $this->actingAs($rh)->post(route('stages.accepter', $s), ['date_programme' => '2026-01-15']);
            $this->assertSame($attendu, $s->fresh()->etape(), "Stage commençant le $debut");
            $this->assertSame([$s->id], Stage::query()->etape($attendu)->pluck('id')->all(), "Filtre « $attendu »");
        }
        $this->actingAs($rh)->get(route('stages.index', ['etape' => 'rapport_retard']))->assertOk()->assertSee('CASRAPPORT_RETARD', false)->assertDontSee('CASEN_COURS');
        $this->actingAs($rh)->get(route('stages.export'))->assertOk();
        Carbon::setTestNow();
    }

    public function test_evaluation_totaux_et_appreciation_proposee(): void
    {
        $rh = $this->utilisateur('responsable_drh');
        $this->actingAs($rh)->post(route('stages.store'), $this->base($this->deuxStructures()));
        $s = Stage::firstOrFail();
        $this->actingAs($rh)->get(route('stages.evaluation', $s))->assertSessionHasErrors('stage'); // pas avant l'acceptation
        $this->actingAs($rh)->post(route('stages.accepter', $s), ['date_programme' => '2026-04-10']);

        $notes = [];
        foreach (E::criteres() as $i => $c) {
            $notes[$c] = ['note' => $i < 8 ? 4 : 3.5, 'appreciation' => $c === 'assiduite' ? 'Toujours à l\'heure' : ''];
        }
        $this->actingAs($rh)->put(route('stages.evaluation.enregistrer', $s), ['notes' => array_merge($notes, ['analyse' => ['note' => 6]])])->assertSessionHasErrors('notes.analyse.note');
        $this->actingAs($rh)->put(route('stages.evaluation.enregistrer', $s), ['notes' => array_merge($notes, ['analyse' => ['note' => 3.3]])])->assertSessionHasErrors('notes.analyse.note');
        $this->actingAs($rh)->put(route('stages.evaluation.enregistrer', $s), ['encadreur' => 'M. Traoré', 'notes' => $notes, 'points_forts' => 'Rigueur'])->assertRedirect(route('stages.show', $s));

        $e = $s->fresh()->evaluation;
        $this->assertSame(16.0, $e->sousTotal('professionnelles'));
        $this->assertSame(14.0, $e->sousTotal('transversales'));
        $this->assertSame(46.0, $e->total());
        $this->assertSame('satisfaisant', $e->appreciation, '46/60 : satisfaisant (36 à 47,5)');
        $this->actingAs($rh)->get(route('stages.show', $s))->assertSee('46 / 60')->assertSee('Satisfaisant');

        // L'appréciation cochée par l'encadreur prime
        $this->actingAs($rh)->put(route('stages.evaluation.enregistrer', $s), ['notes' => $notes, 'appreciation' => 'tres_satisfaisant']);
        $this->assertSame('tres_satisfaisant', $s->fresh()->evaluation->appreciation);
        $html = view('pdf.stage-evaluation', ['s' => $s->fresh()->load('affectations', 'evaluation'), 'institution' => app(ExportService::class)->institution()])->render();
        $this->assertStringContainsString('Toujours à l&#039;heure', $html);
        $this->assertStringContainsString('Total des points : 46 /60', $html);
        $this->assertStringContainsString('☒</span> Très satisfaisant', $html);
        $this->assertSame('insuffisant', E::appreciationProposee(29.5));
        $this->assertSame('passable', E::appreciationProposee(30));
        $this->assertSame('tres_satisfaisant', E::appreciationProposee(48));
    }

    public function test_pieces_jointes_du_stage(): void
    {
        $rh = $this->utilisateur('responsable_drh');
        $this->actingAs($rh)->post(route('stages.store'), $this->base());
        $s = Stage::firstOrFail();
        $pdf = UploadedFile::fake()->createWithContent('rapport.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
        $this->actingAs($rh)->post(route('documents.store', ['stage', $s->id]), ['fichier' => $pdf, 'titre' => 'Rapport de stage'])->assertSessionHasNoErrors();
        $this->assertSame(1, $s->documents()->count());
        $this->actingAs($this->utilisateur('chef_service'))->post(route('documents.store', ['stage', $s->id]), ['fichier' => $pdf])->assertForbidden();
    }
}
