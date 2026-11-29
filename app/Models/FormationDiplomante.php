<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Formation diplômante d'un agent (2.5.0) : licence, master, doctorat… suivie dans un établissement.
 * Distincte des formations organisées par l'INPS (pas de sessions, de présences ni d'attestation INPS).
 * Saisie par la RH ; aucun montant n'est enregistré, seulement le type de prise en charge.
 *
 * 27/11/2026 (modèle de suivi de l'INPS) : filière, dates, coût total et prise en charge INPS en FCFA (visibles par la RH
 * seulement), progression, mention, autorisation. La contribution de l'agent est calculée ; le type de prise en charge peut
 * être déduit des montants ; la durée, des dates.
 */
class FormationDiplomante extends Model
{
    protected $table = 'formations_diplomantes';

    protected $fillable = ['agent_id', 'niveau', 'intitule', 'etablissement', 'ville', 'pays', 'annee_debut', 'duree_annees',
        'mode', 'prise_en_charge', 'situation', 'date_obtention', 'observations',
        'domaine', 'date_debut', 'date_fin_prevue', 'cout_total', 'prise_en_charge_inps', 'progression', 'mention', // 27/11/2026
        'autorisation_reference', 'autorisation_date'];

    public const NIVEAUX = ['licence' => 'Licence', 'master' => 'Master', 'doctorat' => 'Doctorat', 'bts_dut' => 'BTS / DUT',
        'certificat' => 'Certificat professionnel', 'autre' => 'Autre diplôme'];

    // « distance » s'affiche « En ligne » et « hybride » est ajouté le 27/11/2026 (modèle de l'INPS) ; les codes ne changent pas.
    public const MODES = ['presentiel' => 'Présentiel', 'cours_du_soir' => 'Cours du soir', 'distance' => 'En ligne', 'hybride' => 'Hybride'];

    public const PRISES_EN_CHARGE = ['inps_totale' => 'Totale par l\'INPS', 'inps_partielle' => 'Partielle par l\'INPS',
        'agent' => 'À ses frais', 'bourse' => 'Bourse ou partenaire'];

    // « En attente » et « Suspendu » : 27/11/2026 (modèle de l'INPS) ; « Diplôme obtenu » correspond à « Terminé ».
    public const SITUATIONS = ['en_attente' => 'En attente', 'en_cours' => 'En cours', 'suspendu' => 'Suspendu', 'obtenu' => 'Diplôme obtenu',
        'ajourne' => 'Ajourné', 'abandonne' => 'Abandonné'];

    /** Couleur du badge de situation (composant x-badge). */
    public const COULEURS = ['en_attente' => 'gris', 'en_cours' => 'bleu', 'suspendu' => 'orange', 'obtenu' => 'vert', 'ajourne' => 'orange', 'abandonne' => 'gris'];

    public const MENTIONS = ['sans_mention' => 'Sans mention', 'passable' => 'Passable', 'assez_bien' => 'Assez bien', 'bien' => 'Bien',
        'tres_bien' => 'Très bien', 'excellent' => 'Excellent'];

    protected function casts(): array
    {
        return ['date_obtention' => 'date', 'annee_debut' => 'integer', 'duree_annees' => 'integer', 'date_debut' => 'date', 'date_fin_prevue' => 'date',
            'autorisation_date' => 'date', 'cout_total' => 'integer', 'prise_en_charge_inps' => 'integer', 'progression' => 'integer'];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function createur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cree_par');
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    /** « 2026-2027 » */
    public function getAnneeAcademiqueAttribute(): string
    {
        return $this->annee_debut.'-'.($this->annee_debut + 1);
    }

    public function libelle(string $champ): string
    {
        $listes = ['niveau' => liste_choix('diplomante_niveaux'), 'mode' => liste_choix('diplomante_modes'), 'prise_en_charge' => liste_choix('diplomante_prises_en_charge'),
            'situation' => self::SITUATIONS, 'mention' => liste_choix('diplomante_mentions')];

        return $listes[$champ][$this->{$champ}] ?? (string) $this->{$champ};
    }

    /** Contribution de l'agent (FCFA) : coût total − prise en charge INPS ; null si le coût n'est pas connu. */
    public function getContributionAgentAttribute(): ?int
    {
        return $this->cout_total === null ? null : max(0, $this->cout_total - (int) $this->prise_en_charge_inps);
    }

    /** Sexe d'après la civilité de l'agent (Mme → F, M → M), comme la colonne « Sexe » du modèle de l'INPS. */
    public function getSexeAttribute(): ?string
    {
        return match ($this->agent?->civilite) {
            'Mme', 'Mlle' => 'F', 'M' => 'M', default => null
        };
    }

    /** Type de prise en charge déduit des montants : totale, partielle ou à ses frais ; null si le coût n'est pas connu. */
    public static function priseEnChargeDeduite(?int $cout, ?int $inps): ?string
    {
        if (! $cout) {
            return null;
        }

        return match (true) {
            (int) $inps >= $cout => 'inps_totale', (int) $inps > 0 => 'inps_partielle', default => 'agent'
        };
    }

    /** Durée en années déduite des dates (arrondie à l'année, au moins 1), si elle n'est pas saisie. */
    public static function dureeDeduite(?string $debut, ?string $fin): ?int
    {
        if (! $debut || ! $fin || $fin < $debut) {
            return null;
        }

        return max(1, min(10, (int) round(Carbon::parse($debut)->diffInMonths(Carbon::parse($fin)) / 12)));
    }

    /** Montant lisible : « 1 500 000 FCFA ». */
    public static function fcfa(?int $v): string
    {
        return $v === null ? '—' : number_format($v, 0, ',', ' ').' FCFA';
    }
}
