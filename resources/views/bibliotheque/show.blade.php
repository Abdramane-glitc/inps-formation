{{-- Bibliothèque (24/12/2026) : fiche d'un document. --}}
@php $r = $ressource; $doc = $r->document; @endphp
<x-layout :titre="$r->titre">
    <p class="text-sm mb-3 no-print"><a href="{{ route('bibliotheque.index') }}">← Bibliothèque</a>@if ($gerer) · <a href="{{ route('bibliotheque.gestion', ['onglet' => $r->statut]) }}">Gestion</a>@endif</p>
    <x-entete :titre="$r->titre" :sous-titre="collect([$r->auteur, $r->annee])->filter()->implode(' · ') ?: null">
        @if ($r->peutEtreLue())<a class="btn btn-primaire" href="{{ route('bibliotheque.lire', $r) }}">Lire</a>@endif
        @if ($doc)<a class="btn {{ $r->peutEtreLue() ? 'btn-secondaire' : 'btn-primaire' }}" href="{{ route('bibliotheque.telecharger', $r) }}" data-sans-chargement>Télécharger</a>@endif
    </x-entete>

    @if ($gerer && ! $r->estPubliee())
        <div class="carte p-4 mb-4 flex flex-wrap items-center justify-between gap-3 {{ $r->statut === 'brouillon' ? 'border-alerte' : '' }}">
            <p class="text-sm">
                @if ($r->statut === 'brouillon')<strong>Brouillon</strong> : ce document n'est pas encore visible par le personnel.
                @else<strong>Archivé</strong> : ce document n'apparaît plus dans la bibliothèque.@endif
            </p>
            <x-action-form :url="route('bibliotheque.publier', $r)" :libelle="$r->statut === 'brouillon' ? 'Publier' : 'Publier de nouveau'" classe="btn btn-primaire" />
        </div>
    @endif

    <div class="grid gap-5 lg:grid-cols-[1fr_18rem] items-start">
        <x-carte titre="Présentation" icone="bibliotheque">
            @if ($r->resume)
                <p class="whitespace-pre-line leading-relaxed">{{ $r->resume }}</p>
            @else
                <p class="text-encre-3">Pas de résumé.</p>
            @endif
            @if ($r->mots_cles)
                <p class="mt-4 flex flex-wrap gap-1.5">
                    @foreach (array_filter(array_map('trim', explode(',', $r->mots_cles))) as $mot)
                        <a href="{{ route('bibliotheque.index', ['q' => $mot]) }}" class="no-underline"><x-badge :texte="$mot" couleur="gris" /></a>
                    @endforeach
                </p>
            @endif
        </x-carte>

        <x-carte titre="Informations">
            <dl class="space-y-2.5 text-sm">
                <div><dt class="text-encre-3">Type</dt><dd>{{ $r->type?->libelle ?? '—' }}</dd></div>
                <div><dt class="text-encre-3">Thème</dt><dd>{{ $r->domaine?->nom ?? '—' }}</dd></div>
                <div><dt class="text-encre-3">Auteur ou service</dt><dd>{{ $r->auteur ?: '—' }}</dd></div>
                <div><dt class="text-encre-3">Année</dt><dd>{{ $r->annee ?: '—' }}</dd></div>
                <div><dt class="text-encre-3">Fichier</dt><dd>{{ $doc ? strtoupper($r->format()).' · '.$doc->tailleLisible() : 'Aucun' }}</dd></div>
                @if ($r->publiee_le)<div><dt class="text-encre-3">Publié le</dt><dd>{{ $r->publiee_le->format('d/m/Y') }}</dd></div>@endif
            </dl>
        </x-carte>
    </div>

    @if ($gerer)
        <x-carte titre="Gestion (RH)" class="mt-5 no-print">
            <div class="flex flex-wrap gap-2">
                <a class="btn btn-secondaire" href="{{ route('bibliotheque.edit', $r) }}">Modifier ou remplacer le fichier</a>
                @if ($r->estPubliee())<x-action-form :url="route('bibliotheque.archiver', $r)" libelle="Archiver" classe="btn btn-secondaire" confirmer="Archiver ce document ? Il n'apparaîtra plus dans la bibliothèque (vous pourrez le publier de nouveau)." />@endif
                <x-action-form :url="route('bibliotheque.destroy', $r)" methode="DELETE" libelle="Supprimer" classe="btn btn-danger" confirmer="Supprimer ce document ? Vous pourrez le restaurer depuis Gestion › Supprimés." />
            </div>
            <p class="text-sm text-encre-2 mt-3">
                Ajouté le {{ $r->created_at->format('d/m/Y') }}@if ($r->createur) par {{ $r->createur->name }}@endif.
                @if ($r->publicateur) Publié par {{ $r->publicateur->name }}.@endif
            </p>
            @if ($versions->count() > 1)
                <p class="text-sm text-encre-2 mt-1">Versions du fichier : {{ $versions->count() }} (la plus récente est en ligne ; les anciennes sont gardées).</p>
            @endif
        </x-carte>
    @endif
</x-layout>
