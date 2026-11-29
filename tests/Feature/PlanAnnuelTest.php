<?php

namespace Tests\Feature;

use App\Enums\StatutBesoin;
use App\Models\ActionFormation;
use App\Models\Agent;
use App\Models\BesoinFormation;
use App\Models\Decision;
use App\Models\PlanAction;
use App\Models\PlanAnnuel;
use App\Models\PlanLigne;
use App\Models\PlanTriennal;
use App\Models\User;
use App\Services\BesoinService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/** Plan de formation triennal (11/11/2026 ; plan annuel simple depuis la 1.7.0). */
class PlanAnnuelTest extends TestCase
{
    private User $rh;

    private User $chef;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-10-23 09:00');
        $this->rh = $this->utilisateur('responsable_drh');
        $this->chef = $this->utilisateur('chef_service', $this->service1);
    }

    private function plan(): PlanTriennal
    {
        return PlanTriennal::pourAnnee(2026);
    }

    /** Ajoute une action par le formulaire ; $annees = [année => effectif]. */
    private function action(string $intitule, array $annees = [2026 => 10], array $plus = []): PlanAction
    {
        $this->actingAs($this->rh)->post(route('plan.actions.store', $this->plan()), $plus + ['partie' => 'B', 'intitule' => $intitule,
            'mode_budget' => 'par_agent', 'cout_par_agent' => 500000,
            'annees' => collect($annees)->map(fn ($e) => ['effectif' => $e, 'periode' => 'annee', 'lieu' => 'CF'])->all()])->assertSessionHasNoErrors();

        return PlanAction::where('intitule', $intitule)->firstOrFail();
    }

    private function demande(string $intitule = 'Rédaction', int $nb = 2): BesoinFormation
    {
        $ids = [];
        for ($i = 1; $i <= $nb; $i++) {
            $ids[] = Agent::create(['matricule' => 'PL'.$i.uniqid(), 'nom' => 'PLAN'.$i, 'prenom' => 'P', 'service_id' => $this->service1->id])->id;
        }

        return app(BesoinService::class)->creer(['intitule' => $intitule, 'contexte' => 'Courriers'], $this->chef, $ids);
    }

    public function test_une_action_sur_trois_ans_avec_son_budget(): void
    {
        $plan = $this->plan();
        $this->assertSame([2025, 2026, 2027], $plan->annees());
        $this->actingAs($this->rh)->get(route('plan.triennal'))->assertOk()->assertSee('Plan de formation 2025-2027')->assertSee('Ajouter une action')->assertSee('Importer le plan depuis Excel');
        $this->actingAs($this->rh)->get(route('plan.actions.create', $plan))->assertOk()->assertSee('Coût par agent (FCFA)');

        // Sans effectif ou sans budget : refusé
        $this->actingAs($this->rh)->post(route('plan.actions.store', $plan), ['partie' => 'A', 'intitule' => 'GAR', 'mode_budget' => 'par_agent', 'cout_par_agent' => 600000])
            ->assertSessionHas('erreur', fn ($m) => str_contains($m, 'effectif'));
        $this->actingAs($this->rh)->post(route('plan.actions.store', $plan), ['partie' => 'A', 'intitule' => 'GAR', 'mode_budget' => 'par_agent', 'annees' => [2025 => ['effectif' => 40]]])
            ->assertSessionHasErrors('cout_par_agent');
        $this->actingAs($this->rh)->post(route('plan.actions.store', $plan), ['partie' => 'A', 'intitule' => 'GAR', 'mode_budget' => 'forfait', 'annees' => [2025 => ['effectif' => 40]]])
            ->assertSessionHas('erreur', fn ($m) => str_contains($m, 'montant'));

        // Coût par agent : budget = effectif × coût, une ligne par année prévue
        $a = $this->action('Gestion axée sur les résultats', [2025 => 40, 2026 => 40, 2027 => 20], ['partie' => 'A', 'numero' => '1', 'duree_jours' => 20, 'cout_par_agent' => 600000,
            'objectif' => 'Savoir planifier, suivre et évaluer les résultats']);
        $this->assertCount(3, $a->lignes);
        $this->assertSame(24000000, $a->ligne(2025)->budget());
        $this->assertSame(12000000, $a->ligne(2027)->budget());
        $this->assertSame(60000000, $a->budgetTotal());
        $this->assertSame('CF', $a->ligne(2026)->lieu);
        $this->assertSame($plan->id, $a->ligne(2026)->plan->plan_triennal_id);

        // Montant fixe
        $f = $this->action('Immatriculation', [2026 => 100], ['mode_budget' => 'forfait', 'annees' => [2026 => ['effectif' => 100, 'montant' => 11650000]]]);
        $this->assertSame(11650000, $f->ligne(2026)->budget());

        // Totaux et vue d'une année
        $this->actingAs($this->rh)->get(route('plan.triennal'))->assertSee(fcfa(24000000))->assertSee('Partie A')->assertSee(fcfa(71650000));
        $this->actingAs($this->rh)->get(route('plan.index', ['annee' => 2026]))->assertSee('Plan de formation 2026')->assertSee('Gestion axée sur les résultats')
            ->assertSee('Immatriculation')->assertSee(fcfa(35650000));

        // Retirer une année non programmée : sa ligne disparaît
        $this->actingAs($this->rh)->put(route('plan.actions.update', $a), ['partie' => 'A', 'intitule' => $a->intitule, 'mode_budget' => 'par_agent', 'cout_par_agent' => 600000,
            'annees' => [2025 => ['effectif' => 40], 2026 => ['effectif' => 45]]])->assertRedirect();
        $a = $a->fresh('lignes.plan');
        $this->assertCount(2, $a->lignes);
        $this->assertSame(27000000, $a->ligne(2026)->budget());
        $this->assertNull($a->ligne(2027));
    }

    public function test_programmer_une_annee_du_plan(): void
    {
        $a = $this->action('Sécurité incendie', [2026 => 12], ['annees' => [2026 => ['effectif' => 12, 'periode' => 'M11', 'lieu' => 'CF']]]);
        $l = $a->ligne(2026);
        $this->assertSame('T4', $l->trimestre());
        $this->actingAs($this->rh)->get(route('plan.index'))->assertSee('4e trimestre (1)')->assertSee('Novembre')->assertSee('Programmer')->assertSee('Heure de début');
        $this->actingAs($this->rh)->post(route('plan.lignes.programmer', $l), ['date_debut' => '2026-12-07', 'date_fin' => '2026-12-08'])->assertSessionHasErrors(['heure_debut', 'heure_fin']);
        $this->actingAs($this->rh)->post(route('plan.lignes.programmer', $l), ['date_debut' => '2026-12-07', 'date_fin' => '2026-12-08', 'heure_debut' => '08:30', 'heure_fin' => '16:00', 'lieu' => 'Siège'])->assertRedirect();
        $f = ActionFormation::firstOrFail();
        $this->assertSame([$l->id, 12, '08:30'], [$f->ligne_plan_id, $f->session->places, substr($f->session->heure_debut, 0, 5)]);
        $this->assertSame('programmee', $l->fresh()->etat());
        $this->actingAs($this->rh)->post(route('plan.lignes.programmer', $l), ['date_debut' => '2026-12-14', 'date_fin' => '2026-12-14', 'heure_debut' => '08:30', 'heure_fin' => '16:00'])->assertSessionHas('erreur');
        // Une année programmée ne se retire pas, ni l'action entière
        $this->actingAs($this->rh)->delete(route('plan.lignes.destroy', $l))->assertSessionHas('erreur');
        $this->actingAs($this->rh)->delete(route('plan.actions.destroy', $a))->assertSessionHas('erreur');
        $this->assertDatabaseHas('audit_logs', ['action' => 'plan.programmation']);

        // Annulée puis reprogrammée
        $this->actingAs($this->rh)->post(route('sessions.annuler', $f->session), ['motif' => 'Formateur absent']);
        $this->assertSame('annulee', $l->fresh()->etat());
        $this->actingAs($this->rh)->post(route('plan.lignes.programmer', $l), ['date_debut' => '2026-12-16', 'date_fin' => '2026-12-16', 'heure_debut' => '09:00', 'heure_fin' => '12:00'])->assertRedirect();
        $this->assertSame(2, ActionFormation::where('ligne_plan_id', $l->id)->count());
    }

    public function test_accepter_une_demande_en_l_inscrivant_au_plan_avec_son_budget(): void
    {
        $b = $this->demande();
        $this->actingAs($this->rh)->get(route('besoins.show', $b))->assertSee('Accepter et inscrire au plan')->assertSee('Coût par agent ou montant (FCFA)');
        $this->actingAs($this->chef)->post(route('besoins.plan', $b), ['annee' => 2026, 'periode' => 'T4'])->assertForbidden();
        $this->actingAs($this->rh)->post(route('besoins.plan', $b), ['annee' => 2027, 'periode' => 'T2', 'partie' => 'B', 'mode_budget' => 'par_agent'])->assertSessionHasErrors('valeur_budget');
        $this->actingAs($this->rh)->post(route('besoins.plan', $b), ['annee' => 2027, 'periode' => 'T2', 'partie' => 'B', 'mode_budget' => 'par_agent', 'valeur_budget' => 400000, 'commentaire' => 'Budget 2027'])
            ->assertRedirect(route('plan.index', ['annee' => 2027]));
        $this->assertSame(StatutBesoin::AuPlan, $b->fresh()->statut);
        $l = PlanLigne::firstOrFail();
        $this->assertSame([2027, 'T2', $b->id, 2, $this->service1->id, 800000], [$l->plan->annee, $l->periode, $l->besoin_id, $l->nb_agents, $l->service_id, $l->budget()]);
        $this->assertSame('B', $l->action->partie);
        $this->actingAs($this->chef)->get(route('besoins.show', $b))->assertSee('Inscrite au plan de formation 2027')->assertSee('2e trimestre');

        // Programmer : demande « Formation programmée », agents inscrits
        $this->actingAs($this->rh)->post(route('plan.lignes.programmer', $l), ['date_debut' => '2027-04-05', 'date_fin' => '2027-04-06', 'heure_debut' => '08:30', 'heure_fin' => '16:00'])->assertRedirect();
        $a = ActionFormation::firstOrFail();
        $this->assertSame([$b->id, $l->id], [$a->besoin_id, $a->ligne_plan_id]);
        $this->assertSame(StatutBesoin::Organisee, $b->fresh()->statut);
        $this->assertSame(2, $a->session->participantsActifs()->count());
        $this->assertSame(['soumission', 'inscription_plan', 'organisation'], Decision::where('decidable_id', $b->id)->orderBy('id')->pluck('action')->all());

        // Formation supprimée par erreur : la ligne redevient « Prévue » ; restaurée, tout revient
        $this->actingAs($this->rh)->delete(route('suppression.unique', ['formations', $a->id]));
        $this->assertSame('prevue', $l->fresh()->etat());
        $this->assertSame(StatutBesoin::AuPlan, $b->fresh()->statut);
        $this->actingAs($this->rh)->post(route('corbeille.restaurer', ['formations', $a->id]));
        $this->assertSame('programmee', $l->fresh()->etat());
    }

    public function test_retirer_une_demande_du_plan_exige_un_motif(): void
    {
        $b = $this->demande();
        $this->actingAs($this->rh)->post(route('besoins.plan', $b), ['annee' => 2026, 'periode' => 'annee', 'partie' => 'A', 'mode_budget' => 'forfait', 'valeur_budget' => 1000000]);
        $l = PlanLigne::firstOrFail();
        $this->actingAs($this->rh)->delete(route('plan.lignes.destroy', $l))->assertSessionHasErrors('motif');
        $this->actingAs($this->rh)->delete(route('plan.lignes.destroy', $l), ['motif' => 'Reportée à l\'an prochain'])->assertSessionHas('succes');
        $this->assertSoftDeleted($l);
        $this->assertSame(0, PlanAction::count(), 'Une action sans aucune année disparaît du plan.');
        $this->assertSame(StatutBesoin::Soumise, $b->fresh()->statut);
        $this->assertSame('Reportée à l\'an prochain', Decision::where('decidable_id', $b->id)->where('action', 'retrait_plan')->value('commentaire'));
        $this->actingAs($this->rh)->post(route('besoins.plan', $b->fresh()), ['annee' => 2027, 'periode' => 'T1', 'partie' => 'A', 'mode_budget' => 'forfait', 'valeur_budget' => 1000000])->assertRedirect();
        $this->assertSame(1, PlanLigne::count());
    }

    public function test_une_seule_validation_pour_les_trois_ans_et_budget_obligatoire(): void
    {
        $plan = $this->plan();
        $this->actingAs($this->rh)->post(route('plan.valider', $plan))->assertSessionHas('erreur'); // plan vide
        $a = $this->action('Excel', [2025 => 10, 2026 => 10]);
        // Une action importée sans budget bloque la validation
        $sans = new PlanAction(['intitule' => 'Thème à chiffrer', 'partie' => 'B', 'mode_budget' => 'par_agent']);
        $sans->plan_id = $plan->id;
        $sans->save();
        $this->actingAs($this->rh)->post(route('plan.valider', $plan))->assertSessionHas('erreur', fn ($m) => str_contains($m, 'Thème à chiffrer'));
        $this->actingAs($this->rh)->get(route('plan.triennal'))->assertSee('Budget à compléter');
        $this->actingAs($this->rh)->put(route('plan.actions.update', $sans), ['partie' => 'B', 'intitule' => 'Thème à chiffrer', 'mode_budget' => 'forfait',
            'annees' => [2027 => ['effectif' => 15, 'montant' => 7000000]]])->assertRedirect();

        $this->actingAs($this->rh)->post(route('plan.valider', $plan), ['commentaire' => 'Conseil de direction du 20/10'])->assertSessionHas('succes');
        $plan->refresh();
        $this->assertTrue($plan->estValide());
        $this->assertSame($this->rh->id, $plan->valide_par);
        $this->actingAs($this->rh)->get(route('plan.triennal'))->assertSee('Plan validé le 23/10/2026')->assertSee('Conseil de direction du 20/10')->assertDontSee('Valider le plan');
        foreach ([2025, 2026, 2027] as $an) {
            $this->actingAs($this->rh)->get(route('plan.index', ['annee' => $an]))->assertSee('Plan 2025-2027 validé');
        }
        // Exports : année et 3 ans
        $this->actingAs($this->rh)->get(route('plan.export', [2026, 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($this->rh)->get(route('plan.export', [2026, 'xlsx']))->assertOk();
        $this->actingAs($this->rh)->get(route('plan.triennal.export', [$plan, 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $x = $this->actingAs($this->rh)->get(route('plan.triennal.export', [$plan, 'xlsx']));
        $x->assertOk();
        $fichier = tempnam(sys_get_temp_dir(), 'plan').'.xlsx';
        file_put_contents($fichier, $x->streamedContent());
        $ws = IOFactory::load($fichier)->getActiveSheet();
        $this->assertSame('ACTION DE FORMATION', $ws->getCell('C3')->getValue());
        $this->assertSame(2025, (int) $ws->getCell('E4')->getValue());
        $this->assertMatchesRegularExpression('/^=E\d+\*500000$/', (string) collect(range(5, 20))->map(fn ($r) => $ws->getCell("L{$r}")->getValue())->first(fn ($v) => is_string($v) && str_starts_with($v, '=E')));
        $this->assertDatabaseHas('audit_logs', ['action' => 'plan.validation']);

        // Retirer la dernière action d'un plan validé efface la validation (2.5.1)
        $this->actingAs($this->rh)->delete(route('plan.actions.destroy', $a))->assertRedirect();
        $this->actingAs($this->rh)->delete(route('plan.actions.destroy', $sans))->assertRedirect();
        $this->assertFalse($plan->fresh()->estValide());
        $this->assertDatabaseHas('audit_logs', ['action' => 'plan.validation_annulee']);
    }

    public function test_le_responsable_de_structure_voit_seulement_son_annee_et_son_service(): void
    {
        $this->action('Pour le service 1', [2026 => 5], ['service_id' => $this->service1->id]);
        PlanAction::where('intitule', 'Pour le service 1')->first()->lignes()->update(['service_id' => $this->service1->id]);
        $this->action('Pour le service 2', [2026 => 5]);
        PlanAction::where('intitule', 'Pour le service 2')->first()->lignes()->update(['service_id' => $this->service2->id]);
        $this->actingAs($this->chef)->get(route('plan.index')); // consomme le message flash de la RH
        $this->actingAs($this->chef)->get(route('plan.index'))->assertOk()->assertSee('Pour le service 1')->assertDontSee('Pour le service 2')
            ->assertDontSee('Programmer')->assertDontSee('Vue 3 ans')->assertDontSee('Budget');
        $this->actingAs($this->chef)->get(route('plan.triennal'))->assertForbidden();
        $this->actingAs($this->chef)->get(route('plan.actions.create', $this->plan()))->assertForbidden();
        $l = PlanLigne::where('service_id', $this->service1->id)->firstOrFail();
        $this->actingAs($this->chef)->post(route('plan.lignes.programmer', $l), ['date_debut' => '2026-11-02', 'date_fin' => '2026-11-02'])->assertForbidden();
        $this->actingAs($this->chef)->get(route('plan.export', [2026, 'xlsx']))->assertOk();
    }

    public function test_import_du_fichier_excel_de_l_inps(): void
    {
        $fichier = $this->fichierExemple();
        $this->actingAs($this->chef)->post(route('plan.import'), ['fichier' => $fichier])->assertForbidden();
        $this->actingAs($this->rh)->post(route('plan.import'), ['fichier' => UploadedFile::fake()->create('plan.pdf', 10, 'application/pdf')])->assertSessionHasErrors('fichier');
        $r = $this->actingAs($this->rh)->post(route('plan.import'), ['fichier' => $fichier]);
        $r->assertRedirect();
        $apercu = $this->actingAs($this->rh)->get($r->headers->get('Location'));
        $apercu->assertOk()->assertSee('Import du plan 2025-2027')->assertSee('4 action(s) lue(s)')->assertSee('Formation de formateurs internes')
            ->assertSee(fcfa(600000).' par agent')->assertSee('sans effectif ni budget');
        $this->assertSame(0, PlanAction::count(), 'Rien n\'est enregistré avant la confirmation.');

        $jeton = basename($r->headers->get('Location'));
        $this->actingAs($this->chef)->post(route('plan.import.confirmer', $jeton))->assertForbidden();
        $this->actingAs($this->rh)->post(route('plan.import.confirmer', $jeton))->assertRedirect(route('plan.triennal', 2025));
        $plan = PlanTriennal::where('annee_debut', 2025)->firstOrFail();
        $actions = $plan->actions()->with('lignes.plan', 'lignes.action')->get()->keyBy('intitule');
        $this->assertCount(4, $actions);
        $gar = $actions['Gestion axée sur les résultats'];
        $this->assertSame(['A', '1', 20, 'par_agent', 600000], [$gar->partie, $gar->numero, $gar->duree_jours, $gar->mode_budget, $gar->cout_par_agent]);
        $this->assertSame(24000000, $gar->ligne(2026)->budget());
        $this->assertSame('CF', $gar->ligne(2027)->lieu);
        $imm = $actions['Immatriculation des assurés'];
        $this->assertSame(['forfait', 11650000], [$imm->mode_budget, $imm->ligne(2025)->budget()]);
        $ff = $actions['Formation de formateurs internes'];
        $this->assertSame('B', $ff->partie);
        $this->assertSame([10], $ff->lignes->pluck('nb_agents')->unique()->values()->all());
        $this->assertSame(['aucune année prévue (effectif)'], $actions['Gestion des carrières']->manques());
        $this->actingAs($this->rh)->post(route('plan.valider', $plan))->assertSessionHas('erreur', fn ($m) => str_contains($m, 'Gestion des carrières'));
        $this->actingAs($this->rh)->post(route('plan.import.confirmer', $jeton))->assertSessionHas('erreur', fn ($m) => str_contains($m, 'expiré'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'plan.import']);
    }

    public function test_reprise_d_un_plan_annuel_existant(): void
    {
        // Données d'avant le 11/11/2026 : un plan annuel 2026 avec une ligne, sans plan triennal
        DB::table('plan_annuel_lignes')->delete();
        DB::table('plans_annuels')->delete();
        $p = DB::table('plans_annuels')->insertGetId(['annee' => 2026, 'created_at' => now(), 'updated_at' => now()]);
        $l = DB::table('plan_annuel_lignes')->insertGetId(['plan_id' => $p, 'intitule' => 'Ancienne ligne', 'periode' => 'T2', 'nb_agents' => 7, 'type' => 'interne', 'created_at' => now(), 'updated_at' => now()]);
        $m = require database_path('migrations/2026_11_11_003100_plan_triennal.php');
        $m->down();
        $m->up();
        $ligne = PlanLigne::findOrFail($l);
        $this->assertSame('A', $ligne->action->partie);
        $this->assertNull($ligne->budget(), 'Budget à compléter.');
        $this->assertSame(2025, PlanAnnuel::find($p)->triennal->annee_debut);
    }

    /** Un fichier au format du plan triennal de l'INPS, avec des données fictives. */
    private function fichierExemple(): UploadedFile
    {
        $ss = new Spreadsheet;
        $f = $ss->getActiveSheet();
        $f->fromArray([null, 'N°', 'ACTION DE FORMATION', 'OBJECTIF', 'EFFECTIF', null, null, 'DUREE ', 'PERIODE ET LIEU DE FORMATION', null, null, 'BUDGET DE FORMATION(ESTIMATIF)'], null, 'A3');
        $f->fromArray([2025, 2026, 2027], null, 'E4');
        $f->fromArray([2025, 2026, 2027], null, 'I4');
        $f->fromArray([2025, 2026, 2027], null, 'L4');
        $f->setCellValue('B5', "A - Formations animées par des formateurs internes au Centre de Formation de l'INPS");
        $f->fromArray([1, 'Gestion axée sur les résultats', 'Savoir planifier, suivre et évaluer les résultats', 40, 40, 40, '20 jours', ' CF', ' CF', 'CF'], null, 'B6');
        $f->setCellValue('L6', '=E6*600000');
        $f->setCellValue('M6', '=F6*600000');
        $f->setCellValue('N6', '=G6*600000');
        $f->fromArray([2, 'Immatriculation des assurés', "Maîtriser les procédures d'immatriculation", 100, 100, 100, '5 jours', 'CF', 'CF', 'CF', 11650000, 11650000, 11650000], null, 'B7');
        $f->fromArray([null, 'TOTAL A', null, '=SUM(E6:E7)'], null, 'B8');
        $f->setCellValue('B9', 'B- Formations animées par des Cabinets de Formation privés');
        $f->fromArray([1, 'Formation de formateurs internes', "Maîtriser les techniques d'andragogie", 10, 10, 10, '10 jours', 'CF', null, null], null, 'B10');
        $f->setCellValue('L10', '=E10*800000');
        $f->setCellValue('M10', '=F10*800000');
        $f->setCellValue('N10', '=G10*800000');
        $f->fromArray([null, 'Gestion des carrières', 'Identifier et développer les potentiels'], null, 'B11');
        $f->fromArray([null, 'TOTAL B'], null, 'B12');
        $chemin = tempnam(sys_get_temp_dir(), 'plan').'.xlsx';
        (new Xlsx($ss))->save($chemin);

        return new UploadedFile($chemin, 'plan_trienal_2025-2027.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    /** 29/11/2026 : le plan s'ouvre à l'adresse « plan-de-formation » ; les anciennes adresses redirigent en gardant les filtres. */
    public function test_anciennes_adresses_du_plan_redirigees(): void
    {
        $rh = $this->utilisateur('responsable_drh');
        $this->actingAs($rh)->get('/plan-annuel?annee=2026')->assertStatus(301)->assertRedirect(route('plan.index', ['annee' => 2026]));
        $this->actingAs($rh)->get('/plan-triennal/2025')->assertStatus(301)->assertRedirect(route('plan.triennal', ['debut' => 2025]));
        $this->assertStringEndsWith('/plan-de-formation', route('plan.index'));
        $this->actingAs($rh)->get(route('plan.index'))->assertOk();
    }
}
