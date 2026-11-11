<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Fiche de notation et d'évaluation du stagiaire (modèle INPS, 11/11/2026), remplie par l'encadreur sur papier et
 * reportée par la RH : 3 parties de 4 critères notés sur 5 (sous-totaux sur 20, total sur 60), appréciation générale.
 */
class StageEvaluation extends Model
{
    protected $fillable = ['encadreur', 'notes', 'points_forts', 'points_ameliorer', 'avis_global', 'appreciation', 'date_evaluation'];

    /** partie => [titre, [critère => libellé]] */
    public const PARTIES = [
        'professionnelles' => ['I. Compétences professionnelles', [
            'connaissance' => 'Connaissance et compréhension des tâches confiées',
            'adaptation' => 'Capacité d\'adaptation et d\'apprentissage',
            'qualite' => 'Qualité du travail rendu (rigueur, précision, respect des délais)',
            'initiative' => 'Initiative et autonomie',
        ]],
        'comportement' => ['II. Comportement et attitude', [
            'assiduite' => 'Assiduité et ponctualité',
            'equipe' => 'Esprit d\'équipe et collaboration',
            'hierarchie' => 'Respect de la hiérarchie et des consignes',
            'motivation' => 'Motivation et implication',
        ]],
        'transversales' => ['III. Compétences transversales', [
            'communication' => 'Communication orale et écrite',
            'analyse' => 'Capacité d\'analyse et de synthèse',
            'informatique' => 'Utilisation des outils informatiques',
            'creativite' => 'Créativité et esprit d\'initiative',
        ]],
    ];

    public const APPRECIATIONS = ['tres_satisfaisant' => 'Très satisfaisant', 'satisfaisant' => 'Satisfaisant', 'passable' => 'Passable', 'insuffisant' => 'Insuffisant'];

    /** Appréciation proposée d'après le total sur 60 : seuil minimal => appréciation. */
    public const SEUILS = [48 => 'tres_satisfaisant', 36 => 'satisfaisant', 30 => 'passable', 0 => 'insuffisant'];

    protected function casts(): array
    {
        return ['notes' => 'array', 'date_evaluation' => 'date'];
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(Stage::class);
    }

    public function saisiePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'saisie_par');
    }

    /** @return list<string> */
    public static function criteres(): array
    {
        return array_merge(...array_map(fn ($p) => array_keys($p[1]), array_values(self::PARTIES)));
    }

    public function note(string $critere): ?float
    {
        $n = $this->notes[$critere]['note'] ?? null;

        return $n === null ? null : (float) $n;
    }

    public function sousTotal(string $partie): float
    {
        return array_sum(array_map(fn ($c) => $this->note($c) ?? 0, array_keys(self::PARTIES[$partie][1])));
    }

    public function total(): float
    {
        return array_sum(array_map(fn ($p) => $this->sousTotal($p), array_keys(self::PARTIES)));
    }

    public static function appreciationProposee(float $total): string
    {
        foreach (self::SEUILS as $seuil => $code) {
            if ($total >= $seuil) {
                return $code;
            }
        }

        return 'insuffisant';
    }

    /** Note lisible : « 4 », « 3,5 ». */
    public static function format(?float $n): string
    {
        return $n === null ? '' : rtrim(rtrim(number_format($n, 1, ',', ''), '0'), ',');
    }
}
