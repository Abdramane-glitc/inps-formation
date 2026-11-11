<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Audit;
use App\Support\Personnalisation as P;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Administration › Textes et libellés (11/11/2026) : textes des documents, libellés du menu et des listes de choix,
 * modifiables sans toucher au code. Un champ vide (ou identique au texte d'origine) = texte d'origine.
 */
class TexteController extends Controller
{
    public function index(): View
    {
        return view('admin.textes.index', ['valeurs' => P::valeurs(), 'listes' => P::listesDOrigine()]);
    }

    /** Toutes les clés modifiables : clé => [texte d'origine, longueur maximale]. */
    private function cles(): array
    {
        $c = [];
        foreach (P::TEXTES as $cle => [, $defaut]) {
            $c['texte.'.$cle] = [$defaut, 3000];
        }
        foreach (P::SECTIONS as $cle => $defaut) {
            $c['section.'.$cle] = [$defaut, 60];
        }
        foreach (P::MENU as $cle => $defaut) {
            $c['menu.'.$cle] = [$defaut, 60];
        }
        foreach (P::listesDOrigine() as $nom => [, $liste]) {
            foreach ($liste as $code => $defaut) {
                $c['liste.'.$nom.'.'.$code] = [$defaut, 150];
            }
        }

        return $c;
    }

    public function update(Request $r): RedirectResponse
    {
        $cles = $this->cles();
        $regles = [];
        foreach ($cles as $cle => [, $max]) {
            $regles['v.'.str_replace('.', '__', $cle)] = ['nullable', 'string', 'max:'.$max];
        }
        $d = $r->validate($regles);
        $saisies = [];
        foreach ($cles as $cle => [$defaut]) {
            $v = trim((string) data_get($d, 'v.'.str_replace('.', '__', $cle)));
            $v = preg_replace("/\r\n?/", "\n", $v);
            $saisies[$cle] = ($v === '' || $v === $defaut) ? null : $v;
        }
        // Deux rubriques du menu ne peuvent pas porter le même nom (elles se mélangeraient)
        $sections = array_map(fn ($c) => mb_strtolower($saisies['section.'.$c] ?? P::SECTIONS[$c]), array_keys(P::SECTIONS));
        if (count($sections) !== count(array_unique($sections))) {
            throw ValidationException::withMessages(['v.section__pilotage' => 'Deux rubriques du menu portent le même nom.']);
        }

        $actuelles = P::valeurs();
        $modifiees = [];
        DB::transaction(function () use ($saisies, $actuelles, &$modifiees, $r) {
            foreach ($saisies as $cle => $v) {
                if (($actuelles[$cle] ?? null) === $v) {
                    continue;
                }
                $modifiees[] = $cle;
                if ($v === null) {
                    DB::table('personnalisations')->where('cle', $cle)->delete();
                } else {
                    DB::table('personnalisations')->updateOrInsert(['cle' => $cle], ['valeur' => $v, 'modifie_par' => $r->user()->id, 'updated_at' => now(), 'created_at' => now()]);
                }
            }
        });
        P::viderCache();
        if ($modifiees) {
            Audit::enregistrer('textes.modification', 'parametre', 'Textes et libellés modifiés', ['cles' => $modifiees]);
        }

        return back()->with('succes', $modifiees ? count($modifiees).' texte(s) ou libellé(s) modifié(s).' : 'Aucun changement.');
    }
}
