{{-- Import des formations diplômantes au format du modèle de suivi de l'INPS (27/11/2026) : envoi, aperçu, confirmation. --}}
@php use App\Models\FormationDiplomante as D; @endphp
<x-layout titre="Import des formations diplômantes">
    @if (! $lu)
        <x-entete titre="Importer des formations diplômantes" sous-titre="Fichier Excel au format de la « liste de suivi des agents en formation diplômante » de l'INPS.">
            <a class="btn btn-secondaire" href="{{ route('diplomantes.index') }}">Retour</a>
        </x-entete>
        <x-carte>
            <form method="POST" action="{{ route('diplomantes.import.lire') }}" enctype="multipart/form-data" class="space-y-4 max-w-2xl">
                @csrf
                <div><label for="fichier">Fichier Excel (.xlsx) <span class="text-erreur" aria-hidden="true">*</span></label><input id="fichier" type="file" name="fichier" accept=".xlsx" required>
                    @error('fichier')<p class="erreur-champ"><x-icone nom="erreur" class="h-3.5 w-3.5 mt-0.5" />{{ $message }}</p>@enderror</div>
                <ul class="list-disc pl-5 text-sm text-encre-2 space-y-1">
                    <li>Une ligne par agent et par cursus. Chaque ligne est rattachée à l'agent par son <strong>matricule</strong> : un matricule inconnu est signalé et la ligne n'est pas importée.</li>
                    <li>« Diplôme préparé », « Établissement de formation » et « Année académique » (ou « Date début ») sont nécessaires.</li>
                    <li>Les colonnes Nom, Sexe, Direction, Service et Fonction sont reprises de la fiche de l'agent : elles ne sont pas lues.</li>
                    <li>Les formules ne sont pas exécutées : la contribution de l'agent est recalculée par l'application.</li>
                    <li>Rien n'est enregistré avant votre confirmation sur l'écran suivant.</li>
                </ul>
                <p class="aide">Modèle : le bouton « Exporter (Excel) » de la liste produit un fichier au bon format, qui peut être complété puis importé.</p>
                <button class="btn btn-primaire">Lire le fichier</button>
            </form>
        </x-carte>
    @else
        @php $lignes = collect($lu['lignes']); @endphp
        <x-entete titre="Aperçu de l'import" :sous-titre="'Fichier « '.$nom.' » : '.$lignes->count().' fiche(s) à importer, '.count($lu['erreurs']).' ligne(s) en erreur, '.count($lu['doublons']).' doublon(s). Vérifiez, puis importez.'">
            @if ($lignes->isNotEmpty())
                <form method="POST" action="{{ route('diplomantes.import.confirmer', $jeton) }}">@csrf<button class="btn btn-primaire">Importer {{ $lignes->count() }} fiche(s)</button></form>
            @endif
            <a class="btn btn-secondaire" href="{{ route('diplomantes.import') }}">Annuler</a>
        </x-entete>

        @if ($lu['erreurs'])
            <x-carte :titre="'Lignes non importées ('.count($lu['erreurs']).')'" class="mb-5">
                <ul class="list-disc pl-5 text-sm space-y-1">@foreach ($lu['erreurs'] as $e)<li>Ligne {{ $e['ligne'] }} : {{ $e['message'] }}</li>@endforeach</ul>
                <p class="aide mt-2">Corrigez le fichier (ou ajoutez l'agent dans « Personnel ») puis importez-le de nouveau : les fiches déjà importées seront reconnues comme doublons.</p>
            </x-carte>
        @endif
        @if ($lu['doublons'])
            <x-carte :titre="'Déjà enregistrées, ignorées ('.count($lu['doublons']).')'" class="mb-5">
                <ul class="list-disc pl-5 text-sm space-y-1">@foreach ($lu['doublons'] as $e)<li>Ligne {{ $e['ligne'] }} : {{ $e['message'] }}</li>@endforeach</ul>
            </x-carte>
        @endif
        @if ($lu['avertissements'])
            <x-carte :titre="'À savoir ('.count($lu['avertissements']).')'" class="mb-5">
                <ul class="list-disc pl-5 text-sm space-y-1">@foreach ($lu['avertissements'] as $m)<li>{{ $m }}</li>@endforeach</ul>
            </x-carte>
        @endif

        @if ($lignes->isNotEmpty())
            <x-carte :titre="'Fiches à importer ('.$lignes->count().')'" sans-marge>
                <div class="overflow-x-auto"><table>
                    <thead><tr><th>Ligne</th><th>Agent</th><th>Diplôme</th><th>Établissement</th><th>Année</th><th>Statut</th><th class="text-right">Coût total</th><th class="text-right">Prise en charge INPS</th></tr></thead>
                    <tbody>@foreach ($lignes as $l)
                        <tr><td class="tabular-nums">{{ $l['ligne'] }}</td>
                            <td>{{ $l['agent'] }}<div class="text-xs text-encre-3">{{ $l['matricule'] }}</div></td>
                            <td><strong>{{ liste_choix('diplomante_niveaux')[$l['niveau']] ?? $l['niveau'] }}</strong> — {{ $l['intitule'] }}@if ($l['domaine'])<div class="text-xs text-encre-3">{{ $l['domaine'] }}</div>@endif</td>
                            <td>{{ $l['etablissement'] }}@if ($l['ville'] || $l['pays'])<div class="text-xs text-encre-3">{{ collect([$l['ville'], $l['pays']])->filter()->implode(', ') }}</div>@endif</td>
                            <td class="whitespace-nowrap">{{ $l['annee_debut'] }}-{{ $l['annee_debut'] + 1 }}</td>
                            <td>{{ D::SITUATIONS[$l['situation']] }}{{ $l['progression'] !== null ? ' ('.$l['progression'].' %)' : '' }}</td>
                            <td class="text-right tabular-nums">{{ fcfa($l['cout_total']) }}</td>
                            <td class="text-right tabular-nums">{{ fcfa($l['prise_en_charge_inps']) }}</td></tr>
                    @endforeach</tbody>
                </table></div>
            </x-carte>
        @endif
    @endif
</x-layout>
