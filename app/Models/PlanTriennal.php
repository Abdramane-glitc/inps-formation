<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Plan triennal de formation (11/11/2026) : 3 années (par exemple 2025-2027), des actions de formation en parties A et B,
 * une seule validation pour les 3 ans. Chaque année a son plan annuel (PlanAnnuel), où se programment les formations.
 */
class PlanTriennal extends Model
{
    protected $table = 'plans_triennaux';

    protected $fillable = ['annee_debut', 'annee_fin'];

    protected function casts(): array
    {
        return ['valide_le' => 'datetime', 'annee_debut' => 'integer', 'annee_fin' => 'integer'];
    }

    public function actions(): HasMany
    {
        return $this->hasMany(PlanAction::class, 'plan_id');
    }

    public function plansAnnuels(): HasMany
    {
        return $this->hasMany(PlanAnnuel::class, 'plan_triennal_id');
    }

    public function validePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'valide_par');
    }

    public function estValide(): bool
    {
        return $this->valide_le !== null;
    }

    /** @return list<int> */
    public function annees(): array
    {
        return range($this->annee_debut, $this->annee_fin);
    }

    public function libelle(): string
    {
        return $this->annee_debut.'-'.$this->annee_fin;
    }

    /** Première année du cycle de 3 ans qui contient cette année (cycles 2025-2027, 2028-2030…). */
    public static function debutDuCycle(int $annee): int
    {
        return 2025 + 3 * (int) floor(($annee - 2025) / 3);
    }

    /** Le plan triennal qui contient cette année (créé au besoin). */
    public static function pourAnnee(int $annee): self
    {
        return self::where('annee_debut', '<=', $annee)->where('annee_fin', '>=', $annee)->first()
            ?? self::create(['annee_debut' => $d = self::debutDuCycle($annee), 'annee_fin' => $d + 2]);
    }
}
