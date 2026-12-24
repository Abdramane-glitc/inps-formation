{{-- Bibliothèque (24/12/2026) : gestion par la RH — brouillons, publiés, archivés, supprimés. --}}
@php
    $onglets = ['proposee' => 'Propositions', 'brouillon' => 'Brouillons', 'publiee' => 'Publiés', 'archivee' => 'Archivés', 'refusee' => 'Refusés', 'supprimes' => 'Supprimés'];
@endphp
<x-layout titre="Gérer la bibliothèque">
    <p class="text-sm mb-3"><a href="{{ route('bibliotheque.index') }}">← Bibliothèque</a></p>
    <x-entete titre="Gérer la bibliothèque" sous-titre="Un document ajouté reste en brouillon, invisible pour le personnel, jusqu'à sa publication.">
        <a class="btn btn-primaire" href="{{ route('bibliotheque.create') }}">Ajouter un document</a>
    </x-entete>

    <nav class="flex flex-wrap gap-2 mb-4" aria-label="États des documents">
        @foreach ($onglets as $k => $l)
            <a href="{{ route('bibliotheque.gestion', ['onglet' => $k]) }}" class="btn {{ $onglet === $k ? 'btn-primaire' : 'btn-secondaire' }}" @if ($onglet === $k) aria-current="page" @endif>
                {{ $l }} <span class="tabular-nums opacity-80">({{ $compteurs[$k] ?? 0 }})</span>
            </a>
        @endforeach
    </nav>

    <x-carte sans-marge>
        @if ($liste->isEmpty())
            <x-vide :message="match ($onglet) {
                'proposee' => 'Aucune proposition en attente. Les documents proposés par les responsables de structure apparaissent ici.',
                'refusee' => 'Aucune proposition refusée.',
                'brouillon' => 'Aucun brouillon. Les documents ajoutés sans être publiés apparaissent ici.',
                'publiee' => 'Aucun document publié pour le moment.',
                'archivee' => 'Aucun document archivé.',
                default => 'Aucun document supprimé.',
            }" />
        @else
            <div class="overflow-x-auto">
                <table>
                    <thead><tr><th>Document</th><th>Type</th><th>Thème</th><th>Fichier</th><th class="text-right">Consult.</th><th>{{ $onglet === 'supprimes' ? 'Supprimé le' : 'Mis à jour' }}</th><th class="text-right">Actions</th></tr></thead>
                    <tbody>
                        @foreach ($liste as $r)
                            <tr>
                                <td>
                                    @if ($onglet === 'supprimes')<strong>{{ $r->titre }}</strong>@else<a href="{{ route('bibliotheque.show', $r) }}" class="font-semibold">{{ $r->titre }}</a>@endif
                                    @if ($r->auteur || $r->annee)<span class="block text-sm text-encre-3">{{ collect([$r->auteur, $r->annee])->filter()->implode(' · ') }}</span>@endif
                                    @if ($r->proposant)<span class="block text-sm text-encre-3">Proposé par {{ $r->proposant->name }}</span>@endif
                                </td>
                                <td>{{ $r->type?->libelle ?? '—' }}</td>
                                <td>{{ $r->domaine?->nom ?? '—' }}</td>
                                <td class="whitespace-nowrap">{{ $r->document ? strtoupper($r->format()).' · '.$r->document->tailleLisible() : '—' }}</td>
                                <td class="text-right tabular-nums">{{ $r->consultations }}</td>
                                <td class="whitespace-nowrap">{{ ($onglet === 'supprimes' ? $r->deleted_at : $r->updated_at)->format('d/m/Y') }}</td>
                                <td class="text-right whitespace-nowrap">
                                    @if ($onglet === 'supprimes')
                                        <x-action-form :url="route('bibliotheque.restaurer', $r->id)" libelle="Restaurer" />
                                    @else
                                        @if ($r->statut !== 'publiee')<x-action-form :url="route('bibliotheque.publier', $r)" libelle="Publier" classe="btn btn-primaire btn-petit" />@endif
                                        @if ($r->statut === 'proposee')<x-dialogue-motif :id="'refus-'.$r->id" :url="route('bibliotheque.refuser', $r)" titre="Refuser la proposition" bouton="Refuser" libelle="Refuser" />@endif
                                        <a class="btn btn-secondaire btn-petit" href="{{ route('bibliotheque.edit', $r) }}">Modifier</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-carte>
</x-layout>
