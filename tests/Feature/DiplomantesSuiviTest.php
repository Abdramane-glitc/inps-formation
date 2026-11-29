<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\FormationDiplomante as D;
use App\Services\DiplomanteExcelService;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * Suivi complet des formations diplômantes (27/11/2026), d'après le modèle de l'INPS « liste de suivi des agents en
 * formation diplômante » : nouveaux champs et calculs, synthèse, export au format du modèle, import de ce fichier.
 */
class DiplomantesSuiviTest extends TestCase
{
    private function agent(string $matricule = 'DS-001', string $civilite = 'Mme'): Agent
    {
        return Agent::create(['matricule' => $matricule, 'nom' => 'KONATE', 'prenom' => 'Mariam', 'civilite' => $civilite, 'fonction' => 'Comptable',
            'service_id' => $this->service1->id, 'direction_id' => $this->service1->direction_id]);
    }

    private function donnees(Agent $a, array $plus = []): array
    {
        return array_merge(['agent_id' => $a->id, 'niveau' => 'master', 'intitule' => 'Gestion des ressources humaines', 'domaine' => 'Sciences de gestion',
            'etablissement' => 'Université de test', 'ville' => 'Bamako', 'pays' => 'Mali', 'annee_debut' => 2025, 'mode' => 'hybride', 'situation' => 'en_cours',
            'date_debut' => '2025-10-01', 'date_fin_prevue' => '2027-09-30', 'cout_total' => 1500000, 'prise_en_charge_inps' => 1000000, 'progression' => 40,
            'autorisation_reference' => 'DEC-2025-012', 'autorisation_date' => '2025-09-15'], $plus);
    }

    /** Classeur au format du modèle de l'INPS : titre sur deux lignes, en-tête ligne 3, données à partir de la ligne 4. */
    private function fichier(array $lignes): UploadedFile
    {
        $ss = new Spreadsheet;
        $f = $ss->getActiveSheet();
        $f->setTitle('Suivi formations diplômantes');
        $f->setCellValue('A1', 'INSTITUT NATIONAL DE PRÉVOYANCE SOCIALE (INPS)');
        $f->setCellValue('A2', 'LISTE DE SUIVI DES AGENTS EN FORMATION DIPLÔMANTE');
        $f->fromArray(DiplomanteExcelService::COLONNES, null, 'A3');
        $r = 4;
        foreach ($lignes as $l) {
            foreach ($l as $col => $v) {
                $f->setCellValue($col.$r, $v);
            }
            $f->setCellValue("A{$r}", "=IF(C{$r}=\"\",\"\",ROW()-3)");
            $f->setCellValue("T{$r}", "=IF(R{$r}=\"\",\"\",R{$r}-IF(S{$r}=\"\",0,S{$r}))");
            $r++;
        }
        $f->setCellValue('A50', '=IF(C50="","",ROW()-3)'); // ligne vide du modèle : ignorée
        $chemin = tempnam(sys_get_temp_dir(), 'dip').'.xlsx';
        (new Xlsx($ss))->save($chemin);

        return new UploadedFile($chemin, 'suivi.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    public function test_saisie_calculs_et_synthese(): void
    {
        $rh = $this->utilisateur('responsable_drh');
        $a = $this->agent();

        $this->actingAs($rh)->get(route('diplomantes.create'))->assertOk()->assertSee('Coût total (FCFA)')->assertSee('Hybride')->assertSee('En attente')
            ->assertSee('Référence de l&#039;autorisation', false);
        // Prise en charge INPS supérieure au coût : refusée
        $this->actingAs($rh)->post(route('diplomantes.store'), $this->donnees($a, ['prise_en_charge_inps' => 2000000]))->assertSessionHasErrors('prise_en_charge_inps');
        // Ni type ni montant : refusé
        $this->actingAs($rh)->post(route('diplomantes.store'), $this->donnees($a, ['cout_total' => null, 'prise_en_charge_inps' => null]))->assertSessionHasErrors('prise_en_charge');

        $this->actingAs($rh)->post(route('diplomantes.store'), $this->donnees($a, ['mention' => 'bien']))->assertRedirect();
        $d = D::firstOrFail();
        $this->assertSame('inps_partielle', $d->prise_en_charge, 'Déduite des montants.');
        $this->assertSame(500000, $d->contribution_agent);
        $this->assertSame(2, $d->duree_annees, 'Déduite des dates.');
        $this->assertNull($d->mention, 'Pas de mention tant que le diplôme n\'est pas obtenu.');
        $this->assertSame('F', $d->sexe);
        $this->actingAs($rh)->get(route('diplomantes.show', $d))->assertOk()->assertSee('Sciences de gestion')->assertSee(fcfa(500000, false))->assertSee('DEC-2025-012')
            ->assertSee('40 %')->assertSee('Hybride');

        // Diplôme obtenu avec mention ; « Bourse ou partenaire » choisi malgré les montants
        $this->actingAs($rh)->put(route('diplomantes.update', $d), $this->donnees($a, ['situation' => 'obtenu', 'date_obtention' => '2026-07-15', 'mention' => 'tres_bien',
            'prise_en_charge' => 'bourse', 'progression' => 100]))->assertRedirect();
        $d->refresh();
        $this->assertSame(['tres_bien', 'bourse'], [$d->mention, $d->prise_en_charge]);

        // Synthèse de la liste
        $this->actingAs($rh)->post(route('diplomantes.store'), $this->donnees($this->agent('DS-002', 'M'), ['intitule' => 'Audit', 'situation' => 'suspendu',
            'cout_total' => 800000, 'prise_en_charge_inps' => 800000]))->assertRedirect();
        $this->assertSame('inps_totale', D::where('intitule', 'Audit')->value('prise_en_charge'));
        $this->actingAs($rh)->get(route('diplomantes.index'))->assertOk()->assertSee(fcfa(2300000, false))->assertSee(fcfa(1800000, false))->assertSee('Suspendu')
            ->assertSee('Contribution des agents')->assertSee('Importer le fichier Excel');

        // Mon espace : pas de montant
        $compte = $this->utilisateur('agent', attributs: ['service_id' => null, 'agent_id' => $a->id]);
        $this->actingAs($compte)->get(route('espace.index'))->assertOk()->assertSee('Gestion des ressources humaines')->assertDontSee(fcfa(1500000, false))->assertDontSee('DEC-2025-012');
    }

    public function test_export_au_format_du_modele(): void
    {
        $rh = $this->utilisateur('responsable_drh');
        $this->actingAs($rh)->post(route('diplomantes.store'), $this->donnees($this->agent(), ['situation' => 'obtenu', 'date_obtention' => '2026-07-15']))->assertRedirect();

        $contenu = $this->actingAs($rh)->get(route('diplomantes.export'))->assertOk()->streamedContent();
        $chemin = tempnam(sys_get_temp_dir(), 'exp').'.xlsx';
        file_put_contents($chemin, $contenu);
        $ss = IOFactory::load($chemin);
        $f = $ss->getSheetByName('Suivi formations diplômantes');
        $this->assertNotNull($f);
        $this->assertSame('LISTE DE SUIVI DES AGENTS EN FORMATION DIPLÔMANTE', $f->getCell('A2')->getValue());
        $this->assertSame(DiplomanteExcelService::COLONNES, $f->rangeToArray('A3:Z3')[0]);
        $this->assertSame(['DS-001', 'KONATE Mariam', 'F', 'Comptable'], [$f->getCell('B4')->getValue(), $f->getCell('C4')->getValue(), $f->getCell('D4')->getValue(), $f->getCell('G4')->getValue()]);
        $this->assertSame('Terminé', $f->getCell('U4')->getValue(), 'Statut dans les mots du modèle.');
        $this->assertSame(1500000, (int) $f->getCell('R4')->getValue());
        $this->assertStringStartsWith('=IF(R4', $f->getCell('T4')->getValue());
        $this->assertNotNull($ss->getSheetByName('Synthèse'));

        // Le fichier exporté se réimporte : la fiche existe déjà (doublon)
        $this->actingAs($rh)->post(route('diplomantes.import.lire'), ['fichier' => new UploadedFile($chemin, 'export.xlsx', null, null, true)])->assertRedirect();
    }

    public function test_import_du_fichier_de_l_inps(): void
    {
        $rh = $this->utilisateur('responsable_drh');
        $a = $this->agent();
        $this->agent('DS-002', 'M');
        (new D(['agent_id' => $a->id, 'niveau' => 'licence', 'intitule' => 'Comptabilité', 'etablissement' => 'IUG', 'annee_debut' => 2023,
            'mode' => 'presentiel', 'prise_en_charge' => 'agent', 'situation' => 'en_cours']))->forceFill(['reference' => 'DIP-2023-0001'])->save();

        $fichier = $this->fichier([
            ['B' => 'DS-001', 'C' => 'KONATE Mariam', 'D' => 'F', 'H' => 'Master en gestion des ressources humaines', 'I' => 'Sciences de gestion', 'J' => 'Université de Ségou',
                'K' => 'Mali', 'L' => 'Ségou', 'M' => '2024-2025', 'N' => '01/10/2024', 'O' => '30/09/2026', 'Q' => 'En ligne', 'R' => 1500000, 'S' => 1000000,
                'U' => 'Terminé', 'V' => 100, 'W' => 'Mention Bien', 'X' => '15/07/2026', 'Y' => 'DEC-2024-07', 'Z' => 'Bon élément'],
            ['B' => 'DS-002', 'H' => 'Doctorat en droit social', 'J' => 'Université de Dakar', 'M' => 2025, 'Q' => 'Hybride', 'R' => '=1000*2', 'U' => 'Suspendu', 'V' => 0.5],
            ['B' => 'INCONNU', 'C' => 'X Y', 'H' => 'Licence', 'J' => 'IUG', 'M' => '2025-2026'],
            ['B' => 'DS-001', 'H' => 'BTS informatique', 'M' => '2025-2026'],
            ['B' => 'DS-001', 'H' => 'Licence en comptabilité', 'J' => 'IUG', 'M' => '2023-2024'],
        ]);
        $r = $this->actingAs($rh)->post(route('diplomantes.import.lire'), ['fichier' => $fichier]);
        $r->assertRedirect();
        $this->assertSame(1, D::count(), 'Rien n\'est enregistré avant la confirmation.');

        $apercu = $this->actingAs($rh)->get($r->headers->get('Location'));
        $apercu->assertOk()->assertSee('2 fiche(s) à importer')->assertSee('INCONNU')->assertSee('obligatoires')->assertSee('déjà enregistré')
            ->assertSee('Université de Ségou')->assertSee('Importer 2 fiche(s)');

        $this->actingAs($rh)->post(str_replace('/import/', '/import/', $r->headers->get('Location')))->assertRedirect(route('diplomantes.index'));
        $this->assertSame(3, D::count());
        $m = D::where('etablissement', 'Université de Ségou')->firstOrFail();
        $this->assertSame(['master', 'Gestion des ressources humaines', 'distance', 'obtenu', 'bien', 2024, 100], [$m->niveau, $m->intitule, $m->mode, $m->situation, $m->mention, $m->annee_debut, $m->progression]);
        $this->assertSame(['2024-10-01', '2026-09-30', '2026-07-15'], [$m->date_debut->toDateString(), $m->date_fin_prevue->toDateString(), $m->date_obtention->toDateString()]);
        $this->assertSame([1500000, 1000000, 500000, 'inps_partielle', 2], [$m->cout_total, $m->prise_en_charge_inps, $m->contribution_agent, $m->prise_en_charge, $m->duree_annees]);
        $this->assertSame('DEC-2024-07', $m->autorisation_reference);
        $doc = D::where('niveau', 'doctorat')->firstOrFail();
        $this->assertSame(['hybride', 'suspendu', 50, null], [$doc->mode, $doc->situation, $doc->progression, $doc->cout_total], 'Formule non exécutée ; 0,5 lu comme 50 %.');
        $this->assertDatabaseHas('audit_logs', ['action' => 'diplomante.import']);

        // Réimport du même fichier : tout est reconnu comme doublon
        $r2 = $this->actingAs($rh)->post(route('diplomantes.import.lire'), ['fichier' => $this->fichier([
            ['B' => 'DS-001', 'H' => 'Master en gestion des ressources humaines', 'J' => 'Université de Ségou', 'M' => '2024-2025']])]);
        $this->actingAs($rh)->get($r2->headers->get('Location'))->assertOk()->assertSee('0 fiche(s) à importer')->assertDontSee('Importer 0');

        // Accès réservé à la RH
        $this->actingAs($this->utilisateur('chef_service'))->get(route('diplomantes.import'))->assertForbidden();
    }
}
