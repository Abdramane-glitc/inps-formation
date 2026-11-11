{{-- Saisie de la fiche de notation et d'évaluation du stagiaire (modèle INPS), d'après la fiche papier de l'encadreur. --}}
@php use App\Models\StageEvaluation as E; @endphp
<x-layout titre="Évaluation du stagiaire">
    <x-entete :titre="'Évaluation de '.$s->nom_complet" :sous-titre="$s->reference.' — '.($s->periodeLisible(false) ?? '').' — reportez les notes de la fiche remplie par l\'encadreur.'">
        <a class="btn btn-secondaire" href="{{ route('stages.pdf.evaluation', $s) }}" data-sans-chargement>Fiche vierge (PDF)</a>
    </x-entete>
    <form method="POST" action="{{ route('stages.evaluation.enregistrer', $s) }}" class="space-y-5">
        @csrf @method('PUT')
        <x-carte titre="Informations générales">
            <div class="grille-form">
                <x-champ nom="encadreur" libelle="Encadreur" :valeur="$e->encadreur" />
                <x-champ nom="date_evaluation" libelle="Date de la fiche" type="date" :valeur="$e->date_evaluation" />
            </div>
        </x-carte>

        @foreach (E::PARTIES as $p => [$titre, $criteres])
            <x-carte :titre="$titre.' (note sur 20)'" sans-marge>
                <div class="overflow-x-auto"><table>
                    <thead><tr><th>Critère</th><th style="width: 9rem">Note sur 5 <span class="text-erreur" aria-hidden="true">*</span></th><th>Appréciation de l'encadreur</th></tr></thead>
                    <tbody>@foreach ($criteres as $c => $libelle)
                        @php $err = $errors->first("notes.$c.note"); @endphp
                        <tr>
                            <td><label for="n_{{ $c }}">{{ $libelle }}</label></td>
                            <td><input id="n_{{ $c }}" type="number" name="notes[{{ $c }}][note]" min="0" max="5" step="0.5" required inputmode="decimal"
                                       value="{{ old("notes.$c.note", $e->note($c) === null ? '' : $e->note($c)) }}" @if ($err) aria-invalid="true" aria-describedby="n_{{ $c }}_err" @endif>
                                @if ($err)<p id="n_{{ $c }}_err" class="text-erreur text-xs mt-1">{{ $err }}</p>@endif</td>
                            <td><label for="a_{{ $c }}" class="sr-only">Appréciation : {{ $libelle }}</label>
                                <input id="a_{{ $c }}" type="text" name="notes[{{ $c }}][appreciation]" maxlength="190" value="{{ old("notes.$c.appreciation", $e->notes[$c]['appreciation'] ?? '') }}"></td>
                        </tr>
                    @endforeach</tbody>
                </table></div>
                @if ($e->exists)<p class="px-4 py-2 text-sm border-t border-filet">Sous-total enregistré : <strong>{{ E::format($e->sousTotal($p)) }} / 20</strong></p>@endif
            </x-carte>
        @endforeach

        <x-carte titre="IV. Appréciation générale et V. Résultat final">
            <div class="grille-form">
                <x-champ nom="points_forts" libelle="Points forts du stagiaire" type="textarea" :valeur="$e->points_forts" :attrs="['rows' => 3]" />
                <x-champ nom="points_ameliorer" libelle="Points à améliorer" type="textarea" :valeur="$e->points_ameliorer" :attrs="['rows' => 3]" />
                <x-champ class="md:col-span-2" nom="avis_global" libelle="Avis global sur le stage" type="textarea" :valeur="$e->avis_global" :attrs="['rows' => 3]" />
                <x-champ nom="appreciation" libelle="Appréciation générale" type="select" :valeur="$e->exists && $e->appreciation !== E::appreciationProposee($e->total()) ? $e->appreciation : null" :options="liste_choix('stage_appreciations')" vide="Selon le total (automatique)"
                         aide="« Selon le total » : 48 et plus = Très satisfaisant, 36 et plus = Satisfaisant, 30 et plus = Passable, moins de 30 = Insuffisant. Choisissez une autre appréciation si l'encadreur en a coché une différente." />
                @if ($e->exists)<div class="self-end"><p class="text-sm">Total enregistré : <strong>{{ E::format($e->total()) }} / 60</strong> — appréciation proposée : {{ liste_choix('stage_appreciations')[E::appreciationProposee($e->total())] }}</p></div>@endif
            </div>
        </x-carte>
        <div class="flex gap-2"><button class="btn btn-primaire">Enregistrer l'évaluation</button><a class="btn btn-secondaire" href="{{ route('stages.show', $s) }}">Annuler</a></div>
    </form>
</x-layout>
