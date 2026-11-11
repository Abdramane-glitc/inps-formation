<?php

namespace App\Services;

use App\Exceptions\RegleMetierException;
use App\Models\PlanAction;
use App\Models\PlanTriennal;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Import du plan triennal au format du fichier de l'INPS (11/11/2026, modèle « plan_trienal_2025-2027.xlsx ») :
 * en-tête « N° | ACTION DE FORMATION | OBJECTIF | EFFECTIF (3 années) | DUREE | PERIODE ET LIEU (3) | BUDGET (3) »,
 * années sur la ligne suivante, lignes de partie « A - … » / « B- … », lignes « TOTAL » ignorées.
 * Budget : une formule « =E6*600000 » donne un coût par agent (600 000) ; un nombre donne un montant fixe.
 * Seules les valeurs sont lues : aucune formule n'est exécutée.
 */
class PlanImportService
{
    /**
     * @return array{annees: list<int>, actions: list<array>, avertissements: list<string>}
     */
    public function lire(string $chemin): array
    {
        try {
            $lecteur = IOFactory::createReaderForFile($chemin);
            $lecteur->setReadDataOnly(true);
            $ws = $lecteur->load($chemin)->getActiveSheet();
        } catch (\Throwable) {
            throw new RegleMetierException('Ce fichier ne peut pas être lu : enregistrez-le au format Excel (.xlsx) et réessayez.');
        }
        [$ligneEntete, $col] = $this->entete($ws);
        $annees = [];
        foreach (range(0, 2) as $i) {
            $v = $ws->getCell([$col['effectif'] + $i, $ligneEntete + 1])->getValue();
            if (is_numeric($v) && $v >= 2000 && $v <= 2100) {
                $annees[] = (int) $v;
            }
        }
        if (count($annees) !== 3 || $annees[1] !== $annees[0] + 1 || $annees[2] !== $annees[0] + 2) {
            throw new RegleMetierException('Les trois années (par exemple 2025, 2026, 2027) doivent figurer sous « EFFECTIF », sur la ligne qui suit l\'en-tête.');
        }

        $partie = 'A';
        $actions = [];
        $avert = [];
        for ($r = $ligneEntete + 2; $r <= $ws->getHighestDataRow(); $r++) {
            $num = $this->texte($ws, $col['numero'], $r);
            $intitule = $this->texte($ws, $col['intitule'], $r);
            $debut = $num !== '' ? $num : $intitule;
            if (preg_match('/^\s*TOTAL/iu', $num.' '.$intitule) || preg_match('/^\s*TOTAL/iu', $intitule)) {
                continue;
            }
            if (preg_match('/^\s*([AB])\s*[-–—]/u', $debut, $m) && $this->videAuDela($ws, $col, $r)) {
                $partie = strtoupper($m[1]);

                continue;
            }
            if ($intitule === '') {
                continue;
            }
            $a = ['ligne' => $r, 'partie' => $partie, 'numero' => mb_substr($num, 0, 10) ?: null, 'intitule' => mb_substr($intitule, 0, 500),
                'objectif' => $this->texte($ws, $col['objectif'], $r) ?: null, 'duree_jours' => $this->jours($this->texte($ws, $col['duree'], $r)),
                'annees' => [], 'couts' => []];
            foreach ($annees as $i => $an) {
                $eff = $ws->getCell([$col['effectif'] + $i, $r])->getValue();
                $eff = is_numeric($eff) ? (int) $eff : null;
                $lieu = $this->texte($ws, $col['periode'] + $i, $r);
                [$cout, $montant] = $this->budget($ws->getCell([$col['budget'] + $i, $r])->getValue(), $eff);
                if ($eff) {
                    $a['annees'][$an] = ['effectif' => $eff, 'lieu' => $lieu !== '' ? mb_substr($lieu, 0, 100) : null, 'periode' => 'annee', 'montant' => $montant];
                    if ($cout) {
                        $a['couts'][] = $cout;
                    }
                } elseif ($cout || $montant) {
                    $avert[] = "Ligne {$r} ({$an}) : un budget sans effectif, ignoré.";
                }
            }
            // Un seul coût par agent pour toutes les années : mode « par agent » ; sinon montant fixe par année
            $couts = array_unique($a['couts']);
            if (count($couts) === 1 && count($a['couts']) === count($a['annees'])) {
                $a['mode_budget'] = 'par_agent';
                $a['cout_par_agent'] = $couts[0];
            } else {
                $a['mode_budget'] = 'forfait';
                $a['cout_par_agent'] = null;
            }
            if (! $a['annees']) {
                $avert[] = "Ligne {$r} : « ".mb_strimwidth($a['intitule'], 0, 60, '…').' » sans effectif ni budget : importée « budget à compléter ».';
            } elseif ($a['mode_budget'] === 'forfait' && collect($a['annees'])->contains(fn ($x) => ! $x['montant'])) {
                $avert[] = "Ligne {$r} : « ".mb_strimwidth($a['intitule'], 0, 60, '…').' » : budget manquant pour une année, à compléter.';
            }
            unset($a['couts']);
            $actions[] = $a;
        }
        if (! $actions) {
            throw new RegleMetierException('Aucune action de formation trouvée sous l\'en-tête.');
        }

        return ['annees' => $annees, 'actions' => $actions, 'avertissements' => $avert];
    }

    /** Ajoute les actions lues au plan triennal (vide de préférence), en une seule fois. */
    public function importer(array $lu, User $u): PlanTriennal
    {
        $debut = $lu['annees'][0];
        $plan = PlanTriennal::where('annee_debut', '<=', $debut + 2)->where('annee_fin', '>=', $debut)->first();
        if ($plan && $plan->annee_debut !== $debut) {
            throw new RegleMetierException("Le fichier couvre {$debut}-".($debut + 2).", mais le plan existant couvre {$plan->libelle()}.");
        }
        $plan ??= PlanTriennal::create(['annee_debut' => $debut, 'annee_fin' => $debut + 2]);
        if ($plan->estValide()) {
            throw new RegleMetierException("Le plan {$plan->libelle()} est déjà validé : l'import est refusé.");
        }
        $service = app(PlanService::class);

        return DB::transaction(function () use ($lu, $u, $plan, $service) {
            foreach ($lu['actions'] as $a) {
                if (! $a['annees']) { // action « à chiffrer » : enregistrée sans année, à compléter
                    $act = new PlanAction(collect($a)->only(['partie', 'numero', 'intitule', 'objectif', 'duree_jours'])->all());
                    $act->plan_id = $plan->id;
                    $act->mode_budget = 'par_agent';
                    $act->cree_par = $u->id;
                    $act->save();

                    continue;
                }
                $service->enregistrerAction($plan, $a, $u, null, false);
            }
            Audit::enregistrer('plan.import', 'plan', "Plan {$plan->libelle()} : ".count($lu['actions']).' action(s) importée(s) depuis Excel');

            return $plan;
        });
    }

    /** @return array{0:int, 1:array<string,int>} ligne de l'en-tête et colonnes */
    private function entete(Worksheet $ws): array
    {
        for ($r = 1; $r <= min(20, $ws->getHighestDataRow()); $r++) {
            $col = [];
            for ($c = 1; $c <= Coordinate::columnIndexFromString($ws->getHighestDataColumn()); $c++) {
                $t = mb_strtoupper($this->texte($ws, $c, $r));
                $cle = match (true) {
                    str_starts_with($t, 'N°') || $t === 'N' || $t === 'NO' => 'numero',
                    str_contains($t, 'ACTION') => 'intitule',
                    str_contains($t, 'OBJECTIF') => 'objectif',
                    str_contains($t, 'EFFECTIF') => 'effectif',
                    str_contains($t, 'DUR') => 'duree',
                    str_contains($t, 'PERIODE') || str_contains($t, 'PÉRIODE') || str_contains($t, 'LIEU') => 'periode',
                    str_contains($t, 'BUDGET') => 'budget',
                    default => null,
                };
                if ($cle && ! isset($col[$cle])) {
                    $col[$cle] = $c;
                }
            }
            if (isset($col['intitule'], $col['effectif'], $col['budget'])) {
                $col['numero'] ??= $col['intitule'] - 1;
                foreach (['objectif', 'duree', 'periode'] as $k) {
                    $col[$k] ??= 0;
                }

                return [$r, $col];
            }
        }
        throw new RegleMetierException('En-tête introuvable : le fichier doit avoir les colonnes « ACTION DE FORMATION », « EFFECTIF » et « BUDGET ».');
    }

    private function texte(Worksheet $ws, int $c, int $r): string
    {
        if ($c < 1) {
            return '';
        }
        $v = $ws->getCell([$c, $r])->getValue();
        if ($v instanceof RichText) {
            $v = $v->getPlainText();
        }

        return is_scalar($v) ? trim(preg_replace('/\s+/u', ' ', str_replace("\u{a0}", ' ', (string) $v))) : '';
    }

    private function videAuDela(Worksheet $ws, array $col, int $r): bool
    {
        foreach (range(0, 2) as $i) {
            if ($ws->getCell([$col['effectif'] + $i, $r])->getValue() !== null) {
                return false;
            }
        }

        return true;
    }

    private function jours(string $t): ?int
    {
        return preg_match('/(\d+)/', $t, $m) ? min(365, (int) $m[1]) : null;
    }

    /** @return array{0:?int, 1:?int} [coût par agent, montant fixe] */
    private function budget(mixed $v, ?int $effectif): array
    {
        if (is_string($v) && str_starts_with(trim($v), '=')) {
            if (preg_match('/^=\s*\$?[A-Z]{1,3}\$?\d+\s*\*\s*([\d\s]+)$/i', trim($v), $m)) {
                return [(int) preg_replace('/\D/', '', $m[1]), null];
            }
            if (preg_match('/^=\s*([\d\s]+)\s*\*\s*\$?[A-Z]{1,3}\$?\d+$/i', trim($v), $m)) {
                return [(int) preg_replace('/\D/', '', $m[1]), null];
            }

            return [null, null]; // autre formule : non exécutée, budget à compléter
        }
        if (is_numeric($v) && $v > 0) {
            return [null, (int) round($v)];
        }

        return [null, null];
    }
}
