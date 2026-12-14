<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Fiche individuelle de profil professionnel (14/12/2026), une par agent.
 * Remplie par l'agent dans « Mon espace » (brouillon, puis envoi), vérifiée par la RH (droit profils.gerer),
 * consultable en lecture seule par le responsable de la structure de l'agent.
 * Version simplifiée (14/12/2026) : informations, diplômes, compétences, besoins de formation, parcours en texte libre.
 * Les colonnes de la première version (dates, contact, formations continues…) restent en base, sans être saisies.
 */
class FicheProfil extends Model
{
    protected $table = 'fiches_profil';

    protected $fillable = [
        'localite', 'categorie_grade', 'parcours', 'diplomes', 'competences', 'besoins',
    ];

    /** État de la fiche : code => [libellé, couleur du badge]. « non remplie » = pas de fiche. */
    public const STATUTS = [
        'brouillon' => ['En cours de saisie', 'gris'],
        'envoyee' => ['À vérifier', 'orange'],
        'a_corriger' => ['À corriger par l\'agent', 'rouge'],
        'verifiee' => ['Vérifiée', 'vert'],
    ];

    /** Niveau d'un diplôme (liste courte, version simplifiée du 14/12/2026). */
    public const NIVEAUX_DIPLOME = ['bac' => 'BAC', 'bts_dut' => 'BTS / DUT', 'licence' => 'Licence', 'master' => 'Master', 'doctorat' => 'Doctorat', 'autre' => 'Autre'];

    /** Le diplôme est-il reconnu par l'INPS ? */
    public const RECONNAISSANCES = ['oui' => 'Oui', 'non' => 'Non', 'en_cours' => 'Demande en cours'];

    public const NIVEAUX_COMPETENCE = ['debutant' => 'Débutant', 'autonome' => 'Autonome', 'avance' => 'Avancé'];

    /** Champs de chaque ligne des listes (les lignes vides sont ignorées à l'enregistrement). */
    public const LISTES = [
        'diplomes' => ['intitule', 'niveau', 'annee', 'reconnaissance'],
        'competences' => ['competence', 'niveau'],
        'besoins' => ['competence'], // « formation souhaitée », par ordre de priorité
    ];

    /** Champ qui doit être rempli pour qu'une ligne compte. */
    public const CHAMP_PRINCIPAL = ['diplomes' => 'intitule', 'competences' => 'competence', 'besoins' => 'competence'];

    /** Nombre de besoins de formation demandés. */
    public const BESOINS_MAX = 3;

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
}
