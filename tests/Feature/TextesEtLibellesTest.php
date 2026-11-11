<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AuditLog;
use App\Services\ActionService;
use App\Services\AttestationService;
use App\Services\ExportService;
use App\Services\InscriptionService;
use App\Support\Personnalisation as P;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** 11/11/2026 : textes des documents, libellés du menu et des listes modifiables sans toucher au code. */
class TextesEtLibellesTest extends TestCase
{
    private function cle(string $c): string
    {
        return 'v['.str_replace('.', '__', $c).']';
    }

    private function enregistrer($u, array $champs)
    {
        $donnees = [];
        foreach ($champs as $c => $v) {
            $donnees['v'][str_replace('.', '__', $c)] = $v;
        }

        return $this->actingAs($u)->put(route('admin.textes.update'), $donnees);
    }

    public function test_page_reservee_au_parametrage(): void
    {
        $this->actingAs($this->utilisateur('chef_service'))->get(route('admin.textes.index'))->assertForbidden();
        $this->actingAs($this->utilisateur('responsable_drh'))->get(route('admin.textes.index'))->assertOk()
            ->assertSee('Textes des documents')->assertSee('Je soussigné, Directeur Général')->assertSee('Listes de choix')
            ->assertSee('name="'.$this->cle('menu.besoins').'"', false);
    }

    public function test_remplissage_des_reperes_et_segments_facultatifs(): void
    {
        $h = P::remplir('{agent}, matricule {matricule}[, {fonction}][ à {lieu}] {inconnu} <b>', ['agent' => ['Oumar <DIARRA>', true], 'matricule' => 'M1', 'fonction' => '', 'lieu' => 'Bamako']);
        $this->assertSame('<strong>Oumar &lt;DIARRA&gt;</strong>, matricule M1 à Bamako {inconnu} &lt;b&gt;', $h, 'Texte échappé, segment vide retiré, repère inconnu laissé visible.');
    }

    public function test_texte_de_l_attestation_modifie_puis_retabli(): void
    {
        $rh = $this->utilisateur('responsable_drh');
        $ag = Agent::create(['matricule' => 'TX1', 'nom' => 'DIARRA', 'prenom' => 'Oumar', 'civilite' => 'M', 'service_id' => $this->service1->id]);
        $s = $this->nouvelleFormation($rh, ['lieu' => 'Bamako']);
        app(InscriptionService::class)->inscrire($s, [$ag->id], $rh);
        $ins = $s->inscriptions()->first();
        app(ActionService::class)->terminer($s->fresh(), [$ins->id], $rh);
        $a = app(AttestationService::class)->emettre($ins->fresh(), $rh);
        $html = fn () => view('pdf.attestation', ['a' => $a->fresh()->load('inscription.agent.direction', 'inscription.session.action'),
            'institution' => app(ExportService::class)->institution()])->render();

        $this->assertStringContainsString('<strong>MONSIEUR Oumar DIARRA</strong>, matricule TX1', $html());
        $this->assertStringContainsString('<strong>« Formation test »</strong>', $html());
        $this->assertStringContainsString('à Bamako', $html());

        $this->enregistrer($rh, ['texte.attestation.titre' => 'ATTESTATION DE STAGE',
            'texte.attestation.corps' => 'Le Directeur Général certifie que {agent} ({matricule}) a participé à {formation}[ à {lieu}][ ({fonction})].'])
            ->assertRedirect()->assertSessionHas('succes');
        $h = $html();
        $this->assertStringContainsString('ATTESTATION DE STAGE', $h);
        $this->assertStringContainsString('Le Directeur Général certifie que <strong>MONSIEUR Oumar DIARRA</strong> (TX1) a participé à <strong>« Formation test »</strong> à Bamako.', $h);
        $this->assertStringNotContainsString('Je soussigné', $h);
        $this->assertSame(1, AuditLog::where('action', 'textes.modification')->count());

        // Champ vidé : retour au texte d'origine
        $this->enregistrer($rh, ['texte.attestation.titre' => '', 'texte.attestation.corps' => ''])->assertRedirect();
        $this->assertStringContainsString('Je soussigné, Directeur Général', $html());
        $this->assertSame(0, DB::table('personnalisations')->count());
    }

    public function test_menu_et_listes_renommes(): void
    {
        $rh = $this->utilisateur('responsable_drh');
        $this->enregistrer($rh, ['menu.besoins' => 'Besoins de formation', 'menu.application' => 'Formation INPS Mali', 'section.gestion' => 'Formation',
            'liste.plan_parties.A' => 'Formateurs maison', 'liste.besoin_gravites.legere' => 'Petite gêne'])->assertRedirect();

        $this->actingAs($rh)->get(route('besoins.index'))->assertOk()->assertSee('Besoins de formation')->assertSee('Formation INPS Mali')
            ->assertSee('<title>', false)->assertDontSee('<span class="libelle-menu">Demandes</span>', false);
        $this->assertSame('Formateurs maison', liste_choix('plan_parties')['A']);
        $this->assertSame(['A', 'B'], array_keys(liste_choix('plan_parties')), 'Les codes ne changent pas.');
        $this->actingAs($this->utilisateur('chef_service'))->get(route('besoins.create'))->assertSee('Petite gêne');

        // Deux rubriques du même nom sont refusées
        $this->enregistrer($rh, ['section.suivi' => 'Administration'])->assertSessionHasErrors();
    }
}
