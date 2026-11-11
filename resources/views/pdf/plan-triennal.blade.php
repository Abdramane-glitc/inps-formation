{{-- Plan de formation sur 3 ans (11/11/2026), présentation du plan triennal de l'INPS. --}}
@php
    use App\Models\PlanAction;
    $annees = $plan->annees();
@endphp
<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8">@include('pdf._style')
<style>
    td, th { font-size: 7.5pt; padding: 3px 4px; vertical-align: top; }
    .nb { text-align: right; white-space: nowrap; }
    .partie td { background: #F2F2F2; font-weight: bold; }
    .total td { font-weight: bold; background: #FAFAFA; }
</style></head><body>
@include('pdf._pied')
@include('pdf._entete', ['titre' => 'Plan de formation '.$plan->libelle()])
<p>@if ($plan->estValide())Plan validé le {{ $plan->valide_le->format('d/m/Y') }} par {{ $plan->validePar?->name }}.@else Plan en préparation (non validé).@endif Budgets estimatifs en FCFA.</p>
<table>
    <thead>
        <tr><th rowspan="2" style="width: 22px">N°</th><th rowspan="2">Action de formation</th><th rowspan="2">Objectif</th><th colspan="3">Effectif</th><th rowspan="2" style="width: 40px">Durée</th><th colspan="3">Période et lieu</th><th colspan="3">Budget (estimatif)</th></tr>
        <tr>@foreach ($annees as $an)<th>{{ $an }}</th>@endforeach @foreach ($annees as $an)<th>{{ $an }}</th>@endforeach @foreach ($annees as $an)<th>{{ $an }}</th>@endforeach</tr>
    </thead>
    <tbody>
        @foreach (liste_choix('plan_parties') as $p => $titre)
            @php $liste = $actions->where('partie', $p); @endphp
            @continue($liste->isEmpty())
            <tr class="partie"><td colspan="13">{{ $p }} - {{ $titre }}</td></tr>
            @foreach ($liste as $a)
                <tr><td>{{ $a->numero }}</td><td>{{ $a->intitule }}</td><td>{{ $a->objectif }}</td>
                    @foreach ($annees as $an)<td class="nb">{{ $a->ligne($an)?->nb_agents }}</td>@endforeach
                    <td>{{ $a->duree_jours ? $a->duree_jours.' jours' : '' }}</td>
                    @foreach ($annees as $an)<td>{{ $a->ligne($an)?->lieu }}</td>@endforeach
                    @foreach ($annees as $an)@php $b = $a->ligne($an)?->budget(); @endphp<td class="nb">{{ $b ? number_format($b, 0, ',', ' ') : ($a->ligne($an) ? 'à compléter' : '') }}</td>@endforeach
                </tr>
            @endforeach
            <tr class="total"><td></td><td colspan="2">TOTAL {{ $p }}</td>
                @foreach ($annees as $an)<td class="nb">{{ $totaux[$p][$an]['effectif'] }}</td>@endforeach<td></td><td colspan="3"></td>
                @foreach ($annees as $an)<td class="nb">{{ number_format($totaux[$p][$an]['budget'], 0, ',', ' ') }}</td>@endforeach</tr>
        @endforeach
        <tr class="total"><td></td><td colspan="2">TOTAL GÉNÉRAL</td>
            @foreach ($annees as $an)<td class="nb">{{ $totaux['total'][$an]['effectif'] }}</td>@endforeach<td></td><td colspan="3"></td>
            @foreach ($annees as $an)<td class="nb">{{ number_format($totaux['total'][$an]['budget'], 0, ',', ' ') }}</td>@endforeach</tr>
    </tbody>
</table>
</body></html>
