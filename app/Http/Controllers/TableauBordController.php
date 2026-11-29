<?php

namespace App\Http\Controllers;

use App\Enums\StatutBesoin;
use App\Enums\StatutSession;
use App\Models\ActionFormation;
use App\Models\BesoinFormation;
use App\Models\Inscription;
use App\Models\SessionFormation;
use App\Models\Stage;
use App\Services\EvaluationService;
use App\Models\Direction;
use App\Models\Domaine;
use App\Models\Service;
use App\Services\IndicateurService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TableauBordController extends Controller
{
    /** Page d'accueil adaptée au profil connecté. */
    public function accueil(Request $r): RedirectResponse|View
    {
        $u = $r->user();
        if ($u->aPermission('tableau_bord.voir')) {
            return redirect()->route('tableau-bord');
        }
        if ($u->aPermission('besoins.voir_service') && $u->aUneStructure()) {
            return $this->accueilResponsable($u); // 29/11/2026
        }
        if ($u->aUneDesPermissions('besoins.voir_service', 'besoins.voir_tous')) {
            return redirect()->route('besoins.index');
        }
        if ($u->aPermission('espace.personnel')) {
            return redirect()->route('espace.index');
        }

        return view('accueil-sans-droit');
    }

    /**
     * Accueil du responsable de structure (29/11/2026) : ce qui l'attend (demandes à compléter, évaluations à 3–6 mois),
     * ses demandes, les prochaines formations de ses agents et les immersions accueillies dans sa structure.
     * Tout est limité à sa structure : son service, ou toute sa direction pour un compte de direction.
     */
    private function accueilResponsable(\App\Models\User $u): View
    {
        $annee = (int) now()->year;
        $demandes = BesoinFormation::visiblesPar($u);
        $parStatut = (clone $demandes)->selectRaw('statut, count(*) n')->groupBy('statut')->pluck('n', 'statut');
        $aCompleter = (clone $demandes)->where('statut', StatutBesoin::ACompleter->value)->latest('id')->limit(5)->get();

        // Évaluations à 3–6 mois : formations dont la date est atteinte et dont des agents restent à évaluer
        $evaluations = $u->aPermission('evaluations.froid')
            ? app(EvaluationService::class)->inscriptionsFroid($u)->get()->groupBy('session_id')
                ->map(fn ($ins) => (object) ['s' => $ins->first()->session, 'restants' => $ins->filter(fn ($i) => ! $i->evaluationsImpact->first()?->resultat_atteint)->count()])
                ->filter(fn ($x) => $x->restants > 0 && $x->s->dateEvaluationFroid() && today()->gte($x->s->dateEvaluationFroid()))->values()
            : collect();

        // Prochaines formations où des agents de sa structure sont inscrits
        $agentsStructure = fn ($a) => $a->dansStructureDe($u);
        $prochaines = SessionFormation::query()->with('action')
            ->whereIn('statut', [StatutSession::Planifiee->value, StatutSession::Confirmee->value, StatutSession::EnCours->value])
            ->whereDate('date_fin', '>=', today())
            ->whereHas('inscriptions', fn ($i) => $i->whereIn('statut', SessionFormation::STATUTS_OCCUPANT_PLACE)->whereHas('agent', $agentsStructure))
            ->withCount(['inscriptions as mes_agents' => fn ($i) => $i->whereIn('statut', SessionFormation::STATUTS_OCCUPANT_PLACE)->whereHas('agent', $agentsStructure)])
            ->orderBy('date_debut')->limit(6)->get();

        $formes = Inscription::query()->where('resultat', 'achevee')->whereHas('agent', $agentsStructure)
            ->whereHas('session', fn ($s) => $s->whereYear('date_fin', $annee))->distinct()->count('agent_id');

        // Immersions accueillies dans sa structure, en cours ou à venir
        $immersions = Stage::query()->where('type', Stage::IMMERSION)->where('statut', 'acceptee')->whereDate('date_fin', '>=', today())
            ->whereHas('affectations', fn ($a) => $u->service_id
                ? $a->where('service_id', $u->service_id)
                : $a->where(fn ($w) => $w->where('direction_id', $u->direction_id)->orWhereIn('service_id', \App\Models\Service::where('direction_id', $u->direction_id)->select('id'))))
            ->with('affectations.service', 'affectations.direction')->orderBy('date_debut')->limit(6)->get();

        return view('accueil.responsable', [
            'u' => $u, 'annee' => $annee, 'parStatut' => $parStatut, 'aCompleter' => $aCompleter, 'evaluations' => $evaluations,
            'prochaines' => $prochaines, 'formes' => $formes, 'immersions' => $immersions,
        ]);
    }

    public function index(Request $r, IndicateurService $ind): View
    {
        $f = $this->filtres($r);
        $f['annee'] ??= (int) now()->year;

        return view('tableau-bord.index', [
            'f' => $f,
            'k' => $ind->tableauDeBord($f),
            'mois' => $ind->parMois($f),
            'resume' => $ind->resume($f),
            'precedent' => $ind->resume(['annee' => $f['annee'] - 1] + $f),
            'comparatif' => $ind->comparatifAnnuel(),
            'autres' => $ind->autresActivites((int) $f['annee'], $r->user()), // 29/11/2026
            'annees' => ActionFormation::select('annee')->distinct()->orderByDesc('annee')->pluck('annee')->push((int) now()->year)->unique()->sortDesc()->values(),
            'directions' => Direction::actives()->get(),
            'services' => Service::actifs()->get(),
            'domaines' => Domaine::actifs()->get(),
        ]);
    }
}
