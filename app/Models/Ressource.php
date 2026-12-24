<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 24/12/2026 : document de la bibliothèque numérique (guide, manuel, support de formation, rapport…).
 * Le fichier est un Document (disque privé) ; « document_id » désigne sa version actuelle, les anciennes versions
 * restent rattachées à la ressource (retirées logiquement).
 */
class Ressource extends Model
{
    use SoftDeletes;

    public const STATUTS = ['brouillon' => 'Brouillon', 'proposee' => 'Proposé, en attente de la RH', 'publiee' => 'Publié', 'archivee' => 'Archivé', 'refusee' => 'Refusé'];

    protected $fillable = ['titre', 'auteur', 'annee', 'type_id', 'domaine_id', 'resume', 'mots_cles'];

    protected function casts(): array
    {
        return ['annee' => 'integer', 'publiee_le' => 'datetime', 'refusee_le' => 'datetime', 'consultations' => 'integer'];
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(Nomenclature::class, 'type_id');
    }

    public function domaine(): BelongsTo
    {
        return $this->belongsTo(Domaine::class);
    }

    /** Version actuelle du fichier. */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /** Toutes les versions déposées (y compris retirées). */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    public function createur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cree_par');
    }

    public function publicateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'publiee_par');
    }

    /** Étape 3 : responsable de structure qui a proposé le document. */
    public function proposant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'propose_par');
    }

    /** Étape 4 : formations dont ce document est un support. */
    public function formations(): BelongsToMany
    {
        return $this->belongsToMany(ActionFormation::class, 'action_ressource', 'ressource_id', 'action_id')->withTimestamps();
    }

    /** Étape 5 : utilisateurs qui ont mis ce document dans leurs favoris. */
    public function favorisPar(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'ressource_favoris')->withTimestamps();
    }

    /** Publié depuis moins de 30 jours : badge « Nouveau ». */
    public function estNouveau(): bool
    {
        return $this->estPubliee() && $this->publiee_le !== null && $this->publiee_le->gt(now()->subDays(30));
    }

    public function scopePubliees(Builder $q): Builder
    {
        return $q->where('statut', 'publiee');
    }

    /** Recherche simple : chaque mot doit figurer dans le titre, l'auteur, le résumé ou les mots-clés. */
    public function scopeRecherche(Builder $q, ?string $texte): Builder
    {
        foreach (preg_split('/\s+/u', trim((string) $texte), -1, PREG_SPLIT_NO_EMPTY) as $mot) {
            $motif = '%'.addcslashes($mot, '%_\\').'%';
            $q->where(fn ($w) => $w->where('titre', 'like', $motif)->orWhere('auteur', 'like', $motif)
                ->orWhere('resume', 'like', $motif)->orWhere('mots_cles', 'like', $motif));
        }

        return $q;
    }

    public function estPubliee(): bool
    {
        return $this->statut === 'publiee';
    }

    public function libelleStatut(): string
    {
        return self::STATUTS[$this->statut] ?? $this->statut;
    }

    /** Étape 2 : seuls les PDF s'ouvrent dans le lecteur intégré ; les autres formats se téléchargent. */
    public function peutEtreLue(): bool
    {
        return $this->document !== null && $this->document->mime === 'application/pdf';
    }

    /** Extension du fichier actuel (pdf, docx…), pour l'icône et l'affichage. */
    public function format(): ?string
    {
        return $this->document ? strtolower(pathinfo($this->document->nom_original, PATHINFO_EXTENSION)) : null;
    }
}
