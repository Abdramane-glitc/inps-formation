<?php

namespace App\Services;

use App\Exceptions\RegleMetierException;
use App\Models\Agent;
use App\Models\FormationDiplomante as D;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Import des formations diplômantes au format du modèle de l'INPS (27/11/2026, « liste de suivi des agents en formation
 * diplômante ») : l'en-tête est cherché dans les 20 premières lignes et les colonnes sont reconnues par leur nom.
 * Chaque ligne est rattachée à l'agent par son matricule (matricule inconnu = ligne en erreur, non importée).
 * Seules les valeurs sont lues : aucune formule n'est exécutée (la contribution de l'agent est recalculée par l'application).
 * Rien n'est enregistré avant la confirmation ; une ligne identique à une fiche existante (même agent, même diplôme, même
 * année) est signalée et ignorée.
 */
class DiplomanteImportService
{
    /** Clés reconnues dans l'en-tête (nom de colonne simplifié → champ). */
    private const ENTETES = [
        'matricule' => 'matricule', 'diplome prepare' => 'diplome', 'diplome' => 'diplome', 'domaine' => 'domaine', 'filiere' => 'domaine',
        'etablissement' => 'etablissement', 'pays' => 'pays', 'ville' => 'ville', 'annee academique' => 'annee', 'date debut' => 'date_debut',
        'date fin' => 'date_fin_prevue', 'duree' => 'duree', 'regime' => 'mode', 'cout total' => 'cout_total', 'prise en charge' => 'prise_en_charge_inps',
        'statut' => 'situation', 'progression' => 'progression', 'resultat' => 'mention', 'mention' => 'mention', 'date d obtention' => 'date_obtention',
        'reference de l autorisation' => 'autorisation_reference', 'autorisation' => 'autorisation_reference', 'observations' => 'observations',
        'nom et prenom' => 'nom',
    ];

    private const STATUTS = ['en attente' => 'en_attente', 'en cours' => 'en_cours', 'suspendu' => 'suspendu', 'termine' => 'obtenu', 'terminee' => 'obtenu',
        'obtenu' => 'obtenu', 'diplome obtenu' => 'obtenu', 'ajourne' => 'ajourne', 'abandonne' => 'abandonne', 'abandon' => 'abandonne'];

    private const MODES = ['presentiel' => 'presentiel', 'en ligne' => 'distance', 'a distance' => 'distance', 'distance' => 'distance', 'hybride' => 'hybride',
        'cours du soir' => 'cours_du_soir'];

    /**
     * @return array{lignes: list<array>, erreurs: list<array{ligne:int, message:string}>, doublons: list<array{ligne:int, message:string}>, avertissements: list<string>}
     */
    public function lire(string $chemin): array
    {
        try {
            $lecteur = IOFactory::createReaderForFile($chemin);
            $lecteur->setReadDataOnly(true);
            $classeur = $lecteur->load($chemin);
        } catch (\Throwable) {
            throw new RegleMetierException('Ce fichier ne peut pas être lu : enregistrez-le au format Excel (.xlsx) et réessayez.');
        }
        $ws = $classeur->getSheetByName(DiplomanteExcelService::FEUILLE) ?? $classeur->getSheet(0);
        [$ligneEntete, $col] = $this->entete($ws);

        $res = ['lignes' => [], 'erreurs' => [], 'doublons' => [], 'avertissements' => []];
        $vus = [];
        $agents = Agent::query()->get(['id', 'matricule', 'nom', 'prenom'])->keyBy(fn ($a) => mb_strtoupper(trim($a->matricule)));
        for ($r = $ligneEntete + 1; $r <= $ws->getHighestDataRow(); $r++) {
            $v = fn (string $cle) => isset($col[$cle]) ? $this->valeur($ws, $col[$cle], $r) : null;
            $matricule = mb_strtoupper(trim((string) $v('matricule')));
            $nom = trim((string) $v('nom'));
            if ($matricule === '' && $nom === '' && trim((string) $v('diplome')) === '' && trim((string) $v('etablissement')) === '') {
                continue; // ligne vide du modèle (seules les formules N° / contribution)
            }
            $erreur = function (string $m) use (&$res, $r): void {
                $res['erreurs'][] = ['ligne' => $r, 'message' => $m];
            };
            $agent = $agents[$matricule] ?? null;
            if ($matricule === '') {
                $erreur('Matricule manquant'.($nom ? " ({$nom})" : '').'.');

                continue;
            }
            if (! $agent) {
                $erreur("Matricule « {$matricule} » inconnu dans le personnel".($nom ? " ({$nom})" : '').'.');

                continue;
            }
            $etab = $this->texte($v('etablissement'));
            $diplome = $this->texte($v('diplome'));
            if (! $etab || ! $diplome) {
                $erreur("{$agent->nom_complet} : « Diplôme préparé » et « Établissement de formation » sont obligatoires.");

                continue;
            }
            [$niveau, $intitule] = $this->niveau($diplome);
            $dateDebut = $this->date($v('date_debut'));
            $dateFin = $this->date($v('date_fin_prevue'));
            $annee = $this->annee($v('annee')) ?? ($dateDebut ? (int) substr($dateDebut, 0, 4) : null);
            if (! $annee) {
                $erreur("{$agent->nom_complet} : indiquez l'« Année académique » (par exemple 2025-2026) ou la « Date début ».");

                continue;
            }
            $cout = $this->montant($v('cout_total'), $r, 'Coût total', $res);
            $inps = $this->montant($v('prise_en_charge_inps'), $r, 'Prise en charge INPS', $res);
            if ($cout !== null && $inps !== null && $inps > $cout) {
                $res['avertissements'][] = "Ligne {$r} : la prise en charge INPS dépasse le coût total.";
            }
            $modeTexte = $this->cle($v('mode'));
            $mode = self::MODES[$modeTexte] ?? 'presentiel';
            if ($modeTexte !== '' && ! isset(self::MODES[$modeTexte])) {
                $res['avertissements'][] = "Ligne {$r} : régime « {$v('mode')} » inconnu, « Présentiel » retenu.";
            }
            $statutTexte = $this->cle($v('situation'));
            $situation = self::STATUTS[$statutTexte] ?? 'en_cours';
            if ($statutTexte !== '' && ! isset(self::STATUTS[$statutTexte])) {
                $res['avertissements'][] = "Ligne {$r} : statut « {$v('situation')} » inconnu, « En cours » retenu.";
            }
            $progression = $v('progression');
            $progression = is_numeric($progression) ? (int) round((float) $progression <= 1 && (float) $progression > 0 && ! is_int($progression) ? (float) $progression * 100 : (float) $progression) : null;
            if ($progression !== null && ($progression < 0 || $progression > 100)) {
                $res['avertissements'][] = "Ligne {$r} : progression {$progression} hors de 0-100, ignorée.";
                $progression = null;
            }
            $mention = $this->mention($v('mention'), $r, $res);
            $duree = is_numeric($v('duree')) ? max(1, min(10, (int) round((float) $v('duree')))) : D::dureeDeduite($dateDebut, $dateFin);
            $obtention = $situation === 'obtenu' ? $this->date($v('date_obtention')) : null;

            $cleDoublon = $agent->id.'|'.$niveau.'|'.Str::lower($intitule).'|'.$annee;
            $existe = isset($vus[$cleDoublon]) || D::where('agent_id', $agent->id)->where('niveau', $niveau)->where('intitule', $intitule)->where('annee_debut', $annee)->exists();
            if ($existe) {
                $res['doublons'][] = ['ligne' => $r, 'message' => "{$agent->nom_complet} — {$diplome} ({$annee}-".($annee + 1).') : déjà enregistré.'];

                continue;
            }
            $vus[$cleDoublon] = true;
            $res['lignes'][] = ['ligne' => $r, 'agent_id' => $agent->id, 'agent' => $agent->nom_complet, 'matricule' => $agent->matricule,
                'niveau' => $niveau, 'intitule' => $intitule, 'domaine' => $this->texte($v('domaine')), 'etablissement' => $etab,
                'pays' => $this->texte($v('pays')), 'ville' => $this->texte($v('ville')), 'annee_debut' => $annee, 'date_debut' => $dateDebut,
                'date_fin_prevue' => $dateFin, 'duree_annees' => $duree, 'mode' => $mode, 'cout_total' => $cout, 'prise_en_charge_inps' => $inps,
                'prise_en_charge' => D::priseEnChargeDeduite($cout, $inps), 'situation' => $situation, 'progression' => $progression,
                'mention' => $mention, 'date_obtention' => $obtention, 'autorisation_reference' => $this->texte($v('autorisation_reference')),
                'observations' => $this->texte($v('observations'))];
        }
        if (! $res['lignes'] && ! $res['erreurs'] && ! $res['doublons']) {
            throw new RegleMetierException('Aucune ligne remplie dans ce fichier.');
        }

        return $res;
    }

    /** Enregistre les lignes lues (en une seule fois) ; renvoie le nombre de fiches créées. */
    public function importer(array $lu, User $u): int
    {
        return DB::transaction(function () use ($lu, $u) {
            $n = 0;
            foreach ($lu['lignes'] as $l) {
                // Doublon apparu depuis l'aperçu : ignoré
                if (D::where('agent_id', $l['agent_id'])->where('niveau', $l['niveau'])->where('intitule', $l['intitule'])->where('annee_debut', $l['annee_debut'])->exists()) {
                    continue;
                }
                $d = new D(collect($l)->except(['ligne', 'agent', 'matricule'])->all());
                $d->reference = GenerateurReference::suivante('formations_diplomantes', 'reference', 'DIP', (int) $l['annee_debut']);
                $d->cree_par = $u->id;
                $d->save();
                $n++;
            }
            Audit::enregistrer('diplomante.import', 'diplomante', "Import de {$n} formation(s) diplômante(s) depuis Excel", ['lignes' => $n]);

            return $n;
        });
    }

    /** @return array{0:int, 1:array<string,int>} */
    private function entete(Worksheet $ws): array
    {
        $max = Coordinate::columnIndexFromString($ws->getHighestDataColumn());
        for ($r = 1; $r <= min(20, $ws->getHighestDataRow()); $r++) {
            $col = [];
            for ($c = 1; $c <= $max; $c++) {
                $t = $this->cle($this->valeur($ws, $c, $r));
                if ($t === '') {
                    continue;
                }
                foreach (self::ENTETES as $motif => $champ) {
                    if (str_starts_with($t, $motif) && ! isset($col[$champ])) {
                        // « Prise en charge INPS » et « Contribution agent » ne doivent pas se confondre avec d'autres colonnes
                        $col[$champ] = $c;
                        break;
                    }
                }
            }
            if (isset($col['matricule'], $col['etablissement'])) {
                return [$r, $col];
            }
        }
        throw new RegleMetierException('En-tête introuvable : le fichier doit avoir au moins les colonnes « Matricule » et « Établissement de formation » (modèle de suivi de l\'INPS).');
    }

    private function valeur(Worksheet $ws, int $c, int $r): mixed
    {
        $v = $ws->getCell([$c, $r])->getValue();
        if ($v instanceof RichText) {
            $v = $v->getPlainText();
        }
        if (is_string($v) && str_starts_with(ltrim($v), '=')) {
            return null; // formule : jamais exécutée
        }

        return $v;
    }

    private function texte(mixed $v): ?string
    {
        if (! is_scalar($v)) {
            return null;
        }
        $t = trim(preg_replace('/\s+/u', ' ', str_replace("\u{a0}", ' ', (string) $v)));

        return $t === '' ? null : Str::limit($t, 250, '');
    }

    /** Texte simplifié pour comparer : minuscules, sans accents ni ponctuation. */
    private function cle(mixed $v): string
    {
        return is_scalar($v) ? trim(preg_replace('/[^a-z0-9%]+/', ' ', Str::lower(Str::ascii((string) $v)))) : '';
    }

    /** @return array{0:string, 1:string} niveau reconnu et intitulé (sans le mot du niveau en tête) */
    private function niveau(string $diplome): array
    {
        $c = $this->cle($diplome);
        $niveau = match (true) {
            str_contains($c, 'doctorat') || str_starts_with($c, 'phd') => 'doctorat',
            str_contains($c, 'master') || str_contains($c, 'dess') || str_contains($c, 'dea') => 'master',
            str_contains($c, 'licence') || str_contains($c, 'bachelor') => 'licence',
            preg_match('/\b(bts|dut)\b/', $c) === 1 => 'bts_dut',
            str_contains($c, 'certificat') => 'certificat',
            default => 'autre',
        };
        // « Master en GRH » → « GRH » ; « Licence professionnelle en assurance » reste entier (le mot du niveau n'est retiré
        // que s'il est suivi de « en », « de », « du », « des » ou « d' »)
        $intitule = trim(preg_replace('/^(doctorat|master|licence|bts|dut|certificat( professionnel)?)\s*(\d\s*)?(en|de|du|des)\s+|^(doctorat|master|licence|bts|dut)\s*(\d\s*)?d\'\s*/iu', '', $diplome));

        return [$niveau, $intitule !== '' ? Str::ucfirst($intitule) : $diplome];
    }

    private function annee(mixed $v): ?int
    {
        if (is_numeric($v) && $v >= 1980 && $v <= 2100) {
            return (int) $v;
        }

        return is_string($v) && preg_match('/(19|20)\d{2}/', $v, $m) ? (int) $m[0] : null;
    }

    private function date(mixed $v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_numeric($v) && $v > 20000 && $v < 80000) {
            return ExcelDate::excelToDateTimeObject((float) $v)->format('Y-m-d');
        }
        foreach (['d/m/Y', 'd-m-Y', 'Y-m-d', 'd/m/y', 'd.m.Y'] as $format) {
            $d = \DateTime::createFromFormat('!'.$format, trim((string) $v));
            if ($d) {
                return $d->format('Y-m-d');
            }
        }

        return null;
    }

    private function montant(mixed $v, int $r, string $libelle, array &$res): ?int
    {
        if ($v === null || $v === '') {
            return null;
        }
        $n = is_numeric($v) ? (float) $v : (is_string($v) && preg_match('/^[\d\s.,]+$/u', $t = trim(str_ireplace(['fcfa', 'f cfa', 'f'], '', $v))) ? (float) str_replace([' ', "\u{a0}", ','], ['', '', '.'], $t) : null);
        if ($n === null || $n < 0) {
            $res['avertissements'][] = "Ligne {$r} : « {$libelle} » illisible ({$v}), ignoré.";

            return null;
        }

        return (int) round($n);
    }

    private function mention(mixed $v, int $r, array &$res): ?string
    {
        $c = $this->cle($v);
        if ($c === '') {
            return null;
        }
        foreach (['tres bien' => 'tres_bien', 'assez bien' => 'assez_bien', 'excellent' => 'excellent', 'passable' => 'passable', 'sans mention' => 'sans_mention', 'bien' => 'bien'] as $motif => $code) {
            if (str_contains($c, $motif)) {
                return $code;
            }
        }
        $res['avertissements'][] = "Ligne {$r} : résultat « {$v} » non reconnu (mention), ignoré.";

        return null;
    }
}
