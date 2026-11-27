<?php

namespace App\Services;

use App\Models\FormationDiplomante as D;
use App\Models\Parametre;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export des formations diplômantes au format du modèle de l'INPS (27/11/2026, « liste de suivi des agents en formation
 * diplômante ») : titre sur deux lignes, en-tête en ligne 3, données à partir de la ligne 4, 26 colonnes dans le même ordre,
 * onglet « Synthèse ». N° et contribution de l'agent sont écrits en formules, comme dans le modèle ; les textes saisis
 * sont écrits comme du texte (aucune formule ne peut y être injectée). Le fichier exporté peut servir de modèle d'import.
 */
class DiplomanteExcelService
{
    public const FEUILLE = 'Suivi formations diplômantes';

    public const COLONNES = ['N°', 'Matricule', 'Nom et prénom(s)', 'Sexe', 'Direction', 'Structure / Service', 'Fonction', 'Diplôme préparé',
        'Domaine / Filière', 'Établissement de formation', 'Pays', 'Ville', 'Année académique', 'Date début', 'Date fin prévisionnelle',
        'Durée (années)', 'Régime de formation', 'Coût total (FCFA)', 'Prise en charge INPS (FCFA)', 'Contribution agent (FCFA)',
        'Statut de la formation', 'Progression (%)', 'Résultat / Mention', 'Date d\'obtention du diplôme', 'Référence de l\'autorisation', 'Observations'];

    /** Statuts écrits dans le fichier, dans les mots du modèle de l'INPS. */
    public const STATUTS_FICHIER = ['en_attente' => 'En attente', 'en_cours' => 'En cours', 'suspendu' => 'Suspendu', 'obtenu' => 'Terminé',
        'ajourne' => 'Ajourné', 'abandonne' => 'Abandonné'];

    public function excel(Collection $lignes, string $nomFichier): StreamedResponse
    {
        $ss = new Spreadsheet;
        $ss->getProperties()->setCreator((string) Parametre::valeur('institution.nom', 'INPS'))->setTitle('Suivi des formations diplômantes');
        $f = $ss->getActiveSheet();
        $f->setTitle(self::FEUILLE);
        $derniere = Coordinate::stringFromColumnIndex(count(self::COLONNES)); // Z
        $nom = mb_strtoupper((string) Parametre::valeur('institution.nom', 'Institut National de Prévoyance Sociale'));
        $sigle = (string) Parametre::valeur('institution.sigle', 'INPS');
        $f->setCellValue('A1', $nom.' ('.$sigle.')');
        $f->setCellValue('A2', 'LISTE DE SUIVI DES AGENTS EN FORMATION DIPLÔMANTE');
        $f->mergeCells("A1:{$derniere}1");
        $f->mergeCells("A2:{$derniere}2");
        $f->getStyle('A1:A2')->getFont()->setBold(true)->setSize(13);
        $f->getStyle('A1:A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        foreach (self::COLONNES as $i => $c) {
            $f->setCellValue([$i + 1, 3], $c);
        }
        $f->getStyle("A3:{$derniere}3")->getFont()->setBold(true);
        $f->getStyle("A3:{$derniere}3")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_CENTER)->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $f->getStyle("A3:{$derniere}3")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('DCE6F1');

        $r = 4;
        foreach ($lignes as $d) {
            /** @var D $d */
            $valeurs = [null, $d->agent?->matricule, $d->agent?->nom_complet, $d->sexe, $d->agent?->direction?->nom, $d->agent?->service?->nom, $d->agent?->fonction,
                trim($d->libelle('niveau').' — '.$d->intitule, ' —'), $d->domaine, $d->etablissement, $d->pays, $d->ville, $d->annee_academique,
                $d->date_debut?->format('d/m/Y'), $d->date_fin_prevue?->format('d/m/Y'), $d->duree_annees, $d->libelle('mode'),
                $d->cout_total, $d->prise_en_charge_inps, null, self::STATUTS_FICHIER[$d->situation] ?? $d->libelle('situation'), $d->progression,
                $d->mention ? $d->libelle('mention') : null, $d->date_obtention?->format('d/m/Y'), $d->autorisation_reference, $d->observations];
            foreach ($valeurs as $i => $v) {
                if ($v === null || $v === '') {
                    continue;
                }
                $f->setCellValueExplicit([$i + 1, $r], $v, is_int($v) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
            }
            $r++;
        }
        // Lignes du modèle jusqu'à la 103 : N° et contribution en formules (comme le fichier de l'INPS)
        $fin = max(103, $r - 1);
        for ($l = 4; $l <= $fin; $l++) {
            $f->setCellValue("A{$l}", "=IF(C{$l}=\"\",\"\",ROW()-3)");
            $f->setCellValue("T{$l}", "=IF(R{$l}=\"\",\"\",R{$l}-IF(S{$l}=\"\",0,S{$l}))");
        }
        $f->getStyle("R4:T{$fin}")->getNumberFormat()->setFormatCode('#,##0');
        // Listes de choix du modèle
        foreach ([['D', '"F,M"'], ['Q', '"'.implode(',', liste_choix('diplomante_modes')).'"'], ['U', '"'.implode(',', self::STATUTS_FICHIER).'"']] as [$col, $liste]) {
            $v = new DataValidation;
            $v->setType(DataValidation::TYPE_LIST)->setAllowBlank(true)->setShowDropDown(true)->setFormula1($liste);
            $f->setDataValidation("{$col}4:{$col}{$fin}", $v);
        }
        $p = new DataValidation;
        $p->setType(DataValidation::TYPE_WHOLE)->setOperator(DataValidation::OPERATOR_BETWEEN)->setFormula1('0')->setFormula2('100')->setAllowBlank(true)
            ->setShowErrorMessage(true)->setError('Un nombre entre 0 et 100.');
        $f->setDataValidation("V4:V{$fin}", $p);
        foreach (range(1, count(self::COLONNES)) as $i) {
            $f->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setWidth(in_array($i, [3, 8, 10, 26], true) ? 32 : 16);
        }
        $f->getColumnDimension('A')->setWidth(6);
        $f->freezePane('D4');

        // Synthèse (mêmes indicateurs que le modèle)
        $s = $ss->createSheet();
        $s->setTitle('Synthèse');
        $s->setCellValue('A1', 'SYNTHÈSE DES FORMATIONS DIPLÔMANTES');
        $s->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $s->fromArray(['Indicateur', 'Valeur'], null, 'A2');
        $s->getStyle('A2:B2')->getFont()->setBold(true);
        $plage = fn (string $c) => "'".self::FEUILLE."'!{$c}4:{$c}{$fin}";
        $indicateurs = [
            ['Nombre total d\'agents inscrits', '=COUNTA('.$plage('C').')'],
            ['Formations en attente', '=COUNTIF('.$plage('U').',"En attente")'],
            ['Formations en cours', '=COUNTIF('.$plage('U').',"En cours")'],
            ['Formations terminées', '=COUNTIF('.$plage('U').',"Terminé")'],
            ['Formations suspendues', '=COUNTIF('.$plage('U').',"Suspendu")'],
            ['Formations abandonnées', '=COUNTIF('.$plage('U').',"Abandonné")'],
            ['Coût total déclaré (FCFA)', '=SUM('.$plage('R').')'],
            ['Prise en charge INPS (FCFA)', '=SUM('.$plage('S').')'],
            ['Contribution des agents (FCFA)', '=SUM('.$plage('T').')'],
        ];
        $s->fromArray($indicateurs, null, 'A3');
        $s->getStyle('B9:B11')->getNumberFormat()->setFormatCode('#,##0');
        $s->getColumnDimension('A')->setWidth(40);
        $s->getColumnDimension('B')->setWidth(20);
        $ss->setActiveSheetIndex(0);

        return new StreamedResponse(fn () => (new Xlsx($ss))->save('php://output'), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$nomFichier.'.xlsx"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
