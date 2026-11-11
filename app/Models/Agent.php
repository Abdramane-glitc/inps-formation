<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Agent de l'INPS (référentiel du personnel). Jamais supprimé : désactivation logique.
 */
class Agent extends Model
{
    protected $fillable = [
        'matricule', 'nom', 'prenom', 'civilite', 'direction_id', 'service_id', 'fonction',
        'statut_professionnel_id', 'email_pro', 'telephone_pro', 'source', 'reference_externe',
    ];

    protected function casts(): array
    {
        return ['actif' => 'boolean', 'date_desactivation' => 'date'];
    }

    public function direction(): BelongsTo
    {
        return $this->belongsTo(Direction::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function statutProfessionnel(): BelongsTo
    {
        return $this->belongsTo(Nomenclature::class, 'statut_professionnel_id');
    }

    public function inscriptions(): HasMany
    {
        return $this->hasMany(Inscription::class);
    }

    /** Formations diplômantes (2.5.0). */
    public function formationsDiplomantes(): HasMany
    {
        return $this->hasMany(FormationDiplomante::class);
    }

    public function user(): HasOne
    {
        return $this->hasOne(User::class);
    }

    /** Civilités possibles (10/11/2026) : facultatives, la liste du personnel n'en contient pas. */
    public const CIVILITES = ['M' => 'Monsieur', 'Mme' => 'Madame'];

    /** « MONSIEUR » / « MADAME » pour les documents officiels, ou chaîne vide si la civilité n'est pas connue. */
    public function civiliteMajuscules(): string
    {
        return mb_strtoupper(self::CIVILITES[$this->civilite] ?? '');
    }

    public function getNomCompletAttribute(): string
    {
        return mb_strtoupper($this->nom).' '.$this->prenom;
    }

    /** Cloisonnement : restreint la requête au périmètre visible par l'utilisateur. */
    public function scopeVisiblesPar(Builder $q, User $user): Builder
    {
        if ($user->aPermission('agents.voir_tous')) {
            return $q;
        }
        if ($user->aPermission('agents.voir_service') && $user->service_id) {
            // 11/11/2026 : les agents de son service, plus ceux de sa direction qui n'ont pas encore de service
            // (aujourd'hui aucun agent n'est rattaché à un service). Dès qu'un agent est rattaché à un autre service,
            // il sort du périmètre : la règle se resserre d'elle-même avec le rattachement.
            $direction = Service::whereKey($user->service_id)->value('direction_id');

            return $q->where(fn ($w) => $w->where('agents.service_id', $user->service_id)
                ->when($direction, fn ($w) => $w->orWhere(fn ($x) => $x->whereNull('agents.service_id')->where('agents.direction_id', $direction))));
        }

        return $q->whereRaw('1 = 0');
    }

    /** L'agent est-il dans le périmètre « de son service » de ce responsable (même règle que visiblesPar) ? */
    public function estDuPerimetreDe(User $u): bool
    {
        return $u->aPermission('agents.voir_service') && $u->service_id
            && ($this->service_id === $u->service_id
                || ($this->service_id === null && $this->direction_id !== null && $this->direction_id === Service::whereKey($u->service_id)->value('direction_id')));
    }

    public function scopeRecherche(Builder $q, ?string $terme): Builder
    {
        if (! $terme) {
            return $q;
        }
        $t = '%'.str_replace(['%', '_'], ['\%', '\_'], $terme).'%';

        return $q->where(fn ($w) => $w->where('matricule', 'like', $t)->orWhere('nom', 'like', $t)
            ->orWhere('prenom', 'like', $t)->orWhere('fonction', 'like', $t));
    }
}
