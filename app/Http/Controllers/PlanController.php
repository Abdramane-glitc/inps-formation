<?php

namespace App\Http\Controllers;

use App\Exceptions\RegleMetierException;
use App\Models\ActionFormation;
use App\Models\AnneeReference;
use App\Models\BesoinFormation;
use App\Models\Direction;
use App\Models\Organisme;
use App\Models\PlanAction;
use App\Models\PlanAnnuel;
use App\Models\PlanLigne;
use App\Models\PlanTriennal;
use App\Models\Service;
use App\Services\Audit;
use App\Services\ConvocationService;
use App\Services\ExportService;
use App\Services\PlanExportService;
use App\Services\PlanImportService;
use App\Services\PlanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Plan de formation (11/11/2026 : plan triennal ; plan annuel simple depuis la 1.7.0).
 *  - Vue 3 ans (RH) : actions en parties A et B, effectif, lieu et budget par année, totaux, validation unique, import et export.
 *  - Vue d'une année : les formations prévues cette année-là, à programmer ; un responsable de structure n'y voit que
 *    les lignes de son service ou de ses demandes.
 */
class PlanController extends Controller
{
    public function __construct(private PlanService $service) {}

    /** Vue d'une année. */
    public function index(Request $r): View
    {
        $annee = $this->annee($r);
        $plan = PlanAnnuel::with('validePar')->where('annee', $annee)->first();
        $triennal = $plan?->triennal ?? PlanTriennal::where('annee_debut', '<=', $annee)->where('annee_fin', '>=', $annee)->first();
        $lignes = $this->lignes($plan, $r);
        $etats = $lignes->groupBy(fn ($l) => $l->etat())->map->count();

        return view('plan.index', ['annee' => $annee, 'plan' => $plan, 'triennal' => $triennal, 'lignes' => $lignes,
            'parTrimestre' => $lignes->groupBy(fn ($l) => $l->trimestre())->sortKeys(),
            'etats' => $etats, 'annees' => $this->annees(), 'gerer' => $r->user()->aPermission('actions.gerer'),
            'organismes' => Organisme::where('actif', true)->orderBy('raison_sociale')->pluck('raison_sociale', 'id')]);
    }

    /** Vue 3 ans (RH). */
    public function triennal(Request $r, ?int $debut = null): View
    {
        $plan = $debut ? PlanTriennal::where('annee_debut', $debut)->first() : null;
        $plan ??= PlanTriennal::pourAnnee($debut ?? (int) now()->year);
        $actions = $this->actionsDuPlan($plan);

        return view('plan.triennal', ['plan' => $plan->load('validePar'), 'actions' => $actions, 'totaux' => $this->service->totaux($plan, $actions),
            'plans' => PlanTriennal::orderByDesc('annee_debut')->get(), 'incompletes' => $actions->filter(fn ($a) => $a->manques())->count()]);
    }

    public function creerAction(PlanTriennal $plan): View
    {
        return view('plan.action', ['plan' => $plan, 'a' => new PlanAction(['partie' => 'B', 'mode_budget' => 'par_agent'])] + $this->listes());
    }

    public function enregistrerAction(Request $r, PlanTriennal $plan): RedirectResponse
    {
        $a = $this->service->enregistrerAction($plan, $this->donneesAction($r, $plan), $r->user());

        return redirect()->route('plan.triennal', $plan->annee_debut)->with('succes', "« {$a->intitule} » ajoutée au plan {$plan->libelle()}.");
    }

    public function modifierAction(PlanAction $action): View
    {
        return view('plan.action', ['plan' => $action->plan, 'a' => $action->load('lignes.plan', 'lignes.formation.session')] + $this->listes());
    }

    public function mettreAJourAction(Request $r, PlanAction $action): RedirectResponse
    {
        $this->service->enregistrerAction($action->plan, $this->donneesAction($r, $action->plan), $r->user(), $action);

        return redirect()->route('plan.triennal', $action->plan->annee_debut)->with('succes', "« {$action->intitule} » enregistrée.");
    }

    public function supprimerAction(Request $r, PlanAction $action): RedirectResponse
    {
        $debut = $action->plan->annee_debut;
        $this->service->retirerAction($action, $r->user());

        return redirect()->route('plan.triennal', $debut)->with('succes', "« {$action->intitule} » retirée du plan.");
    }

    /** Retire l'année d'une action (vue de l'année). */
    public function destroy(Request $r, PlanLigne $ligne): RedirectResponse
    {
        $motif = $r->validate(['motif' => [$ligne->besoin_id ? 'required' : 'nullable', 'string', 'max:1000']], ['motif.required' => 'Indiquez le motif : il sera transmis au service demandeur.'])['motif'] ?? null;
        $this->service->retirerLigne($ligne, $r->user(), $motif);

        return back()->with('succes', "« {$ligne->intitule} » retirée du plan {$ligne->plan->annee}.".($ligne->getOriginal('besoin_id') ? ' La demande redevient « Envoyée ».' : ''));
    }

    public function programmer(Request $r, PlanLigne $ligne): RedirectResponse
    {
        $d = $r->validate(['date_debut' => ['required', 'date'], 'date_fin' => ['required', 'date', 'after_or_equal:date_debut'],
            'heure_debut' => ['required', 'date_format:H:i'], 'heure_fin' => ['required', 'date_format:H:i', 'after:heure_debut'],
            'lieu' => ['nullable', 'string', 'max:255'], 'organisme_id' => ['nullable', 'integer', 'exists:organismes,id'], 'convoquer' => ['nullable', 'boolean']],
            [], ['date_debut' => 'date de début', 'date_fin' => 'date de fin', 'heure_debut' => 'heure de début', 'heure_fin' => 'heure de fin']);
        [$a, $refus] = $this->service->programmer($ligne, $d, $r->user());
        $convocation = $r->boolean('convoquer', true) ? app(ConvocationService::class)->convoquerAussitot($a->session()->firstOrFail(), $r->user(), false, $a->besoin?->auteur_id) : null;

        return redirect()->route('formations.show', $a)->with('succes', 'Formation programmée depuis le plan.'
            .($refus ? ' Attention, '.count($refus).' agent(s) de la demande n\'ont pas pu être inscrits.' : '').($convocation ? ' '.$convocation : ''))->with('avertissements', $refus);
    }

    public function validerPlan(Request $r, PlanTriennal $plan): RedirectResponse
    {
        $c = $r->validate(['commentaire' => ['nullable', 'string', 'max:1000']])['commentaire'] ?? null;
        $this->service->valider($plan, $r->user(), $c);

        return back()->with('succes', "Plan {$plan->libelle()} validé pour les 3 ans.");
    }

    /** Export de l'année (liste à programmer). */
    public function export(Request $r, int $annee, string $format, ExportService $export): Response
    {
        $plan = PlanAnnuel::with('validePar')->where('annee', $annee)->first();
        $lignes = $this->lignes($plan, $r);
        Audit::enregistrer('export.plan', 'plan', "Export du plan {$annee} ($format)");
        if ($format === 'pdf') {
            return $export->pdf('pdf.plan', ['annee' => $annee, 'plan' => $plan, 'triennal' => $plan?->triennal, 'parTrimestre' => $lignes->groupBy(fn ($l) => $l->trimestre())->sortKeys()],
                "plan-$annee", 'landscape');
        }
        $tri = $plan?->triennal;

        return $export->excel("Plan de formation $annee", ['Période', 'Partie', 'Formation', 'Lieu', 'Service', 'Agents prévus', 'Budget (FCFA)', 'Organisme', 'Demande', 'État', 'Formation programmée', 'Dates'],
            $lignes->map(fn ($l) => [$l->libellePeriode(), $l->action?->partie, $l->intitule, $l->lieu, $l->service?->nom, $l->nb_agents, $l->budget(), $l->organisme?->raison_sociale,
                $l->besoin?->reference, PlanLigne::ETATS[$l->etat()], $l->formation?->reference,
                $l->formation?->session ? $l->formation->session->date_debut->format('d/m/Y').' – '.$l->formation->session->date_fin->format('d/m/Y') : null])->all(),
            "plan-$annee", [6], $tri?->estValide() ? "Plan {$tri->libelle()} validé le ".$tri->valide_le->format('d/m/Y').' par '.$tri->validePar?->name.'.' : 'Plan en préparation (non validé).');
    }

    /** Export du plan sur 3 ans, présentation du fichier de l'INPS. */
    public function exportTriennal(PlanTriennal $plan, string $format, ExportService $export, PlanExportService $plans): Response
    {
        $actions = $this->actionsDuPlan($plan);
        Audit::enregistrer('export.plan', 'plan', "Export du plan triennal {$plan->libelle()} ($format)");
        if ($format === 'pdf') {
            return $export->pdf('pdf.plan-triennal', ['plan' => $plan->load('validePar'), 'actions' => $actions, 'totaux' => $this->service->totaux($plan, $actions)],
                'plan-triennal-'.$plan->libelle(), 'landscape');
        }

        return $plans->excel($plan->load('validePar'), $actions);
    }

    /** Import du fichier Excel : lecture, puis aperçu à confirmer (rien n'est enregistré avant la confirmation). */
    public function importer(Request $r, PlanImportService $import): RedirectResponse
    {
        $r->validate(['fichier' => ['required', 'file', 'max:10240', 'mimetypes:application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/zip,application/octet-stream']],
            ['fichier.mimetypes' => 'Choisissez un fichier Excel (.xlsx).'], ['fichier' => 'fichier']);
        if (strtolower($r->file('fichier')->getClientOriginalExtension()) !== 'xlsx') {
            return back()->withErrors(['fichier' => 'Choisissez un fichier Excel (.xlsx).']);
        }
        $lu = $import->lire($r->file('fichier')->getRealPath());
        $jeton = Str::random(32);
        Cache::put("plan-import.{$jeton}", ['utilisateur' => $r->user()->id, 'nom' => $r->file('fichier')->getClientOriginalName(), 'lu' => $lu], now()->addHour());

        return redirect()->route('plan.import.apercu', $jeton);
    }

    public function apercuImport(Request $r, string $jeton): View|RedirectResponse
    {
        $donnees = $this->importEnAttente($r, $jeton);
        $debut = $donnees['lu']['annees'][0];

        return view('plan.import', ['jeton' => $jeton, 'nom' => $donnees['nom'], 'lu' => $donnees['lu'],
            'existant' => PlanTriennal::where('annee_debut', $debut)->withCount('actions')->first()]);
    }

    public function confirmerImport(Request $r, string $jeton, PlanImportService $import): RedirectResponse
    {
        $donnees = $this->importEnAttente($r, $jeton);
        $plan = $import->importer($donnees['lu'], $r->user());
        Cache::forget("plan-import.{$jeton}");

        return redirect()->route('plan.triennal', $plan->annee_debut)->with('succes', count($donnees['lu']['actions'])." action(s) importée(s) dans le plan {$plan->libelle()}.");
    }

    /** Inscription d'une demande au plan depuis sa fiche (« Accepter et inscrire au plan »), avec son budget. */
    public function inscrireDemande(Request $r, BesoinFormation $besoin): RedirectResponse
    {
        $this->authorize('instruire', $besoin);
        $d = $r->validate(['annee' => ['required', 'integer', 'between:2000,2100'], 'periode' => ['required', Rule::in(array_keys(PlanLigne::PERIODES))],
            'partie' => ['required', Rule::in(array_keys(PlanAction::PARTIES))], 'mode_budget' => ['required', Rule::in(array_keys(PlanAction::MODES))],
            'valeur_budget' => ['required', 'integer', 'min:1'], 'commentaire' => ['nullable', 'string', 'max:1000']], [],
            ['periode' => 'période', 'valeur_budget' => 'budget']);
        $d[$d['mode_budget'] === 'par_agent' ? 'cout_par_agent' : 'montant'] = (int) $d['valeur_budget'];
        $this->service->inscrireDemande($besoin, (int) $d['annee'], $d, $r->user());

        return redirect()->route('plan.index', ['annee' => $d['annee']])->with('succes', "Demande {$besoin->reference} acceptée et inscrite au plan {$d['annee']}.");
    }

    private function importEnAttente(Request $r, string $jeton): array
    {
        $donnees = Cache::get("plan-import.{$jeton}");
        if (! $donnees || $donnees['utilisateur'] !== $r->user()->id) {
            throw new RegleMetierException('Cet import a expiré : déposez à nouveau le fichier.');
        }

        return $donnees;
    }

    private function donneesAction(Request $r, PlanTriennal $plan): array
    {
        $d = $r->validate([
            'partie' => ['required', Rule::in(array_keys(PlanAction::PARTIES))],
            'numero' => ['nullable', 'string', 'max:10'],
            'intitule' => ['required', 'string', 'max:500'],
            'objectif' => ['nullable', 'string', 'max:3000'],
            'duree_jours' => ['nullable', 'integer', 'min:1', 'max:365'],
            'direction_id' => ['nullable', 'integer', 'exists:directions,id'],
            'organisme_id' => ['nullable', 'integer', 'exists:organismes,id'],
            'mode_budget' => ['required', Rule::in(array_keys(PlanAction::MODES))],
            'cout_par_agent' => ['nullable', 'required_if:mode_budget,par_agent', 'integer', 'min:1'],
            'observations' => ['nullable', 'string', 'max:2000'],
            'annees' => ['nullable', 'array'],
            'annees.*.effectif' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'annees.*.periode' => ['nullable', Rule::in(array_keys(PlanLigne::PERIODES))],
            'annees.*.lieu' => ['nullable', 'string', 'max:100'],
            'annees.*.montant' => ['nullable', 'integer', 'min:1'],
        ], [], ['intitule' => 'action de formation', 'cout_par_agent' => 'coût par agent', 'duree_jours' => 'durée']);
        $d['type'] = $d['partie'] === 'A' ? 'interne' : 'externe';

        return $d;
    }

    private function actionsDuPlan(PlanTriennal $plan): Collection
    {
        return $plan->actions()->with(['direction', 'organisme', 'lignes' => fn ($q) => $q->with(['plan', 'action', 'besoin', 'formation.session'])])
            ->get()->sortBy(fn ($a) => sprintf('%s %05d %s', $a->partie, is_numeric($a->numero) ? (int) $a->numero : 99999, $a->id))->values();
    }

    private function listes(): array
    {
        return ['directions' => Direction::orderBy('nom')->get(['id', 'nom', 'sigle']),
            'organismes' => Organisme::where('actif', true)->orderBy('raison_sociale')->pluck('raison_sociale', 'id')];
    }

    /** Lignes visibles : toutes pour la RH ; pour un responsable de structure, celles de son service ou de ses demandes. */
    private function lignes(?PlanAnnuel $plan, Request $r): Collection
    {
        if (! $plan) {
            return collect();
        }
        $u = $r->user();
        $limite = ActionFormation::limiteAuPerimetre($u);
        $ordre = array_flip(array_keys(PlanLigne::PERIODES));

        // Responsable : les lignes de son service, ou de toute sa direction pour un compte de direction (26/11/2026)
        return $plan->lignes()->with(['service', 'organisme', 'besoin', 'action', 'formation.session'])
            ->when($limite, fn ($q) => $q->where(fn ($w) => $u->service_id
                ? $w->where('service_id', $u->service_id)->orWhereHas('besoin', fn ($b) => $b->dansStructureDe($u))
                : $w->whereIn('service_id', \App\Models\Service::where('direction_id', $u->direction_id ?? 0)->select('id'))->orWhereHas('besoin', fn ($b) => $b->dansStructureDe($u))))
            ->get()->sortBy(fn ($l) => sprintf('%02d %s %s', $ordre[$l->periode] ?? 99, $l->action?->partie, $l->intitule))->values();
    }

    private function annee(Request $r): int
    {
        $a = (int) ($r->validate(['annee' => ['nullable', 'integer', 'between:2000,2100']])['annee'] ?? 0);

        return $a ?: (int) now()->year;
    }

    private function annees(): array
    {
        return collect([now()->year, now()->year + 1])->merge(PlanAnnuel::pluck('annee'))->merge(AnneeReference::pluck('annee'))
            ->merge(PlanTriennal::get()->flatMap->annees())
            ->map(fn ($a) => (int) $a)->unique()->sortDesc()->values()->all();
    }
}
