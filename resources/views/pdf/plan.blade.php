@php
    use App\Models\PlanLigne;
    $trimestres = ['T1' => '1er trimestre', 'T2' => '2e trimestre', 'T3' => '3e trimestre', 'T4' => '4e trimestre', 'annee' => 'Dans l\'année (période à préciser)'];
@endphp
<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8">@include('pdf._style')</head><body>
@include('pdf._pied')
@include('pdf._entete', ['titre' => 'Plan de formation '.$annee])
<p>@if ($triennal?->estValide())Plan {{ $triennal->libelle() }} validé le {{ $triennal->valide_le->format('d/m/Y') }} par {{ $triennal->validePar?->name }}.@else Plan en préparation (non validé).@endif
    {{ $parTrimestre->flatten()->count() }} formation(s) prévue(s), budget de l'année : {{ fcfa($parTrimestre->flatten()->sum(fn ($l) => $l->budget() ?? 0)) }}.</p>
@foreach ($trimestres as $t => $titreT)
    @continue(! isset($parTrimestre[$t]))
    <h3 style="margin: 10px 0 4px">{{ $titreT }}</h3>
    <table>
        <thead><tr><th style="width: 70px">Période</th><th style="width: 30px">Partie</th><th>Formation prévue</th><th style="width: 60px">Lieu</th><th style="width: 45px">Agents</th><th style="width: 85px">Budget</th><th style="width: 70px">Demande</th><th style="width: 120px">État</th></tr></thead>
        <tbody>@foreach ($parTrimestre[$t] as $l)
            <tr><td>{{ $l->libellePeriode() }}</td><td>{{ $l->action?->partie }}</td><td>{{ $l->intitule }}</td><td>{{ $l->lieu }}</td><td>{{ $l->nb_agents }}</td>
                <td style="text-align: right">{{ $l->budget() ? fcfa($l->budget()) : 'À compléter' }}</td><td>{{ $l->besoin?->reference }}</td>
                <td>{{ PlanLigne::ETATS[$l->etat()] }}@if ($l->formation?->session) — {{ $l->formation->session->date_debut->format('d/m/Y') }}@endif</td></tr>
        @endforeach</tbody>
    </table>
@endforeach
</body></html>
