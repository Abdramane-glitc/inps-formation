<?php

namespace App\Http\Controllers;

use App\Models\Direction;
use App\Models\Nomenclature;
use App\Models\Service;
use App\Models\Stage;
use App\Models\StageEvaluation as E;
use App\Services\Audit;
use App\Services\DocumentService;
use App\Services\ExportService;
use App\Services\GenerateurReference;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gestion des stages (11/11/2026, permission stages.gerer) : demande reçue → acceptée (programme de stage) ou refusée →
 * stage par structure → rapport déposé → évaluation (fiche papier reportée par la RH) → attestation de stage.
 * Règle de l'INPS : l'attestation n'est délivrée qu'une fois le rapport déposé.
 */
class StageController extends Controller
{
    /** Nombre de lignes « structure d'accueil » proposées dans le formulaire. */
    public const LIGNES = 5;

    public function index(Request $r): View
    {
        [$f, $q] = $this->requete($r);
        $compte = [];
        foreach (array_keys(Stage::ETAPES) as $e) {
            $compte[$e] = Stage::query()->etape($e)->count();
        }

        return view('stages.index', ['stages' => $q->paginate(25)->withQueryString(), 'f' => $f, 'compte' => $compte,
            'directions' => Direction::orderBy('nom')->get(['id', 'nom'])]);
    }

    public function export(Request $r, ExportService $export): Response
    {
        $lignes = $this->requete($r)[1]->with('affectations.direction', 'affectations.service.direction', 'evaluation')->get();
        Audit::enregistrer('export.stages', 'stage', 'Export des stages', ['lignes' => $lignes->count()]);

        return $export->excel('Stages', ['Référence', 'Stagiaire', 'Téléphone', 'Type', 'Niveau d\'étude', 'Filière', 'Établissement', 'Demande reçue le',
            'Étape', 'Début', 'Fin', 'Structures d\'accueil', 'Encadreurs', 'Rapport déposé le', 'Note /60', 'Appréciation', 'Attestation'],
            $lignes->map(fn (Stage $s) => [$s->reference, $s->nom_complet, $s->telephone, $s->libelleType(), $s->niveau_etude, $s->filiere, $s->etablissement,
                $s->date_demande?->format('d/m/Y'), Stage::ETAPES[$s->etape()][0], $s->date_debut?->format('d/m/Y'), $s->date_fin?->format('d/m/Y'),
                $s->affectations->map->libelleStructure()->implode(' ; '), $s->affectations->pluck('encadreur')->filter()->unique()->implode(' ; '),
                $s->rapport_depose_le?->format('d/m/Y'), $s->evaluation ? E::format($s->evaluation->total()) : null,
                $s->evaluation ? (liste_choix('stage_appreciations')[$s->evaluation->appreciation] ?? null) : null, $s->attestation_reference])->all(),
            'stages-'.now()->format('Ymd'));
    }

    public function create(): View
    {
        return view('stages.form', ['s' => new Stage(['date_demande' => today(), 'type' => 'stage']), 'lignes' => collect()] + $this->listes());
    }

    public function store(Request $r): RedirectResponse
    {
        [$donnees, $lignes] = $this->donnees($r);
        $s = DB::transaction(function () use ($donnees, $lignes, $r) {
            $s = new Stage($donnees);
            $s->reference = GenerateurReference::suivante('stages', 'reference', 'STG', (int) $s->date_demande->format('Y'));
            $s->statut = 'recue';
            $s->cree_par = $r->user()->id;
            $s->save();
            $this->enregistrerLignes($s, $lignes);

            return $s;
        });
        Audit::enregistrer('stage.creation', $s, "Demande de stage {$s->reference} : {$s->nom_complet}");

        return redirect()->route('stages.show', $s)->with('succes', 'Demande de stage enregistrée. Vous pouvez joindre les pièces (lettre, CV…), puis accepter ou refuser la demande.');
    }

    public function show(Stage $stage): View
    {
        return view('stages.show', ['s' => $stage->load(['affectations.direction', 'affectations.service.direction', 'evaluation.saisiePar', 'createur', 'decideur', 'documents.categorie']),
            'categoriesDoc' => Nomenclature::deType('categorie_document')->get()]);
    }

    public function edit(Stage $stage): View
    {
        return view('stages.form', ['s' => $stage, 'lignes' => $stage->affectations] + $this->listes());
    }

    public function update(Request $r, Stage $stage): RedirectResponse
    {
        [$donnees, $lignes] = $this->donnees($r);
        if ($stage->statut === 'acceptee' && ! $lignes) {
            throw ValidationException::withMessages(['affectations' => 'Un stage accepté doit garder au moins une structure d\'accueil avec ses dates.']);
        }
        DB::transaction(function () use ($stage, $donnees, $lignes, $r) {
            $stage->fill($donnees);
            $stage->modifie_par = $r->user()->id;
            $stage->save();
            $this->enregistrerLignes($stage, $lignes);
        });
        Audit::enregistrer('stage.modification', $stage, "Stage {$stage->reference} modifié ({$stage->nom_complet})");

        return redirect()->route('stages.show', $stage)->with('succes', 'Stage mis à jour.');
    }

    public function accepter(Request $r, Stage $stage): RedirectResponse
    {
        $this->exiger($stage->statut === 'recue', 'Seule une demande reçue peut être acceptée.');
        $d = $r->validate(['date_programme' => ['required', 'date']], [], ['date_programme' => 'date du programme']);
        $this->exiger($stage->affectations()->exists(), 'Indiquez d\'abord au moins une structure d\'accueil avec ses dates (bouton « Modifier »).');
        $stage->forceFill(['statut' => 'acceptee', 'date_programme' => $d['date_programme'], 'motif' => null, 'decide_le' => now(), 'decide_par' => $r->user()->id])->save();
        Audit::enregistrer('stage.acceptation', $stage, "Stage {$stage->reference} accepté : {$stage->nom_complet}, {$stage->periodeLisible(false)}");

        return back()->with('succes', 'Stage accepté. Le programme de stage est prêt à imprimer.');
    }

    public function refuser(Request $r, Stage $stage): RedirectResponse
    {
        $this->exiger($stage->statut === 'recue', 'Seule une demande reçue peut être refusée.');
        $d = $r->validate(['motif' => ['required', 'string', 'max:2000']]);
        $stage->forceFill(['statut' => 'refusee', 'motif' => $d['motif'], 'decide_le' => now(), 'decide_par' => $r->user()->id])->save();
        Audit::enregistrer('stage.refus', $stage, "Demande de stage {$stage->reference} refusée : {$d['motif']}");

        return back()->with('succes', 'Demande de stage refusée.');
    }

    public function annuler(Request $r, Stage $stage): RedirectResponse
    {
        $this->exiger($stage->statut === 'acceptee' && ! $stage->attestation_reference, 'Ce stage ne peut plus être annulé.');
        $d = $r->validate(['motif' => ['required', 'string', 'max:2000']]);
        $stage->forceFill(['statut' => 'annulee', 'motif' => $d['motif'], 'decide_le' => now(), 'decide_par' => $r->user()->id])->save();
        Audit::enregistrer('stage.annulation', $stage, "Stage {$stage->reference} annulé : {$d['motif']}");

        return back()->with('succes', 'Stage annulé.');
    }

    /** Remet une demande refusée ou un stage annulé à l'état « Demande reçue ». */
    public function rouvrir(Request $r, Stage $stage): RedirectResponse
    {
        $this->exiger(in_array($stage->statut, ['refusee', 'annulee'], true), 'Seule une demande refusée ou un stage annulé peut être rouvert.');
        $stage->forceFill(['statut' => 'recue', 'decide_le' => now(), 'decide_par' => $r->user()->id])->save();
        Audit::enregistrer('stage.modification', $stage, "Stage {$stage->reference} rouvert (remis en « Demande reçue »)");

        return back()->with('succes', 'La demande est de nouveau « Demande reçue ».');
    }

    public function rapport(Request $r, Stage $stage): RedirectResponse
    {
        $this->exiger($stage->statut === 'acceptee' && ! $stage->attestation_reference, 'Le rapport ne peut être enregistré que pour un stage accepté, avant l\'attestation.');
        $d = $r->validate(['rapport_depose_le' => ['nullable', 'date', 'before_or_equal:today']], ['rapport_depose_le.before_or_equal' => 'La date de dépôt ne peut pas être dans le futur.'], ['rapport_depose_le' => 'date de dépôt']);
        $stage->forceFill(['rapport_depose_le' => $d['rapport_depose_le'] ?? null, 'modifie_par' => $r->user()->id])->save();
        Audit::enregistrer('stage.rapport', $stage, $stage->rapport_depose_le
            ? "Rapport du stage {$stage->reference} déposé le {$stage->rapport_depose_le->format('d/m/Y')}"
            : "Dépôt du rapport du stage {$stage->reference} retiré");

        return back()->with('succes', $stage->rapport_depose_le ? 'Dépôt du rapport enregistré. L\'attestation de stage peut être délivrée.' : 'Dépôt du rapport retiré.');
    }

    public function evaluation(Stage $stage): View
    {
        $this->exiger($stage->statut === 'acceptee', 'L\'évaluation se saisit pour un stage accepté.');

        return view('stages.evaluation', ['s' => $stage->load('affectations'), 'e' => $stage->evaluation ?? new E([
            'encadreur' => $stage->affectations->pluck('encadreur')->filter()->unique()->implode(', ') ?: null,
            'date_evaluation' => $stage->date_fin && $stage->date_fin->isPast() ? $stage->date_fin : today(),
        ])]);
    }

    public function enregistrerEvaluation(Request $r, Stage $stage): RedirectResponse
    {
        $this->exiger($stage->statut === 'acceptee', 'L\'évaluation se saisit pour un stage accepté.');
        $regles = ['encadreur' => ['nullable', 'string', 'max:190'], 'date_evaluation' => ['nullable', 'date', 'before_or_equal:today'],
            'points_forts' => ['nullable', 'string', 'max:2000'], 'points_ameliorer' => ['nullable', 'string', 'max:2000'],
            'avis_global' => ['nullable', 'string', 'max:2000'], 'appreciation' => ['nullable', Rule::in(array_keys(E::APPRECIATIONS))]];
        $noms = [];
        foreach (E::PARTIES as [, $criteres]) {
            foreach ($criteres as $c => $libelle) {
                $regles["notes.$c.note"] = ['required', 'numeric', 'min:0', 'max:5', 'multiple_of:0.5'];
                $regles["notes.$c.appreciation"] = ['nullable', 'string', 'max:190'];
                $noms["notes.$c.note"] = 'note « '.$libelle.' »';
            }
        }
        $d = $r->validate($regles, ['notes.*.note.required' => 'Indiquez la :attribute (de 0 à 5).', 'notes.*.note.multiple_of' => 'La :attribute se donne par demi-point (ex. 3,5).'], $noms);
        $notes = [];
        foreach (E::criteres() as $c) {
            $notes[$c] = ['note' => (float) $d['notes'][$c]['note'], 'appreciation' => trim((string) ($d['notes'][$c]['appreciation'] ?? '')) ?: null];
        }
        $e = $stage->evaluation ?? new E;
        $e->fill(['encadreur' => $d['encadreur'] ?? null, 'date_evaluation' => $d['date_evaluation'] ?? null, 'notes' => $notes,
            'points_forts' => $d['points_forts'] ?? null, 'points_ameliorer' => $d['points_ameliorer'] ?? null, 'avis_global' => $d['avis_global'] ?? null]);
        // Appréciation : celle choisie, sinon celle proposée d'après le total sur 60
        $e->appreciation = $d['appreciation'] ?? E::appreciationProposee($e->total());
        $e->stage_id = $stage->id;
        $e->saisie_par = $r->user()->id;
        $e->save();
        Audit::enregistrer('stage.evaluation', $stage, "Évaluation du stage {$stage->reference} : ".E::format($e->total()).'/60, '.E::APPRECIATIONS[$e->appreciation]);

        return redirect()->route('stages.show', $stage)->with('succes', 'Évaluation enregistrée : '.E::format($e->total()).'/60 — '.(liste_choix('stage_appreciations')[$e->appreciation] ?? '').'.');
    }

    public function attestation(Request $r, Stage $stage): RedirectResponse
    {
        $this->exiger($stage->statut === 'acceptee', 'L\'attestation se délivre pour un stage accepté.');
        $this->exiger((bool) $stage->rapport_depose_le, 'Le rapport de stage doit être déposé avant de délivrer l\'attestation.');
        $this->exiger(! $stage->attestation_reference, 'L\'attestation de ce stage est déjà délivrée.');
        DB::transaction(function () use ($stage, $r) {
            $stage->forceFill([
                'attestation_reference' => GenerateurReference::suivante('stages', 'attestation_reference', 'ATS', (int) ($stage->date_fin ?? today())->format('Y')),
                'attestation_le' => today(), 'attestation_par' => $r->user()->id,
            ])->save();
        });
        Audit::enregistrer('stage.attestation', $stage, "Attestation de stage {$stage->attestation_reference} délivrée à {$stage->nom_complet}");

        return back()->with('succes', "Attestation {$stage->attestation_reference} délivrée. Vous pouvez l'imprimer.");
    }

    public function pdfProgramme(Stage $stage, ExportService $export): Response
    {
        $this->exiger($stage->affectations()->exists(), 'Indiquez d\'abord au moins une structure d\'accueil avec ses dates.');

        return $export->pdf('pdf.stage-programme', ['s' => $stage->load('affectations.direction', 'affectations.service.direction')], 'programme-stage-'.$stage->reference);
    }

    public function pdfEvaluation(Stage $stage, ExportService $export): Response
    {
        return $export->pdf('pdf.stage-evaluation', ['s' => $stage->load('affectations.direction', 'affectations.service.direction', 'evaluation')], 'evaluation-stage-'.$stage->reference);
    }

    public function pdfAttestation(Stage $stage, ExportService $export): Response
    {
        abort_unless($stage->attestation_reference, 404);
        Audit::enregistrer('stage.attestation', $stage, "Impression de l'attestation de stage {$stage->attestation_reference}");

        return $export->pdf('pdf.stage-attestation', ['s' => $stage->load('affectations.direction', 'affectations.service.direction')], 'attestation-stage-'.$stage->attestation_reference);
    }

    public function destroy(Stage $stage, DocumentService $documents): RedirectResponse
    {
        $this->exiger(in_array($stage->statut, ['recue', 'refusee'], true), 'Seule une demande reçue ou refusée peut être supprimée ; un stage accepté s\'annule.');
        DB::transaction(function () use ($stage, $documents) {
            foreach ($stage->documents as $doc) {
                $documents->retirer($doc);
            }
            $stage->delete();
        });
        Audit::enregistrer('stage.modification', 'stage', "Suppression de la demande de stage {$stage->reference} ({$stage->nom_complet})");

        return redirect()->route('stages.index')->with('succes', 'Demande de stage supprimée.');
    }

    private function exiger(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['stage' => $message]);
        }
    }

    private function listes(): array
    {
        return ['directions' => Direction::orderBy('nom')->get(['id', 'nom', 'sigle']),
            'services' => Service::with('direction:id,nom,sigle')->orderBy('nom')->get(['id', 'nom', 'direction_id'])];
    }

    /** @return array{0:array, 1:Builder} */
    private function requete(Request $r): array
    {
        $f = array_filter($r->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'etape' => ['nullable', Rule::in(array_keys(Stage::ETAPES))],
            'type' => ['nullable', Rule::in(array_keys(Stage::TYPES))],
            'annee' => ['nullable', 'integer', 'between:2000,2100'],
            'direction_id' => ['nullable', 'integer', 'exists:directions,id'],
        ]), fn ($v) => $v !== null && $v !== '');
        $like = fn ($v) => '%'.addcslashes($v, '%_\\').'%';
        $q = Stage::query()->with('affectations.direction', 'affectations.service.direction')
            ->when($f['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('nom', 'like', $like($v))->orWhere('prenom', 'like', $like($v))
                ->orWhere('reference', 'like', $like($v))->orWhere('telephone', 'like', $like($v))->orWhere('etablissement', 'like', $like($v))
                ->orWhere('filiere', 'like', $like($v))->orWhereHas('affectations', fn ($a) => $a->where('encadreur', 'like', $like($v))->orWhere('structure', 'like', $like($v)))))
            ->when($f['etape'] ?? null, fn ($q, $v) => $q->etape($v))
            ->when($f['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($f['annee'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->whereYear('date_debut', $v)->orWhere(fn ($x) => $x->whereNull('date_debut')->whereYear('date_demande', $v))))
            ->when($f['direction_id'] ?? null, fn ($q, $v) => $q->whereHas('affectations', fn ($a) => $a->where('direction_id', $v)))
            ->orderByRaw('COALESCE(date_debut, date_demande) DESC')->orderByDesc('id');

        return [$f, $q];
    }

    /** @return array{0:array, 1:list<array>} */
    private function donnees(Request $r): array
    {
        $regles = [
            'type' => ['required', Rule::in(array_keys(Stage::TYPES))],
            'civilite' => ['nullable', Rule::in(array_keys(Stage::CIVILITES))],
            'nom' => ['required', 'string', 'max:120'],
            'prenom' => ['required', 'string', 'max:150'],
            'telephone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:190'],
            'niveau_etude' => ['nullable', 'string', 'max:120'],
            'filiere' => ['nullable', 'string', 'max:190'],
            'etablissement' => ['nullable', 'string', 'max:255'],
            'date_demande' => ['required', 'date', 'before_or_equal:today'],
            'observations' => ['nullable', 'string', 'max:3000'],
            'affectations' => ['nullable', 'array', 'max:'.self::LIGNES],
            'affectations.*.direction_id' => ['nullable', 'integer', 'exists:directions,id'],
            'affectations.*.service_id' => ['nullable', 'integer', 'exists:services,id'],
            'affectations.*.structure' => ['nullable', 'string', 'max:190'],
            'affectations.*.date_debut' => ['nullable', 'date'],
            'affectations.*.date_fin' => ['nullable', 'date'],
            'affectations.*.encadreur' => ['nullable', 'string', 'max:190'],
        ];
        $d = $r->validate($regles, ['date_demande.before_or_equal' => 'La date de la demande ne peut pas être dans le futur.'],
            ['date_demande' => 'date de la demande', 'niveau_etude' => 'niveau d\'étude', 'filiere' => 'filière', 'etablissement' => 'établissement']);

        $lignes = [];
        $erreurs = [];
        $saisies = $d['affectations'] ?? [];
        ksort($saisies); // la validation peut changer l'ordre des lignes : on garde celui du formulaire
        foreach ($saisies as $i => $a) {
            $i = (int) $i;
            $a = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $a)
                + array_fill_keys(['direction_id', 'service_id', 'structure', 'date_debut', 'date_fin', 'encadreur'], null);
            if (! array_filter($a, fn ($v) => $v !== null && $v !== '')) {
                continue; // ligne vide
            }
            $n = $i + 1;
            if (empty($a['direction_id']) && empty($a['service_id']) && empty($a['structure'])) {
                $erreurs["affectations.$i.structure"] = "Ligne $n : choisissez une direction, un service, ou écrivez la structure.";
            }
            if (empty($a['date_debut']) || empty($a['date_fin'])) {
                $erreurs["affectations.$i.date_debut"] = "Ligne $n : indiquez les dates de début et de fin.";
            } elseif ($a['date_fin'] < $a['date_debut']) {
                $erreurs["affectations.$i.date_fin"] = "Ligne $n : la date de fin est avant la date de début.";
            }
            if (! empty($a['service_id'])) {
                $dirService = Service::whereKey($a['service_id'])->value('direction_id');
                if (! empty($a['direction_id']) && (int) $a['direction_id'] !== (int) $dirService) {
                    $erreurs["affectations.$i.service_id"] = "Ligne $n : ce service n'appartient pas à la direction choisie.";
                }
                $a['direction_id'] = $a['direction_id'] ?: $dirService;
            }
            $lignes[] = ['ordre' => count($lignes) + 1, 'direction_id' => $a['direction_id'] ?: null, 'service_id' => $a['service_id'] ?: null,
                'structure' => ($a['structure'] ?? '') ?: null, 'date_debut' => $a['date_debut'] ?? null, 'date_fin' => $a['date_fin'] ?? null,
                'encadreur' => ($a['encadreur'] ?? '') ?: null];
        }
        if ($erreurs) {
            throw ValidationException::withMessages($erreurs);
        }
        unset($d['affectations']);

        return [$d, $lignes];
    }

    private function enregistrerLignes(Stage $s, array $lignes): void
    {
        $s->affectations()->delete();
        foreach ($lignes as $l) {
            $s->affectations()->create($l);
        }
        $s->recalculerPeriode();
        $s->save();
    }
}
