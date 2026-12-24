{{-- Bibliothèque, étape 3 (24/12/2026) : propositions du responsable de structure et décision de la RH. --}}
<x-layout titre="Mes propositions">
    <p class="text-sm mb-3"><a href="{{ route('bibliotheque.index') }}">← Bibliothèque</a></p>
    <x-entete titre="Mes propositions" sous-titre="Les documents que vous avez proposés pour la bibliothèque, et la décision de la RH.">
        <a class="btn btn-primaire" href="{{ route('bibliotheque.proposer') }}">Proposer un document</a>
    </x-entete>

    <x-carte sans-marge>
        @if ($liste->isEmpty())
            <x-vide message="Vous n'avez encore proposé aucun document." />
        @else
            <div class="overflow-x-auto">
                <table>
                    <thead><tr><th>Document</th><th>Type</th><th>Proposé le</th><th>Décision de la RH</th></tr></thead>
                    <tbody>
                        @foreach ($liste as $r)
                            <tr>
                                <td><a href="{{ route('bibliotheque.show', $r) }}" class="font-semibold">{{ $r->titre }}</a></td>
                                <td>{{ $r->type?->libelle ?? '—' }}</td>
                                <td class="whitespace-nowrap">{{ $r->created_at->format('d/m/Y') }}</td>
                                <td>
                                    @switch($r->statut)
                                        @case('proposee')<x-badge texte="En attente" couleur="orange" />@break
                                        @case('refusee')<x-badge texte="Refusé" couleur="rouge" /><span class="block text-sm text-encre-2 mt-1">{{ $r->motif_refus }}</span>@break
                                        @case('publiee')<x-badge texte="Publié" couleur="vert" />@break
                                        @default<x-badge :texte="$r->libelleStatut()" couleur="gris" />
                                    @endswitch
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-carte>
</x-layout>
