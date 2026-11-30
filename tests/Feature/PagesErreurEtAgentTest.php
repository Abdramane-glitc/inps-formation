<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Services\AccesAgentService;
use Tests\TestCase;

/** 30/11/2026 : pages d'erreur en français ; un agent ne voit pas la recherche générale ; « mot de passe oublié » à jour. */
class PagesErreurEtAgentTest extends TestCase
{
    public function test_pages_d_erreur_en_francais(): void
    {
        $this->get('/page-qui-n-existe-pas')->assertNotFound()->assertSee('Page introuvable')->assertDontSee('Not Found');
        $this->actingAs($this->utilisateur('chef_service'))->get(route('agents.acces'))->assertForbidden()
            ->assertSee('Accès non autorisé')->assertSee('Vous ne disposez pas des droits nécessaires')->assertDontSee('Forbidden');
        auth()->logout();
        // Trop de tentatives de connexion : page « Trop de tentatives », plus « Too Many Requests »
        $derniere = null;
        for ($n = 0; $n < 8; $n++) {
            $derniere = $this->post(route('login.store'), ['email' => 'inconnu@exemple.invalid', 'password' => 'mauvais-mot']);
        }
        $derniere->assertStatus(429)->assertSee('Trop de tentatives')->assertDontSee('Too Many Requests');
    }

    public function test_agent_sans_recherche_generale_et_mot_de_passe_oublie(): void
    {
        $rh = $this->utilisateur('responsable_drh');
        $this->actingAs($rh)->get(route('formations.index'))->assertOk()->assertSee('Rechercher un agent', false);
        $a = Agent::create(['matricule' => 'REC-1', 'nom' => 'SIDIBE', 'prenom' => 'Fatou', 'service_id' => $this->service1->id, 'direction_id' => $this->service1->direction_id]);
        app(AccesAgentService::class)->genererCodes([$a->id], $rh);
        $compte = $a->fresh()->user;
        $compte->forceFill(['doit_changer_mot_de_passe' => false])->save();
        $this->actingAs($compte)->get(route('espace.index'))->assertOk()->assertDontSee('Rechercher un agent', false);
        auth()->logout();
        $this->get(route('password.request'))->assertOk()->assertSee('mot de passe provisoire de 6 chiffres', false)->assertDontSee('mot de passe temporaire');
    }
}
