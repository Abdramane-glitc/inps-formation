<?php

namespace App\Http\Controllers;

use App\Enums\StatutSession;
use App\Http\Requests\FormationRequest;
use App\Models\ActionFormation;
use App\Models\Agent;
use App\Models\Attestation;
use App\Models\Direction;
use App\Models\Domaine;
use App\Models\Formateur;
use App\Models\Inscription;
use App\Models\Nomenclature;
use App\Models\Organisme;
use App\Models\Service;
use App\Models\SessionFormation;
use App\Services\ActionService;
use App\Services\ConvocationService;
use App\Services\EvaluationService;
use App\Services\InscriptionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Formations — parcours en trois étapes (1.5.0) : la formation, ses participants, les attestations.
 * Un seul écran réunit ce qui est enseigné (action), la période (session unique),
 * les participants (avec « a suivi la formation »), les attestations et les documents.
 */
class FormationController extends Controller
{
    public function __construct(private ActionService $actions) {}

    public function index(Request $r): View
    {
        $f = $r->validate(['annee' => ['nullable', 'integer'], 'statut' => ['nullable', Rule::in(array_merge(array_column(StatutSession::cases(), 'value'), ['a_terminer']))], 'type' => ['nullable', 'in:interne,externe'],
            'domaine_id' => ['nullable', 'integer'], 'q' => ['nullable', 'string', 'max:100'], 'historique' => ['nullable', 'in:0,1']]);
        $limite = ActionFormation::limiteAuPerimetre($r->user());
        $formations = ActionFormation::visiblesPar($r->user())->with(['domaine', 'organisme', 'besoin.service', 'besoin.direction', 'session' => fn ($q) => $q->withCount(['inscriptions as occupees' => fn ($i) => $i->whereIn('statut', SessionFormation::STATUTS_OCCUPANT_PLACE)
            ->when($limite, fn ($w) => $w->whereHas('agent', fn ($a) => $a->duServiceOuDeLaDirectionDe($r->user())))])])
            ->when($f['annee'] ?? null, fn ($q, $v) => $q->where('annee', $v))
            ->when($f['statut'] ?? null, fn ($q, $v) => $q->whereHas('sessions', fn ($s) => $v === 'a_terminer'
                ? $s->where('statut', StatutSession::Planifiee->value)->whereDate('date_fin', '<', today())
                : $s->where('statut', $v)))
            ->when($f['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($f['domaine_id'] ?? null, fn ($q, $v) => $q->where('domaine_id', $v))
            ->when(isset($f['historique']), fn ($q) => $q->where('historique_importe', $f['historique'] === '1'))
            ->when($f['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('intitule', 'like', '%'.addcslashes($v, '%_').'%')->orWhere('reference', 'like', '%'.addcslashes($v, '%_').'%')))
            ->tap(fn ($q) => $this->classerParDate($q))->paginate(25)->withQueryString();

        return view('formations.index', ['formations' => $formations, 'f' => $f, 'limite' => $limite, 'domaines' => Domaine::actifs()->get(),
            'annees' => ActionFormation::select('annee')->distinct()->orderByDesc('annee')->pluck('annee')]);
    }

    /**
     * Ordre de la liste (30/11/2026), selon les dates de la formation et non plus sa date de création :
     * 1. à terminer (date passée, pas encore marquée terminée) ; 2. en cours et à venir, la plus proche d'abord ;
     * 3. dates à fixer ; 4. terminées ou annulées, la plus récente d'abord.
     */
    private function classerParDate(Builder $q): void
    {
        $premiere = fn (string $col) => SessionFormation::query()->select($col)->whereColumn('action_id', 'actions_formation.id')->orderBy('date_debut')->limit(1);
        $q->addSelect(['tri_debut' => $premiere('date_debut'), 'tri_fin' => $premiere('date_fin'), 'tri_statut' => $premiere('statut')]);
        $finis = "('".StatutSession::Terminee->value."','".StatutSession::Annulee->value."')";
        $q->orderByRaw("CASE WHEN tri_debut IS NULL THEN 3 WHEN tri_statut IN $finis THEN 4 WHEN tri_fin < ? THEN 1 ELSE 2 END", [today()->toDateString()])
            ->orderByRaw("CASE WHEN tri_statut IN $finis THEN NULL ELSE tri_debut END ASC")
            ->orderByDesc('tri_debut')->orderByDesc('actions_formation.id');
    }

    /** Nouvelle formation directe (sans demande), éventuellement sur le modèle d'une autre formation (?modele=). */
    public function create(Request $r): View
    {
        $formation = new ActionFormation(['type' => 'interne', 'modalite' => 'presentiel']);
        $session = new SessionFormation;
        if ($r->filled('modele')) {
            $modele = ActionFormation::with('session')->findOrFail((int) $r->query('modele'));
            $formation->fill($modele->only(ActionService::CHAMPS_ACTION));
            if ($modele->session) {
                $session->fill($modele->session->only(['heure_debut', 'heure_fin', 'duree_heures', 'lieu']));
                $session->setRelation('formateurs', $modele->session->formateurs);
            }
        }

        return view('formations.form', ['formation' => $formation, 'session' => $session] + $this->listes());
    }

    public function store(FormationRequest $r): RedirectResponse
    {
        $a = $this->actions->creerFormation($r->validated(), $r->user());

        return redirect()->route('formations.show', $a)->with('succes', 'Formation créée. Étape suivante : ajouter les participants.');
    }

    public function show(Request $r, ActionFormation $formation): View
    {
        $u = $r->user();
        abort_unless($formation->estVisiblePar($u), 403);
        $limite = ActionFormation::limiteAuPerimetre($u);
        $formation->load(['domaine', 'organisme', 'besoin.service', 'besoin.direction', 'documents.categorie', 'ressources.type', 'ressources.document', 'session.formateurs.organisme', 'session.documents.categorie']);
        $s = $formation->session;
        $participants = collect();
        $agentsDisponibles = collect();
        $servicesAjout = collect();
        $directionsAjout = collect();
        if ($s) {
            // Regroupés par service ; un responsable de structure ne voit que les participants de son service
            $participants = $s->participantsActifs()->with(['agent.service', 'attestation'])
                ->when($limite, fn ($q) => $q->whereHas('agent', fn ($a) => $a->duServiceOuDeLaDirectionDe($u)))->get()
                ->sortBy(fn ($i) => ($i->agent->service?->nom ?? '~').' '.$i->agent->nom.' '.$i->agent->prenom)->values();
            if ($u->aPermission('inscriptions.gerer') && ! in_array($s->statut, [StatutSession::Terminee, StatutSession::Annulee], true)) {
                // 29/10/2026 : au-delà de LISTE_MAX agents, recherche dans tout le personnel (route agents.choisir) au lieu de la liste complète
                $dispo = fn () => Agent::where('actif', true)->whereNotIn('id', $s->participantsActifs()->pluck('agent_id'));
                $agentsDisponibles = $dispo()->count() <= BesoinController::LISTE_MAX
                    ? $dispo()->with(['service', 'direction'])->orderBy('nom')->orderBy('prenom')->get(['id', 'matricule', 'nom', 'prenom', 'service_id', 'direction_id']) : null;
                // 29/11/2026 : « Ou ajouter toute une structure » : directions entières (agents avec ou sans service) et services
                $servicesAjout = Service::actifs()->withCount(['agents' => fn ($q) => $q->where('actif', true)])->with('direction')->get()
                    ->where('agents_count', '>', 0)->sortBy(fn ($sv) => ($sv->direction?->sigle ?: $sv->direction?->nom).' '.$sv->nom)->values();
                $directionsAjout = Direction::actives()->get()
                    ->each(fn ($dir) => $dir->setAttribute('agents_count', $this->agentsDeDirection($dir->id)->count()))
                    ->where('agents_count', '>', 0)->values();
            }
        }

        // Agents de la demande qui ne sont pas (ou plus) participants, avec la raison
        $nonInscrits = collect();
        if ($s && $formation->besoin && $u->aPermission('inscriptions.gerer')) {
            $inscrits = $s->participantsActifs()->pluck('agent_id');
            $nonInscrits = $formation->besoin->agents()->with('service')->whereNotIn('agents.id', $inscrits)->orderBy('nom')->get()
                ->when($limite, fn ($c) => $u->service_id ? $c->where('service_id', $u->service_id) : $c->filter(fn ($ag) => $ag->estDansStructureDe($u)))
                ->map(fn ($ag) => ['agent' => $ag, 'raison' => $this->raisonNonInscrit($ag, $s)]);
        }

        // Après la formation (1.9.0) : évaluations, rapport de réalisation, attestations des formateurs externes
        $apres = null;
        if ($s && $s->statut === StatutSession::Terminee) {
            $ev = app(EvaluationService::class);
            $apres = ['chaud' => $ev->syntheseChaud($s), 'froid' => $ev->syntheseFroid($s),
                'attestationsIntervenants' => $s->attestationsIntervenants()->get()->keyBy('formateur_id')];
        }

        return view('formations.show', ['a' => $formation, 's' => $s, 'participants' => $participants, 'limite' => $limite, 'nonInscrits' => $nonInscrits, 'agentsDisponibles' => $agentsDisponibles, 'servicesAjout' => $servicesAjout, 'directionsAjout' => $directionsAjout,
            'categoriesDoc' => Nomenclature::deType('categorie_document')->get(), 'apres' => $apres,
            'impressions' => $u->aPermission('attestations.emettre') ? Attestation::impressions($participants->pluck('attestation.id')) : [],
            'convocation' => $s ? app(ConvocationService::class)->etat($s) : null]);
    }

    private function raisonNonInscrit(Agent $ag, SessionFormation $s): string
    {
        if (! $ag->actif) {
            return 'agent inactif';
        }
        if ($s->inscriptions()->where('agent_id', $ag->id)->where('statut', 'desiste')->exists()) {
            return 'retiré de la formation';
        }
        if ($code = app(InscriptionService::class)->chevauchement($ag->id, $s)) {
            $autre = SessionFormation::with('action')->where('code', $code)->first();

            return 'déjà inscrit à « '.($autre?->action?->intitule ?? $code).' » ('.$code.') sur des dates qui se chevauchent';
        }

        return 'non inscrit';
    }

    /** Étape « Participants » : ajout d'agents (sélection individuelle, tout un service ou toute une direction). */
    public function ajouterParticipants(Request $r, ActionFormation $formation, InscriptionService $inscriptions): RedirectResponse
    {
        $d = $r->validate(['agents' => ['nullable', 'array', 'max:2000'], 'agents.*' => ['integer', 'exists:agents,id'],
            'service_id' => ['nullable', 'integer', 'exists:services,id'],
            'structure' => ['nullable', 'string', 'regex:/^(direction|service):[0-9]+$/']]);
        $ids = $d['agents'] ?? [];
        // « structure » (29/11/2026) : « direction:ID » = tous les agents actifs de la direction, avec ou sans service ;
        // « service:ID » = ceux du service. « service_id » reste accepté (ancien formulaire).
        [$genre, $sid] = ! empty($d['structure']) ? explode(':', $d['structure']) : (! empty($d['service_id']) ? ['service', $d['service_id']] : [null, null]);
        if ($genre === 'service') {
            abort_unless(Service::whereKey((int) $sid)->exists(), 422);
            $ids = array_merge($ids, Agent::where('service_id', (int) $sid)->where('actif', true)->pluck('id')->all());
        } elseif ($genre === 'direction') {
            abort_unless(Direction::whereKey((int) $sid)->exists(), 422);
            $ids = array_merge($ids, $this->agentsDeDirection((int) $sid)->pluck('id')->all());
        }
        if ($ids === []) {
            return back()->with('erreur', 'Choisissez au moins un agent, un service ou une direction.');
        }
        $s = $formation->session()->firstOrFail();
        $res = $inscriptions->inscrire($s, $ids, $r->user());
        $msg = count($res['inscrits']).' participant(s) ajouté(s).';
        // Formation déjà convoquée (28/10/2026) : les nouveaux participants reçoivent aussitôt leur convocation
        // (sauf si une convocation rectificative est en attente : la RH l'envoie alors à tous, depuis la fiche)
        $conv = app(ConvocationService::class);
        $s->refresh();
        if ($res['inscrits'] && $s->convoquee_le && ! $conv->etat($s)['a_reconvoquer'] && ($texte = $conv->convoquerAussitot($s, $r->user(), true))) {
            $msg .= ' '.$texte;
        }

        return back()->with('succes', $msg)->with('avertissements', $res['refus']);
    }

    /** Agents actifs d'une direction : rattachés à la direction (même sans service) ou à l'un de ses services. */
    private function agentsDeDirection(int $directionId): Builder
    {
        return Agent::where('actif', true)->where(fn ($q) => $q->where('direction_id', $directionId)
            ->orWhereIn('service_id', Service::where('direction_id', $directionId)->select('id')));
    }

    public function retirerParticipant(Request $r, Inscription $inscription, InscriptionService $inscriptions): RedirectResponse
    {
        $inscriptions->retirer($inscription, $r->user());

        return back()->with('succes', "{$inscription->agent->nom_complet} est retiré(e) de la formation.");
    }

    /** Étape de fin : la RH coche les participants qui ont suivi la formation. */
    public function terminer(Request $r, ActionFormation $formation): RedirectResponse
    {
        $d = $r->validate(['suivi' => ['nullable', 'array'], 'suivi.*' => ['integer']]);
        $s = $formation->session()->firstOrFail();
        $correction = $s->statut === StatutSession::Terminee;
        $this->actions->terminer($s, $d['suivi'] ?? [], $r->user());

        return back()->with('succes', $correction ? 'Suivi corrigé.' : 'Formation terminée. Étape suivante : émettre les attestations.');
    }

    public function edit(ActionFormation $formation): View
    {
        $formation->load(['session', 'besoin']);

        return view('formations.form', ['formation' => $formation, 'session' => $formation->session ?? new SessionFormation] + $this->listes());
    }

    public function update(FormationRequest $r, ActionFormation $formation): RedirectResponse
    {
        $d = $r->validated();
        $this->actions->modifierFormation($formation, $d, $r->user(), mb_substr((string) ($d['motif'] ?? ''), 0, 500) ?: null);

        return redirect()->route('formations.show', $formation)->with('succes', 'Formation mise à jour.');
    }

    private function listes(): array
    {
        return ['domaines' => Domaine::actifs()->get(), 'organismes' => Organisme::where('actif', true)->orderBy('raison_sociale')->get(),
            'formateurs' => Formateur::with('organisme')->where('actif', true)->orderBy('type')->orderBy('nom')->get()];
    }
}
