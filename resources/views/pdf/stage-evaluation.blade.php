{{-- Fiche de notation et d'évaluation des stagiaires (modèle de la DRH, 11/11/2026). Vierge pour l'encadreur, ou remplie
     avec les notes reportées par la RH. --}}
@php
    use App\Models\StageEvaluation as E;
    $e = $s->evaluation;
    $f = fn ($n) => E::format($n);
    $points = fn ($n = 40) => str_repeat('.', $n);
    $date = fn ($d) => $d ? $d->format('d/m/Y') : '……/……/……';
@endphp
<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8">@include('pdf._style')
<style>
    body { font-family: 'DejaVu Serif', serif; color: #000; font-size: 10pt; }
    .titre { text-align: center; margin: 8mm 0 6mm; font-size: 13pt; font-weight: bold; text-decoration: underline; }
    h3 { text-align: center; font-size: 10.5pt; margin: 6mm 0 2mm; }
    .info { margin: 0 0 2.2mm; }
    .grille th { background: #eee; border: 1px solid #000; font-size: 9pt; text-align: center; }
    .grille td { border: 1px solid #000; font-size: 9pt; height: 9mm; vertical-align: middle; }
    .note { text-align: center; width: 18mm; font-weight: bold; }
    .soustotal { margin: 1.5mm 0 0; font-weight: bold; }
    .cases td { border: none; padding: 1mm 0; font-size: 10pt; }
    .case { font-family: 'DejaVu Sans', sans-serif; font-size: 12pt; }
    .signature { margin-top: 6mm; margin-left: 55%; line-height: 1.8; }
</style></head><body>
@include('pdf._pied')
@include('pdf._entete_drh')

<div class="titre">FICHE DE NOTATION ET D'ÉVALUATION DES STAGIAIRES</div>

<h3>Informations générales</h3>
<p class="info">Nom et Prénom du stagiaire : <strong>{{ $s->nom_complet }}</strong></p>
<p class="info">Structure / Département d'accueil : {{ $s->affectations->map->libelleStructure()->unique()->implode(' ; ') ?: $points() }}</p>
<p class="info">Encadreur : {{ $e?->encadreur ?: ($s->affectations->pluck('encadreur')->filter()->unique()->implode(', ') ?: $points()) }}</p>
<p class="info">Période de stage : Du {{ $date($s->date_debut) }} au {{ $date($s->date_fin) }}</p>

@foreach (E::PARTIES as $p => [$titre, $criteres])
    <h3>{{ $titre }} (Note sur 20)</h3>
    <table class="grille">
        <thead><tr><th style="width: 45%">Critères</th><th>Appréciation</th><th class="note">Note /5</th></tr></thead>
        <tbody>@foreach ($criteres as $c => $libelle)
            <tr><td>{{ $libelle }}</td><td>{{ $e?->notes[$c]['appreciation'] ?? '' }}</td><td class="note">{{ $e ? $f($e->note($c)) : '' }}</td></tr>
        @endforeach</tbody>
    </table>
    <p class="soustotal">Sous-total : {{ $e ? $f($e->sousTotal($p)) : '……' }} /20</p>
@endforeach

<h3>IV. Appréciation générale</h3>
<p class="info">Points forts du stagiaire : {{ $e?->points_forts ?: $points(60) }}</p>
<p class="info">Points à améliorer : {{ $e?->points_ameliorer ?: $points(60) }}</p>
<p class="info">Avis global sur le stage : {{ $e?->avis_global ?: $points(60) }}</p>

<h3>V. Résultat final</h3>
<p class="info"><strong>Total des points : {{ $e ? $f($e->total()) : '……' }} /60</strong></p>
<p class="info">Appréciation générale :</p>
<table class="cases">@foreach (liste_choix('stage_appreciations') as $k => $l)<tr><td><span class="case">{{ $e && $e->appreciation === $k ? '☒' : '☐' }}</span> {{ $l }}</td></tr>@endforeach</table>

<div class="signature">
    Signature de l'encadreur :<br>
    Nom : {{ $e?->encadreur ?: $points(30) }}<br>
    Date : {{ $e ? $date($e->date_evaluation) : '……/……/……' }}<br>
    Cachet et signature
</div>
</body></html>
