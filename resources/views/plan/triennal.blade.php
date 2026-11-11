{{-- Plan de formation sur 3 ans (11/11/2026), présentation du plan triennal de l'INPS : parties A et B, effectif, lieu et budget par année. --}}
@php
    use App\Models\PlanAction;
    use App\Models\PlanLigne;
    $annees = $plan->annees();
    $couleurs = ['prevue' => 'gris', 'programmee' => 'bleu', 'terminee' => 'vert', 'annulee' => 'rouge'];
    $nb = $actions->count();
@endphp
<x-layout :titre="'Plan de formation '.$plan->libelle()">
    <x-entete :titre="'Plan de formation '.$plan->libelle()" sous-titre="Les actions de formation prévues sur 3 ans, avec l'effectif, le lieu et le budget de chaque année. Le plan se valide une fois pour les 3 ans.">
        @if ($plan->estValide())<x-badge texte="Validé" couleur="vert" />@else<x-badge texte="En préparation" couleur="orange" />@endif
        <a class="btn btn-primaire" href="{{ route('plan.actions.create', $plan) }}">Ajouter une action</a>
        @if ($nb)
            <a class="btn btn-secondaire" href="{{ route('plan.triennal.export', [$plan, 'xlsx']) }}">Excel</a>
            <a class="btn btn-secondaire" href="{{ route('plan.triennal.export', [$plan, 'pdf']) }}">PDF</a>
        @endif
        @if ($nb && ! $plan->estValide())
            <x-dialogue-motif id="valider-plan" :url="route('plan.valider', $plan)" titre="Valider le plan" bouton="Valider le plan" libelle="Valider" :motif-requis="false" nom-motif="commentaire" classe-bouton="btn btn-primaire">
                <p>Le plan {{ $plan->libelle() }} ({{ $nb }} action(s), {{ fcfa($totaux['total']['total']['budget']) }}) sera validé pour les 3 ans, avec votre nom et la date.</p>
                @if ($incompletes)<p class="text-alerte">{{ $incompletes }} action(s) n'ont pas encore de budget complet : la validation sera refusée tant qu'elles ne sont pas complétées.</p>@endif
            </x-dialogue-motif>
        @endif
    </x-entete>

    <nav class="flex flex-wrap items-center gap-2 mb-4 no-print" aria-label="Années du plan">
        <span class="btn btn-primaire btn-petit" aria-current="page">Vue 3 ans</span>
        @foreach ($annees as $an)<a class="btn btn-secondaire btn-petit" href="{{ route('plan.index', ['annee' => $an]) }}">{{ $an }}</a>@endforeach
        @if ($plans->count() > 1)
            <span class="ml-auto text-sm text-encre-3">Autres plans :</span>
            @foreach ($plans->where('id', '!=', $plan->id) as $p)<a class="btn btn-discret btn-petit" href="{{ route('plan.triennal', $p->annee_debut) }}">{{ $p->libelle() }}</a>@endforeach
        @endif
    </nav>

    @if ($plan->estValide())
        <div class="message message-succes mb-4"><x-icone nom="succes" class="h-5 w-5 flex-none" /><div>Plan validé le {{ date_fr($plan->valide_le) }} par {{ $plan->validePar?->name ?? '—' }}.@if ($plan->commentaire_validation) {{ $plan->commentaire_validation }}@endif</div></div>
    @elseif ($incompletes)
        <div class="message message-alerte mb-4"><x-icone nom="attention" class="h-5 w-5 flex-none" /><div>{{ $incompletes }} action(s) avec un budget à compléter (signalées ci-dessous). Elles doivent être complétées avant la validation du plan.</div></div>
    @endif

    <x-carte titre="Totaux" sans-marge class="mb-5">
        <div class="overflow-x-auto"><table>
            <thead><tr><th></th>@foreach ($annees as $an)<th class="text-right">{{ $an }}</th>@endforeach<th class="text-right">3 ans</th></tr></thead>
            <tbody>
                @foreach ([...array_keys(PlanAction::PARTIES), 'total'] as $partie)
                    <tr @class(['font-semibold bg-fond' => $partie === 'total'])>
                        <th class="text-left">{{ $partie === 'total' ? 'Total général' : 'Partie '.$partie }}</th>
                        @foreach ([...$annees, 'total'] as $col)
                            @php $t = $totaux[$partie][$col]; @endphp
                            <td class="text-right tabular-nums">{{ fcfa($t['budget']) }}<div class="text-xs font-normal text-encre-3">{{ $t['effectif'] }} agent(s) prévus</div>
                                @if ($t['terminees'])<div class="text-xs font-normal text-ok">{{ $t['terminees'] }} formation(s) faite(s), {{ $t['formes'] }} agent(s) formé(s)</div>@endif</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table></div>
    </x-carte>

    @unless ($plan->estValide())
        <details class="carte mb-5 no-print" @if (! $nb || $errors->has('fichier')) open @endif>
            <summary class="cursor-pointer px-4 py-3 font-semibold text-sm">Importer le plan depuis Excel</summary>
            <form method="POST" action="{{ route('plan.import') }}" enctype="multipart/form-data" class="px-4 pb-4 space-y-3 max-w-2xl">
                @csrf
                <p class="text-sm text-encre-2">Le fichier au format du plan triennal de l'INPS : colonnes « N° », « ACTION DE FORMATION », « OBJECTIF », « EFFECTIF » (3 années),
                    « DUREE », « PERIODE ET LIEU », « BUDGET » (3 années), parties « A - … » et « B - … ». Vous verrez un aperçu avant que rien ne soit enregistré.</p>
                <div><label for="fichier">Fichier Excel (.xlsx)</label><input id="fichier" type="file" name="fichier" accept=".xlsx" required></div>
                @error('fichier')<p class="erreur-champ"><x-icone nom="erreur" class="h-3.5 w-3.5 mt-0.5" />{{ $message }}</p>@enderror
                <button class="btn btn-primaire">Lire le fichier</button>
            </form>
        </details>
    @endunless

    @if (! $nb)
        <x-carte><x-vide :message="'Aucune action au plan '.$plan->libelle().'. Ajoutez-en ou importez votre fichier Excel.'" /></x-carte>
    @endif

    @foreach (liste_choix('plan_parties') as $partie => $titrePartie)
        @php $liste = $actions->where('partie', $partie); @endphp
        @continue($liste->isEmpty())
        <x-carte :titre="$partie.' — '.$titrePartie.' ('.$liste->count().')'" sans-marge class="mb-5">
            <div class="overflow-x-auto"><table>
                <thead><tr><th class="w-10">N°</th><th>Action de formation</th>@foreach ($annees as $an)<th class="text-right w-40">{{ $an }}</th>@endforeach<th class="text-right">Budget 3 ans</th><th class="no-print"></th></tr></thead>
                <tbody>@foreach ($liste as $a)
                    @php $manques = $a->manques(); @endphp
                    <tr>
                        <td>{{ $a->numero }}</td>
                        <td>{{ $a->intitule }}
                            <div class="text-xs text-encre-3">
                                @if ($a->objectif){{ \Illuminate\Support\Str::limit($a->objectif, 140) }}<br>@endif
                                {{ $a->duree_jours ? $a->duree_jours.' jours' : '' }}{{ $a->direction ? ($a->duree_jours ? ' — ' : '').($a->direction->sigle ?: $a->direction->nom) : '' }}
                                {{ $a->mode_budget === 'par_agent' && $a->cout_par_agent ? ' — '.fcfa($a->cout_par_agent).' par agent' : '' }}
                            </div>
                            @if ($manques)<x-badge texte="Budget à compléter" couleur="orange" />@endif
                        </td>
                        @foreach ($annees as $an)
                            @php $l = $a->ligne($an); @endphp
                            <td class="text-right tabular-nums align-top">
                                @if ($l)
                                    {{ $l->budget() ? fcfa($l->budget()) : '—' }}
                                    <div class="text-xs text-encre-3">{{ $l->nb_agents }} agent(s){{ $l->lieu ? ' — '.$l->lieu : '' }}</div>
                                    @php $e = $l->etat(); @endphp
                                    @if ($e !== 'prevue')<x-badge :texte="PlanLigne::ETATS[$e]" :couleur="$couleurs[$e]" />@endif
                                @else<span class="text-encre-3">—</span>@endif
                            </td>
                        @endforeach
                        <td class="text-right tabular-nums font-semibold">{{ fcfa($a->budgetTotal()) }}</td>
                        <td class="text-right no-print"><a class="btn btn-secondaire btn-petit" href="{{ route('plan.actions.edit', $a) }}">Modifier</a></td>
                    </tr>
                @endforeach</tbody>
            </table></div>
        </x-carte>
    @endforeach
</x-layout>
