{{-- Aperçu de l'import du plan triennal (11/11/2026) : rien n'est enregistré avant « Importer ». --}}
@php
    use App\Models\PlanAction;
    $annees = $lu['annees'];
    $actions = collect($lu['actions']);
    $budget = fn ($a, $an) => isset($a['annees'][$an]) ? ($a['mode_budget'] === 'par_agent' ? $a['annees'][$an]['effectif'] * $a['cout_par_agent'] : $a['annees'][$an]['montant']) : null;
@endphp
<x-layout titre="Import du plan">
    <x-entete :titre="'Import du plan '.$annees[0].'-'.end($annees)" :sous-titre="'Fichier « '.$nom.' » : '.$actions->count().' action(s) lue(s). Vérifiez, puis importez.'">
        <form method="POST" action="{{ route('plan.import.confirmer', $jeton) }}">@csrf<button class="btn btn-primaire">Importer {{ $actions->count() }} action(s)</button></form>
        <a class="btn btn-secondaire" href="{{ route('plan.triennal') }}">Annuler</a>
    </x-entete>

    @if ($existant && $existant->actions_count)
        <div class="message message-alerte mb-4"><x-icone nom="attention" class="h-5 w-5 flex-none" /><div>Le plan {{ $existant->libelle() }} contient déjà {{ $existant->actions_count }} action(s) : celles du fichier s'y ajouteront.</div></div>
    @endif
    @if ($lu['avertissements'])
        <x-carte titre="À savoir ({{ count($lu['avertissements']) }})" class="mb-5">
            <ul class="list-disc pl-5 text-sm space-y-1">@foreach ($lu['avertissements'] as $m)<li>{{ $m }}</li>@endforeach</ul>
            <p class="aide mt-2">Les actions sans budget complet sont importées et signalées « Budget à compléter » : le plan ne pourra être validé qu'une fois complétées.</p>
        </x-carte>
    @endif

    @foreach (liste_choix('plan_parties') as $p => $titre)
        @php $liste = $actions->where('partie', $p); @endphp
        @continue($liste->isEmpty())
        <x-carte :titre="$p.' — '.$titre.' ('.$liste->count().')'" sans-marge class="mb-5">
            <div class="overflow-x-auto"><table>
                <thead><tr><th>N°</th><th>Action de formation</th><th>Durée</th>@foreach ($annees as $an)<th class="text-right">{{ $an }}</th>@endforeach<th>Budget</th></tr></thead>
                <tbody>@foreach ($liste as $a)
                    <tr><td>{{ $a['numero'] }}</td>
                        <td>{{ $a['intitule'] }}@if ($a['objectif'])<div class="text-xs text-encre-3">{{ \Illuminate\Support\Str::limit($a['objectif'], 120) }}</div>@endif</td>
                        <td>{{ $a['duree_jours'] ? $a['duree_jours'].' j' : '' }}</td>
                        @foreach ($annees as $an)
                            <td class="text-right tabular-nums">@if (isset($a['annees'][$an])){{ $budget($a, $an) ? fcfa($budget($a, $an)) : '—' }}<div class="text-xs text-encre-3">{{ $a['annees'][$an]['effectif'] }} ag.{{ $a['annees'][$an]['lieu'] ? ' — '.$a['annees'][$an]['lieu'] : '' }}</div>@else — @endif</td>
                        @endforeach
                        <td class="text-sm">{{ $a['mode_budget'] === 'par_agent' ? fcfa($a['cout_par_agent']).' par agent' : 'Montant fixe' }}</td></tr>
                @endforeach</tbody>
            </table></div>
        </x-carte>
    @endforeach
</x-layout>
