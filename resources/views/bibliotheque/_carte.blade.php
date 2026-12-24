{{-- Bibliothèque (24/12/2026) : carte d'un document dans les listes. Attend $r (Ressource). --}}
@php
    $fmt = $r->format();
    $teinte = match ($fmt) { 'pdf' => 'bg-erreur-fond text-erreur', 'docx', 'odt' => 'bg-inps-50 text-inps-2', 'xlsx', 'ods' => 'bg-ok-fond text-ok', 'pptx', 'odp' => 'bg-alerte-fond text-alerte', default => 'bg-[#EEF1F5] text-encre-2' };
@endphp
<a href="{{ route('bibliotheque.show', $r) }}" class="carte p-4 flex gap-3 no-underline hover:border-inps transition-colors h-full">
    <span class="shrink-0 w-12 h-14 rounded-lg flex flex-col items-center justify-center {{ $teinte }}" aria-hidden="true">
        <x-icone nom="bibliotheque" class="h-5 w-5" />
        <span class="text-[10px] font-bold uppercase mt-0.5">{{ $fmt ?: '—' }}</span>
    </span>
    <span class="min-w-0">
        <span class="block font-semibold text-encre leading-snug">{{ $r->titre }}</span>
        <span class="block text-sm text-encre-2 mt-0.5">{{ collect([$r->auteur, $r->annee])->filter()->implode(' · ') ?: '—' }}</span>
        <span class="flex flex-wrap gap-1 mt-2">
            @if ($r->estNouveau())<x-badge texte="Nouveau" couleur="vert" />@endif
            @if ($r->type)<x-badge :texte="$r->type->libelle" couleur="bleu" />@endif
            @if (in_array($r->id, $mesFavoris ?? [], true))<span class="text-sm text-alerte" title="Dans vos favoris" aria-label="Dans vos favoris">★</span>@endif
            @if (! empty($avecStatut) && ! $r->estPubliee())<x-badge :texte="$r->libelleStatut()" :couleur="$r->statut === 'brouillon' ? 'orange' : 'gris'" />@endif
        </span>
    </span>
</a>
