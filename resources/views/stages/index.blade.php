{{-- Liste des stages (11/11/2026). --}}
@php use App\Models\Stage; @endphp
<x-layout titre="Stages">
    <x-entete titre="Stages" sous-titre="Demandes de stage, immersions des agents, programmes, rapports, évaluations et attestations.">
        <a class="btn btn-secondaire" href="{{ route('stages.export', request()->query()) }}" data-sans-chargement>Exporter (Excel)</a>
        <a class="btn btn-secondaire" href="{{ route('stages.create', ['type' => 'immersion']) }}">Nouvelle immersion</a>
        <a class="btn btn-primaire" href="{{ route('stages.create') }}">Nouvelle demande de stage</a>
    </x-entete>

    <div class="grid gap-3 grid-cols-2 md:grid-cols-4 lg:grid-cols-8 mb-4">
        @foreach (['demande', 'a_venir', 'en_cours', 'rapport_attendu', 'rapport_retard', 'rapport_depose', 'immersion_terminee', 'attestation'] as $e)
            <a href="{{ route('stages.index', ['etape' => $e]) }}" @class(['carte p-3 block no-underline hover:border-inps', 'border-inps' => ($f['etape'] ?? '') === $e])>
                <span @class(['block text-2xl font-bold', 'text-erreur' => $e === 'rapport_retard' && $compte[$e], 'text-encre' => ! ($e === 'rapport_retard' && $compte[$e])])>{{ $compte[$e] }}</span>
                <span class="text-sm text-encre-2">{{ Stage::ETAPES[$e][0] }}</span>
            </a>
        @endforeach
    </div>

    <form method="GET" class="carte p-3 mb-4 grid gap-3 md:grid-cols-6 items-end no-print">
        <div class="md:col-span-2"><label for="q">Stagiaire, matricule, téléphone, école, encadreur…</label><input id="q" type="search" name="q" value="{{ $f['q'] ?? '' }}"></div>
        <div><label for="et">Étape</label><select id="et" name="etape"><option value="">Toutes</option>@foreach (Stage::ETAPES as $k => [$l])<option value="{{ $k }}" @selected(($f['etape'] ?? '') === $k)>{{ $l }}</option>@endforeach</select></div>
        <div><label for="ty">Type</label><select id="ty" name="type"><option value="">Tous</option>@foreach (liste_choix('stage_types') as $k => $l)<option value="{{ $k }}" @selected(($f['type'] ?? '') === $k)>{{ $l }}</option>@endforeach</select></div>
        <div><label for="an">Année</label><input id="an" type="number" name="annee" min="2000" max="2100" value="{{ $f['annee'] ?? '' }}" placeholder="{{ now()->year }}"></div>
        <div><label for="dir">Direction d'accueil</label><select id="dir" name="direction_id"><option value="">Toutes</option>@foreach ($directions as $d)<option value="{{ $d->id }}" @selected((int) ($f['direction_id'] ?? 0) === $d->id)>{{ $d->nom }}</option>@endforeach</select></div>
        <div class="flex gap-2"><button class="btn btn-primaire">Filtrer</button>@if ($f)<a class="btn btn-secondaire" href="{{ route('stages.index') }}">Effacer</a>@endif</div>
    </form>

    <x-carte sans-marge>
        @if ($stages->isEmpty())
            <x-vide :message="$f ? 'Aucun stage ne correspond à ces filtres.' : 'Aucun stage enregistré. Utilisez « Nouvelle demande de stage » pour en ajouter un.'" />
        @else
            <div class="overflow-x-auto"><table>
                <thead><tr><th>Stagiaire</th><th>Type</th><th>Période</th><th>Structure(s) d'accueil</th><th>Étape</th></tr></thead>
                <tbody>@foreach ($stages as $s)
                    @php [$libEtape, $coul] = Stage::ETAPES[$s->etape()]; @endphp
                    <tr>
                        <td><a href="{{ route('stages.show', $s) }}">{{ $s->nom_complet }}</a><div class="text-xs text-encre-3">{{ $s->reference }}@if ($s->estImmersion() && $s->agent) — matricule {{ $s->agent->matricule }}@else{{ $s->filiere ? ' — '.$s->filiere : '' }}{{ $s->niveau_etude ? ' ('.$s->niveau_etude.')' : '' }}@endif</div></td>
                        <td>{{ $s->libelleType() }}</td>
                        <td class="whitespace-nowrap">@if ($s->date_debut){{ $s->date_debut->format('d/m/Y') }} – {{ $s->date_fin->format('d/m/Y') }}<div class="text-xs text-encre-3">{{ $s->dureeLisible() }}</div>@else<span class="text-encre-3">Demande du {{ $s->date_demande->format('d/m/Y') }}</span>@endif</td>
                        <td class="text-sm">{{ $s->affectations->map->libelleStructure()->implode(' ; ') ?: '—' }}</td>
                        <td><x-badge :texte="$libEtape" :couleur="$coul" />@if ($s->etape() === 'rapport_retard')<div class="text-xs text-erreur mt-1">attendu au plus tard le {{ $s->limiteRapport()->format('d/m/Y') }}</div>@endif</td>
                    </tr>
                @endforeach</tbody>
            </table></div>
            {{ $stages->links() }}
        @endif
    </x-carte>
</x-layout>
