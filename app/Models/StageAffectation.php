<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Une période du stage dans une structure d'accueil, avec son encadreur (11/11/2026). */
class StageAffectation extends Model
{
    protected $fillable = ['ordre', 'direction_id', 'service_id', 'structure', 'date_debut', 'date_fin', 'encadreur'];

    protected function casts(): array
    {
        return ['date_debut' => 'date', 'date_fin' => 'date', 'ordre' => 'integer'];
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(Stage::class);
    }

    public function direction(): BelongsTo
    {
        return $this->belongsTo(Direction::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** Nom de la structure d'accueil : service, sinon direction, sinon texte libre. */
    public function libelleStructure(): string
    {
        $dir = $this->direction ?? $this->service?->direction;
        $sigleDir = $dir?->sigle ? ' ('.$dir->sigle.')' : '';
        if ($this->service) {
            return $this->service->nom.($dir ? ' — '.($dir->sigle ?: $dir->nom) : '').($this->structure ? ', '.$this->structure : '');
        }
        if ($this->direction) {
            return $this->direction->nom.$sigleDir.($this->structure ? ', '.$this->structure : '');
        }

        return (string) $this->structure;
    }

    /** Nom court pour les ampliations (sigle de la direction si connu). */
    public function libelleCourt(): string
    {
        $dir = $this->direction ?? $this->service?->direction;

        return $dir?->sigle ?: ($this->structure ?: ($this->service?->nom ?? $dir?->nom ?? ''));
    }
}
