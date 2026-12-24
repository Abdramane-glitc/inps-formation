<?php

namespace App\Support;

use App\Models\ActionFormation;
use App\Models\BesoinFormation;
use App\Models\FormationDiplomante;
use App\Models\PlanAction;
use App\Models\Stage;
use App\Models\StageEvaluation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Once;

/**
 * Textes et libellés modifiables sans toucher au code (11/11/2026, Administration › Textes et libellés).
 *
 * Trois familles, rangées dans la table `personnalisations` (clé → valeur) ; une clé absente ou vide = texte d'origine :
 *  - textes des documents (attestation, convocation) : repères {agent}, {formation}… et segments facultatifs [ … ]
 *    qui n'apparaissent que si tous leurs repères ont une valeur ;
 *  - libellés du menu et nom de l'application ;
 *  - libellés des listes de choix : seuls les libellés changent, jamais les codes, donc les règles restent valables.
 *
 * Sécurité : le texte saisi est toujours échappé ; seules les valeurs marquées « en gras » sont entourées de <strong>.
 */
class Personnalisation
{
    /** Textes des documents : clé => [libellé, texte d'origine, repères disponibles]. */
    public const TEXTES = [
        'attestation.titre' => ['Attestation — titre', 'ATTESTATION DE FORMATION', []],
        'attestation.corps' => ['Attestation — texte principal',
            'Je soussigné, Directeur Général de l\'{institution} ({sigle}), atteste que : {agent}, matricule {matricule}[, {fonction}][, {structure}], a suivi la formation {formation}, organisée {periode}[ à {lieu}][, d\'une durée de {duree}].',
            ['institution', 'sigle', 'agent', 'matricule', 'fonction', 'structure', 'formation', 'periode', 'lieu', 'duree']],
        'attestation.fin' => ['Attestation — phrase de fin', 'En foi de quoi, la présente attestation lui est délivrée pour servir et valoir ce que de droit.', ['institution', 'sigle']],
        'convocation.titre' => ['Convocation — titre', 'CONVOCATION', []],
        'convocation.titre_rectificative' => ['Convocation rectificative — titre', 'CONVOCATION RECTIFICATIVE', []],
        'convocation.corps' => ['Convocation — texte principal',
            '{agent}, matricule {matricule}[, {fonction}][, {structure}], vous êtes {convoque} à la formation {formation}, qui se tiendra {periode}[, {horaires}][, à {lieu}].',
            ['agent', 'matricule', 'fonction', 'structure', 'convoque', 'formation', 'periode', 'horaires', 'lieu']],
        'convocation.rectificative' => ['Convocation rectificative — phrase ajoutée', 'Cette convocation remplace la précédente : les dates, les horaires ou le lieu ont changé.', []],
        'convocation.fin' => ['Convocation — phrase de fin',
            'Nous vous prions de vous présenter à l\'heure indiquée. Votre responsable de structure est informé de cette convocation. En cas d\'empêchement, prévenez sans délai la {direction_rh}.',
            ['direction_rh', 'institution', 'sigle']],
        'stage.programme_nb' => ['Programme de stage — note en bas (NB)',
            'Les stagiaires sont informés que l\'acquisition de l\'attestation de stage est conditionnée au dépôt d\'un rapport de stage au plus tard {delai} jours après la fin de stage.',
            ['delai']],
        'stage.attestation_titre' => ['Attestation de stage — titre', 'ATTESTATION DE STAGE', []],
        'stage.attestation_corps' => ['Attestation de stage — texte principal',
            'Je soussigné, Directeur Général de l\'{institution} ({sigle}), atteste que {stagiaire}[, {niveau}][ en {filiere}][ ({etablissement})], a effectué un {type} à l\'{institution} {periode}[, au sein de : {structures}].',
            ['institution', 'sigle', 'stagiaire', 'niveau', 'filiere', 'etablissement', 'type', 'periode', 'structures', 'duree']],
        'stage.attestation_fin' => ['Attestation de stage — phrase de fin', 'En foi de quoi, la présente attestation lui est délivrée pour servir et valoir ce que de droit.', ['institution', 'sigle']],
        // Immersion des agents (27/11/2026)
        'immersion.programme_titre' => ['Programme d\'immersion — titre', 'PROGRAMME D\'IMMERSION', []],
        'immersion.programme_nb' => ['Programme d\'immersion — note en bas (NB)',
            'L\'agent se présente à chaque structure aux dates indiquées. À la fin de l\'immersion, une attestation de fin d\'immersion lui est délivrée.', []],
        'immersion.attestation_titre' => ['Attestation de fin d\'immersion — titre', 'ATTESTATION DE FIN D\'IMMERSION', []],
        'immersion.attestation_corps' => ['Attestation de fin d\'immersion — texte principal',
            'Je soussigné, Directeur Général de l\'{institution} ({sigle}), atteste que {agent}, matricule {matricule}[, {fonction}][, {structure}], a effectué une immersion à l\'{institution} {periode}[, au sein de : {structures}].',
            ['institution', 'sigle', 'agent', 'matricule', 'fonction', 'structure', 'periode', 'structures', 'duree']],
        'immersion.attestation_fin' => ['Attestation de fin d\'immersion — phrase de fin', 'En foi de quoi, la présente attestation lui est délivrée pour servir et valoir ce que de droit.', ['institution', 'sigle']],
    ];

    /** Explication des repères, affichée sur la page d'administration. */
    public const REPERES = [
        'institution' => 'nom de l\'institution', 'sigle' => 'sigle (INPS)', 'agent' => 'civilité, prénom et NOM (en gras)',
        'matricule' => 'matricule', 'fonction' => 'fonction de l\'agent', 'structure' => 'service ou direction de l\'agent',
        'formation' => 'intitulé de la formation, entre « » et en gras', 'periode' => '« le 10 mars 2027 » ou « du … au … »',
        'lieu' => 'lieu', 'duree' => 'durée, ex. « 12 heures »', 'horaires' => '« de 08:30 à 12:30 »',
        'convoque' => '« convoqué », « convoquée » ou « convoqué(e) »', 'direction_rh' => 'direction chargée de la formation',
        'delai' => 'délai de dépôt du rapport (Paramètres › Stages)', 'stagiaire' => 'civilité, prénom et NOM du stagiaire (en gras)',
        'niveau' => 'niveau d\'étude', 'filiere' => 'filière', 'etablissement' => 'école ou université', 'type' => 'type de stage, en minuscules',
        'structures' => 'structures d\'accueil',
    ];

    /** Rubriques du menu : clé => libellé d'origine. */
    public const SECTIONS = [
        'pilotage' => 'Pilotage', 'gestion' => 'Gestion des formations', 'referentiels' => 'Référentiels',
        'suivi' => 'Suivi', 'administration' => 'Administration',
    ];

    /** Entrées du menu : clé => libellé d'origine. « application » : nom affiché en haut du menu et dans l'onglet. */
    public const MENU = [
        'application' => 'INPS Formation',
        'tableau_bord' => 'Tableau de bord', 'accueil' => 'Accueil', 'espace' => 'Mon espace',
        'besoins' => 'Demandes', 'plan' => 'Plan de formation', 'formations' => 'Formations', 'evaluations' => 'Évaluations',
        'attestations' => 'Attestations', 'diplomantes' => 'Formations diplômantes', 'stages' => 'Stages',
        'agents' => 'Personnel', 'profils' => 'Fiches de profil', 'imports' => 'Importations', 'organismes' => 'Organismes', 'formateurs' => 'Formateurs',
        'rapports' => 'Rapports',
        'parametres' => 'Paramètres', 'textes' => 'Textes et libellés', 'referentiels' => 'Référentiels', 'utilisateurs' => 'Utilisateurs',
        'roles' => 'Rôles et droits', 'audit' => 'Journal d\'audit', 'systeme' => 'Sauvegardes', 'corbeille' => 'Corbeille', 'bibliotheque' => 'Bibliothèque', 'aide' => 'Aide',
    ];

    /** Listes de choix dont les libellés sont modifiables : nom => [titre, liste d'origine (code => libellé)]. */
    public static function listesDOrigine(): array
    {
        return [
            'plan_parties' => ['Plan de formation — parties', PlanAction::PARTIES],
            'besoin_gravites' => ['Demande — gravité du problème', BesoinFormation::GRAVITES],
            'besoin_solutions' => ['Demande — solutions déjà essayées', BesoinFormation::SOLUTIONS],
            'formation_modalites' => ['Formation — modalité', ActionFormation::MODALITES],
            'diplomante_niveaux' => ['Formation diplômante — niveau', FormationDiplomante::NIVEAUX],
            'diplomante_modes' => ['Formation diplômante — mode', FormationDiplomante::MODES],
            'diplomante_prises_en_charge' => ['Formation diplômante — prise en charge', FormationDiplomante::PRISES_EN_CHARGE],
            'diplomante_mentions' => ['Formation diplômante — résultat / mention', FormationDiplomante::MENTIONS], // 27/11/2026
            'stage_types' => ['Stage — type de stage', Stage::TYPES],
            'stage_appreciations' => ['Stage — appréciation générale de l\'évaluation', StageEvaluation::APPRECIATIONS],
        ];
    }

    /** Toutes les valeurs enregistrées (clé => valeur), en cache ; lues une seule fois par requête (audit 24/12/2026). */
    public static function valeurs(): array
    {
        return once(fn () => Cache::rememberForever('personnalisations', fn () => Schema::hasTable('personnalisations')
            ? DB::table('personnalisations')->whereNotNull('valeur')->where('valeur', '!=', '')->pluck('valeur', 'cle')->all()
            : []));
    }

    public static function viderCache(): void
    {
        Cache::forget('personnalisations');
        Once::flush(); // la valeur gardée en mémoire pour la requête est relue
    }

    /** Valeur personnalisée d'une clé, ou le texte d'origine. */
    public static function brut(string $cle, string $defaut): string
    {
        $v = self::valeurs()[$cle] ?? null;

        return $v !== null && trim($v) !== '' ? $v : $defaut;
    }

    public static function libelleMenu(string $cle): string
    {
        return self::brut('menu.'.$cle, self::MENU[$cle] ?? $cle);
    }

    public static function libelleSection(string $cle): string
    {
        return self::brut('section.'.$cle, self::SECTIONS[$cle] ?? $cle);
    }

    /** Liste de choix avec ses libellés personnalisés (les codes et l'ordre ne changent pas). */
    public static function liste(string $nom): array
    {
        $origine = self::listesDOrigine()[$nom][1] ?? [];
        foreach ($origine as $code => $libelle) {
            $origine[$code] = self::brut('liste.'.$nom.'.'.$code, $libelle);
        }

        return $origine;
    }

    /**
     * Texte d'un document, prêt pour le HTML. $valeurs : repère => valeur, ou repère => [valeur, true] pour l'écrire en gras.
     * Un segment [ … ] disparaît si l'un de ses repères est vide ; un repère inconnu reste visible tel quel.
     */
    public static function texte(string $cle, array $valeurs = []): HtmlString
    {
        $modele = self::brut('texte.'.$cle, self::TEXTES[$cle][1] ?? '');

        return new HtmlString(self::remplir($modele, $valeurs));
    }

    public static function remplir(string $modele, array $valeurs): string
    {
        $valeur = fn (string $r) => is_array($valeurs[$r] ?? null) ? (string) $valeurs[$r][0] : (string) ($valeurs[$r] ?? '');
        // Segments facultatifs : gardés seulement si chacun de leurs repères connus a une valeur
        $modele = preg_replace_callback('/\[([^\[\]]*)\]/u', function ($m) use ($valeurs, $valeur) {
            preg_match_all('/\{(\w+)\}/u', $m[1], $r);
            foreach ($r[1] as $nom) {
                if (array_key_exists($nom, $valeurs) && trim($valeur($nom)) === '') {
                    return '';
                }
            }

            return $m[1];
        }, $modele);
        $html = e($modele);

        return preg_replace_callback('/\{(\w+)\}/u', function ($m) use ($valeurs, $valeur) {
            if (! array_key_exists($m[1], $valeurs)) {
                return $m[0];
            }
            $v = e($valeur($m[1]));

            return is_array($valeurs[$m[1]]) && ($valeurs[$m[1]][1] ?? false) ? '<strong>'.$v.'</strong>' : $v;
        }, $html);
    }

    /** Texte en clair (sans HTML), par exemple pour un titre. */
    public static function simple(string $cle): string
    {
        return self::brut('texte.'.$cle, self::TEXTES[$cle][1] ?? '');
    }
}
