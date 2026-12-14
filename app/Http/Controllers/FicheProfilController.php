<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\Direction;
use App\Models\FicheProfil;
use App\Models\Service;
use App\Services\Audit;
use App\Services\ExportService;
use App\Services\FicheProfilService;
use App\Support\Personnalisation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Fiche individuelle de profil professionnel (14/12/2026), à la place du formulaire Google de la DRH.
 *  - l'agent la remplit dans « Mon espace » (droit espace.personnel) ;
 *  - la RH (profils.gerer) voit toutes les fiches, vérifie les diplômes, renvoie ou exporte ;
 *  - le responsable de structure (agents.voir_service) voit celles de ses agents, en lecture seule.
 */
class FicheProfilController extends Controller
{
    /** Lignes vides proposées en plus des lignes déjà remplies, et nombre minimal de lignes par liste. */
    public const LIGNES_EN_PLUS = 1;

    public const LIGNES_MIN = ['diplomes' => 3, 'competences' => 4];

    public function __construct(private FicheProfilService $fiches) {}

    /** L'agent : sa fiche, en saisie. */
    public function monProfil(Request $r): View
    {
        $agent = $r->user()->agent;
        abort_unless($agent, 404);
        $fiche = FicheProfil::where('agent_id', $agent->id)->first() ?? new FicheProfil(['diplomes' => [], 'competences' => [], 'besoins' => []]);

        return view('profils.saisie', compact('agent', 'fiche'));
    }

    public function enregistrer(Request $r): RedirectResponse
    {
        $agent = $r->user()->agent;
        abort_unless($agent, 404);
        $d = $r->validate([
            'localite' => ['nullable', 'string', 'max:120'], 'categorie_grade' => ['nullable', 'string', 'max:120'], 'parcours' => ['nullable', 'string', 'max:5000'],
            'diplomes' => ['nullable', 'array', 'max:20'], 'competences' => ['nullable', 'array', 'max:30'], 'besoins' => ['nullable', 'array', 'max:'.FicheProfil::BESOINS_MAX],
            'diplomes.*' => ['array'], 'competences.*' => ['array'], 'besoins.*' => ['array'],
            'diplomes.*.intitule' => ['nullable', 'string', 'max:190'], 'diplomes.*.annee' => ['nullable', 'string', 'max:4'],
            'diplomes.*.niveau' => ['nullable', 'in:'.implode(',', array_keys(FicheProfil::NIVEAUX_DIPLOME))],
            'diplomes.*.reconnaissance' => ['nullable', 'in:'.implode(',', array_keys(FicheProfil::RECONNAISSANCES))],
            'competences.*.competence' => ['nullable', 'string', 'max:190'],
            'competences.*.niveau' => ['nullable', 'in:'.implode(',', array_keys(FicheProfil::NIVEAUX_COMPETENCE))],
            'besoins.*.competence' => ['nullable', 'string', 'max:190'],
            'confirmation' => ['nullable', 'boolean'],
            'action' => ['required', 'in:brouillon,envoyer'],
        ]);
        $envoyer = $d['action'] === 'envoyer';
        $this->fiches->enregistrer($agent, $d, $envoyer, $r->user());

        return redirect()->route('espace.profil')->with('succes', $envoyer
            ? 'Votre fiche a été envoyée à la DRH. Vous serez prévenu quand elle sera vérifiée.'
            : 'Brouillon enregistré. Pensez à envoyer votre fiche à la DRH quand elle est complète.');
    }

    /** RH et responsables : liste des agents et de l'état de leur fiche. */
    public function index(Request $r): View
    {
        $u = $r->user();
        $f = $r->validate(['q' => ['nullable', 'string', 'max:100'], 'etat' => ['nullable', 'in:non_remplie,'.implode(',', array_keys(FicheProfil::STATUTS))],
            'direction_id' => ['nullable', 'integer'], 'service_id' => ['nullable', 'integer'], 'competence' => ['nullable', 'string', 'max:100']]);
        $base = $this->agentsVisibles($r);
        $compteurs = ['non_remplie' => (clone $base)->doesntHave('ficheProfil')->count()];
        foreach (array_keys(FicheProfil::STATUTS) as $s) {
            $compteurs[$s] = (clone $base)->whereHas('ficheProfil', fn ($q) => $q->where('statut', $s))->count();
        }
        $agents = $this->filtrer($base, $f)->with(['ficheProfil', 'service', 'direction'])
            ->orderByRaw("CASE (SELECT statut FROM fiches_profil WHERE fiches_profil.agent_id = agents.id) WHEN 'envoyee' THEN 0 WHEN 'a_corriger' THEN 1 WHEN 'brouillon' THEN 2 WHEN 'verifiee' THEN 3 ELSE 4 END")
            ->orderBy('nom')->orderBy('prenom')->paginate(25)->withQueryString();
        $directions = Direction::actives()->orderBy('nom')->get();
        $services = Service::actifs()->with('direction')->orderBy('nom')->get();

        return view('profils.index', compact('agents', 'compteurs', 'f', 'directions', 'services'));
    }

    public function show(Request $r, Agent $agent): View
    {
        $this->autoriser($r, $agent);
        $fiche = $agent->ficheProfil;

        return view('profils.show', compact('agent', 'fiche'));
    }

    public function verifier(Request $r, Agent $agent): RedirectResponse
    {
        $fiche = $agent->ficheProfil;
        abort_unless($fiche, 404);
        $this->fiches->verifier($fiche, $r->user());

        return redirect()->route('profils.show', $agent)->with('succes', 'Fiche vérifiée. L\'agent est prévenu.');
    }

    public function renvoyer(Request $r, Agent $agent): RedirectResponse
    {
        $fiche = $agent->ficheProfil;
        abort_unless($fiche, 404);
        $d = $r->validate(['commentaire' => ['required', 'string', 'max:2000']], ['commentaire.required' => 'Expliquez à l\'agent ce qu\'il doit corriger.']);
        $this->fiches->renvoyer($fiche, $d['commentaire'], $r->user());

        return redirect()->route('profils.show', $agent)->with('succes', 'Fiche renvoyée à l\'agent avec votre commentaire.');
    }

    /** Export Excel des fiches (filtres de la liste), une ligne par agent ayant une fiche. */
    public function export(Request $r, ExportService $export): StreamedResponse
    {
        $f = $r->validate(['q' => ['nullable', 'string', 'max:100'], 'etat' => ['nullable', 'string', 'max:20'],
            'direction_id' => ['nullable', 'integer'], 'service_id' => ['nullable', 'integer'], 'competence' => ['nullable', 'string', 'max:100']]);
        if (($f['etat'] ?? null) === 'non_remplie') {
            unset($f['etat']);
        }
        $agents = $this->filtrer($this->agentsVisibles($r)->has('ficheProfil'), $f)->with(['ficheProfil', 'service', 'direction'])->orderBy('nom')->orderBy('prenom')->get();
        $joindre = fn (array $lignes, callable $f) => implode("\n", array_map($f, $lignes));
        $lignes = $agents->map(function ($a) use ($joindre) {
            $p = $a->ficheProfil;

            return [$a->matricule, $a->nom, $a->prenom, $a->direction?->nom, $a->service?->nom, $a->fonction, $p->localite, $p->categorie_grade,
                $p->libelleStatut(), $p->envoyee_le?->format('d/m/Y'),
                $joindre($p->lignes('diplomes'), fn ($d) => ($d['intitule'] ?? '').' — '.(FicheProfil::NIVEAUX_DIPLOME[$d['niveau'] ?? ''] ?? ($d['niveau'] ?? '?')).' — '.($d['annee'] ?? '?')
                    .' — reconnu INPS : '.(FicheProfil::RECONNAISSANCES[$d['reconnaissance'] ?? ''] ?? '?')),
                $joindre($p->lignes('competences'), fn ($c) => ($c['competence'] ?? '').' ('.(FicheProfil::NIVEAUX_COMPETENCE[$c['niveau'] ?? ''] ?? '?').')'),
                $joindre($p->lignes('besoins'), fn ($b) => $b['competence'] ?? ''),
                $p->parcours,
            ];
        })->all();
        Audit::enregistrer('export.profils', null, 'Export Excel de '.count($lignes).' fiche(s) de profil');

        return $export->excel('Fiches de profil professionnel', ['Matricule', 'Nom', 'Prénoms', 'Direction', 'Service', 'Fonction', 'Localité', 'Catégorie et grade',
            'État', 'Envoyée le', 'Diplômes', 'Compétences', 'Formations souhaitées (par priorité)', 'Parcours professionnel'], $lignes, 'fiches-profil-'.now()->format('Ymd'));
    }

    /** Agents actifs que le compte peut voir : tous avec profils.gerer, sinon ceux de sa structure. */
    private function agentsVisibles(Request $r): Builder
    {
        $u = $r->user();
        $q = Agent::query()->where('actif', true);

        return $u->aPermission('profils.gerer') ? $q : $q->visiblesPar($u);
    }

    private function filtrer(Builder $q, array $f): Builder
    {
        return $q->recherche($f['q'] ?? null)
            ->when($f['direction_id'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('direction_id', $v)->orWhereIn('service_id', Service::where('direction_id', $v)->select('id'))))
            ->when($f['service_id'] ?? null, fn ($q, $v) => $q->where('service_id', $v))
            ->when($f['etat'] ?? null, fn ($q, $v) => $v === 'non_remplie' ? $q->doesntHave('ficheProfil') : $q->whereHas('ficheProfil', fn ($w) => $w->where('statut', $v)))
            ->when($f['competence'] ?? null, fn ($q, $v) => $q->whereHas('ficheProfil', fn ($w) => $w->whereRaw('LOWER(CAST(competences AS CHAR)) LIKE ?', ['%'.mb_strtolower(addcslashes($v, '%_\\')).'%'])));
    }

    private function autoriser(Request $r, Agent $agent): void
    {
        $u = $r->user();
        abort_unless($u->aPermission('profils.gerer') || Agent::visiblesPar($u)->whereKey($agent->id)->exists(), 403);
    }

    /** Libellé du menu, pour le titre des pages. */
    public static function titre(): string
    {
        return Personnalisation::libelleMenu('profils');
    }
}
