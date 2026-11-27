{{-- Programme de stage (11/11/2026), d'après le modèle de la DRH : intéressé, niveau, filière, contact, durée,
     structures et répartition, signatures, ampliations et note sur le rapport. --}}
@php
    $T = \App\Support\Personnalisation::class;
    $P = fn ($c, $d = null) => \App\Models\Parametre::valeur($c, $d);
    $immersion = $s->estImmersion(); // 27/11/2026 : programme d'immersion d'un agent
    $titre = $immersion ? $T::simple('immersion.programme_titre') : 'PROGRAMME DE '.mb_strtoupper($s->type === 'stage' ? 'stage' : $s->libelleType());
    $structures = $s->affectations->map->libelleStructure()->unique()->values();
    $ampliations = collect(preg_split('/\R/', (string) $P('stages.ampliations', "DRH\nIntéressé(e)\nChrono")))->map('trim')->filter()
        ->merge($s->affectations->map->libelleCourt()->filter())->unique()->values();
    $tenu = $s->civilite === 'Mme' ? 'L\'intéressée est tenue' : ($s->civilite === 'M' ? 'L\'intéressé est tenu' : 'L\'intéressé(e) est tenu(e)');
@endphp
<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8">@include('pdf._style')
<style>
    body { font-family: 'DejaVu Serif', serif; color: #000; font-size: 10.5pt; }
    .titre { text-align: center; margin: 5mm 0 5mm; font-size: 14pt; font-weight: bold; text-decoration: underline; }
    .ligne { margin: 0 0 1.2mm; line-height: 1.3; }
    .repartition { margin: 1mm 0 4mm 8mm; padding: 0; }
    .repartition li { margin: 0 0 1mm; line-height: 1.35; }
    .signatures td { border: none; text-align: center; font-weight: bold; font-size: 9.5pt; vertical-align: top; padding: 0 3mm; line-height: 1.4; }
    .ampli { margin-top: 4mm; font-size: 9pt; }
    .ampli td { border: none; padding: 0 2mm 0 0; font-size: 9pt; line-height: 1.3; }
    .nb { margin-top: 4mm; font-size: 9pt; font-style: italic; }
</style></head><body>
@include('pdf._pied')
@include('pdf._entete_drh', ['dateDocument' => $s->date_programme ?? today()])

<div class="titre">{{ $titre }}</div>

<p class="ligne"><strong>{{ $s->civilite === 'Mme' ? 'Intéressée' : ($s->civilite === 'M' ? 'Intéressé' : 'Intéressé(e)') }} :</strong> {{ $s->nomOfficiel() }}</p>
@if ($immersion && $s->agent)
<p class="ligne"><strong>Matricule :</strong> {{ $s->agent->matricule }}</p>
@if ($s->agent->fonction)<p class="ligne"><strong>Fonction :</strong> {{ $s->agent->fonction }}</p>@endif
@endif
@if ($s->niveau_etude)<p class="ligne"><strong>Niveau d'étude :</strong> {{ $s->niveau_etude }}</p>@endif
@if ($s->filiere)<p class="ligne"><strong>Filière :</strong> {{ $s->filiere }}</p>@endif
@if ($s->etablissement)<p class="ligne"><strong>Établissement :</strong> {{ $s->etablissement }}</p>@endif
@if ($s->telephone)<p class="ligne"><strong>Contact de l'intéressé(e) :</strong> {{ $s->telephone }}</p>@endif
<p class="ligne"><strong>{{ $immersion ? 'Durée de l\'immersion' : 'Durée de stage' }} :</strong> {{ $s->dureeLisible() }}</p>
<p class="ligne"><strong>Structure{{ $structures->count() > 1 ? 's' : '' }} proposée{{ $structures->count() > 1 ? 's' : '' }} :</strong> {{ $structures->implode(' ; ') }}</p>
<p class="ligne"><strong>Répartis comme suit :</strong></p>
<ul class="repartition">
    @foreach ($s->affectations as $a)
        <li>{{ $a->libelleStructure() }} : du {{ $a->date_debut->format('d/m/Y') }} au {{ $a->date_fin->format('d/m/Y') }}@if ($a->encadreur) — encadreur : {{ $a->encadreur }}@endif</li>
    @endforeach
</ul>
@unless ($immersion)<p class="ligne"><strong>NB :</strong> {{ $tenu }} de fournir un rapport de stage.</p>@endunless

<table class="signatures" style="margin-top: 6mm">
    <tr>
        <td style="width: 50%">{{ $P('stages.signataire_1_titre', 'LE CHEF DE SERVICE DE LA FORMATION PROFESSIONNELLE, DE PERFECTIONNEMENT ET DES STAGES') }}</td>
        <td style="width: 50%">{{ $P('stages.signataire_2_titre', 'LA DIRECTRICE ADJOINTE DES RESSOURCES HUMAINES') }}</td>
    </tr>
    <tr><td style="height: 17mm"></td><td></td></tr>
    <tr><td>{{ $P('stages.signataire_1_nom') }}</td><td>{{ $P('stages.signataire_2_nom') }}</td></tr>
</table>

<div class="ampli">
    <strong><u>Ampliations :</u></strong>
    <table style="width: 60%">@foreach ($ampliations as $l)<tr><td>– {{ $l }}</td><td style="text-align: right">1</td></tr>@endforeach</table>
</div>

@if ($immersion)
<p class="nb"><strong>NB :</strong> {{ $T::texte('immersion.programme_nb') }}</p>
@else
<p class="nb"><strong>NB :</strong> {{ $T::texte('stage.programme_nb', ['delai' => (string) \App\Models\Stage::delaiRapport()]) }}</p>
@endif
</body></html>
