<?php

namespace App\Models;

use App\Support\Personnalisation;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Stage (11/11/2026, service SFPPS de la DRH). Un stagiaire n'est pas un agent : ses informations sont sur la fiche.
 * Statut enregistré : demande reçue, acceptée, refusée ou annulée. Pour un stage accepté, l'étape (à venir, en cours,
 * rapport attendu ou en retard, rapport déposé, attestation délivrée) se déduit des dates : voir etape().
 */
class Stage extends Model
{
    protected $fillable = ['type', 'civilite', 'nom', 'prenom', 'telephone', 'email', 'niveau_etude', 'filiere', 'etablissement',
        'date_demande', 'observations'];

    public const TYPES = ['stage' => 'Stage', 'perfectionnement' => 'Stage de perfectionnement', 'fin_etudes' => 'Stage de fin d\'études'];

    public const STATUTS = ['recue' => 'Demande reçue', 'acceptee' => 'Acceptée', 'refusee' => 'Refusée', 'annulee' => 'Annulée'];

    /** Étapes affichées : code => [libellé, couleur du badge]. */
    public const ETAPES = [
        'demande' => ['Demande reçue', 'orange'],
        'a_venir' => ['À venir', 'bleu'],
        'en_cours' => ['En cours', 'bleu'],
        'rapport_attendu' => ['Rapport attendu', 'orange'],
        'rapport_retard' => ['Rapport en retard', 'rouge'],
        'rapport_depose' => ['Rapport déposé', 'vert'],
        'attestation' => ['Attestation délivrée', 'vert'],
        'refusee' => ['Refusée', 'rouge'],
        'annulee' => ['Annulée', 'gris'],
    ];

    public const CIVILITES = ['M' => 'M.', 'Mme' => 'Mme'];

    protected function casts(): array
    {
        return ['date_demande' => 'date', 'date_programme' => 'date', 'date_debut' => 'date', 'date_fin' => 'date',
            'rapport_depose_le' => 'date', 'attestation_le' => 'date', 'decide_le' => 'datetime'];
    }

    public function affectations(): HasMany
    {
        return $this->hasMany(StageAffectation::class)->orderBy('ordre')->orderBy('date_debut');
    }

    public function evaluation(): HasOne
    {
        return $this->hasOne(StageEvaluation::class);
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    public function createur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cree_par');
    }

    public function decideur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decide_par');
    }

    public static function delaiRapport(): int
    {
        return max(0, (int) Parametre::valeur('stages.delai_rapport_jours', 30));
    }

    public function getNomCompletAttribute(): string
    {
        return trim($this->prenom.' '.mb_strtoupper($this->nom));
    }

    /** « Madame Awa KONE » pour les documents. */
    public function nomOfficiel(): string
    {
        $c = ['M' => 'Monsieur', 'Mme' => 'Madame'][$this->civilite] ?? null;

        return trim(($c ? $c.' ' : '').$this->nom_complet);
    }

    public function libelleType(): string
    {
        return Personnalisation::liste('stage_types')[$this->type] ?? $this->type;
    }

    /** Date limite de dépôt du rapport (fin du stage + délai). */
    public function limiteRapport(): ?CarbonInterface
    {
        return $this->date_fin?->copy()->addDays(self::delaiRapport());
    }

    public function etape(): string
    {
        if ($this->statut !== 'acceptee') {
            return ['recue' => 'demande', 'refusee' => 'refusee', 'annulee' => 'annulee'][$this->statut] ?? 'demande';
        }
        $aujourdhui = today();
        if ($this->attestation_reference) {
            return 'attestation';
        }
        if ($this->rapport_depose_le) {
            return 'rapport_depose';
        }
        if (! $this->date_debut || $aujourdhui->lt($this->date_debut)) {
            return 'a_venir';
        }
        if ($aujourdhui->lte($this->date_fin)) {
            return 'en_cours';
        }

        return $aujourdhui->gt($this->limiteRapport()) ? 'rapport_retard' : 'rapport_attendu';
    }

    /** Filtre par étape, en SQL (même règle que etape()). */
    public function scopeEtape(Builder $q, string $etape): Builder
    {
        $j = today()->toDateString();
        $limite = today()->subDays(self::delaiRapport())->toDateString(); // fin < limite ⇔ aujourd'hui > fin + délai
        $acceptee = fn ($w) => $w->where('statut', 'acceptee')->whereNull('attestation_reference');

        return match ($etape) {
            'demande' => $q->where('statut', 'recue'),
            'refusee', 'annulee' => $q->where('statut', $etape),
            'attestation' => $q->where('statut', 'acceptee')->whereNotNull('attestation_reference'),
            'rapport_depose' => $acceptee($q)->whereNotNull('rapport_depose_le'),
            'a_venir' => $acceptee($q)->whereNull('rapport_depose_le')->where(fn ($w) => $w->whereNull('date_debut')->orWhere('date_debut', '>', $j)),
            'en_cours' => $acceptee($q)->whereNull('rapport_depose_le')->where('date_debut', '<=', $j)->where('date_fin', '>=', $j),
            'rapport_attendu' => $acceptee($q)->whereNull('rapport_depose_le')->where('date_fin', '<', $j)->where('date_fin', '>=', $limite),
            'rapport_retard' => $acceptee($q)->whereNull('rapport_depose_le')->where('date_fin', '<', $limite),
            default => $q,
        };
    }

    /** Durée lisible : « deux (2) mois », « un (1) an », « trois (3) semaines ». */
    public function dureeLisible(): ?string
    {
        if (! $this->date_debut || ! $this->date_fin) {
            return null;
        }
        $lettres = [1 => 'un', 'deux', 'trois', 'quatre', 'cinq', 'six', 'sept', 'huit', 'neuf', 'dix', 'onze', 'douze'];
        $jours = $this->date_debut->diffInDays($this->date_fin) + 1;
        $mois = (int) round($jours / 30.44);
        if ($mois >= 12 && $mois % 12 <= 1) {
            $ans = intdiv($mois, 12);

            return ($lettres[$ans] ?? $ans).' ('.$ans.') an'.($ans > 1 ? 's' : '');
        }
        if ($mois >= 1) {
            return ($lettres[$mois] ?? $mois).' ('.$mois.') mois';
        }
        $semaines = max(1, (int) round($jours / 7));

        return $jours < 7 ? $jours.' jour'.($jours > 1 ? 's' : '') : ($lettres[$semaines] ?? $semaines).' ('.$semaines.') semaine'.($semaines > 1 ? 's' : '');
    }

    /** Période : « du 14 avril 2025 au 17 juin 2025 ». */
    public function periodeLisible(bool $longue = true): ?string
    {
        if (! $this->date_debut) {
            return null;
        }
        $f = fn ($d) => $longue ? $d->locale('fr')->translatedFormat('d F Y') : $d->format('d/m/Y');

        return $this->date_debut->isSameDay($this->date_fin) ? 'le '.$f($this->date_debut) : 'du '.$f($this->date_debut).' au '.$f($this->date_fin);
    }

    /** Recalcule la période à partir des affectations. */
    public function recalculerPeriode(): void
    {
        $this->date_debut = $this->affectations()->min('date_debut');
        $this->date_fin = $this->affectations()->max('date_fin');
    }
}
