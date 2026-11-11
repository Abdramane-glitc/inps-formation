{{-- En-tête des documents de stage (11/11/2026), d'après le programme de stage de l'INPS : logo et DRH / service des
     stages à gauche, République du Mali à droite ; contacts du service en bas de chaque page. --}}
@php
    $contacts = \App\Models\Parametre::valeur('stages.contacts');
    $service = \App\Models\Parametre::valeur('stages.service', 'Service de la Formation Professionnelle, de Perfectionnement et des Stages (SFPPS)');
    $sigleService = preg_match('/\(([^)]+)\)/u', $service, $m) ? $m[1] : 'SFPPS';
@endphp
<style>
    .drh td { border: none; padding: 0; vertical-align: top; font-size: 8.5pt; font-weight: bold; text-align: center; line-height: 1.35; }
    .drh .etoiles { letter-spacing: 2px; font-weight: normal; }
    .contacts { position: fixed; bottom: -4mm; left: 0; right: 0; font-family: 'DejaVu Sans', sans-serif; font-size: 7.5pt; text-align: center; font-weight: bold; }
</style>
@if ($contacts)<div class="contacts">CONTACTS DRH – {{ $sigleService }} : {{ $contacts }}</div>@endif
<table class="drh">
    <tr>
        <td style="width: 46%">
            @if ($institution['logo_data'])<img src="{{ $institution['logo_data'] }}" alt="" style="height: 13mm"><br>@endif
            {{ mb_strtoupper($institution['direction']) }}<br>
            <span class="etoiles">********</span><br>
            <span style="font-weight: normal">{{ $service }}</span><br>
            <span class="etoiles">***********</span>
        </td>
        <td style="width: 8%"></td>
        <td style="width: 46%">
            REPUBLIQUE DU MALI<br>
            <span style="font-weight: normal; font-style: italic">Un Peuple – Un But – Une Foi</span>
            @isset($dateDocument)<br><br><span style="font-weight: normal">{{ \App\Models\Parametre::valeur('institution.ville') ?: 'Bamako' }}, le {{ $dateDocument->locale('fr')->translatedFormat('d F Y') }}</span>@endisset
        </td>
    </tr>
</table>
