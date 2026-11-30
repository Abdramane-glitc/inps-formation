<?php

namespace Tests\Feature;

use App\Enums\StatutSession;
use Tests\TestCase;

/** 30/11/2026 : la liste des formations est classée selon leurs dates, pas selon leur création. */
class ListeFormationsTest extends TestCase
{
    public function test_ordre_a_terminer_puis_a_venir_puis_a_fixer_puis_passees(): void
    {
        $this->travelTo('2026-11-30 09:00');
        $rh = $this->utilisateur('responsable_drh');
        $f = fn (string $titre, string $debut, string $fin) => $this->nouvelleFormation($rh, ['intitule' => $titre, 'date_debut' => $debut, 'date_fin' => $fin]);

        // Créées volontairement dans le désordre
        $f('Lointaine', '2027-03-10', '2027-03-11');
        $ancienne = $f('Ancienne terminee', '2026-06-02', '2026-06-03');
        $ancienne->forceFill(['statut' => StatutSession::Terminee->value])->save();
        $f('Prochaine', '2026-12-03', '2026-12-04');
        $recente = $f('Recente terminee', '2026-11-10', '2026-11-12');
        $recente->forceFill(['statut' => StatutSession::Terminee->value])->save();
        $f('Oubliee a cloturer', '2026-11-20', '2026-11-21');
        $sansDates = $f('Dates a fixer', '2026-12-20', '2026-12-20');
        $sansDates->delete(); // formation sans période (comme une ligne du plan pas encore programmée)
        $f('En cours', '2026-11-29', '2026-12-01');

        $this->actingAs($rh)->get(route('formations.index'))->assertOk()->assertSeeInOrder([
            'Oubliee a cloturer', 'En cours', 'Prochaine', 'Lointaine', 'Dates a fixer', 'Recente terminee', 'Ancienne terminee',
        ]);
        // Les filtres gardent cet ordre
        $this->actingAs($rh)->get(route('formations.index', ['annee' => 2026]))->assertOk()
            ->assertSeeInOrder(['Oubliee a cloturer', 'En cours', 'Prochaine', 'Recente terminee', 'Ancienne terminee']);
    }
}
