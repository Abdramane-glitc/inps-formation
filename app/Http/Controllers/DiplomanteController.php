<?php

namespace App\Http\Controllers;

use App\Exceptions\RegleMetierException;
use App\Models\Agent;
use App\Models\Direction;
use App\Models\FormationDiplomante as D;
use App\Models\Nomenclature;
use App\Services\Audit;
use App\Services\DiplomanteExcelService;
use App\Services\DiplomanteImportService;
use App\Services\DocumentService;
use App\Services\GenerateurReference;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Formations diplômantes des agents (2.5.0) : saisie et suivi par la RH (permission diplomantes.gerer).
 * 27/11/2026 : champs du modèle de suivi de l'INPS (filière, dates, montants, progression, mention, autorisation),
 * synthèse en tête de liste, export Excel au format du modèle et import de ce même fichier (aperçu, puis confirmation).
 */
class DiplomanteController extends Controller
{
    public function index(Request $r): View
    {
        [$f, $q] = $this->requete($r);

        // Synthèse (27/11/2026) : mêmes indicateurs que l'onglet « Synthèse » du modèle, selon les filtres
        $totaux = (clone $q)->reorder()->toBase()->selectRaw('count(*) n, count(distinct agent_id) agents, sum(cout_total) cout, sum(prise_en_charge_inps) inps,
            sum(case when cout_total is null then 0 else greatest(cout_total - coalesce(prise_en_charge_inps, 0), 0) end) contribution')->first();

        return view('diplomantes.index', ['diplomantes' => $q->paginate(25)->withQueryString(), 'f' => $f,
            'directions' => Direction::orderBy('nom')->get(['id', 'nom']),
            'annees' => D::query()->distinct()->orderByDesc('annee_debut')->pluck('annee_debut'),
            'compte' => D::query()->selectRaw('situation, count(*) n')->groupBy('situation')->pluck('n', 'situation'),
            'totaux' => $totaux]);
    }

    /** Export au format du modèle de suivi de l'INPS (26 colonnes, onglet « Synthèse ») ; sert aussi de modèle d'import. */
    public function export(Request $r, DiplomanteExcelService $excel): Response
    {
        $lignes = $this->requete($r)[1]->with('agent.direction', 'agent.service')->get();
        Audit::enregistrer('export.diplomantes', 'diplomante', 'Export des formations diplômantes', ['lignes' => $lignes->count()]);

        return $excel->excel($lignes, 'suivi-formations-diplomantes-'.now()->format('Ymd'));
    }

    public function import(): View
    {
        return view('diplomantes.import', ['lu' => null]);
    }

    /** Import du fichier Excel : lecture, puis aperçu à confirmer (rien n'est enregistré avant la confirmation). */
    public function lireImport(Request $r, DiplomanteImportService $import): RedirectResponse
    {
        $r->validate(['fichier' => ['required', 'file', 'max:10240', 'mimetypes:application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/zip,application/octet-stream']],
            ['fichier.mimetypes' => 'Choisissez un fichier Excel (.xlsx).'], ['fichier' => 'fichier']);
        if (strtolower($r->file('fichier')->getClientOriginalExtension()) !== 'xlsx') {
            return back()->withErrors(['fichier' => 'Choisissez un fichier Excel (.xlsx).']);
        }
        $lu = $import->lire($r->file('fichier')->getRealPath());
        $jeton = Str::random(32);
        Cache::put("diplomantes-import.{$jeton}", ['utilisateur' => $r->user()->id, 'nom' => $r->file('fichier')->getClientOriginalName(), 'lu' => $lu], now()->addHour());

        return redirect()->route('diplomantes.import.apercu', $jeton);
    }

    public function apercuImport(Request $r, string $jeton): View
    {
        $donnees = $this->importEnAttente($r, $jeton);

        return view('diplomantes.import', ['jeton' => $jeton, 'nom' => $donnees['nom'], 'lu' => $donnees['lu']]);
    }

    public function confirmerImport(Request $r, string $jeton, DiplomanteImportService $import): RedirectResponse
    {
        $donnees = $this->importEnAttente($r, $jeton);
        $n = $import->importer($donnees['lu'], $r->user());
        Cache::forget("diplomantes-import.{$jeton}");

        return redirect()->route('diplomantes.index')->with('succes', "{$n} formation(s) diplômante(s) importée(s).");
    }

    private function importEnAttente(Request $r, string $jeton): array
    {
        $donnees = Cache::get("diplomantes-import.{$jeton}");
        if (! $donnees || $donnees['utilisateur'] !== $r->user()->id) {
            throw new RegleMetierException('Cet import a expiré : déposez à nouveau le fichier.');
        }

        return $donnees;
    }

    public function create(Request $r): View
    {
        $d = new D(['annee_debut' => (int) now()->format('Y') - (now()->month < 9 ? 1 : 0), 'situation' => 'en_cours', 'mode' => 'presentiel']);
        $d->agent_id = $r->integer('agent') ?: null;

        return view('diplomantes.form', ['d' => $d, 'agents' => $this->agents()]);
    }

    public function store(Request $r): RedirectResponse
    {
        $donnees = $this->donnees($r);
        $d = DB::transaction(function () use ($donnees, $r) {
            $d = new D($donnees);
            $d->reference = GenerateurReference::suivante('formations_diplomantes', 'reference', 'DIP', (int) $donnees['annee_debut']);
            $d->cree_par = $r->user()->id;
            $d->save();

            return $d;
        });
        Audit::enregistrer('diplomante.creation', $d, "Formation diplômante {$d->reference} : {$d->agent->nom_complet}, {$d->libelle('niveau')} {$d->intitule}");

        return redirect()->route('diplomantes.show', $d)->with('succes', 'Formation diplômante enregistrée. Vous pouvez y joindre les pièces (inscription, diplôme…).');
    }

    public function show(D $diplomante): View
    {
        return view('diplomantes.show', ['d' => $diplomante->load(['agent.direction', 'agent.service', 'createur', 'documents.categorie']),
            'categoriesDoc' => Nomenclature::deType('categorie_document')->get()]);
    }

    public function edit(D $diplomante): View
    {
        return view('diplomantes.form', ['d' => $diplomante, 'agents' => $this->agents($diplomante->agent_id)]);
    }

    public function update(Request $r, D $diplomante): RedirectResponse
    {
        $avant = $diplomante->situation;
        $diplomante->fill($this->donnees($r));
        $diplomante->modifie_par = $r->user()->id;
        $diplomante->save();
        Audit::enregistrer('diplomante.modification', $diplomante, "Formation diplômante {$diplomante->reference} modifiée"
            .($avant !== $diplomante->situation ? ' : '.D::SITUATIONS[$avant].' → '.$diplomante->libelle('situation') : ''));

        return redirect()->route('diplomantes.show', $diplomante)->with('succes', 'Formation diplômante mise à jour.');
    }

    public function destroy(D $diplomante, DocumentService $documents): RedirectResponse
    {
        DB::transaction(function () use ($diplomante, $documents) {
            foreach ($diplomante->documents as $doc) {
                $documents->retirer($doc);
            }
            $diplomante->delete();
        });
        Audit::enregistrer('diplomante.suppression', 'diplomante', "Suppression de la formation diplômante {$diplomante->reference} ({$diplomante->agent->matricule}, {$diplomante->libelle('niveau')} {$diplomante->intitule})");

        return redirect()->route('diplomantes.index')->with('succes', 'Formation diplômante supprimée.');
    }

    /** @return array{0:array, 1:Builder} */
    private function requete(Request $r): array
    {
        $f = array_filter($r->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'niveau' => ['nullable', Rule::in(array_keys(D::NIVEAUX))],
            'situation' => ['nullable', Rule::in(array_keys(D::SITUATIONS))],
            'prise_en_charge' => ['nullable', Rule::in(array_keys(D::PRISES_EN_CHARGE))],
            'annee' => ['nullable', 'integer', 'between:1980,2100'],
            'direction_id' => ['nullable', 'integer', 'exists:directions,id'],
        ]), fn ($v) => $v !== null && $v !== '');
        $like = fn ($v) => '%'.addcslashes($v, '%_\\').'%';
        $q = D::query()->with(['agent.direction', 'agent.service'])
            ->when($f['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('intitule', 'like', $like($v))->orWhere('etablissement', 'like', $like($v))
                ->orWhere('reference', 'like', $like($v))
                ->orWhereHas('agent', fn ($a) => $a->where('matricule', 'like', $like($v))->orWhere('nom', 'like', $like($v))->orWhere('prenom', 'like', $like($v)))))
            ->when($f['niveau'] ?? null, fn ($q, $v) => $q->where('niveau', $v))
            ->when($f['situation'] ?? null, fn ($q, $v) => $q->where('situation', $v))
            ->when($f['prise_en_charge'] ?? null, fn ($q, $v) => $q->where('prise_en_charge', $v))
            ->when($f['annee'] ?? null, fn ($q, $v) => $q->where('annee_debut', $v))
            ->when($f['direction_id'] ?? null, fn ($q, $v) => $q->whereHas('agent', fn ($a) => $a->where('direction_id', $v)))
            ->orderByDesc('annee_debut')->orderByDesc('id');

        return [$f, $q];
    }

    private function donnees(Request $r): array
    {
        $d = $r->validate([
            'agent_id' => ['required', 'integer', 'exists:agents,id'],
            'niveau' => ['required', Rule::in(array_keys(D::NIVEAUX))],
            'intitule' => ['required', 'string', 'max:255'],
            'etablissement' => ['required', 'string', 'max:255'],
            'ville' => ['nullable', 'string', 'max:120'],
            'pays' => ['nullable', 'string', 'max:120'],
            'annee_debut' => ['required', 'integer', 'between:1980,2100'],
            'duree_annees' => ['nullable', 'integer', 'between:1,10'],
            'mode' => ['required', Rule::in(array_keys(D::MODES))],
            'prise_en_charge' => ['nullable', 'required_without:cout_total', Rule::in(array_keys(D::PRISES_EN_CHARGE))],
            'situation' => ['required', Rule::in(array_keys(D::SITUATIONS))],
            'date_obtention' => ['nullable', 'date', 'before_or_equal:today'],
            'observations' => ['nullable', 'string', 'max:3000'],
            // 27/11/2026 : champs du modèle de suivi de l'INPS
            'domaine' => ['nullable', 'string', 'max:190'],
            'date_debut' => ['nullable', 'date'],
            'date_fin_prevue' => ['nullable', 'date', 'after_or_equal:date_debut'],
            'cout_total' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
            'prise_en_charge_inps' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
            'progression' => ['nullable', 'integer', 'between:0,100'],
            'mention' => ['nullable', Rule::in(array_keys(D::MENTIONS))],
            'autorisation_reference' => ['nullable', 'string', 'max:120'],
            'autorisation_date' => ['nullable', 'date'],
        ], [
            'agent_id.required' => 'Choisissez l\'agent concerné.',
            'date_obtention.before_or_equal' => 'La date d\'obtention ne peut pas être dans le futur.',
            'prise_en_charge.required' => 'Indiquez la prise en charge, ou le coût total et la prise en charge INPS.',
            'date_fin_prevue.after_or_equal' => 'La date de fin prévisionnelle ne peut pas précéder la date de début.',
        ], ['annee_debut' => 'année académique', 'intitule' => 'intitulé', 'etablissement' => 'établissement', 'prise_en_charge' => 'prise en charge',
            'cout_total' => 'coût total', 'prise_en_charge_inps' => 'prise en charge INPS', 'date_fin_prevue' => 'date de fin prévisionnelle']);
        if ($d['situation'] !== 'obtenu') {
            $d['date_obtention'] = null; // la date n'a de sens que si le diplôme est obtenu
            $d['mention'] = null;
        }
        if (isset($d['cout_total'], $d['prise_en_charge_inps']) && $d['prise_en_charge_inps'] > $d['cout_total']) {
            throw ValidationException::withMessages(['prise_en_charge_inps' => 'La prise en charge INPS ne peut pas dépasser le coût total.']);
        }
        // Le type de prise en charge se déduit des montants s'il n'est pas choisi ; sans montant, il est obligatoire
        $d['prise_en_charge'] ??= D::priseEnChargeDeduite($d['cout_total'] ?? null, $d['prise_en_charge_inps'] ?? null);
        if (! $d['prise_en_charge']) {
            throw ValidationException::withMessages(['prise_en_charge' => 'Indiquez la prise en charge, ou le coût total et la prise en charge INPS.']);
        }
        $d['duree_annees'] ??= D::dureeDeduite($d['date_debut'] ?? null, $d['date_fin_prevue'] ?? null);

        return $d;
    }

    private function agents(?int $inclure = null)
    {
        return Agent::where(fn ($q) => $q->where('actif', true)->when($inclure, fn ($w) => $w->orWhere('id', $inclure)))
            ->orderBy('nom')->orderBy('prenom')->get(['id', 'matricule', 'nom', 'prenom']);
    }
}
