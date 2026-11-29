{{-- Accueil du responsable de structure (29/11/2026) : limité à son service, ou à toute sa direction pour un compte de direction. --}}
@php use App\Enums\StatutBesoin as SB; @endphp
<x-layout titre="Accueil">
    <x-entete :titre="'Bonjour '.$u->name" :sous-titre="($u->libelleStructure() ?? 'Votre structure').' — ce qui vous attend et le suivi de vos agents.'">
        @can('create', \App\Models\BesoinFormation::class)<a class="btn btn-primaire" href="{{ route('besoins.create') }}">Demander une formation</a>@endcan
    </x-entete>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 mb-5">
        <x-kpi icone="besoins" libelle="Demandes en attente de la RH" :valeur="$parStatut[SB::Soumise->value] ?? 0" :lien="route('besoins.index', ['statut' => SB::Soumise->value])" />
        <x-kpi icone="attention" libelle="Demandes à compléter" :valeur="$parStatut[SB::ACompleter->value] ?? 0" :lien="route('besoins.index', ['statut' => SB::ACompleter->value])" detail="La RH vous demande des précisions." />
        <x-kpi icone="actions" libelle="Formations programmées" :valeur="($parStatut[SB::Organisee->value] ?? 0) + ($parStatut[SB::Acceptee->value] ?? 0) + ($parStatut[SB::AuPlan->value] ?? 0)" detail="Demandes acceptées, toutes années." />
        <x-kpi icone="personnel" :libelle="'Agents formés en '.$annee" :valeur="$formes" detail="Agents de votre structure ayant suivi une formation terminée." />
    </div>

    <div class="grid gap-5 lg:grid-cols-2">
        <x-carte titre="À faire" sans-marge>
            @if ($aCompleter->isEmpty() && $evaluations->isEmpty())
                <x-vide message="Rien à faire pour le moment." />
            @else
                <ul class="divide-y divide-filet">
                    @foreach ($aCompleter as $b)
                        <li class="p-3 flex items-center justify-between gap-3"><span><strong>Compléter la demande</strong> {{ $b->reference }} — {{ $b->intitule }}</span>
                            <a class="btn btn-secondaire btn-petit" href="{{ route('besoins.show', $b) }}">Ouvrir</a></li>
                    @endforeach
                    @foreach ($evaluations as $e)
                        <li class="p-3 flex items-center justify-between gap-3"><span><strong>Évaluer la mise en pratique</strong> — {{ $e->s->action->intitule }} : {{ $e->restants }} agent(s)</span>
                            <a class="btn btn-secondaire btn-petit" href="{{ route('evaluations.froid', $e->s->action_id) }}">Évaluer</a></li>
                    @endforeach
                </ul>
            @endif
        </x-carte>

        <x-carte titre="Prochaines formations de vos agents" sans-marge>
            @if ($prochaines->isEmpty())
                <x-vide message="Aucune formation à venir pour vos agents." />
            @else
                <div class="overflow-x-auto"><table>
                    <thead><tr><th>Formation</th><th>Dates</th><th class="text-right">Vos agents</th></tr></thead>
                    <tbody>@foreach ($prochaines as $s)
                        <tr><td><a href="{{ route('formations.show', $s->action_id) }}">{{ $s->action->intitule }}</a>@if ($s->lieu)<div class="text-xs text-encre-3">{{ $s->lieu }}</div>@endif</td>
                            <td class="whitespace-nowrap">{{ date_fr($s->date_debut) }}@if ($s->date_fin && ! $s->date_fin->equalTo($s->date_debut)) – {{ date_fr($s->date_fin) }}@endif</td>
                            <td class="text-right tabular-nums">{{ $s->mes_agents }}</td></tr>
                    @endforeach</tbody>
                </table></div>
            @endif
        </x-carte>

        <x-carte titre="Immersions accueillies dans votre structure" sans-marge>
            @if ($immersions->isEmpty())
                <x-vide message="Aucune immersion en cours ou à venir dans votre structure." />
            @else
                <ul class="divide-y divide-filet">
                    @foreach ($immersions as $im)
                        <li class="p-3"><strong>{{ $im->nom_complet }}</strong> <span class="text-encre-3 text-sm">— {{ $im->periodeLisible(false) }}</span>
                            <div class="text-sm text-encre-2">{{ $im->affectations->map(fn ($a) => $a->libelleStructure().' ('.date_fr($a->date_debut).' – '.date_fr($a->date_fin).')')->implode(' ; ') }}</div></li>
                    @endforeach
                </ul>
            @endif
            <p class="p-3 text-xs text-encre-3 border-t border-filet">Agents de l'INPS en découverte de l'Institut ; le programme est établi par la DRH.</p>
        </x-carte>

        <x-carte titre="Raccourcis">
            <div class="flex flex-wrap gap-2">
                <a class="btn btn-secondaire" href="{{ route('besoins.index') }}">Mes demandes</a>
                @permission('actions.voir')<a class="btn btn-secondaire" href="{{ route('formations.index') }}">Formations</a>@endpermission
                @permission('actions.voir')<a class="btn btn-secondaire" href="{{ route('plan.index') }}">Plan de formation</a>@endpermission
                @permission('evaluations.froid')<a class="btn btn-secondaire" href="{{ route('evaluations.index') }}">Évaluations</a>@endpermission
                @permission('agents.voir_service')<a class="btn btn-secondaire" href="{{ route('agents.index') }}">Mes agents</a>@endpermission
            </div>
        </x-carte>
    </div>
</x-layout>
