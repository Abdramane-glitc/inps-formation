<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Nomenclature;
use App\Models\Parametre;
use App\Models\Ressource;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** 24/12/2026 : bibliothèque numérique — étape 1 (consultation par tous, gestion par la RH). */
class BibliothequeTest extends TestCase
{
    private function pdf(string $nom = 'guide.pdf'): UploadedFile
    {
        $chemin = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($chemin, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");

        return new UploadedFile($chemin, $nom, 'application/pdf', null, true);
    }

    private function donnees(array $plus = []): array
    {
        return array_merge([
            'titre' => 'Guide de l\'immatriculation', 'auteur' => 'Direction des prestations', 'annee' => 2025,
            'type_id' => Nomenclature::where('type', 'type_ressource')->where('code', 'guide')->value('id'),
            'resume' => 'Étapes pour immatriculer un employeur.', 'mots_cles' => 'immatriculation, employeurs',
            'fichier' => $this->pdf(),
        ], $plus);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('prive');
    }

    public function test_la_rh_ajoute_un_brouillon_invisible_puis_le_publie(): void
    {
        $rh = $this->utilisateur('responsable_drh');
        $agent = $this->utilisateur('agent');

        $this->actingAs($rh)->post(route('bibliotheque.store'), $this->donnees())->assertSessionHas('succes');
        $r = Ressource::firstOrFail();
        $this->assertSame('brouillon', $r->statut);
        $this->assertNotNull($r->document);
        Storage::disk('prive')->assertExists($r->document->chemin);

        // Brouillon : invisible pour l'agent
        $this->actingAs($agent)->get(route('bibliotheque.index'))->assertOk()->assertDontSee('Guide de l&#039;immatriculation', false);
        $this->actingAs($agent)->get(route('bibliotheque.show', $r))->assertNotFound();
        $this->actingAs($agent)->get(route('bibliotheque.telecharger', $r))->assertNotFound();

        $this->actingAs($rh)->post(route('bibliotheque.publier', $r))->assertSessionHas('succes');
        $this->assertSame('publiee', $r->fresh()->statut);

        $this->actingAs($agent)->get(route('bibliotheque.index'))->assertOk()->assertSee('Guide de l&#039;immatriculation', false);
        $this->actingAs($agent)->get(route('bibliotheque.show', $r))->assertOk()->assertSee('Télécharger')->assertDontSee('Gestion (RH)');
        $this->actingAs($agent)->get(route('bibliotheque.telecharger', $r))->assertOk()
            ->assertHeader('content-disposition', 'attachment; filename="Guide de l\'immatriculation.pdf"');
        $this->assertTrue(AuditLog::where('action', 'ressource.telechargement')->exists());
    }

    public function test_ajouter_et_publier_en_une_fois_et_rechercher(): void
    {
        $rh = $this->utilisateur('responsable_drh');
        $this->actingAs($rh)->post(route('bibliotheque.store'), $this->donnees(['publier' => '1']));
        $this->actingAs($rh)->post(route('bibliotheque.store'), $this->donnees(['titre' => 'Rapport annuel', 'mots_cles' => 'bilan', 'resume' => null, 'publier' => '1']));
        $this->assertSame(2, Ressource::publiees()->count());

        $chef = $this->utilisateur('chef_service');
        $this->actingAs($chef)->get(route('bibliotheque.index', ['q' => 'employeurs']))->assertOk()
            ->assertSee('Guide de l&#039;immatriculation', false)->assertDontSee('Rapport annuel');
        $this->actingAs($chef)->get(route('bibliotheque.index', ['q' => 'bilan']))->assertSee('Rapport annuel');
    }

    public function test_seule_la_rh_gere_la_bibliotheque(): void
    {
        foreach (['agent', 'chef_service'] as $role) {
            $u = $this->utilisateur($role);
            $this->actingAs($u)->get(route('bibliotheque.index'))->assertOk()->assertDontSee('Ajouter un document');
            $this->actingAs($u)->get(route('bibliotheque.gestion'))->assertForbidden();
            $this->actingAs($u)->get(route('bibliotheque.create'))->assertForbidden();
            $this->actingAs($u)->post(route('bibliotheque.store'), $this->donnees())->assertForbidden();
        }
        $this->assertSame(0, Ressource::count());
        $this->actingAs($this->utilisateur('dsi'))->get(route('bibliotheque.gestion'))->assertOk();
    }

    public function test_le_menu_propose_la_bibliotheque_a_tous(): void
    {
        foreach (['agent', 'chef_service', 'responsable_drh', 'dsi'] as $role) {
            $this->actingAs($this->utilisateur($role))->get(route('notifications.index'))
                ->assertSee(route('bibliotheque.index'), false);
        }
    }

    public function test_formats_et_taille_controles(): void
    {
        $rh = $this->utilisateur('responsable_drh');
        // Faux PDF (contenu texte) : refusé par le contrôle du vrai type
        $faux = UploadedFile::fake()->createWithContent('faux.pdf', 'pas un pdf');
        $this->actingAs($rh)->post(route('bibliotheque.store'), $this->donnees(['fichier' => $faux]))->assertSessionHas('erreur');
        // Format non accepté
        $this->actingAs($rh)->post(route('bibliotheque.store'), $this->donnees(['fichier' => UploadedFile::fake()->create('photo.exe', 10)]))->assertSessionHasErrors('fichier');
        // Taille maximale réglable (1 Mo ici)
        Parametre::where('cle', 'bibliotheque.taille_max_mo')->update(['valeur' => '1']);
        Parametre::viderCache();
        $this->actingAs($rh)->post(route('bibliotheque.store'), $this->donnees(['fichier' => UploadedFile::fake()->create('gros.pdf', 2048, 'application/pdf')]))->assertSessionHasErrors('fichier');
        $this->assertSame(0, Ressource::count());
    }

    public function test_remplacer_le_fichier_garde_l_ancienne_version(): void
    {
        $rh = $this->utilisateur('responsable_drh');
        $this->actingAs($rh)->post(route('bibliotheque.store'), $this->donnees(['publier' => '1']));
        $r = Ressource::firstOrFail();
        $ancien = $r->document_id;

        $this->actingAs($rh)->put(route('bibliotheque.update', $r), $this->donnees(['titre' => 'Guide (édition 2026)', 'fichier' => $this->pdf('v2.pdf')]))->assertSessionHas('succes');
        $r->refresh();
        $this->assertSame('Guide (édition 2026)', $r->titre);
        $this->assertNotSame($ancien, $r->document_id);
        $this->assertSoftDeleted('documents', ['id' => $ancien]);
        $this->assertSame(2, Document::withTrashed()->where('documentable_type', 'ressource')->where('documentable_id', $r->id)->count());
        $this->assertSame('publiee', $r->statut);

        // Modifier sans fichier : le fichier reste le même
        $this->actingAs($rh)->put(route('bibliotheque.update', $r), array_merge($this->donnees(), ['fichier' => null]))->assertSessionHas('succes');
        $this->assertSame($r->document_id, $r->fresh()->document_id);
    }

    public function test_archiver_supprimer_et_restaurer(): void
    {
        $rh = $this->utilisateur('responsable_drh');
        $agent = $this->utilisateur('agent');
        $this->actingAs($rh)->post(route('bibliotheque.store'), $this->donnees(['publier' => '1']));
        $r = Ressource::firstOrFail();

        $this->actingAs($rh)->post(route('bibliotheque.archiver', $r));
        $this->assertSame('archivee', $r->fresh()->statut);
        $this->actingAs($agent)->get(route('bibliotheque.show', $r))->assertNotFound();

        $this->actingAs($rh)->delete(route('bibliotheque.destroy', $r))->assertRedirect(route('bibliotheque.gestion', ['onglet' => 'supprimes']));
        $this->assertSoftDeleted('ressources', ['id' => $r->id]);
        $this->actingAs($rh)->get(route('bibliotheque.gestion', ['onglet' => 'supprimes']))->assertOk()->assertSee('Restaurer');

        $this->actingAs($rh)->post(route('bibliotheque.restaurer', $r->id))->assertRedirect(route('bibliotheque.show', $r));
        $this->assertSame('archivee', $r->fresh()->statut);
        $this->assertSame(['ressource.creation', 'ressource.publication', 'ressource.archivage', 'ressource.suppression', 'ressource.restauration'],
            AuditLog::where('action', 'like', 'ressource.%')->orderBy('id')->pluck('action')->all());
    }

    public function test_un_document_sans_fichier_ne_se_publie_pas(): void
    {
        $rh = $this->utilisateur('responsable_drh');
        $r = new Ressource(['titre' => 'Sans fichier']);
        $r->statut = 'brouillon';
        $r->save();
        $this->actingAs($rh)->post(route('bibliotheque.publier', $r))->assertSessionHas('erreur');
        $this->assertSame('brouillon', $r->fresh()->statut);
    }

    public function test_un_pdf_se_lit_dans_l_application(): void
    {
        $rh = $this->utilisateur('responsable_drh');
        $agent = $this->utilisateur('agent');
        $this->actingAs($rh)->post(route('bibliotheque.store'), $this->donnees());
        $r = Ressource::firstOrFail();

        // Brouillon : ni lecture ni fichier pour l'agent
        $this->actingAs($agent)->get(route('bibliotheque.lire', $r))->assertNotFound();
        $this->actingAs($agent)->get(route('bibliotheque.pdf', $r))->assertNotFound();

        $this->actingAs($rh)->post(route('bibliotheque.publier', $r));
        $this->actingAs($agent)->get(route('bibliotheque.show', $r))->assertOk()->assertSee(route('bibliotheque.lire', $r), false);
        $this->actingAs($agent)->get(route('bibliotheque.lire', $r))->assertOk()
            ->assertSee('data-lecteur-pdf', false)
            ->assertSee(route('bibliotheque.pdf', $r), false)
            ->assertSee('Télécharger le document');
        $reponse = $this->actingAs($agent)->get(route('bibliotheque.pdf', $r))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('inline', $reponse->headers->get('content-disposition'));
        $this->assertTrue(AuditLog::where('action', 'ressource.lecture')->exists());

        auth()->logout();
        $this->get(route('bibliotheque.pdf', $r))->assertRedirect(route('login'));
    }

    public function test_un_fichier_word_se_telecharge_seulement(): void
    {
        $rh = $this->utilisateur('responsable_drh');
        $chemin = tempnam(sys_get_temp_dir(), 'docx');
        $zip = new \ZipArchive;
        $zip->open($chemin, \ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<Types/>');
        $zip->addFromString('word/document.xml', '<document/>');
        $zip->close();
        $docx = new UploadedFile($chemin, 'note.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true);
        $this->actingAs($rh)->post(route('bibliotheque.store'), $this->donnees(['fichier' => $docx, 'publier' => '1']))->assertSessionHas('succes');
        $r = Ressource::firstOrFail();
        $this->assertFalse($r->peutEtreLue());
        $this->actingAs($rh)->get(route('bibliotheque.show', $r))->assertOk()->assertDontSee(route('bibliotheque.lire', $r), false)->assertSee('Télécharger');
        $this->actingAs($rh)->get(route('bibliotheque.lire', $r))->assertNotFound();
        $this->actingAs($rh)->get(route('bibliotheque.pdf', $r))->assertNotFound();
    }
}
