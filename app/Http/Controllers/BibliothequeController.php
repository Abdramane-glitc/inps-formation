<?php

namespace App\Http\Controllers;

use App\Models\ActionFormation;
use App\Models\Domaine;
use App\Models\Nomenclature;
use App\Models\Ressource;
use App\Services\Audit;
use App\Services\BibliothequeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 24/12/2026 : bibliothèque numérique (étape 1). Tout le personnel consulte les documents publiés ;
 * la RH (droit « bibliotheque.gerer ») les ajoute, publie, modifie, archive et supprime.
 */
class BibliothequeController extends Controller
{
    public function __construct(private BibliothequeService $service) {}

    public function index(Request $r): View
    {
        $f = $r->validate([
            'q' => ['nullable', 'string', 'max:100'], 'type' => ['nullable', 'integer'],
            'domaine' => ['nullable', 'integer'], 'annee' => ['nullable', 'integer'],
            'favoris' => ['nullable', 'boolean'], 'tri' => ['nullable', 'in:titre,recents,consultes'],
        ]);
        $u = $r->user();
        $filtre = array_filter(Arr::except($f, ['tri']), fn ($v) => $v !== null && $v !== '' && $v !== false && $v !== '0');
        $total = Ressource::publiees()->count();
        $requete = Ressource::publiees()->with(['type', 'domaine', 'document'])
            ->recherche($f['q'] ?? null)
            ->when($f['type'] ?? null, fn ($q, $v) => $q->where('type_id', $v))
            ->when($f['domaine'] ?? null, fn ($q, $v) => $q->where('domaine_id', $v))
            ->when($f['annee'] ?? null, fn ($q, $v) => $q->where('annee', $v))
            ->when($f['favoris'] ?? false, fn ($q) => $q->whereHas('favorisPar', fn ($w) => $w->whereKey($u->id)));
        match ($f['tri'] ?? 'titre') {
            'recents' => $requete->orderByDesc('publiee_le'),
            'consultes' => $requete->orderByDesc('consultations'),
            default => null,
        };

        return view('bibliotheque.index', [
            'ressources' => $requete->orderBy('titre')->paginate(24)->withQueryString(),
            // « Nouveautés » seulement quand la bibliothèque est assez fournie (sinon elles répéteraient la liste)
            'nouveautes' => $filtre || $total <= 8 ? collect() : Ressource::publiees()->with(['type', 'document'])->latest('publiee_le')->limit(4)->get(),
            'filtre' => $filtre,
            'types' => Nomenclature::deType('type_ressource')->get(),
            'domaines' => Domaine::actifs()->get(),
            'annees' => Ressource::publiees()->whereNotNull('annee')->distinct()->orderByDesc('annee')->pluck('annee'),
            'total' => $total,
            'mesFavoris' => DB::table('ressource_favoris')->where('user_id', $u->id)->pluck('ressource_id')->all(),
            'tri' => $f['tri'] ?? 'titre',
        ]);
    }

    public function show(Request $r, Ressource $ressource): View
    {
        $this->verifierAcces($r, $ressource);
        $ressource->load(['type', 'domaine', 'document', 'createur', 'publicateur', 'proposant', 'formations']);

        return view('bibliotheque.show', ['ressource' => $ressource, 'gerer' => $r->user()->aPermission('bibliotheque.gerer'),
            'favori' => $ressource->favorisPar()->whereKey($r->user()->id)->exists(),
            'versions' => $r->user()->aPermission('bibliotheque.gerer') ? $ressource->documents()->withTrashed()->latest('id')->get() : collect()]);
    }

    public function telecharger(Request $r, Ressource $ressource): StreamedResponse
    {
        $this->verifierAcces($r, $ressource);
        $doc = $ressource->document;
        abort_unless($doc && Storage::disk('prive')->exists($doc->chemin), 404);
        Audit::enregistrer('ressource.telechargement', $ressource, "Téléchargement de « {$ressource->titre} »");
        $ressource->increment('consultations');
        $nom = mb_substr(str_replace(['/', '\\', '"'], '-', $ressource->titre), 0, 150).'.'.$ressource->format();

        return Storage::disk('prive')->download($doc->chemin, $nom, [
            'Content-Type' => $doc->mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store, private',
        ]);
    }

    /** Étape 2 (24/12/2026) : lecture d'un PDF dans l'application (PDF.js), sans le télécharger. */
    public function lire(Request $r, Ressource $ressource): View
    {
        $this->verifierAcces($r, $ressource);
        abort_unless($ressource->peutEtreLue(), 404);
        Audit::enregistrer('ressource.lecture', $ressource, "Lecture de « {$ressource->titre} » dans l'application");
        $ressource->increment('consultations');

        return view('bibliotheque.lire', ['ressource' => $ressource]);
    }

    /** Le PDF lui-même, pour le lecteur : affiché (« inline »), jamais mis en cache, réservé aux comptes autorisés. */
    public function pdf(Request $r, Ressource $ressource): StreamedResponse
    {
        $this->verifierAcces($r, $ressource);
        abort_unless($ressource->peutEtreLue() && Storage::disk('prive')->exists($ressource->document->chemin), 404);

        return Storage::disk('prive')->response($ressource->document->chemin, 'document.pdf', [
            'Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store, private',
        ], 'inline');
    }

    /** Étape 5 : ajouter ou retirer un document de ses favoris. */
    public function favori(Request $r, Ressource $ressource): RedirectResponse
    {
        $this->verifierAcces($r, $ressource);
        $etat = $ressource->favorisPar()->toggle([$r->user()->id]);

        return back()->with('succes', $etat['attached'] ? 'Ajouté à vos favoris.' : 'Retiré de vos favoris.');
    }

    // ---------------------------------------------------------------- Supports de formation (étape 4, RH)

    public function ajouterSupport(Request $r, ActionFormation $formation): RedirectResponse
    {
        $d = $r->validate(['ressource_id' => ['required', 'integer', Rule::exists('ressources', 'id')->where('statut', 'publiee')->whereNull('deleted_at')]],
            ['ressource_id.required' => 'Choisissez un document de la bibliothèque.', 'ressource_id.exists' => 'Seul un document publié peut servir de support.']);
        $ressource = Ressource::findOrFail($d['ressource_id']);
        $formation->ressources()->syncWithoutDetaching([$ressource->id => ['ajoute_par' => $r->user()->id]]);
        Audit::enregistrer('ressource.support_ajoute', $formation, "Support « {$ressource->titre} » ajouté à la formation {$formation->reference}");

        return redirect()->to(route('formations.show', $formation).'#supports')->with('succes', 'Support ajouté : les participants le retrouvent dans « Mon espace ».');
    }

    public function retirerSupport(ActionFormation $formation, Ressource $ressource): RedirectResponse
    {
        $formation->ressources()->detach($ressource->id);
        Audit::enregistrer('ressource.support_retire', $formation, "Support « {$ressource->titre} » retiré de la formation {$formation->reference}");

        return redirect()->to(route('formations.show', $formation).'#supports')->with('succes', 'Support retiré de la formation (il reste dans la bibliothèque).');
    }

    // ---------------------------------------------------------------- Propositions (responsable de structure, étape 3)

    public function proposerFormulaire(): View
    {
        return view('bibliotheque.form', $this->donneesFormulaire(new Ressource) + ['proposition' => true]);
    }

    public function proposer(Request $r): RedirectResponse
    {
        $d = $this->valider($r, true);
        $ressource = $this->service->proposer($d['champs'], $d['fichier'], $r->user());

        return redirect()->route('bibliotheque.propositions')->with('succes', "« {$ressource->titre} » est envoyé à la RH. Vous serez prévenu de sa décision.");
    }

    public function mesPropositions(Request $r): View
    {
        return view('bibliotheque.propositions', [
            'liste' => Ressource::with(['type', 'document'])->where('propose_par', $r->user()->id)->latest('id')->get(),
        ]);
    }

    public function refuser(Request $r, Ressource $ressource): RedirectResponse
    {
        $d = $r->validate(['motif' => ['required', 'string', 'max:2000']], ['motif.required' => 'Indiquez le motif du refus : il est envoyé à la personne qui a proposé le document.']);
        $this->service->refuser($ressource, $d['motif'], $r->user());

        return redirect()->route('bibliotheque.gestion', ['onglet' => 'proposee'])->with('succes', 'Proposition refusée : la personne qui l\'a proposée est prévenue, avec le motif.');
    }

    // ---------------------------------------------------------------- Gestion (RH)

    public function gestion(Request $r): View
    {
        $enAttente = Ressource::where('statut', 'proposee')->count();
        $onglet = in_array($r->query('onglet'), ['proposee', 'brouillon', 'publiee', 'archivee', 'refusee', 'supprimes'], true)
            ? $r->query('onglet') : ($enAttente ? 'proposee' : 'brouillon');
        $base = fn () => Ressource::query()->with(['type', 'domaine', 'document', 'proposant']);
        $liste = $onglet === 'supprimes'
            ? $base()->onlyTrashed()->latest('deleted_at')->get()
            : $base()->where('statut', $onglet)->latest('updated_at')->get();
        $compteurs = Ressource::query()->selectRaw('statut, count(*) as n')->groupBy('statut')->pluck('n', 'statut')->all();
        $compteurs['supprimes'] = Ressource::onlyTrashed()->count();

        return view('bibliotheque.gestion', ['onglet' => $onglet, 'liste' => $liste, 'compteurs' => $compteurs]);
    }

    public function create(): View
    {
        return view('bibliotheque.form', $this->donneesFormulaire(new Ressource));
    }

    public function store(Request $r): RedirectResponse
    {
        $d = $this->valider($r, true);
        $ressource = $this->service->creer($d['champs'], $d['fichier'], $r->user());
        if ($r->boolean('publier')) {
            $this->service->publier($ressource, $r->user());

            return redirect()->route('bibliotheque.show', $ressource)->with('succes', 'Document ajouté et publié : tout le personnel peut le consulter.');
        }

        return redirect()->route('bibliotheque.show', $ressource)->with('succes', 'Document ajouté en brouillon. Il n\'est pas encore visible : cliquez sur « Publier » quand il est prêt.');
    }

    public function edit(Ressource $ressource): View
    {
        return view('bibliotheque.form', $this->donneesFormulaire($ressource));
    }

    public function update(Request $r, Ressource $ressource): RedirectResponse
    {
        $d = $this->valider($r, false);
        $this->service->modifier($ressource, $d['champs'], $d['fichier'], $r->user());

        return redirect()->route('bibliotheque.show', $ressource)->with('succes', $d['fichier'] ? 'Document modifié : le nouveau fichier remplace l\'ancien.' : 'Document modifié.');
    }

    public function publier(Request $r, Ressource $ressource): RedirectResponse
    {
        $this->service->publier($ressource, $r->user());

        return back()->with('succes', 'Document publié : tout le personnel peut le consulter.');
    }

    public function archiver(Ressource $ressource): RedirectResponse
    {
        $this->service->archiver($ressource);

        return back()->with('succes', 'Document archivé : il n\'apparaît plus dans la bibliothèque.');
    }

    public function destroy(Ressource $ressource): RedirectResponse
    {
        $this->service->supprimer($ressource);

        return redirect()->route('bibliotheque.gestion', ['onglet' => 'supprimes'])->with('succes', "« {$ressource->titre} » est supprimé. Vous pouvez le restaurer depuis cet onglet.");
    }

    public function restaurer(int $id): RedirectResponse
    {
        $ressource = Ressource::onlyTrashed()->findOrFail($id);
        $this->service->restaurer($ressource);

        return redirect()->route('bibliotheque.show', $ressource)->with('succes', 'Document restauré, avec son statut d\'avant.');
    }

    // ---------------------------------------------------------------- Outils

    /** Un document non publié n'est visible que par la RH (droit « gerer ») et par la personne qui l'a proposé. */
    private function verifierAcces(Request $r, Ressource $ressource): void
    {
        $u = $r->user();
        abort_unless($ressource->estPubliee() || $u->aPermission('bibliotheque.gerer')
            || ($ressource->propose_par !== null && $ressource->propose_par === $u->id), 404);
    }

    private function donneesFormulaire(Ressource $ressource): array
    {
        return [
            'ressource' => $ressource,
            'types' => Nomenclature::deType('type_ressource')->get(),
            'domaines' => Domaine::actifs()->get(),
            'formats' => array_keys(BibliothequeService::FORMATS),
            'tailleMax' => BibliothequeService::tailleMaxMo(),
        ];
    }

    /** @return array{champs: array, fichier: ?UploadedFile} */
    private function valider(Request $r, bool $creation): array
    {
        $d = $r->validate([
            'titre' => ['required', 'string', 'max:255'],
            'auteur' => ['nullable', 'string', 'max:255'],
            'annee' => ['nullable', 'integer', 'min:1960', 'max:'.(now()->year + 1)],
            'type_id' => ['required', 'integer', Rule::exists('nomenclatures', 'id')->where('type', 'type_ressource')],
            'domaine_id' => ['nullable', 'integer', Rule::exists('domaines', 'id')],
            'resume' => ['nullable', 'string', 'max:5000'],
            'mots_cles' => ['nullable', 'string', 'max:500'],
            'fichier' => [$creation ? 'required' : 'nullable', 'file', 'max:'.(BibliothequeService::tailleMaxMo() * 1024),
                'extensions:'.implode(',', array_keys(BibliothequeService::FORMATS))],
        ], [
            'fichier.required' => 'Choisissez le fichier du document.',
            'fichier.max' => 'Le fichier dépasse la taille maximale ('.BibliothequeService::tailleMaxMo().' Mo).',
            'fichier.extensions' => 'Formats acceptés : '.implode(', ', array_keys(BibliothequeService::FORMATS)).'.',
            'fichier.uploaded' => 'Le fichier n\'a pas pu être envoyé : il dépasse sans doute la limite du serveur.',
        ]);
        $fichier = $d['fichier'] ?? null;
        unset($d['fichier']);

        return ['champs' => $d, 'fichier' => $fichier];
    }
}
