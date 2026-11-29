<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\FormationDiplomante;
use App\Models\RappelEnvoye;
use App\Models\Stage;
use App\Services\ExportService;
use App\Services\InscriptionService;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** 29/11/2026 : historique PDF complet d'un agent (selon les droits), rappels des stages, immersions et formations diplômantes, e-mail d'essai. */
class HistoriqueRappelsMessagerieTest extends TestCase
{
    public function test_historique_complet_selon_les_droits(): void
    {
        $this->travelTo('2026-11-29 09:00');
        // Le PDF est remplacé par son HTML pour pouvoir lire le contenu
        $this->app->instance(ExportService::class, new class extends ExportService
        {
            public function pdfBinaire(string $vue, array $donnees, string $orientation = 'portrait'): string
            {
                return view($vue, $donnees + ['institution' => $this->institution()])->render();
            }
        });
        $rh = $this->utilisateur('responsable_drh');
        $a = Agent::create(['matricule' => 'HIS-1', 'nom' => 'TRAORE', 'prenom' => 'Awa', 'service_id' => $this->service1->id, 'direction_id' => $this->service1->direction_id]);
        $s = $this->nouvelleFormation($rh, ['intitule' => 'Gestion des archives', 'date_debut' => '2026-12-10', 'date_fin' => '2026-12-11']);
        app(InscriptionService::class)->inscrire($s, [$a->id], $rh);
        $this->actingAs($rh)->post(route('stages.store'), ['type' => 'immersion', 'date_programme' => '2026-11-29', 'agents' => [$a->id],
            'affectations' => [['service_id' => $this->service2->id, 'date_debut' => '2026-12-01', 'date_fin' => '2026-12-12']]])->assertRedirect();
        (new FormationDiplomante(['agent_id' => $a->id, 'niveau' => 'master', 'intitule' => 'Gestion des ressources humaines', 'etablissement' => 'USJPB',
            'annee_debut' => 2025, 'mode' => 'cours_du_soir', 'situation' => 'en_cours']))->forceFill(['reference' => 'DIP-2026-0001'])->save();

        $this->actingAs($rh)->get(route('agents.historique-pdf', $a))->assertOk()
            ->assertSee('Gestion des archives')->assertSee('Immersions')->assertSee('IMM-')
            ->assertSee('Formations diplômantes')->assertSee('Gestion des ressources humaines')->assertSee('2025-2026');

        // Un responsable de structure voit les formations, sans immersions ni formations diplômantes
        $chef = $this->utilisateur('chef_service');
        $this->actingAs($chef)->get(route('agents.historique-pdf', $a))->assertOk()
            ->assertSee('Gestion des archives')->assertDontSee('IMM-')->assertDontSee('Gestion des ressources humaines');
    }

    public function test_rappels_stages_immersions_et_diplomantes(): void
    {
        $this->travelTo('2026-09-15 08:00');
        $rh = $this->utilisateur('responsable_drh');
        $a = Agent::create(['matricule' => 'RAP-1', 'nom' => 'COULIBALY', 'prenom' => 'Issa', 'service_id' => $this->service1->id, 'direction_id' => $this->service1->direction_id]);
        // Immersion du 1er au 12 septembre, sans attestation
        $this->actingAs($rh)->post(route('stages.store'), ['type' => 'immersion', 'date_programme' => '2026-08-20', 'agents' => [$a->id],
            'affectations' => [['service_id' => $this->service2->id, 'date_debut' => '2026-09-01', 'date_fin' => '2026-09-12']]])->assertRedirect();
        $im = Stage::where('type', 'immersion')->firstOrFail();
        // Stage externe terminé depuis longtemps, sans rapport
        $st = (new Stage(['type' => 'stage', 'nom' => 'KEITA', 'prenom' => 'Mariam', 'date_demande' => '2026-05-01']))->forceFill(['reference' => 'STG-2026-0009',
            'statut' => 'acceptee', 'date_debut' => '2026-06-01', 'date_fin' => '2026-07-31']);
        $st->save();
        (new FormationDiplomante(['agent_id' => $a->id, 'niveau' => 'licence', 'intitule' => 'Comptabilité', 'etablissement' => 'FSEG',
            'annee_debut' => 2025, 'mode' => 'presentiel', 'situation' => 'en_cours']))->forceFill(['reference' => 'DIP-2026-0002'])->save();

        $this->artisan('inps:echeances')->assertSuccessful();
        $this->assertTrue(RappelEnvoye::where('cle', "immersion_a_cloturer:{$im->id}")->exists());
        $this->assertTrue(RappelEnvoye::where('cle', "stage_rapport_retard:{$st->id}")->exists());
        $this->assertFalse(RappelEnvoye::where('cle', 'diplomantes_rentree:2026')->exists(), 'Pas avant la rentrée (1er octobre).');
        $titres = $rh->fresh()->notifications->pluck('data.titre');
        $this->assertContains('Immersion à clôturer', $titres);
        $this->assertContains('Rapport de stage en retard', $titres);

        $this->travelTo('2026-10-03 08:00');
        $this->artisan('inps:echeances')->assertSuccessful();
        $this->assertTrue(RappelEnvoye::where('cle', 'diplomantes_rentree:2026')->exists());
        $n = $rh->fresh()->notifications()->count();
        $this->artisan('inps:echeances')->assertSuccessful();
        $this->assertSame($n, $rh->fresh()->notifications()->count(), 'Aucun doublon.');
    }

    public function test_email_d_essai_depuis_la_page_systeme(): void
    {
        $admin = $this->utilisateur('dsi');
        // Sans serveur SMTP (transport « array » des tests) : la raison est expliquée et l'essai est tracé
        $this->actingAs($admin)->post(route('admin.systeme.email-essai'), ['adresse' => 'essai@inps.ml'])->assertRedirect()->assertSessionHas('erreur');
        $this->assertDatabaseHas('envois_email', ['statut' => 'non_remis']);
        $this->actingAs($admin)->get(route('admin.systeme.index'))->assertOk()->assertSee('Envoyer un e-mail d\'essai', false);
        // Avec un serveur (simulé)
        config(['mail.default' => 'smtp']);
        Mail::fake();
        $this->actingAs($admin)->post(route('admin.systeme.email-essai'), ['adresse' => 'essai@inps.ml'])->assertSessionHas('succes');
        // Réservé à l'administrateur
        $this->actingAs($this->utilisateur('responsable_drh'))->post(route('admin.systeme.email-essai'), ['adresse' => 'essai@inps.ml'])->assertForbidden();
    }
}
