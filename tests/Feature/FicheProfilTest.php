<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\FicheProfil;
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
            'localite' => 'Bamako', 'categorie_grade' => 'B2', 'date_entree_inps' => '2015-03-01',
            'diplomes' => [
                ['rubrique' => 'reconnu', 'intitule' => 'Licence en gestion', 'niveau' => 'Licence', 'specialite' => 'Gestion', 'etablissement' => 'FSEG', 'pays' => 'Mali', 'annee' => '2012', 'reference' => 'REC-12'],
                ['rubrique' => 'reconnu', 'intitule' => '', 'niveau' => ''], // ligne vide ignorée
                ['rubrique' => 'autre', 'intitule' => 'Master RH', 'niveau' => 'Master', 'specialite' => 'Ressources humaines', 'etablissement' => 'USJPB', 'pays' => 'Mali', 'annee' => '2020', 'situation' => 'en_cours'],
            ],
            'experiences' => [['periode' => 'depuis 2019', 'organisme' => 'INPS', 'poste' => 'Gestionnaire', 'missions' => 'Suivi des dossiers']],
            'competences' => [['competence' => 'Comptabilité générale', 'type' => 'professionnelle', 'niveau' => 'avance', 'exemple' => 'Clôture annuelle'], ['competence' => '']],
            'besoins' => [['competence' => 'Excel avancé', 'tache' => 'Tableaux de suivi']],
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
        $this->actingAs($agent)->get(route('espace.profil'))->assertOk()->assertSee('PRO-1')->assertSee('Gestionnaire')->assertSee('Diplômes reconnus par');

        // Brouillon incomplet : accepté, la RH n'est pas prévenue
        $this->actingAs($agent)->put(route('espace.profil.update'), ['localite' => '', 'action' => 'brouillon'])->assertRedirect(route('espace.profil'));
        $this->assertSame('brouillon', $a->fresh()->ficheProfil->statut);
        $this->assertSame(0, $rh->fresh()->notifications()->count());

        // Envoi incomplet : refusé avec des messages clairs
        $this->actingAs($agent)->put(route('espace.profil.update'), ['action' => 'envoyer'])
            ->assertSessionHasErrors(['localite', 'experiences', 'competences', 'confirmation']);
        // Envoi complet : la RH est prévenue
        $this->actingAs($agent)->put(route('espace.profil.update'), $this->donneesCompletes())->assertRedirect(route('espace.profil'))->assertSessionHas('succes');
        $fiche = $a->fresh()->ficheProfil;
        $this->assertSame('envoyee', $fiche->statut);
        $this->assertCount(2, $fiche->diplomes, 'Les lignes vides sont ignorées.');
        $this->assertCount(1, $fiche->competences);
        $this->assertSame('Nouvelle fiche de profil', $rh->fresh()->notifications()->first()->data['titre']);

        // RH : liste, compteur, fiche, export
        $this->actingAs($rh)->get(route('profils.index'))->assertOk()->assertSee('TRAORE Awa')->assertSee('À vérifier')->assertSee('Vérifier');
        $this->actingAs($rh)->get(route('profils.index', ['competence' => 'comptabilité']))->assertOk()->assertSee('PRO-1');
        $this->actingAs($rh)->get(route('profils.index', ['competence' => 'plomberie']))->assertOk()->assertDontSee('PRO-1');
        $this->actingAs($rh)->get(route('tableau-bord'))->assertOk()->assertSee('Fiches de profil');
        $this->actingAs($rh)->get(route('profils.show', $a))->assertOk()->assertSee('Licence en gestion')->assertSee('Master RH')->assertSee('Demande en cours')->assertSee('Fiche vérifiée');
        $this->actingAs($rh)->get(route('profils.export'))->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        // Vérification : un avis par diplôme obligatoire
        $this->actingAs($rh)->post(route('profils.verifier', $a), ['avis' => [0 => 'reconnu']])->assertSessionHas('erreur');
        $this->actingAs($rh)->post(route('profils.verifier', $a), ['avis' => [0 => 'reconnu', 1 => 'non_reconnu']])->assertSessionHas('succes');
        $fiche = $fiche->fresh();
        $this->assertSame('verifiee', $fiche->statut);
        $this->assertSame(['reconnu', 'non_reconnu'], array_column($fiche->diplomes, 'avis'));
        $this->assertSame('Fiche de profil vérifiée', $agent->fresh()->notifications()->first()->data['titre']);

        // L'agent met à jour sa fiche : l'avis sur le diplôme inchangé est gardé, la fiche redevient « À vérifier »
        $this->actingAs($agent)->put(route('espace.profil.update'), $this->donneesCompletes(['diplomes' => [2 => ['annee' => '2021']]]))->assertSessionHas('succes');
        $fiche = $fiche->fresh();
        $this->assertSame('envoyee', $fiche->statut);
        $this->assertSame(['reconnu', null], [$fiche->diplomes[0]['avis'] ?? null, $fiche->diplomes[1]['avis'] ?? null]);
        $this->assertSame('Fiche de profil mise à jour', $rh->fresh()->notifications()->first()->data['titre']);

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
        $this->actingAs($chef)->post(route('profils.verifier', $a1), ['avis' => ['reconnu', 'reconnu']])->assertForbidden();
        $this->actingAs($chef)->get(route('profils.export'))->assertForbidden();

        // L'avis de la RH ne peut pas être envoyé par l'agent lui-même
        $this->actingAs($a1->user)->put(route('espace.profil.update'), $this->donneesCompletes(['diplomes' => [0 => ['avis' => 'reconnu']]]));
        $this->assertArrayNotHasKey('avis', FicheProfil::where('agent_id', $a1->id)->first()->diplomes[0]);
    }
}
