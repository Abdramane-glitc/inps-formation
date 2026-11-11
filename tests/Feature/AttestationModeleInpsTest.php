<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Parametre;
use App\Services\ActionService;
use App\Services\AttestationService;
use App\Services\ExportService;
use App\Services\ImportService;
use App\Services\InscriptionService;
use Tests\TestCase;

/**
 * 10/11/2026 : attestation de formation au modèle des attestations de l'INPS (en-têtes, « Je soussigné… »,
 * « En foi de quoi… », signature réglable) et civilité facultative des agents.
 */
class AttestationModeleInpsTest extends TestCase
{
    private function attestation(array $agent)
    {
        $rh = $this->utilisateur('responsable_drh');
        $ag = Agent::create($agent + ['nom' => 'DIARRA', 'prenom' => 'Oumar', 'service_id' => $this->service1->id, 'direction_id' => $this->service1->direction_id]);
        $s = $this->nouvelleFormation($rh);
        app(InscriptionService::class)->inscrire($s, [$ag->id], $rh);
        $ins = $s->inscriptions()->first();
        app(ActionService::class)->terminer($s->fresh(), [$ins->id], $rh);

        return [$rh, app(AttestationService::class)->emettre($ins->fresh(), $rh)];
    }

    private function html($a): string
    {
        return view('pdf.attestation', ['a' => $a->load('inscription.agent.direction', 'inscription.session.action'),
            'institution' => app(ExportService::class)->institution()])->render();
    }

    public function test_attestation_au_modele_inps_avec_signataire_et_civilite(): void
    {
        Parametre::where('cle', 'institution.signataire_attestation')->update(['valeur' => 'La Directrice des Ressources humaines']);
        Parametre::where('cle', 'institution.signataire_nom')->update(['valeur' => 'MADAME Exemple SIGNATAIRE']);
        Parametre::viderCache();
        [$rh, $a] = $this->attestation(['matricule' => 'ATT-1', 'civilite' => 'M']);

        $h = $this->html($a);
        foreach (['REPUBLIQUE DU MALI', 'Un Peuple – Un But – Une Foi', 'DIRECTION GENERALE', 'Bamako, le', 'ATTESTATION DE FORMATION',
            'Je soussigné, Directeur Général de l', 'MONSIEUR Oumar DIARRA', 'matricule ATT-1', 'a suivi la formation',
            'En foi de quoi, la présente attestation lui est délivrée pour servir et valoir ce que de droit.',
            'P/LE DIRECTEUR GENERAL P/O', 'LA DIRECTRICE DES RESSOURCES HUMAINES', 'MADAME Exemple SIGNATAIRE', $a->reference] as $texte) {
            $this->assertStringContainsString($texte, $h, "Absent de l'attestation : $texte");
        }
        $this->actingAs($rh)->get(route('attestations.pdf', $a))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_sans_civilite_le_nom_seul_est_imprime(): void
    {
        [, $a] = $this->attestation(['matricule' => 'ATT-2']);
        $h = $this->html($a);
        $this->assertStringContainsString('atteste que :', $h);
        $this->assertStringContainsString('<strong>Oumar DIARRA</strong>', $h);
        $this->assertStringNotContainsString('MONSIEUR Oumar', $h);
        $this->assertStringNotContainsString('MADAME Oumar', $h);
    }

    public function test_civilite_reconnue_a_l_import_et_dans_la_fiche(): void
    {
        $this->assertSame('M', ImportService::civilite('H'));
        $this->assertSame('M', ImportService::civilite('Monsieur'));
        $this->assertSame('Mme', ImportService::civilite('F'));
        $this->assertSame('Mme', ImportService::civilite('Mme.'));
        $this->assertSame('Mme', ImportService::civilite('Féminin'));
        $this->assertNull(ImportService::civilite('X'));

        $rh = $this->utilisateur('responsable_drh');
        $ag = Agent::create(['matricule' => 'ATT-3', 'nom' => 'GUIROU', 'prenom' => 'Alice', 'service_id' => $this->service1->id]);
        $this->actingAs($rh)->get(route('agents.edit', $ag))->assertOk()->assertSee('Civilité (facultatif)');
        $this->actingAs($rh)->put(route('agents.update', $ag), ['matricule' => 'ATT-3', 'nom' => 'GUIROU', 'prenom' => 'Alice', 'civilite' => 'Mme',
            'service_id' => $this->service1->id, 'direction_id' => $this->service1->direction_id])->assertRedirect();
        $this->assertSame('MADAME', $ag->fresh()->civiliteMajuscules());
        $this->actingAs($rh)->put(route('agents.update', $ag), ['matricule' => 'ATT-3', 'nom' => 'GUIROU', 'prenom' => 'Alice', 'civilite' => 'Autre'])
            ->assertSessionHasErrors('civilite');
    }
}
