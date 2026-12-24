<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Nomenclature;
use App\Models\Parametre;
use App\Models\Ressource;
use App\Services\InscriptionService;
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

    public function test_le_chef_de_service_propose_et_la_rh_publie(): void
    {
        $rh = $this->utilisateur('responsable_drh');
        $chef = $this->utilisateur('chef_service');
        $agent = $this->utilisateur('agent');

        $this->actingAs($chef)->get(route('bibliotheque.index'))->assertSee('Proposer un document')->assertDontSee('Ajouter un document');
        $this->actingAs($chef)->post(route('bibliotheque.proposer.store'), $this->donnees(['publier' => '1']))->assertRedirect(route('bibliotheque.propositions'));
        $r = Ressource::firstOrFail();
        $this->assertSame('proposee', $r->statut, 'Une proposition n\'est jamais publiée directement, même avec « publier ».');
        $this->assertSame($chef->id, $r->propose_par);

        // La RH est prévenue ; l'agent ne voit rien ; le chef voit sa proposition en attente
        $this->assertTrue($rh->fresh()->notifications()->where('data->titre', 'Document proposé pour la bibliothèque')->exists());
        $this->actingAs($agent)->get(route('bibliotheque.show', $r))->assertNotFound();
        $this->actingAs($chef)->get(route('bibliotheque.show', $r))->assertOk()->assertSee('Votre proposition est en attente');
        $this->actingAs($chef)->get(route('bibliotheque.propositions'))->assertOk()->assertSee('En attente');
        $this->actingAs($rh)->get(route('bibliotheque.gestion'))->assertOk()->assertSee('Proposé par')->assertSee('Refuser');

        $this->actingAs($rh)->post(route('bibliotheque.publier', $r));
        $this->assertSame('publiee', $r->fresh()->statut);
        $this->assertTrue($chef->fresh()->notifications()->where('data->titre', 'Votre document est publié')->exists());
        $this->actingAs($agent)->get(route('bibliotheque.show', $r))->assertOk();
    }

    public function test_la_rh_refuse_une_proposition_avec_un_motif(): void
    {
        $rh = $this->utilisateur('responsable_drh');
        $chef = $this->utilisateur('chef_service');
        $autreChef = $this->utilisateur('chef_service');
        $this->actingAs($chef)->post(route('bibliotheque.proposer.store'), $this->donnees());
        $r = Ressource::firstOrFail();

        // Un autre responsable ne voit pas la proposition ; il ne peut ni publier ni refuser
        $this->actingAs($autreChef)->get(route('bibliotheque.show', $r))->assertNotFound();
        $this->actingAs($chef)->post(route('bibliotheque.publier', $r))->assertForbidden();
        $this->actingAs($chef)->post(route('bibliotheque.refuser', $r), ['motif' => 'x'])->assertForbidden();

        $this->actingAs($rh)->post(route('bibliotheque.refuser', $r), ['motif' => ''])->assertSessionHasErrors('motif');
        $this->actingAs($rh)->post(route('bibliotheque.refuser', $r), ['motif' => 'Version non validée par la direction.'])->assertSessionHas('succes');
        $r->refresh();
        $this->assertSame('refusee', $r->statut);
        $this->assertSame($rh->id, $r->refusee_par);
        $this->assertTrue($chef->fresh()->notifications()->where('data->titre', 'Proposition de document refusée')->exists());
        $this->actingAs($chef)->get(route('bibliotheque.show', $r))->assertOk()->assertSee('Version non validée par la direction.');
        $this->actingAs($chef)->get(route('bibliotheque.propositions'))->assertSee('Refusé');
        // Un document déjà décidé ne se refuse plus
        $this->actingAs($rh)->post(route('bibliotheque.refuser', $r), ['motif' => 'encore'])->assertSessionHas('erreur');
    }

    public function test_l_agent_ne_peut_pas_proposer(): void
    {
        $agent = $this->utilisateur('agent');
        $this->actingAs($agent)->get(route('bibliotheque.index'))->assertDontSee('Proposer un document');
        $this->actingAs($agent)->get(route('bibliotheque.proposer'))->assertForbidden();
        $this->actingAs($agent)->post(route('bibliotheque.proposer.store'), $this->donnees())->assertForbidden();
        $this->assertSame(0, Ressource::count());
    }

    public function test_supports_de_formation_visibles_dans_mon_espace(): void
    {
        $rh = $this->utilisateur('responsable_drh');
        $agent = Agent::create(['matricule' => 'BIB-1', 'nom' => 'KONE', 'prenom' => 'Awa', 'service_id' => $this->service1->id]);
        $agentUser = $this->utilisateur('agent', null, ['agent_id' => $agent->id]);
        $session = $this->nouvelleFormation($rh, ['intitule' => 'Excel pour le suivi des dossiers']);
        $formation = $session->action;
        app(InscriptionService::class)->inscrire($session, [$agent->id], $rh);
        $this->assertSame(1, $session->participantsActifs()->count());

        $this->actingAs($rh)->post(route('bibliotheque.store'), $this->donnees(['titre' => 'Support Excel', 'publier' => '1']));
        $this->actingAs($rh)->post(route('bibliotheque.store'), $this->donnees(['titre' => 'Brouillon caché']));
        [$support, $brouillon] = [Ressource::where('titre', 'Support Excel')->first(), Ressource::where('titre', 'Brouillon caché')->first()];

        // La fiche de la formation propose les documents publiés seulement
        $this->actingAs($rh)->get(route('formations.show', $formation))->assertOk()->assertSee('Supports de formation')
            ->assertSee('Support Excel')->assertDontSee('Brouillon caché');
        $this->actingAs($rh)->post(route('formations.supports.ajouter', $formation), ['ressource_id' => $brouillon->id])->assertSessionHasErrors('ressource_id');
        $this->actingAs($rh)->post(route('formations.supports.ajouter', $formation), ['ressource_id' => $support->id])->assertSessionHas('succes');
        $this->assertTrue($formation->ressources()->whereKey($support->id)->exists());

        // Le participant le retrouve dans « Mon espace »
        $this->actingAs($agentUser)->get(route('espace.index'))->assertOk()->assertSee('Support Excel')->assertSee(route('bibliotheque.show', $support), false);
        // Seule la RH (droit « actions.gerer ») ajoute ou retire un support
        $this->actingAs($agentUser)->post(route('formations.supports.ajouter', $formation), ['ressource_id' => $support->id])->assertForbidden();

        // Archivé : il disparaît de « Mon espace »
        $this->actingAs($rh)->post(route('bibliotheque.archiver', $support));
        $this->actingAs($agentUser)->get(route('espace.index'))->assertDontSee('Support Excel');

        $this->actingAs($rh)->delete(route('formations.supports.retirer', [$formation, $support]))->assertSessionHas('succes');
        $this->assertFalse($formation->ressources()->exists());
    }

    public function test_favoris_consultations_et_nouveautes(): void
    {
        $rh = $this->utilisateur('responsable_drh');
        $agent = $this->utilisateur('agent');
        $this->actingAs($rh)->post(route('bibliotheque.store'), $this->donnees(['publier' => '1']));
        $this->actingAs($rh)->post(route('bibliotheque.store'), $this->donnees(['titre' => 'Rapport annuel', 'publier' => '1']));
        $r = Ressource::where('titre', 'like', 'Guide%')->firstOrFail();

        $this->actingAs($agent)->get(route('bibliotheque.show', $r))->assertSee('Ajouter à mes favoris')->assertSee('Nouveau');
        $this->actingAs($agent)->post(route('bibliotheque.favori', $r))->assertSessionHas('succes', 'Ajouté à vos favoris.');
        $this->actingAs($agent)->get(route('bibliotheque.show', $r))->assertSee('Dans mes favoris');
        $this->actingAs($agent)->get(route('bibliotheque.index', ['favoris' => 1]))->assertOk()
            ->assertSee('Guide de l&#039;immatriculation', false)->assertDontSee('Rapport annuel');
        // Les favoris sont personnels
        $this->actingAs($rh)->get(route('bibliotheque.index', ['favoris' => 1]))->assertDontSee('Guide de l&#039;immatriculation', false);
        $this->actingAs($agent)->post(route('bibliotheque.favori', $r))->assertSessionHas('succes', 'Retiré de vos favoris.');

        // Chaque lecture et chaque téléchargement compte une consultation ; tri « les plus consultés »
        $this->actingAs($agent)->get(route('bibliotheque.lire', $r));
        $this->actingAs($agent)->get(route('bibliotheque.telecharger', $r));
        $this->assertSame(2, $r->fresh()->consultations);
        $this->actingAs($agent)->get(route('bibliotheque.index', ['tri' => 'consultes']))->assertOk()
            ->assertSeeInOrder(['Guide de l&#039;immatriculation', 'Rapport annuel'], false);

        // « Nouveau » : publié depuis moins de 30 jours
        Ressource::whereKey($r->id)->update(['publiee_le' => now()->subDays(40)]);
        $this->assertFalse($r->fresh()->estNouveau());
    }
}
