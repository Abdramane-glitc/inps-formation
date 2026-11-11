{{-- Convocation au modèle de l'INPS (10/11/2026) : même présentation officielle que l'attestation (pdf._modele_inps),
     une page par participant. Les informations pratiques (dates, horaires, lieu…) restent en tableau pour être lues d'un coup d'œil. --}}
@php
    $a = $s->action;
    $T = \App\Support\Personnalisation::class;
    $date = fn ($d) => $d->locale('fr')->translatedFormat('d F Y');
    $heures = $s->heure_debut ? 'de '.substr((string) $s->heure_debut, 0, 5).' à '.substr((string) $s->heure_fin, 0, 5) : 'à préciser';
    $periode = $s->date_debut->isSameDay($s->date_fin)
        ? 'le '.$date($s->date_debut)
        : 'du '.$date($s->date_debut).' au '.$date($s->date_fin);
@endphp
<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8">@include('pdf._style')@include('pdf._modele_inps')
<style>
    .infos { width: 100%; margin: 2mm 0 6mm; }
    .infos th, .infos td { font-size: 11pt; padding: 5px 8px; border: 1px solid #555; background: none; }
    .infos th { width: 28%; text-align: left; }
</style></head><body>
@include('pdf._pied')
@if ($institution['logo_data'])<div class="filigrane"><img src="{{ $institution['logo_data'] }}" alt=""></div>@endif
@foreach ($inscriptions as $i)
@php
    $ag = $i->agent;
    $civilite = $ag->civiliteMajuscules();
    $structure = $ag->service?->nom ?? ($ag->direction ? $ag->direction->nom.($ag->direction->sigle ? ' ('.$ag->direction->sigle.')' : '') : null);
    $convoque = $ag->civilite === 'Mme' ? 'convoquée' : ($ag->civilite === 'M' ? 'convoqué' : 'convoqué(e)');
    // 11/11/2026 : textes réglables dans Administration › Textes et libellés
    $valeurs = ['institution' => $institution['nom'], 'sigle' => $institution['sigle'], 'direction_rh' => $institution['direction'],
        'agent' => [($civilite ? $civilite.' ' : '').$ag->prenom.' '.mb_strtoupper($ag->nom), true], 'matricule' => $ag->matricule,
        'fonction' => $ag->fonction, 'structure' => $structure, 'convoque' => $convoque, 'formation' => ['« '.$a->intitule.' »', true],
        'periode' => $periode, 'horaires' => $s->heure_debut ? $heures : '', 'lieu' => $s->lieu];
@endphp
<div @if (! $loop->last) class="saut" @endif>
@include('pdf._entete_inps', ['dateDocument' => now(), 'filigrane' => false])

<div class="titre"><span>{{ $T::simple($rectificative ? 'convocation.titre_rectificative' : 'convocation.titre') }}</span></div>

<p class="texte">{{ $T::texte('convocation.corps', $valeurs) }}@if ($rectificative) {{ $T::texte('convocation.rectificative', $valeurs) }}@endif</p>

<table class="infos">
    <tr><th>Dates</th><td>{{ ucfirst($periode) }}</td></tr>
    <tr><th>Horaires</th><td><strong>{{ $heures }}</strong></td></tr>
    <tr><th>Lieu</th><td>{{ $s->lieu ?: 'à préciser' }}</td></tr>
    @if ($s->formateurs->isNotEmpty())<tr><th>Formateur(s)</th><td>{{ $s->formateurs->map(fn ($f) => $f->nom_complet)->implode(', ') }}</td></tr>@endif
    @if ($a->organisme)<tr><th>Organisme</th><td>{{ $a->organisme->raison_sociale }}</td></tr>@endif
</table>

<p class="texte">{{ $T::texte('convocation.fin', $valeurs) }}</p>

@include('pdf._signature_inps')

<p style="margin-top: 8mm; font-family: 'DejaVu Sans', sans-serif; font-size: 7pt; color: #555; text-align: center">Formation {{ $a->reference }}</p>
</div>
@endforeach
</body></html>
