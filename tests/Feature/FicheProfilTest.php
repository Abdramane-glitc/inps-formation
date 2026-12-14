<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Services\AccesAgentService;
use Tests\TestCase;

/** 14/12/2026 : fiche individuelle de profil professionnel (agent → RH), à la place du formulaire Google. */
class FicheProfilTest extends TestCase
{
    private function agentAvecCompte(string $matricule, $service = null): Agent
    {
        $service ??= $this->service1;
        $a = Agent::create(['matricule' => $matricule, 'nom' => 'TRAORE', 'prenom' => 'Awa', 'fonction' => 'Gestionnaire',
            'service_id' => $service->id, 'direction_id' => $service->direction_id]);
        app(AccesAgentService::class)->genererCodes([$a->id], $this->utilisateur('responsable_drh'));
        $a->fresh()->user->forceFill(['doit_changer_mot_de_passe' => false])->save();

        return $a->fresh();
    }

    private function donneesCompletes(array $plus = []): array
    {
        return array_replace_recursive([
            'localite' => 'Bamako', 'categorie_grade' => 'B2',
            'diplomes' => [
                ['intitule' => 'Licence en gestion', 'niveau' => 'licence', 'annee' => '2012', 'reconnaissance' => 'oui'],
                ['intitule' => '', 'niveau' => ''], // ligne vide ignorée
                ['intitule' => 'Master RH', 'niveau' => 'master', 'annee' => '2020', 'reconnaissance' => 'en_cours'],
            ],
            'competences' => [['competence' => 'Comptabilité générale', 'niveau' => 'avance'], ['competence' => '']],
            'besoins' => [['competence' => 'Excel avancé'], ['competence' => ''], ['competence' => 'Anglais']],
            'parcours' => "Depuis 2019 : gestionnaire à l'INPS",
            'confirmation' => '1', 'action' => 'envoyer',
        ], $plus);
    }

    public function test_parcours_complet_agent_puis_rh(): void
    {
        $rh = $this->utilisateur('responsable_drh');
        $a = $this->agentAvecCompte('PRO-1');
        $agent = $a->user;

        // L'agent voit l'invitation dans « Mon espace » et ouvre sa fiche, préremplie avec ce qui est connu
        $this->actingAs($agent)->get(route('espace.index'))->assertOk()->assertSee('Ma fiche de profil professionnel')->assertSee('Remplir ma fiche');
        $this->actingAs($agent)->get(route('espace.profil'))->assertOk()->assertSee('PRO-1')->assertSee('Gestionnaire')->assertSee('Mes diplômes')->assertSee('Mes besoins de formation')
            ->assertDontSee('Formations continues')
            ->assertSee('+ Ajouter un diplôme')->assertSee('+ Ajouter une compétence')->assertSee('diplomes[__N__][intitule]', false);

        // Brouillon incomplet : accepté, la RH n'est pas prévenue
        $this->actingAs($agent)->put(route('espace.profil.update'), ['localite' => '', 'action' => 'brouillon'])->assertRedirect(route('espace.profil'));
        $this->assertSame('brouillon', $a->fresh()->ficheProfil->statut);
        $this->assertSame(0, $rh->fresh()->notifications()->count());

        // Envoi incomplet : refusé avec des messages clairs
        $this->actingAs($agent)->put(route('espace.profil.update'), ['action' => 'envoyer'])
            ->assertSessionHasErrors(['localite', 'competences', 'confirmation']);
        // Diplôme sans niveau ni année : refusé
        $this->actingAs($agent)->put(route('espace.profil.update'), $this->donneesCompletes(['diplomes' => [0 => ['niveau' => '', 'annee' => '']]]))
            ->assertSessionHasErrors('diplomes');
        // Envoi complet : la RH est prévenue
        $this->actingAs($agent)->put(route('espace.profil.update'), $this->donneesCompletes())->assertRedirect(route('espace.profil'))->assertSessionHas('succes');
        $fiche = $a->fresh()->ficheProfil;
        $this->assertSame('envoyee', $fiche->statut);
        $this->assertCount(2, $fiche->diplomes, 'Les lignes vides sont ignorées.');
        $this->assertCount(1, $fiche->competences);
        $this->assertSame(['Excel avancé', 'Anglais'], array_column($fiche->besoins, 'competence'));
        $this->assertSame("Depuis 2019 : gestionnaire à l'INPS", $fiche->parcours);
        $this->assertSame('Nouvelle fiche de profil', $rh->fresh()->notifications()->first()->data['titre']);

        // RH : liste, compteur, fiche, export
        $this->actingAs($rh)->get(route('profils.index'))->assertOk()->assertSee('TRAORE Awa')->assertSee('À vérifier')->assertSee('Vérifier');
        $this->actingAs($rh)->get(route('profils.index', ['competence' => 'comptabilité']))->assertOk()->assertSee('PRO-1');
        $this->actingAs($rh)->get(route('profils.index', ['competence' => 'plomberie']))->assertOk()->assertDontSee('PRO-1');
        $this->actingAs($rh)->get(route('tableau-bord'))->assertOk()->assertSee('Fiches de profil');
        $this->actingAs($rh)->get(route('profils.show', $a))->assertOk()->assertSee('Licence en gestion')->assertSee('Master RH')->assertSee('Demande en cours')->assertSee('Excel avancé')->assertSee('Fiche vérifiée');
        $this->actingAs($rh)->get(route('profils.export'))->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        // Vérification
        $this->actingAs($rh)->post(route('profils.verifier', $a))->assertSessionHas('succes');
        $this->assertSame('verifiee', $fiche->fresh()->statut);
        $this->assertSame('Fiche de profil vérifiée', $agent->fresh()->notifications()->first()->data['titre']);

        // L'agent met à jour sa fiche : elle redevient « À vérifier » et la RH est prévenue
        $this->actingAs($agent)->put(route('espace.profil.update'), $this->donneesCompletes(['diplomes' => [2 => ['annee' => '2021']]]))->assertSessionHas('succes');
        $this->assertSame('envoyee', $fiche->fresh()->statut);
        $this->assertContains('Fiche de profil mise à jour', $rh->fresh()->notifications->pluck('data.titre'));

        // Renvoi à l'agent avec commentaire
        $this->actingAs($rh)->post(route('profils.renvoyer', $a), ['commentaire' => ''])->assertSessionHasErrors('commentaire');
        $this->actingAs($rh)->post(route('profils.renvoyer', $a), ['commentaire' => 'Ajoutez la référence du master.'])->assertSessionHas('succes');
        $this->assertSame('a_corriger', $fiche->fresh()->statut);
        $this->actingAs($agent)->get(route('espace.profil'))->assertOk()->assertSee('Ajoutez la référence du master.');
        $this->assertDatabaseHas('audit_logs', ['action' => 'profil.renvoi']);
    }

    public function test_droits_et_cloisonnement(): void
    {
        $a1 = $this->agentAvecCompte('PRO-A', $this->service1);
        $a2 = $this->agentAvecCompte('PRO-B', $this->service2);
        $this->actingAs($a1->user)->put(route('espace.profil.update'), $this->donneesCompletes())->assertSessionHas('succes');
        $this->actingAs($a2->user)->put(route('espace.profil.update'), $this->donneesCompletes())->assertSessionHas('succes');

        // Un agent ne voit pas les fiches des autres, ni la liste
        $this->actingAs($a1->user)->get(route('profils.index'))->assertForbidden();
        $this->actingAs($a1->user)->get(route('profils.show', $a2))->assertForbidden();

        // Le responsable du service 1 voit la fiche de son agent, en lecture seule, et pas celle du service 2
        $chef = $this->utilisateur('chef_service', $this->service1);
        $this->actingAs($chef)->get(route('profils.index'))->assertOk()->assertSee('PRO-A')->assertDontSee('PRO-B')->assertDontSee('Exporter (Excel)');
        $this->actingAs($chef)->get(route('profils.show', $a1))->assertOk()->assertSee('Licence en gestion')->assertDontSee('Fiche vérifiée');
        $this->actingAs($chef)->get(route('profils.show', $a2))->assertForbidden();
        $this->actingAs($chef)->post(route('profils.verifier', $a1))->assertForbidden();
        $this->actingAs($chef)->get(route('profils.export'))->assertForbidden();

        // Ligne ajoutée avec « + Ajouter » (numéro élevé) : enregistrée comme les autres
        $this->actingAs($a1->user)->put(route('espace.profil.update'), $this->donneesCompletes(['diplomes' => [7 => ['intitule' => 'Certificat', 'niveau' => 'autre', 'annee' => '2019', 'reconnaissance' => 'non']]]))->assertSessionHas('succes');
        $this->assertSame('Certificat', collect($a1->fresh()->ficheProfil->diplomes)->last()['intitule']);
        // Plus de 3 besoins : refusé
        $this->actingAs($a1->user)->put(route('espace.profil.update'), $this->donneesCompletes(['besoins' => [3 => ['competence' => 'Quatrième']]]))->assertSessionHasErrors('besoins');
    }
}
