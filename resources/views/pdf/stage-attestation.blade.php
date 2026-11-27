{{-- Attestation de stage au modèle INPS (11/11/2026) : présentation officielle commune (pdf._modele_inps), texte réglable
     dans Administration › Textes et libellés, signature réglable dans Paramètres (Institution). --}}
@php
    $T = \App\Support\Personnalisation::class;
    $structures = $s->affectations->map->libelleStructure()->unique()->implode(', ');
    $valeurs = ['institution' => $institution['nom'], 'sigle' => $institution['sigle'],
        'stagiaire' => [mb_strtoupper(['M' => 'Monsieur', 'Mme' => 'Madame'][$s->civilite] ?? '').($s->civilite ? ' ' : '').$s->nom_complet, true],
        'niveau' => $s->niveau_etude, 'filiere' => $s->filiere, 'etablissement' => $s->etablissement,
        'type' => mb_strtolower($s->libelleType()), 'periode' => $s->periodeLisible() ?? '', 'structures' => $structures, 'duree' => $s->dureeLisible()];
    // Immersion d'un agent (27/11/2026) : textes propres, repères de l'agent
    $prefixe = $s->estImmersion() ? 'immersion' : 'stage';
    if ($s->estImmersion()) {
        $valeurs += ['agent' => $valeurs['stagiaire'], 'matricule' => $s->agent?->matricule, 'fonction' => $s->agent?->fonction,
            'structure' => $s->agent?->service?->nom ?? $s->agent?->direction?->nom];
    }
@endphp
<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8">@include('pdf._style')@include('pdf._modele_inps')</head><body>
@include('pdf._pied')
@include('pdf._entete_inps', ['dateDocument' => $s->attestation_le ?? today()])

<div class="titre"><span>{{ $T::simple($prefixe.'.attestation_titre') }}</span></div>

<p class="texte">{{ $T::texte($prefixe.'.attestation_corps', $valeurs) }}</p>

<p class="texte">{{ $T::texte($prefixe.'.attestation_fin', $valeurs) }}</p>

@include('pdf._signature_inps')

<div class="controle">Référence {{ $s->attestation_reference }} — {{ $s->mot() }} {{ $s->reference }}, vérifiable auprès de la {{ $institution['direction'] }}.</div>
</body></html>
