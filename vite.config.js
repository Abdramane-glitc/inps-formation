import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import postcssPresetEnv from 'postcss-preset-env';

/*
 * Compatibilité avec les anciens navigateurs (14/12/2026). Tailwind 4 écrit ses styles pour les navigateurs récents
 * (Safari 16.4 et plus) : sur un iPad ou un téléphone plus ancien, la mise en forme ne s'appliquait presque pas.
 * - postcss-preset-env aplatit les couches « @layer » et convertit les couleurs oklch en rgb ;
 * - cssTarget fait écrire les @media en « min-width / max-width » au lieu de « width >= … » ;
 * - target garde le JavaScript lisible par ces navigateurs.
 * Sur les navigateurs récents, l'affichage ne change pas.
 */
const ANCIENS_NAVIGATEURS = ['safari13', 'ios13', 'chrome80', 'edge80', 'firefox78'];

// Aucune police ni ressource distante : l'application fonctionne sans accès Internet.
export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
        // optimize: false — la minification est faite ensuite par Vite, avec les cibles ci-dessus.
        tailwindcss({ optimize: false }),
    ],
    css: {
        postcss: {
            plugins: [
                postcssPresetEnv({
                    browsers: 'safari >= 13, ios_saf >= 13, chrome >= 80, edge >= 80, firefox >= 78',
                    stage: 2,
                    features: { 'cascade-layers': true },
                }),
            ],
        },
    },
    build: {
        target: ANCIENS_NAVIGATEURS,
        cssTarget: ANCIENS_NAVIGATEURS,
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
