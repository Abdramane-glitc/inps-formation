<?php

namespace App\Services;

use App\Models\Parametre;
use App\Models\PlanTriennal;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export Excel du plan triennal dans la présentation du fichier de l'INPS (11/11/2026) :
 * N° | ACTION DE FORMATION | OBJECTIF | EFFECTIF (3 ans) | DUREE | PERIODE ET LIEU (3 ans) | BUDGET (3 ans),
 * parties A et B, totaux par partie et total général. Les budgets « par agent » sont écrits en formules
 * (=effectif × coût) et les totaux en SOMME, pour rester modifiables dans Excel. Les textes saisis sont écrits comme
 * du texte (aucune formule ne peut y être injectée).
 */
class PlanExportService
{
    public function excel(PlanTriennal $plan, Collection $actions): StreamedResponse
    {
        $ss = new Spreadsheet;
        $ss->getProperties()->setCreator((string) Parametre::valeur('institution.nom', 'INPS'))->setTitle('Plan triennal '.$plan->libelle());
        $f = $ss->getActiveSheet();
        $f->setTitle('Plan '.$plan->libelle());
        $an = $plan->annees();
        // Colonnes : B N°, C action, D objectif, E-G effectif, H durée, I-K période et lieu, L-N budget
        $f->setCellValue('B1', 'PLAN DE FORMATION '.$plan->libelle().' — '.mb_strtoupper((string) Parametre::valeur('institution.nom', 'INPS')));
        $f->getStyle('B1')->getFont()->setBold(true)->setSize(13);
        foreach (['B' => 'N°', 'C' => 'ACTION DE FORMATION', 'D' => 'OBJECTIF', 'E' => 'EFFECTIF', 'H' => 'DUREE', 'I' => 'PERIODE ET LIEU DE FORMATION', 'L' => 'BUDGET DE FORMATION (ESTIMATIF)'] as $c => $t) {
            $f->setCellValue("{$c}3", $t);
        }
        foreach ([['E', 'F', 'G'], ['I', 'J', 'K'], ['L', 'M', 'N']] as $groupe) {
            foreach ($groupe as $i => $c) {
                $f->setCellValue("{$c}4", $an[$i]);
            }
        }
        foreach (['B3:B4', 'C3:C4', 'D3:D4', 'H3:H4', 'E3:G3', 'I3:K3', 'L3:N3'] as $fusion) {
            $f->mergeCells($fusion);
        }
        $f->getStyle('B3:N4')->getFont()->setBold(true);
        $f->getStyle('B3:N4')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        $f->getStyle('B3:N4')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('DCE6F1');

        $r = 5;
        $totaux = [];
        foreach (liste_choix('plan_parties') as $p => $titre) {
            $liste = $actions->where('partie', $p)->values();
            if ($liste->isEmpty()) {
                continue;
            }
            $f->setCellValue("B{$r}", "{$p} - {$titre}");
            $f->mergeCells("B{$r}:N{$r}");
            $f->getStyle("B{$r}")->getFont()->setBold(true);
            $f->getStyle("B{$r}:N{$r}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F2F2F2');
            $premiere = ++$r;
            foreach ($liste as $a) {
                $this->texte($f, "B{$r}", $a->numero);
                $this->texte($f, "C{$r}", $a->intitule);
                $this->texte($f, "D{$r}", $a->objectif);
                $this->texte($f, "H{$r}", $a->duree_jours ? $a->duree_jours.' jours' : null);
                foreach ($an as $i => $annee) {
                    $l = $a->ligne($annee);
                    $cEff = ['E', 'F', 'G'][$i];
                    $cLieu = ['I', 'J', 'K'][$i];
                    $cBud = ['L', 'M', 'N'][$i];
                    if (! $l) {
                        continue;
                    }
                    $f->setCellValueExplicit("{$cEff}{$r}", (int) $l->nb_agents, DataType::TYPE_NUMERIC);
                    $this->texte($f, "{$cLieu}{$r}", $l->lieu);
                    if ($a->mode_budget === 'par_agent' && $a->cout_par_agent) {
                        $f->setCellValue("{$cBud}{$r}", "={$cEff}{$r}*{$a->cout_par_agent}");
                    } elseif ($l->budget()) {
                        $f->setCellValueExplicit("{$cBud}{$r}", $l->budget(), DataType::TYPE_NUMERIC);
                    }
                }
                $f->getStyle("B{$r}:N{$r}")->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);
                $r++;
            }
            $derniere = $r - 1;
            $f->setCellValue("C{$r}", "TOTAL {$p}");
            foreach (['E', 'F', 'G', 'L', 'M', 'N'] as $c) {
                $f->setCellValue("{$c}{$r}", "=SUM({$c}{$premiere}:{$c}{$derniere})");
            }
            $f->getStyle("B{$r}:N{$r}")->getFont()->setBold(true);
            $totaux[] = $r;
            $r++;
        }
        if ($totaux) {
            $f->setCellValue("C{$r}", 'TOTAL GENERAL');
            foreach (['E', 'F', 'G', 'L', 'M', 'N'] as $c) {
                $f->setCellValue("{$c}{$r}", '='.collect($totaux)->map(fn ($t) => "{$c}{$t}")->implode('+'));
            }
            $f->getStyle("B{$r}:N{$r}")->getFont()->setBold(true);
        }
        $f->getStyle("B3:N{$r}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $f->getStyle("L5:N{$r}")->getNumberFormat()->setFormatCode('#,##0');
        foreach (['B' => 6, 'C' => 50, 'D' => 45, 'E' => 9, 'F' => 9, 'G' => 9, 'H' => 10, 'I' => 10, 'J' => 10, 'K' => 10, 'L' => 15, 'M' => 15, 'N' => 15] as $c => $l) {
            $f->getColumnDimension($c)->setWidth($l);
        }
        $etat = $plan->estValide() ? 'Plan validé le '.$plan->valide_le->format('d/m/Y').' par '.$plan->validePar?->name.'.' : 'Plan en préparation (non validé).';
        $f->setCellValue('B'.($r + 2), $etat.' Édité le '.now()->format('d/m/Y à H:i').'. Budgets en FCFA.');

        return new StreamedResponse(fn () => (new Xlsx($ss))->save('php://output'), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.Str::slug('plan-triennal-'.$plan->libelle()).'.xlsx"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function texte($f, string $cellule, ?string $v): void
    {
        if ($v !== null && $v !== '') {
            $f->setCellValueExplicit($cellule, $v, DataType::TYPE_STRING);
        }
    }
}
