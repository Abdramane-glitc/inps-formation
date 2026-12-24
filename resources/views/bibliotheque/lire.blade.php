{{-- Bibliothèque, étape 2 (24/12/2026) : lecture d'un PDF dans l'application (PDF.js, sans Internet). --}}
@php $r = $ressource; @endphp
@push('entete')
    @vite(['resources/js/lecteur-pdf.js'])
@endpush
<x-layout :titre="$r->titre">
    <p class="text-sm mb-3"><a href="{{ route('bibliotheque.show', $r) }}">← Retour à la fiche du document</a></p>
    <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
        <h1 class="text-xl">{{ $r->titre }}</h1>
        <a class="btn btn-secondaire" href="{{ route('bibliotheque.telecharger', $r) }}" data-sans-chargement>Télécharger</a>
    </div>

    <div class="lecteur-pdf carte" data-lecteur-pdf data-url="{{ route('bibliotheque.pdf', $r) }}" data-ressources="{{ asset('build/pdfjs') }}">
        <div class="lecteur-barre" role="toolbar" aria-label="Lecture du document">
            <div class="flex items-center gap-1">
                <button type="button" class="btn btn-secondaire btn-petit" data-pdf-action="precedente" aria-label="Page précédente">‹</button>
                <label class="sr-only" for="pdf_page">Page</label>
                <input id="pdf_page" type="number" min="1" value="1" class="lecteur-page" data-pdf-page>
                <span class="text-sm text-encre-2">/ <span data-pdf-total>…</span></span>
                <button type="button" class="btn btn-secondaire btn-petit" data-pdf-action="suivante" aria-label="Page suivante">›</button>
            </div>
            <div class="flex items-center gap-1">
                <button type="button" class="btn btn-secondaire btn-petit" data-pdf-action="moins" aria-label="Réduire">−</button>
                <span class="text-sm text-encre-2 tabular-nums w-14 text-center" data-pdf-zoom aria-live="polite">…</span>
                <button type="button" class="btn btn-secondaire btn-petit" data-pdf-action="plus" aria-label="Agrandir">+</button>
                <button type="button" class="btn btn-secondaire btn-petit" data-pdf-action="largeur">Pleine largeur</button>
            </div>
            <div class="flex items-center gap-1">
                <label class="sr-only" for="pdf_recherche">Rechercher dans le document</label>
                <input id="pdf_recherche" type="search" class="lecteur-recherche" placeholder="Rechercher dans le document" data-pdf-recherche>
                <button type="button" class="btn btn-secondaire btn-petit" data-pdf-action="trouver-precedent" aria-label="Résultat précédent">↑</button>
                <button type="button" class="btn btn-secondaire btn-petit" data-pdf-action="trouver-suivant" aria-label="Résultat suivant">↓</button>
                <span class="text-sm text-encre-2 min-w-16" data-pdf-resultat aria-live="polite"></span>
            </div>
        </div>
        <div class="lecteur-zone">
            <div class="lecteur-conteneur" data-pdf-conteneur>
                <div class="pdfViewer"></div>
            </div>
            <p class="lecteur-message" data-pdf-chargement>Ouverture du document…</p>
            <div class="lecteur-message" data-pdf-erreur hidden>
                <p>Ce document ne peut pas être affiché ici (navigateur trop ancien, ou fichier illisible).</p>
                <p class="mt-3"><a class="btn btn-primaire" href="{{ route('bibliotheque.telecharger', $r) }}" data-sans-chargement>Télécharger le document</a></p>
            </div>
        </div>
    </div>
</x-layout>
