{{-- Attestation de formation au modèle de l'INPS (10/11/2026), d'après les attestations de stage fournies :
     présentation officielle commune (pdf._modele_inps), texte « Je soussigné, Directeur Général… »,
     bloc de signature réglable dans Administration > Paramètres. --}}
@php
    $i = $a->inscription;
    $s = $i->session;
    $ag = $i->agent;
    $date = fn ($d) => $d->locale('fr')->translatedFormat('d F Y');

    $civilite = $ag->civiliteMajuscules();
    $direction = $ag->direction ? $ag->direction->nom.($ag->direction->sigle ? ' ('.$ag->direction->sigle.')' : '') : null;
    $periode = $s->date_debut->isSameDay($s->date_fin)
        ? 'le '.$date($s->date_debut)
        : 'du '.$date($s->date_debut).' au '.$date($s->date_fin);
    $duree = $s->duree_heures ? rtrim(rtrim(number_format((float) $s->duree_heures, 1, ',', ''), '0'), ',').' heures' : '';
    // 11/11/2026 : textes réglables dans Administration › Textes et libellés
    $T = \App\Support\Personnalisation::class;
    $valeurs = ['institution' => $institution['nom'], 'sigle' => $institution['sigle'],
        'agent' => [($civilite ? $civilite.' ' : '').$ag->prenom.' '.mb_strtoupper($ag->nom), true], 'matricule' => $ag->matricule,
        'fonction' => $ag->fonction, 'structure' => $direction, 'formation' => ['« '.$s->action->intitule.' »', true],
        'periode' => $periode, 'lieu' => $s->lieu, 'duree' => $duree];
@endphp
<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8">@include('pdf._style')@include('pdf._modele_inps')</head><body>
@include('pdf._pied')
@include('pdf._entete_inps', ['dateDocument' => $a->emise_le])

<div class="titre"><span>{{ $T::simple('attestation.titre') }}</span></div>

<p class="texte">{{ $T::texte('attestation.corps', $valeurs) }}</p>

<p class="texte">{{ $T::texte('attestation.fin', $valeurs) }}</p>

@include('pdf._signature_inps')

<div class="controle">Référence {{ $a->reference }} — code de vérification {{ strtoupper(substr($a->code_verification, 0, 16)) }}, vérifiable auprès de la {{ $institution['direction'] }}.</div>
</body></html>
