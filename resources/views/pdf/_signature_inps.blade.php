{{-- Bloc de signature réglable dans Administration › Paramètres (groupe Institution). --}}
<div class="signature">
    {{ \App\Models\Parametre::valeur('institution.signataire_formule') ?: 'P/LE DIRECTEUR GENERAL P/O' }}<br>
    {{ mb_strtoupper(\App\Models\Parametre::valeur('institution.signataire_attestation') ?: 'Le signataire habilité (à configurer)') }}
    <div style="height: 26mm"></div>
    {{ \App\Models\Parametre::valeur('institution.signataire_nom') ?: '' }}
</div>
