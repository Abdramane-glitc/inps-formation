{{-- Bibliothèque numérique (24/12/2026) : documents de l'INPS publiés, consultables par tout le personnel. --}}
@php
    $gerer = auth()->user()->aPermission('bibliotheque.gerer');
    $proposer = ! $gerer && auth()->user()->aPermission('bibliotheque.proposer');
@endphp
<x-layout titre="Bibliothèque">
    <x-entete titre="Bibliothèque" sous-titre="Guides, manuels, supports de formation, rapports et textes de l'INPS, à consulter et à télécharger.">
        @if ($gerer)
            <a class="btn btn-secondaire" href="{{ route('bibliotheque.gestion') }}">Gérer la bibliothèque</a>
            <a class="btn btn-primaire" href="{{ route('bibliotheque.create') }}">Ajouter un document</a>
        @elseif ($proposer)
            <a class="btn btn-secondaire" href="{{ route('bibliotheque.propositions') }}">Mes propositions</a>
            <a class="btn btn-primaire" href="{{ route('bibliotheque.proposer') }}">Proposer un document</a>
        @endif
    </x-entete>

    <form method="GET" class="carte p-3 mb-5 grid gap-3 md:grid-cols-6 items-end no-print" role="search">
        <input type="hidden" name="favoris" value="{{ ! empty($filtre['favoris']) ? 1 : 0 }}">
        <div class="md:col-span-2"><label for="q">Rechercher</label><input id="q" type="search" name="q" value="{{ $filtre['q'] ?? '' }}" placeholder="Titre, auteur, mot-clé…"></div>
        <div><label for="type">Type</label><select id="type" name="type"><option value="">Tous</option>@foreach ($types as $t)<option value="{{ $t->id }}" @selected((int) ($filtre['type'] ?? 0) === $t->id)>{{ $t->libelle }}</option>@endforeach</select></div>
        <div><label for="domaine">Thème</label><select id="domaine" name="domaine"><option value="">Tous</option>@foreach ($domaines as $d)<option value="{{ $d->id }}" @selected((int) ($filtre['domaine'] ?? 0) === $d->id)>{{ $d->nom }}</option>@endforeach</select></div>
        <div><label for="annee">Année</label><select id="annee" name="annee"><option value="">Toutes</option>@foreach ($annees as $a)<option value="{{ $a }}" @selected((int) ($filtre['annee'] ?? 0) === $a)>{{ $a }}</option>@endforeach</select></div>
        <div class="flex gap-2"><button class="btn btn-primaire">Rechercher</button>@if ($filtre)<a class="btn btn-secondaire" href="{{ route('bibliotheque.index') }}">Effacer</a>@endif</div>
        <div class="md:col-span-6 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
            <span class="flex items-center gap-2"><label for="tri" class="mb-0">Trier</label>
                <select id="tri" name="tri" class="w-auto" data-soumission-auto>
                    <option value="titre" @selected($tri === 'titre')>par titre</option>
                    <option value="recents" @selected($tri === 'recents')>les plus récents</option>
                    <option value="consultes" @selected($tri === 'consultes')>les plus consultés</option>
                </select></span>
            @if (empty($filtre['favoris']))
                <a href="{{ route('bibliotheque.index', ['favoris' => 1]) }}">★ Mes favoris ({{ count($mesFavoris) }})</a>
            @else
                <a href="{{ route('bibliotheque.index') }}">Voir tous les documents</a>
            @endif
        </div>
    </form>

    @if ($total === 0)
        <x-carte><x-vide message="La bibliothèque est encore vide. Les documents publiés par la RH apparaîtront ici." /></x-carte>
    @else
        @if ($nouveautes->isNotEmpty())
            <h2 class="text-base font-semibold text-encre mb-3">Nouveautés</h2>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4 mb-6">
                @foreach ($nouveautes as $r)@include('bibliotheque._carte', ['r' => $r, 'mesFavoris' => $mesFavoris])@endforeach
            </div>
            <h2 class="text-base font-semibold text-encre mb-3">Tous les documents <span class="text-encre-3 font-normal">({{ $total }})</span></h2>
        @elseif (! empty($filtre['favoris']))
            <h2 class="text-base font-semibold text-encre mb-3">Mes favoris <span class="text-encre-3 font-normal">({{ $ressources->total() }})</span></h2>
        @elseif ($filtre)
            <p class="text-sm text-encre-2 mb-3">{{ $ressources->total() }} document(s) trouvé(s).</p>
        @else
            <p class="text-sm text-encre-2 mb-3">{{ $total }} document(s).</p>
        @endif

        @if ($ressources->isEmpty())
            <x-carte><x-vide :message="! empty($filtre['favoris']) ? 'Vous n\'avez pas encore de favori. Ouvrez un document et cliquez sur « Ajouter à mes favoris ».' : 'Aucun document ne correspond à votre recherche.'" /></x-carte>
        @else
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($ressources as $r)@include('bibliotheque._carte', ['r' => $r, 'mesFavoris' => $mesFavoris])@endforeach
            </div>
            <div class="mt-4">{{ $ressources->links() }}</div>
        @endif
    @endif
</x-layout>
