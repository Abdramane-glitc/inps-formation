<?php

namespace Tests\Feature;

use App\Http\Controllers\AideController;
use Tests\TestCase;

/** 14/12/2026 : Aide — guides d'utilisation par profil, intégrés à l'application. */
class AideTest extends TestCase
{
    public function test_un_agent_ouvre_directement_son_guide(): void
    {
        $agent = $this->utilisateur('agent');

        $this->actingAs($agent)->get(route('aide.index'))->assertRedirect(route('aide.show', 'agent'));
        $this->actingAs($agent)->get(route('aide.show', 'agent'))->assertOk()
            ->assertSee('Guide de l')
            ->assertSee('Imprimer / PDF')
            ->assertSee('id="1-premiere-connexion"', false) // titres numérotés pour le sommaire
            ->assertSee('href="#4-ma-fiche-de-profil-professionnel"', false)
            ->assertSee(asset('images/aide/agent/connexion.png'), false)
            ->assertDontSee('Tous les guides');
    }

    public function test_les_guides_des_autres_profils_sont_reserves(): void
    {
        $agent = $this->utilisateur('agent');
        $this->actingAs($agent)->get(route('aide.show', 'inconnu'))->assertNotFound();
        $this->actingAs($agent)->get(route('aide.show', 'rh'))->assertForbidden();
        $this->actingAs($agent)->get(route('aide.show', 'administrateur'))->assertForbidden();

        $chef = $this->utilisateur('chef_service');
        $this->actingAs($chef)->get(route('aide.index'))->assertRedirect(route('aide.show', 'responsable'));
        $this->actingAs($chef)->get(route('aide.show', 'responsable'))->assertOk()->assertSee('Demander une formation');
        $this->actingAs($chef)->get(route('aide.show', 'rh'))->assertForbidden();
    }

    public function test_la_rh_et_l_administrateur_voient_tous_les_guides(): void
    {
        foreach (['responsable_drh' => 'rh', 'dsi' => 'administrateur'] as $role => $sien) {
            $u = $this->utilisateur($role);
            $this->actingAs($u)->get(route('aide.index'))->assertOk()
                ->assertSee(route('aide.show', 'agent'), false)
                ->assertSee(route('aide.show', 'responsable'), false)
                ->assertSee(route('aide.show', 'rh'), false)
                ->assertSee(route('aide.show', 'administrateur'), false)
                ->assertSee('Votre profil');
            foreach (array_keys(AideController::GUIDES) as $guide) {
                $this->actingAs($u)->get(route('aide.show', $guide))->assertOk()->assertSee('Tous les guides');
            }
            $this->actingAs($u)->get(route('aide.show', $sien))->assertOk();
        }
    }

    public function test_le_menu_propose_l_aide_a_tous(): void
    {
        $this->actingAs($this->utilisateur('agent'))->get(route('espace.index'))->assertOk()
            ->assertSee(route('aide.index'), false);
        auth()->logout();
        $this->get(route('aide.index'))->assertRedirect(route('login'));
    }

    public function test_le_html_ecrit_dans_un_guide_est_ignore(): void
    {
        $fichier = resource_path('guides/rh.md');
        $existait = is_file($fichier);
        $avant = $existait ? file_get_contents($fichier) : null;
        file_put_contents($fichier, "## Essai\n\n<script>alert(1)</script>\n\n[lien](javascript:alert(1))\n");
        try {
            $this->actingAs($this->utilisateur('responsable_drh'))->get(route('aide.show', 'rh'))->assertOk()
                ->assertDontSee('<script>alert(1)</script>', false)
                ->assertDontSee('javascript:alert', false);
        } finally {
            $existait ? file_put_contents($fichier, $avant) : unlink($fichier);
        }
    }
}
