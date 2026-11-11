<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Action de formation du plan triennal (11/11/2026). Pour chaque année prévue, une ligne du plan de l'année
 * (PlanLigne) porte l'effectif, la période, le lieu et, en budget fixe, le montant.
 * Budget d'une année : effectif × coût par agent (mode « par_agent »), ou montant fixe de l'année (mode « forfait »).
 */
class PlanAction extends Model
{
    use SoftDeletes;

    protected $table = 'plan_triennal_actions';

    protected $fillable = ['partie', 'numero', 'intitule', 'objectif', 'duree_jours', 'direction_id', 'service_id', 'type', 'organisme_id',
        'mode_budget', 'cout_par_agent', 'observations'];

    public const PARTIES = [
        'A' => 'Formations animées par des formateurs internes',
        'B' => 'Formations animées par des cabinets de formation privés',
    ];

    public const MODES = ['par_agent' => 'Coût par agent × effectif', 'forfait' => 'Montant fixe par année'];

    protected function casts(): array
    {
        return ['duree_jours' => 'integer', 'cout_par_agent' => 'integer'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(PlanTriennal::class, 'plan_id');
    }

    public function lignes(): HasMany
    {
        return $this->hasMany(PlanLigne::class, 'plan_action_id');
    }

    public function direction(): BelongsTo
    {
        return $this->belongsTo(Direction::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function organisme(): BelongsTo
    {
        return $this->belongsTo(Organisme::class);
    }

    /** Ligne de l'année (null si l'action n'est pas prévue cette année-là). */
    public function ligne(int $annee): ?PlanLigne
    {
        return $this->lignes->first(fn (PlanLigne $l) => $l->plan?->annee === $annee);
    }

    public function budgetTotal(): int
    {
        return (int) $this->lignes->sum(fn (PlanLigne $l) => $l->budget() ?? 0);
    }

    /** Ce qui manque pour valider le plan (vide si l'action est complète). @return list<string> */
    public function manques(): array
    {
        if ($this->lignes->isEmpty()) {
            return ['aucune année prévue (effectif)'];
        }

        return $this->lignes->filter(fn (PlanLigne $l) => ! $l->budget())->map(fn (PlanLigne $l) => 'budget '.$l->plan?->annee)->values()->all();
    }
}
