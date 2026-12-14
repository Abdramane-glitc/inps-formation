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

    /** Fiche individuelle de profil professionnel (14/12/2026). */
    public function ficheProfil(): HasOne
    {
        return $this->hasOne(FicheProfil::class);
    }

    /** Immersions de l'agent (27/11/2026), les plus récentes d'abord. */
    public function immersions(): HasMany
    {
        return $this->hasMany(Stage::class)->where('type', Stage::IMMERSION)->orderByDesc('date_debut');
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
        if ($user->aPermission('agents.voir_service') && $user->aUneStructure()) {
            return $q->dansStructureDe($user);
        }

        return $q->whereRaw('1 = 0');
    }

    /**
     * Agents de la structure d'un compte, sans contrôle de droit.
     *  - Compte de service (11/11/2026) : les agents de son service, plus ceux de sa direction qui n'ont pas encore de service
     *    (aujourd'hui aucun agent n'est rattaché à un service). Dès qu'un agent est rattaché à un autre service, il sort du
     *    périmètre : la règle se resserre d'elle-même avec le rattachement.
     *  - Compte de direction (26/11/2026) : tous les agents de la direction, quel que soit leur service.
     */
    public function scopeDansStructureDe(Builder $q, User $user): Builder
    {
        if ($user->service_id) {
            $direction = Service::whereKey($user->service_id)->value('direction_id');

            return $q->where(fn ($w) => $w->where('agents.service_id', $user->service_id)
                ->when($direction, fn ($w) => $w->orWhere(fn ($x) => $x->whereNull('agents.service_id')->where('agents.direction_id', $direction))));
        }
        if ($user->direction_id) {
            $d = $user->direction_id;

            return $q->where(fn ($w) => $w->where('agents.direction_id', $d)
                ->orWhereIn('agents.service_id', Service::where('direction_id', $d)->select('id')));
        }

        return $q->whereRaw('1 = 0');
    }

    /**
     * Agents dont le service est exactement celui du compte (compte de service), ou de la direction (compte de direction) :
     * sert à compter les participants « de son service » sur les formations.
     */
    public function scopeDuServiceOuDeLaDirectionDe(Builder $q, User $user): Builder
    {
        if ($user->service_id) {
            return $q->where('agents.service_id', $user->service_id);
        }

        return $q->dansStructureDe($user);
    }

    /** L'agent est-il dans la structure de ce compte (même règle que dansStructureDe), sans contrôle de droit ? */
    public function estDansStructureDe(User $u): bool
    {
        if ($u->service_id) {
            return $this->service_id === $u->service_id
                || ($this->service_id === null && $this->direction_id !== null && $this->direction_id === Service::whereKey($u->service_id)->value('direction_id'));
        }
        if ($u->direction_id) {
            return $this->direction_id === $u->direction_id
                || ($this->service_id !== null && Service::whereKey($this->service_id)->value('direction_id') === $u->direction_id);
        }

        return false;
    }

    /** L'agent est-il dans le périmètre « de son service » de ce responsable (même règle que visiblesPar) ? */
    public function estDuPerimetreDe(User $u): bool
    {
        return $u->aPermission('agents.voir_service') && $this->estDansStructureDe($u);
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
