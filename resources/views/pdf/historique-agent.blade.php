<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8">@include('pdf._style')</head><body>
@include('pdf._pied')
@include('pdf._entete', ['titre' => 'Historique des formations'])
<p><strong>{{ $agent->nom_complet }}</strong> — matricule {{ $agent->matricule }} — {{ $agent->service?->nom ?? $agent->direction?->nom }} {{ $agent->fonction ? '— '.$agent->fonction : '' }}</p>
@php
    $suivies = $inscriptions->where('resultat', 'achevee')->count();
    $resume = [count($inscriptions).' formation(s), dont '.$suivies.' suivie(s) jusqu\'au bout'];
    if ($immersions !== null) { $resume[] = $immersions->count().' immersion(s)'; }
    if ($diplomantes !== null) { $resume[] = $diplomantes->count().' formation(s) diplômante(s)'; }
@endphp
<p class="petit">{{ implode(' — ', $resume) }}</p>

<h2>Formations</h2>
<table>
    <thead><tr><th>Formation</th><th>Domaine</th><th>Type</th><th>Dates</th><th>Inscription</th><th>A suivi</th></tr></thead>
    <tbody>@forelse ($inscriptions as $i)
        <tr><td>{{ $i->session->action->intitule }}</td><td>{{ $i->session->action->domaine?->nom }}</td><td>{{ ucfirst($i->session->action->type) }}</td>
            <td>{{ $i->session->date_debut->format('d/m/Y') }} – {{ $i->session->date_fin->format('d/m/Y') }}</td><td>{{ $i->statut->libelle() }}</td>
            <td>{{ $i->resultat === 'achevee' ? 'Oui' : ($i->resultat === 'non_achevee' ? 'Non' : '—') }}</td></tr>
    @empty <tr><td colspan="6">Aucune formation enregistrée.</td></tr> @endforelse</tbody>
</table>

@if ($immersions !== null)
<h2>Immersions</h2>
<table>
    <thead><tr><th>Référence</th><th>Période</th><th>Structures d'accueil</th><th>Étape</th><th>Attestation</th></tr></thead>
    <tbody>@forelse ($immersions as $im)
        <tr><td>{{ $im->reference }}</td><td>{{ $im->periodeLisible(false) ?? '—' }}</td>
            <td>{{ $im->affectations->map->libelleStructure()->implode(' ; ') ?: '—' }}</td>
            <td>{{ \App\Models\Stage::ETAPES[$im->etape()][0] }}</td><td>{{ $im->attestation_reference ?? '—' }}</td></tr>
    @empty <tr><td colspan="5">Aucune immersion enregistrée.</td></tr> @endforelse</tbody>
</table>
@endif

@if ($diplomantes !== null)
<h2>Formations diplômantes</h2>
<table>
    <thead><tr><th>Diplôme préparé</th><th>Établissement</th><th>Année</th><th>Mode</th><th>Statut</th><th>Obtention</th></tr></thead>
    <tbody>@forelse ($diplomantes as $d)
        <tr><td>{{ $d->libelle('niveau') }} — {{ $d->intitule }}</td><td>{{ $d->etablissement }}{{ $d->ville ? ', '.$d->ville : '' }}</td>
            <td>{{ $d->annee_academique }}</td><td>{{ $d->libelle('mode') }}</td><td>{{ $d->libelle('situation') }}</td>
            <td>{{ $d->date_obtention?->format('d/m/Y') ?? '—' }}{{ $d->mention ? ' ('.$d->libelle('mention').')' : '' }}</td></tr>
    @empty <tr><td colspan="6">Aucune formation diplômante enregistrée.</td></tr> @endforelse</tbody>
</table>
@endif
</body></html>
