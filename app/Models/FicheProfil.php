<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Fiche individuelle de profil professionnel (14/12/2026), une par agent.
 * Remplie par l'agent dans « Mon espace » (brouillon, puis envoi), vérifiée par la RH (droit profils.gerer),
 * consultable en lecture seule par le responsable de la structure de l'agent.
 */
class FicheProfil extends Model
{
    protected $table = 'fiches_profil';

    protected $fillable = [
        'localite', 'service_division', 'categorie_grade', 'contact', 'date_entree_inps', 'date_prise_fonction',
        'diplomes', 'experiences', 'formations', 'competences', 'besoins',
    ];

    /** État de la fiche : code => [libellé, couleur du badge]. « non remplie » = pas de fiche. */
    public const STATUTS = [
        'brouillon' => ['En cours de saisie', 'gris'],
        'envoyee' => ['À vérifier', 'orange'],
        'a_corriger' => ['À corriger par l\'agent', 'rouge'],
        'verifiee' => ['Vérifiée', 'vert'],
    ];

    /** Diplôme : déjà reconnu par l'INPS, ou autre diplôme (reconnaissance à demander). */
    public const RUBRIQUES = ['reconnu' => 'Reconnu par l\'INPS', 'autre' => 'Autre diplôme'];

    /** Situation de la demande de reconnaissance d'un « autre diplôme » (comme dans le formulaire de la DRH). */
    public const SITUATIONS = ['en_cours' => 'Demande en cours', 'aucune' => 'Aucune demande déposée', 'autre' => 'Autre situation'];

    /** Avis de la RH sur un diplôme. */
    public const AVIS = ['reconnu' => 'Reconnu', 'non_reconnu' => 'Non reconnu'];

    public const TYPES_COMPETENCE = ['professionnelle' => 'Professionnelle', 'numerique' => 'Numérique', 'linguistique' => 'Langue'];

    public const NIVEAUX_COMPETENCE = ['debutant' => 'Débutant', 'autonome' => 'Autonome', 'avance' => 'Avancé'];

    /** Champs de chaque ligne des listes (les lignes vides sont ignorées à l'enregistrement). */
    public const LISTES = [
        'diplomes' => ['rubrique', 'intitule', 'niveau', 'specialite', 'etablissement', 'pays', 'annee', 'reference', 'situation', 'avis'],
        'experiences' => ['periode', 'organisme', 'poste', 'missions'],
        'formations' => ['intitule', 'organisme', 'annee', 'duree', 'attestation'],
        'competences' => ['competence', 'type', 'niveau', 'exemple'],
        'besoins' => ['competence', 'tache'],
    ];

    /** Champ qui doit être rempli pour qu'une ligne compte. */
    public const CHAMP_PRINCIPAL = ['diplomes' => 'intitule', 'experiences' => 'poste', 'formations' => 'intitule', 'competences' => 'competence', 'besoins' => 'competence'];

    protected function casts(): array
    {
        return [
            'date_entree_inps' => 'date', 'date_prise_fonction' => 'date',
            'diplomes' => 'array', 'experiences' => 'array', 'formations' => 'array', 'competences' => 'array', 'besoins' => 'array',
            'envoyee_le' => 'datetime', 'verifiee_le' => 'datetime',
        ];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function verifieePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verifiee_par');
    }

    public function libelleStatut(): string
    {
        return self::STATUTS[$this->statut][0] ?? $this->statut;
    }

    public function couleurStatut(): string
    {
        return self::STATUTS[$this->statut][1] ?? 'gris';
    }

    /** Lignes d'une liste (jamais null). */
    public function lignes(string $liste): array
    {
        return array_values($this->{$liste} ?? []);
    }

    /** Diplômes d'une rubrique (« reconnu » ou « autre »), avec leur position dans la liste complète. */
    public function diplomesDe(string $rubrique): array
    {
        return array_filter($this->lignes('diplomes'), fn ($d) => ($d['rubrique'] ?? 'autre') === $rubrique);
    }
}
