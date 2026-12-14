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
    public const LIGNES_EN_PLUS = 2;

    public const LIGNES_MIN = ['reconnu' => 2, 'autre' => 2, 'experiences' => 3, 'formations' => 3, 'competences' => 4, 'besoins' => 3];

    public function __construct(private FicheProfilService $fiches) {}

    /** L'agent : sa fiche, en saisie. */
    public function monProfil(Request $r): View
    {
        $agent = $r->user()->agent;
        abort_unless($agent, 404);
        $fiche = FicheProfil::where('agent_id', $agent->id)->first() ?? new FicheProfil(['diplomes' => [], 'experiences' => [], 'formations' => [], 'competences' => [], 'besoins' => []]);
        $formationsInps = $agent->inscriptions()->where('resultat', 'achevee')->with('session.action')->get()
            ->sortByDesc(fn ($i) => $i->session->date_debut);

        return view('profils.saisie', compact('agent', 'fiche', 'formationsInps'));
    }

    public function enregistrer(Request $r): RedirectResponse
    {
        $agent = $r->user()->agent;
        abort_unless($agent, 404);
        $d = $r->validate([
            'localite' => ['nullable', 'string', 'max:120'], 'service_division' => ['nullable', 'string', 'max:190'],
            'categorie_grade' => ['nullable', 'string', 'max:120'], 'contact' => ['nullable', 'string', 'max:190'],
            'date_entree_inps' => ['nullable', 'date', 'before_or_equal:today'], 'date_prise_fonction' => ['nullable', 'date', 'before_or_equal:today'],
            'diplomes' => ['nullable', 'array', 'max:30'], 'experiences' => ['nullable', 'array', 'max:30'], 'formations' => ['nullable', 'array', 'max:40'],
            'competences' => ['nullable', 'array', 'max:40'], 'besoins' => ['nullable', 'array', 'max:20'],
            'diplomes.*' => ['array'], 'experiences.*' => ['array'], 'formations.*' => ['array'], 'competences.*' => ['array'], 'besoins.*' => ['array'],
            'diplomes.*.rubrique' => ['nullable', 'in:'.implode(',', array_keys(FicheProfil::RUBRIQUES))],
            'diplomes.*.situation' => ['nullable', 'in:'.implode(',', array_keys(FicheProfil::SITUATIONS))],
            'competences.*.type' => ['nullable', 'in:'.implode(',', array_keys(FicheProfil::TYPES_COMPETENCE))],
            'competences.*.niveau' => ['nullable', 'in:'.implode(',', array_keys(FicheProfil::NIVEAUX_COMPETENCE))],
            'formations.*.attestation' => ['nullable', 'in:oui,non'],
            'diplomes.*.*' => ['nullable', 'string', 'max:2000'], 'experiences.*.*' => ['nullable', 'string', 'max:2000'], 'formations.*.*' => ['nullable', 'string', 'max:2000'],
            'competences.*.*' => ['nullable', 'string', 'max:2000'], 'besoins.*.*' => ['nullable', 'string', 'max:2000'],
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
        $formationsInps = $agent->inscriptions()->where('resultat', 'achevee')->with('session.action')->get()
            ->sortByDesc(fn ($i) => $i->session->date_debut);

        return view('profils.show', compact('agent', 'fiche', 'formationsInps'));
    }

    public function verifier(Request $r, Agent $agent): RedirectResponse
    {
        $fiche = $agent->ficheProfil;
        abort_unless($fiche, 404);
        $d = $r->validate(['avis' => ['nullable', 'array'], 'avis.*' => ['nullable', 'in:'.implode(',', array_keys(FicheProfil::AVIS))]]);
        $this->fiches->verifier($fiche, $d['avis'] ?? [], $r->user());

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
        $diplome = fn ($d) => trim(($d['intitule'] ?? '').' — '.implode(', ', array_filter([$d['niveau'] ?? null, $d['specialite'] ?? null, $d['etablissement'] ?? null, $d['pays'] ?? null, $d['annee'] ?? null]))
            .(! empty($d['reference']) ? ' — réf. '.$d['reference'] : '').(! empty($d['situation']) ? ' — '.(FicheProfil::SITUATIONS[$d['situation']] ?? '') : '')
            .(! empty($d['avis']) ? ' — avis DRH : '.FicheProfil::AVIS[$d['avis']] : ''));
        $lignes = $agents->map(function ($a) use ($joindre, $diplome) {
            $p = $a->ficheProfil;

            return [$a->matricule, $a->nom, $a->prenom, $a->direction?->nom, $a->service?->nom ?? $p->service_division, $a->fonction, $p->localite, $p->categorie_grade,
                $p->date_entree_inps?->format('d/m/Y'), $p->date_prise_fonction?->format('d/m/Y'), $p->contact, $p->libelleStatut(), $p->envoyee_le?->format('d/m/Y'),
                $joindre(array_values($p->diplomesDe('reconnu')), $diplome), $joindre(array_values($p->diplomesDe('autre')), $diplome),
                $joindre($p->lignes('experiences'), fn ($e) => implode(' — ', array_filter([$e['periode'] ?? null, $e['organisme'] ?? null, $e['poste'] ?? null, $e['missions'] ?? null]))),
                $joindre($p->lignes('formations'), fn ($e) => implode(' — ', array_filter([$e['intitule'] ?? null, $e['organisme'] ?? null, $e['annee'] ?? null, $e['duree'] ?? null, ($e['attestation'] ?? null) === 'oui' ? 'attestation obtenue' : null]))),
                $joindre($p->lignes('competences'), fn ($e) => ($e['competence'] ?? '').' ('.(FicheProfil::NIVEAUX_COMPETENCE[$e['niveau'] ?? ''] ?? '?').')'.(! empty($e['exemple']) ? ' — '.$e['exemple'] : '')),
                $joindre($p->lignes('besoins'), fn ($e) => ($e['competence'] ?? '').(! empty($e['tache']) ? ' — '.$e['tache'] : '')),
            ];
        })->all();
        Audit::enregistrer('export.profils', null, 'Export Excel de '.count($lignes).' fiche(s) de profil');

        return $export->excel('Fiches de profil professionnel', ['Matricule', 'Nom', 'Prénoms', 'Direction', 'Service', 'Fonction', 'Localité', 'Catégorie et grade',
            'Entrée à l\'INPS', 'Prise de fonction', 'Contact', 'État', 'Envoyée le', 'Diplômes reconnus', 'Autres diplômes', 'Parcours professionnel',
            'Formations continues', 'Compétences', 'Besoins de formation (par priorité)'], $lignes, 'fiches-profil-'.now()->format('Ymd'));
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
