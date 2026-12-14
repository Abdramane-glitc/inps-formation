{{-- Fiches de profil professionnel (14/12/2026) : RH (toutes) et responsable de structure (ses agents, lecture seule). --}}
@php
    use App\Models\FicheProfil as F;
    $rh = auth()->user()->aPermission('profils.gerer');
    $etats = ['envoyee' => 'À vérifier', 'a_corriger' => 'À corriger par l\'agent', 'brouillon' => 'En cours de saisie', 'verifiee' => 'Vérifiées', 'non_remplie' => 'Pas encore remplies'];
    $filtres = array_filter($f);
@endphp
<x-layout titre="Fiches de profil">
    <x-entete titre="Fiches de profil professionnel"
        :sous-titre="$rh ? 'Chaque agent remplit sa fiche dans « Mon espace ». Vérifiez les fiches envoyées, en particulier la reconnaissance des diplômes.' : 'Fiches remplies par les agents de votre structure (lecture seule). La DRH les vérifie.'">
        @if ($rh)<a class="btn btn-secondaire" href="{{ route('profils.export', request()->query()) }}" data-sans-chargement>Exporter (Excel)</a>@endif
    </x-entete>

    <div class="grid gap-3 grid-cols-2 md:grid-cols-5 mb-4">
        @foreach ($etats as $k => $l)
            <a href="{{ route('profils.index', ['etat' => $k]) }}" class="carte p-3 block no-underline hover:border-inps {{ ($f['etat'] ?? '') === $k ? 'border-inps' : '' }}">
                <span class="block text-2xl font-bold text-encre tabular-nums">{{ $compteurs[$k] ?? 0 }}</span><span class="text-sm text-encre-2">{{ $l }}</span>
            </a>
        @endforeach
    </div>

    <form method="GET" class="carte p-3 mb-4 grid gap-3 md:grid-cols-6 items-end no-print">
        <div class="md:col-span-2"><label for="q">Agent ou matricule</label><input id="q" type="search" name="q" value="{{ $f['q'] ?? '' }}"></div>
        <div><label for="comp">Compétence</label><input id="comp" type="search" name="competence" value="{{ $f['competence'] ?? '' }}" placeholder="Ex. Excel"></div>
        <div><label for="etat">État</label><select id="etat" name="etat"><option value="">Tous</option>@foreach ($etats as $k => $l)<option value="{{ $k }}" @selected(($f['etat'] ?? '') === $k)>{{ $l }}</option>@endforeach</select></div>
        @if ($rh)
            <div><label for="dir">Direction</label><select id="dir" name="direction_id"><option value="">Toutes</option>@foreach ($directions as $d)<option value="{{ $d->id }}" @selected((int) ($f['direction_id'] ?? 0) === $d->id)>{{ $d->sigle ?: $d->nom }}</option>@endforeach</select></div>
        @endif
        <div class="flex gap-2"><button class="btn btn-primaire">Filtrer</button>@if ($filtres)<a class="btn btn-secondaire" href="{{ route('profils.index') }}">Effacer</a>@endif</div>
    </form>

    <x-carte sans-marge>
        @if ($agents->isEmpty())
            <x-vide :message="$filtres ? 'Aucun agent ne correspond à ces filtres.' : 'Aucun agent actif.'" />
        @else
            <div class="overflow-x-auto"><table>
                <thead><tr><th>Agent</th><th>Structure</th><th>Fonction</th><th>État de la fiche</th><th>Envoyée le</th><th class="no-print"></th></tr></thead>
                <tbody>@foreach ($agents as $a)
                    @php $p = $a->ficheProfil; @endphp
                    <tr>
                        <td>{{ $a->nom_complet }}<div class="text-xs text-encre-3">{{ $a->matricule }}</div></td>
                        <td>{{ $a->service?->nom ?? $a->direction?->nom ?? '—' }}</td>
                        <td>{{ $a->fonction ?: '—' }}</td>
                        <td>@if ($p)<x-badge :texte="$p->libelleStatut()" :couleur="$p->couleurStatut()" />@else<x-badge texte="Pas encore remplie" couleur="gris" />@endif</td>
                        <td class="whitespace-nowrap">{{ $p?->envoyee_le ? date_fr($p->envoyee_le) : '—' }}</td>
                        <td class="no-print">@if ($p)<a class="btn {{ $rh && $p->statut === 'envoyee' ? 'btn-primaire' : 'btn-secondaire' }} btn-petit" href="{{ route('profils.show', $a) }}">{{ $rh && $p->statut === 'envoyee' ? 'Vérifier' : 'Voir la fiche' }}</a>@endif</td>
                    </tr>
                @endforeach</tbody>
            </table></div>
            {{ $agents->links() }}
        @endif
    </x-carte>
</x-layout>
