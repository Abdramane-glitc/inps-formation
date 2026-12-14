<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 14/12/2026 : fiche de profil simplifiée à la demande de la DRH (4 parties).
 *  - parcours professionnel : une seule case de texte libre (colonne `parcours`), reprise des lignes déjà saisies ;
 *  - diplômes : intitulé, niveau, année, reconnaissance (oui / non / en_cours), déduite des anciennes rubriques.
 * Les anciennes colonnes et les anciennes informations des listes sont conservées (rien n'est effacé).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fiches_profil', function (Blueprint $t) {
            $t->text('parcours')->nullable()->after('date_prise_fonction');
        });
        foreach (DB::table('fiches_profil')->get() as $f) {
            $exp = json_decode((string) $f->experiences, true) ?: [];
            $parcours = implode("\n", array_map(fn ($e) => implode(' — ', array_filter([$e['periode'] ?? null, $e['organisme'] ?? null, $e['poste'] ?? null, $e['missions'] ?? null])), $exp));
            $dip = array_map(function ($d) {
                // Niveau saisi librement dans la première version → liste courte
                $n = mb_strtolower(trim((string) ($d['niveau'] ?? '')));
                if ($n !== '' && ! in_array($n, ['bac', 'bts_dut', 'licence', 'master', 'doctorat', 'autre'], true)) {
                    $d['niveau'] = match (true) {
                        str_contains($n, 'doctorat') || str_contains($n, 'phd') => 'doctorat',
                        str_contains($n, 'master') || str_contains($n, 'dea') || str_contains($n, 'dess') => 'master',
                        str_contains($n, 'licence') || str_contains($n, 'maîtrise') || str_contains($n, 'maitrise') => 'licence',
                        str_contains($n, 'bts') || str_contains($n, 'dut') => 'bts_dut',
                        str_contains($n, 'bac') => 'bac',
                        default => 'autre',
                    };
                }
                if (! isset($d['reconnaissance'])) {
                    $d['reconnaissance'] = ($d['rubrique'] ?? '') === 'reconnu' ? 'oui' : (($d['situation'] ?? '') === 'en_cours' ? 'en_cours' : 'non');
                }

                return $d;
            }, json_decode((string) $f->diplomes, true) ?: []);
            DB::table('fiches_profil')->where('id', $f->id)->update(['parcours' => $parcours !== '' ? $parcours : null, 'diplomes' => json_encode($dip, JSON_UNESCAPED_UNICODE)]);
        }
    }

    public function down(): void
    {
        Schema::table('fiches_profil', function (Blueprint $t) {
            $t->dropColumn('parcours');
        });
    }
};
