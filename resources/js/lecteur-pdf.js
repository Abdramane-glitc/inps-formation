/*
 * Lecteur PDF de la bibliothèque (24/12/2026). PDF.js (le lecteur de Firefox), installé avec l'application :
 * il fonctionne sans accès Internet. Version « legacy » de PDF.js : compatible avec les navigateurs plus anciens.
 * Chargé seulement sur la page de lecture. Pas de WebAssembly (interdit par la politique de sécurité de la page) :
 * les rares images JPEG 2000 / JBIG2 sont décodées par les versions JavaScript de secours.
 */
import * as pdfjsLib from 'pdfjs-dist/legacy/build/pdf.mjs';
import { EventBus, PDFFindController, PDFLinkService, PDFViewer } from 'pdfjs-dist/legacy/web/pdf_viewer.mjs';
import 'pdfjs-dist/legacy/web/pdf_viewer.css';
import urlTravailleur from 'pdfjs-dist/legacy/build/pdf.worker.min.mjs?url';

const racine = document.querySelector('[data-lecteur-pdf]');

if (racine) {
    demarrer(racine).catch((e) => echec(racine, e));
}

async function demarrer(racine) {
    pdfjsLib.GlobalWorkerOptions.workerSrc = urlTravailleur;
    const ressources = racine.dataset.ressources; // dossier copié par le build : cmaps, polices, décodeurs
    const conteneur = racine.querySelector('[data-pdf-conteneur]');
    const eventBus = new EventBus();
    const liens = new PDFLinkService({ eventBus });
    const recherche = new PDFFindController({ eventBus, linkService: liens });
    const lecteur = new PDFViewer({ container: conteneur, eventBus, linkService: liens, findController: recherche, removePageBorders: false });
    liens.setViewer(lecteur);

    const pdf = await pdfjsLib.getDocument({
        url: racine.dataset.url,
        withCredentials: true,
        cMapUrl: ressources + '/cmaps/',
        cMapPacked: true,
        standardFontDataUrl: ressources + '/standard_fonts/',
        wasmUrl: ressources + '/wasm/',
        useWasm: false,
        enableXfa: false,
    }).promise;
    lecteur.setDocument(pdf);
    liens.setDocument(pdf, null);

    const champPage = racine.querySelector('[data-pdf-page]');
    const total = racine.querySelector('[data-pdf-total]');
    const zoom = racine.querySelector('[data-pdf-zoom]');
    eventBus.on('pagesinit', () => {
        lecteur.currentScaleValue = window.innerWidth < 768 ? 'page-width' : 'auto';
        total.textContent = String(pdf.numPages);
        champPage.max = String(pdf.numPages);
        racine.querySelector('[data-pdf-chargement]')?.remove();
    });
    eventBus.on('pagechanging', (e) => { champPage.value = String(e.pageNumber); });
    eventBus.on('scalechanging', () => { zoom.textContent = Math.round(lecteur.currentScale * 100) + ' %'; });

    const action = (nom, f) => racine.querySelector(`[data-pdf-action="${nom}"]`)?.addEventListener('click', f);
    action('precedente', () => lecteur.previousPage());
    action('suivante', () => lecteur.nextPage());
    action('moins', () => lecteur.decreaseScale());
    action('plus', () => lecteur.increaseScale());
    action('largeur', () => { lecteur.currentScaleValue = 'page-width'; });
    champPage.addEventListener('change', () => {
        const n = Math.min(pdf.numPages, Math.max(1, Number(champPage.value) || 1));
        lecteur.currentPageNumber = n;
    });

    // Recherche dans le texte du document
    const champTexte = racine.querySelector('[data-pdf-recherche]');
    const resultat = racine.querySelector('[data-pdf-resultat]');
    const chercher = (type, precedent = false) => eventBus.dispatch('find', {
        source: null, type, query: champTexte.value, caseSensitive: false, entireWord: false, highlightAll: true, findPrevious: precedent, matchDiacritics: false,
    });
    champTexte.addEventListener('input', () => chercher(''));
    champTexte.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); chercher('again', e.shiftKey); } });
    action('trouver-suivant', () => chercher('again'));
    action('trouver-precedent', () => chercher('again', true));
    eventBus.on('updatefindmatchescount', ({ matchesCount }) => {
        resultat.textContent = champTexte.value ? `${matchesCount.current} / ${matchesCount.total}` : '';
    });
    eventBus.on('updatefindcontrolstate', ({ state, matchesCount }) => {
        if (!champTexte.value) { resultat.textContent = ''; return; }
        resultat.textContent = state === 1 ? 'Introuvable' : `${matchesCount.current} / ${matchesCount.total}`;
    });
}

function echec(racine, e) {
    console.error(e);
    racine.querySelector('[data-pdf-chargement]')?.remove();
    racine.querySelector('[data-pdf-erreur]')?.removeAttribute('hidden');
}
