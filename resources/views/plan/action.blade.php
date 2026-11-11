{{-- Action du plan triennal (11/11/2026) : description, budget, et pour chaque année l'effectif, la période et le lieu. --}}
@php
    use App\Models\PlanAction;
    use App\Models\PlanLigne;
    $mode = old('mode_budget', $a->mode_budget ?? 'par_agent');
@endphp
<x-layout :titre="$a->exists ? 'Action du plan' : 'Nouvelle action'">
    <x-entete :titre="$a->exists ? $a->intitule : 'Nouvelle action au plan '.$plan->libelle()"
        sous-titre="Remplissez l'effectif des années où l'action est prévue ; laissez vide une année où elle ne l'est pas. Le budget de chaque année est obligatoire.">
        @if ($a->exists)
            <x-action-form :url="route('plan.actions.destroy', $a)" methode="DELETE" libelle="Retirer du plan" classe="btn btn-danger" :confirmer="'Retirer « '.$a->intitule.' » du plan (toutes les années) ?'" />
        @endif
    </x-entete>
    <form method="POST" action="{{ $a->exists ? route('plan.actions.update', $a) : route('plan.actions.store', $plan) }}" class="space-y-5">
        @csrf @if ($a->exists) @method('PUT') @endif
        <x-carte titre="L'action de formation">
            <div class="grid gap-4 md:grid-cols-4">
                <div><label for="partie">Partie <span class="text-erreur" aria-hidden="true">*</span></label>
                    <select id="partie" name="partie" required>@foreach (liste_choix('plan_parties') as $k => $v)<option value="{{ $k }}" @selected(old('partie', $a->partie) === $k)>{{ $k }} — {{ $k === 'A' ? 'Formateurs internes' : 'Cabinets privés' }}</option>@endforeach</select></div>
                <x-champ nom="numero" libelle="N°" :valeur="$a->numero" />
                <x-champ nom="duree_jours" libelle="Durée (jours)" type="number" :valeur="$a->duree_jours" />
                <div><label for="direction_id">Direction concernée</label>
                    <select id="direction_id" name="direction_id"><option value="">Plusieurs ou toutes</option>@foreach ($directions as $d)<option value="{{ $d->id }}" @selected((int) old('direction_id', $a->direction_id) === $d->id)>{{ $d->sigle ? $d->sigle.' — ' : '' }}{{ $d->nom }}</option>@endforeach</select></div>
            </div>
            <div class="mt-4 space-y-4">
                <x-champ nom="intitule" libelle="Action de formation" :valeur="$a->intitule" :requis="true" />
                <div><label for="objectif">Objectif</label><textarea id="objectif" name="objectif" rows="2" maxlength="3000">{{ old('objectif', $a->objectif) }}</textarea></div>
                <div class="max-w-md"><label for="organisme_id">Organisme envisagé</label>
                    <select id="organisme_id" name="organisme_id"><option value="">—</option>@foreach ($organismes as $id => $nom)<option value="{{ $id }}" @selected((int) old('organisme_id', $a->organisme_id) === $id)>{{ $nom }}</option>@endforeach</select></div>
            </div>
        </x-carte>

        <x-carte titre="Budget">
            <fieldset class="grid gap-3 md:grid-cols-2">
                <legend class="sr-only">Mode de calcul du budget</legend>
                @foreach (PlanAction::MODES as $k => $v)
                    <label class="font-normal flex gap-3 items-start p-3 rounded border border-filet has-[:checked]:border-primaire has-[:checked]:bg-primaire-clair">
                        <input type="radio" name="mode_budget" value="{{ $k }}" @checked($mode === $k) class="mt-1">
                        <span><span class="font-semibold">{{ $v }}</span><span class="block text-sm text-encre-2">{{ $k === 'par_agent' ? 'Le budget de chaque année est calculé : effectif × coût par agent.' : 'Indiquez le montant du budget pour chaque année prévue.' }}</span></span>
                    </label>
                @endforeach
            </fieldset>
            <div class="mt-4 max-w-xs"><x-champ nom="cout_par_agent" libelle="Coût par agent (FCFA)" type="number" :valeur="$a->cout_par_agent" aide="Pour le mode « coût par agent ». Exemple : 600000." /></div>
        </x-carte>

        <x-carte titre="Années" sans-marge>
            <div class="overflow-x-auto"><table>
                <thead><tr><th>Année</th><th>Effectif</th><th>Période</th><th>Lieu</th><th>Montant fixe (FCFA)</th><th>État</th></tr></thead>
                <tbody>@foreach ($plan->annees() as $an)
                    @php $l = $a->exists ? $a->ligne($an) : null; $o = old("annees.$an", []); $bloque = $l && $l->formation; @endphp
                    <tr>
                        <th class="text-left">{{ $an }}</th>
                        <td><label for="eff{{ $an }}" class="sr-only">Effectif {{ $an }}</label><input id="eff{{ $an }}" type="number" min="1" max="5000" name="annees[{{ $an }}][effectif]" value="{{ $o['effectif'] ?? $l?->nb_agents }}" class="w-24" @if ($bloque) readonly @endif></td>
                        <td><label for="per{{ $an }}" class="sr-only">Période {{ $an }}</label><select id="per{{ $an }}" name="annees[{{ $an }}][periode]">@foreach (PlanLigne::PERIODES as $k => $v)<option value="{{ $k }}" @selected(($o['periode'] ?? $l?->periode ?? 'annee') === $k)>{{ $v }}</option>@endforeach</select></td>
                        <td><label for="lieu{{ $an }}" class="sr-only">Lieu {{ $an }}</label><input id="lieu{{ $an }}" type="text" maxlength="100" name="annees[{{ $an }}][lieu]" value="{{ $o['lieu'] ?? $l?->lieu ?? ($a->exists ? '' : 'CF') }}" class="w-32"></td>
                        <td><label for="mt{{ $an }}" class="sr-only">Montant {{ $an }}</label><input id="mt{{ $an }}" type="number" min="1" name="annees[{{ $an }}][montant]" value="{{ $o['montant'] ?? $l?->montant }}" class="w-40"></td>
                        <td class="text-sm">@if ($l){{ PlanLigne::ETATS[$l->etat()] }}@if ($l->formation) — <a href="{{ route('formations.show', $l->formation) }}">{{ $l->formation->reference }}</a>@endif @if ($l->budget()) <div class="text-xs text-encre-3">Budget : {{ fcfa($l->budget()) }}</div>@endif @else<span class="text-encre-3">Non prévue</span>@endif</td>
                    </tr>
                @endforeach</tbody>
            </table></div>
            <p class="aide px-4 py-3">Lieu : « CF » pour le Centre de formation de l'INPS. Une année déjà programmée ne peut pas être retirée ici (annulez d'abord la formation).</p>
        </x-carte>
        @error('annees.*')<p class="erreur-champ"><x-icone nom="erreur" class="h-3.5 w-3.5 mt-0.5" />{{ $message }}</p>@enderror

        <div class="flex gap-2"><button class="btn btn-primaire">Enregistrer</button><a class="btn btn-secondaire" href="{{ route('plan.triennal', $plan->annee_debut) }}">Retour</a></div>
    </form>
</x-layout>
