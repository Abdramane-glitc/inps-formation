<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Aide (14/12/2026) : guides d'utilisation intégrés à l'application, un par profil.
 * Chaque guide est un fichier texte (Markdown) dans resources/guides, ses images dans public/images/aide.
 * Pour corriger un guide, on modifie ce fichier : aucun code à changer. Un guide dont le fichier n'existe pas
 * encore n'est pas proposé.
 */
class AideController extends Controller
{
    /** Guides : clé => [titre, rôles qui le voient d'office]. */
    public const GUIDES = [
        'agent' => ['Guide de l\'agent', ['agent']],
        'responsable' => ['Guide du responsable de structure', ['chef_service']],
        'rh' => ['Guide de la RH', ['responsable_drh']],
        'administrateur' => ['Guide de l\'administrateur', ['dsi']],
    ];

    public function index(Request $r): View|RedirectResponse
    {
        $guides = $this->guidesVisibles($r->user());
        // Un seul guide pour ce compte : on l'ouvre directement.
        if (count($guides) === 1) {
            return redirect()->route('aide.show', array_key_first($guides));
        }

        return view('aide.index', ['guides' => $guides, 'siens' => $this->guidesDuCompte($r->user())]);
    }

    public function show(Request $r, string $guide): View
    {
        abort_unless(isset(self::GUIDES[$guide]) && is_file($this->fichier($guide)), 404);
        $visibles = $this->guidesVisibles($r->user());
        abort_unless(isset($visibles[$guide]), 403, 'Ce guide est réservé à un autre profil.');

        [$html, $sommaire] = $this->rendre(file_get_contents($this->fichier($guide)));

        return view('aide.show', [
            'cle' => $guide, 'titre' => self::GUIDES[$guide][0], 'contenu' => $html, 'sommaire' => $sommaire,
            'autres' => count($visibles) > 1,
        ]);
    }

    /** Guides que ce compte peut lire : ceux de ses rôles ; la RH et l'Administrateur les voient tous. */
    private function guidesVisibles(User $u): array
    {
        $tous = $u->aUneDesPermissions('profils.gerer', 'utilisateurs.gerer');
        $siens = $this->guidesDuCompte($u);
        $liste = [];
        foreach (self::GUIDES as $cle => [$titre]) {
            if (is_file($this->fichier($cle)) && ($tous || in_array($cle, $siens, true))) {
                $liste[$cle] = $titre;
            }
        }

        return $liste;
    }

    /** Guides correspondant aux rôles du compte (un compte sans rôle connu mais avec « Mon espace » : guide de l'agent). */
    private function guidesDuCompte(User $u): array
    {
        $siens = [];
        foreach (self::GUIDES as $cle => [, $roles]) {
            foreach ($roles as $role) {
                if ($u->aRole($role)) {
                    $siens[] = $cle;
                }
            }
        }
        if (! $siens && $u->aPermission('espace.personnel')) {
            $siens[] = 'agent';
        }

        return array_values(array_unique($siens));
    }

    private function fichier(string $guide): string
    {
        return resource_path('guides/'.$guide.'.md');
    }

    /**
     * Markdown → HTML (HTML brut du fichier ignoré). Les titres de niveau 2 reçoivent un identifiant pour le sommaire ;
     * les images « images/aide/… » sont servies depuis le dossier public de l'application.
     *
     * @return array{0: string, 1: array<string, string>} le HTML et le sommaire (identifiant => titre)
     */
    private function rendre(string $texte): array
    {
        $html = Str::markdown($texte, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
        $html = str_replace('src="images/aide/', 'src="'.asset('images/aide').'/', $html);
        $sommaire = [];
        $html = preg_replace_callback('#<h2>(.*?)</h2>#s', function ($m) use (&$sommaire) {
            $id = Str::slug(strip_tags(html_entity_decode($m[1], ENT_QUOTES)));
            $sommaire[$id] = strip_tags(html_entity_decode($m[1], ENT_QUOTES));

            return '<h2 id="'.$id.'">'.$m[1].'</h2>';
        }, $html);

        return [$html, $sommaire];
    }
}
