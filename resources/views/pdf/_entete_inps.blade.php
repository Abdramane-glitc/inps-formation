{{-- En-têtes de la présentation officielle (voir pdf._modele_inps).
     $filigrane (par défaut vrai) : faux pour un document de plusieurs pages, où le filigrane est posé une seule fois
     (un élément « fixed » se répète déjà sur chaque page). --}}
@if (($filigrane ?? true) && $institution['logo_data'])<div class="filigrane"><img src="{{ $institution['logo_data'] }}" alt=""></div>@endif
<table class="entetes">
    <tr>
        <td style="width: 48%">
            {{ mb_strtoupper($institution['nom']) }}<br>
            <span class="etoiles">**********</span><br>
            DIRECTION GENERALE<br>
            <span class="etoiles">**********</span><br>
            {{ mb_strtoupper($institution['direction']) }}
        </td>
        <td style="width: 4%"></td>
        <td style="width: 48%">
            REPUBLIQUE DU MALI<br>
            <span style="font-weight: normal; font-style: italic">Un Peuple – Un But – Une Foi</span><br>
            <span class="etoiles">**********</span><br>
            <span style="font-weight: normal">{{ \App\Models\Parametre::valeur('institution.ville') ?: 'Bamako' }}, le {{ $dateDocument->locale('fr')->translatedFormat('d F Y') }}</span>
        </td>
    </tr>
</table>
