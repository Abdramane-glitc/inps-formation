import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import postcss from 'postcss';
import postcssPresetEnv from 'postcss-preset-env';
import { cpSync } from 'node:fs';

/*
 * Compatibilité avec les anciens navigateurs (14/12/2026). Tailwind 4 écrit ses styles pour les navigateurs récents
 * (Safari 16.4 et plus) : sur un iPad ou un téléphone plus ancien, la mise en forme ne s'appliquait presque pas.
 * - postcss-preset-env aplatit les couches « @layer » et convertit les couleurs oklch en rgb ;
 * - cssTarget fait écrire les @media en « min-width / max-width » au lieu de « width >= … » ;
 * - target garde le JavaScript lisible par ces navigateurs.
 * Sur les navigateurs récents, l'affichage ne change pas.
 */
const ANCIENS_NAVIGATEURS = ['safari13', 'ios13', 'chrome80', 'edge80', 'firefox78'];

/*
 * Styles de l'application réécrits pour les anciens navigateurs. Les styles du lecteur PDF (PDF.js) sont laissés tels
 * quels : ils visent déjà les navigateurs courants, et certains de leurs sélecteurs ne sont pas compris par l'outil.
 */
function compatibiliteStyles() {
    const transformeur = postcss([postcssPresetEnv({
        browsers: 'safari >= 13, ios_saf >= 13, chrome >= 80, edge >= 80, firefox >= 78',
        stage: 2,
        features: { 'cascade-layers': true },
    })]);

    return {
        postcssPlugin: 'inps-compatibilite-styles',
        Once(racine, { result }) {
            if ((result.opts.from ?? '').includes('pdfjs-dist')) {
                return;
            }
            const transforme = transformeur.process(racine.toString(), { from: result.opts.from }).root;
            racine.removeAll();
            racine.append(transforme.nodes);
        },
    };
}
compatibiliteStyles.postcss = true;

/*
 * Lecteur PDF de la bibliothèque (24/12/2026) : PDF.js a besoin de fichiers annexes (tables de caractères, polices
 * standard, décodeurs d'images). Ils sont copiés dans public/build/pdfjs à chaque build, pour être servis par
 * l'application elle-même (pas d'accès Internet nécessaire).
 */
function copierRessourcesPdfjs() {
    return {
        name: 'inps-ressources-pdfjs',
        apply: 'build',
        closeBundle() {
            for (const dossier of ['cmaps', 'standard_fonts', 'wasm']) {
                cpSync(`node_modules/pdfjs-dist/${dossier}`, `public/build/pdfjs/${dossier}`, { recursive: true });
            }
        },
    };
}

// Aucune police ni ressource distante : l'application fonctionne sans accès Internet.
export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/lecteur-pdf.js'],
            refresh: true,
        }),
        // optimize: false — la minification est faite ensuite par Vite, avec les cibles ci-dessus.
        tailwindcss({ optimize: false }),
        copierRessourcesPdfjs(),
    ],
    css: {
        postcss: {
            plugins: [compatibiliteStyles()],
        },
    },
    build: {
        target: ANCIENS_NAVIGATEURS,
        cssTarget: ANCIENS_NAVIGATEURS,
        // Le lecteur PDF est volumineux, mais il n'est chargé que sur la page de lecture.
        chunkSizeWarningLimit: 1500,
        rollupOptions: {
            output: {
                // Le « travailleur » de PDF.js est livré en .mjs : renommé en .js, que tous les serveurs (Apache, IIS,
                // serveur de PHP) servent avec le bon type, sans réglage.
                assetFileNames: (fichier) => (fichier.names?.[0] ?? fichier.name ?? '').endsWith('.mjs') ? 'assets/[name]-[hash].js' : 'assets/[name]-[hash][extname]',
            },
        },
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
