{{-- Plan de formation, vue d'une année (11/11/2026 : l'année d'un plan triennal). « Programmer » fixe les dates et crée la formation. --}}
@php
    use App\Models\PlanLigne;
    $trimestres = ['T1' => '1er trimestre', 'T2' => '2e trimestre', 'T3' => '3e trimestre', 'T4' => '4e trimestre', 'annee' => 'Dans l\'année (période à préciser)'];
    $total = $lignes->count();
    $faites = ($etats['programmee'] ?? 0) + ($etats['terminee'] ?? 0);
    $couleurs = ['prevue' => 'gris', 'programmee' => 'bleu', 'terminee' => 'vert', 'annulee' => 'rouge'];
@endphp
<x-layout :titre="'Plan de formation '.$annee">
    <x-entete :titre="'Plan de formation '.$annee"
              :sous-titre="$gerer ? 'Les formations prévues cette année. « Programmer » fixe les dates et les heures, et crée la formation.' : 'Les formations prévues pour votre service.'">
        @if ($triennal?->estValide())<x-badge :texte="'Plan '.$triennal->libelle().' validé'" couleur="vert" />@elseif ($triennal)<x-badge texte="En préparation" couleur="orange" />@endif
        @if ($total)
            <a class="btn btn-secondaire" href="{{ route('plan.export', [$annee, 'pdf']) }}">PDF</a>
            <a class="btn btn-secondaire" href="{{ route('plan.export', [$annee, 'xlsx']) }}">Excel</a>
        @endif
    </x-entete>

    <nav class="flex flex-wrap items-center gap-2 mb-4 no-print" aria-label="Années du plan">
        @if ($gerer)<a class="btn btn-secondaire btn-petit" href="{{ route('plan.triennal', $triennal?->annee_debut ?? \App\Models\PlanTriennal::debutDuCycle($annee)) }}">Vue 3 ans</a>@endif
        @foreach ($triennal?->annees() ?? [$annee] as $an)
            @if ($an === $annee)<span class="btn btn-primaire btn-petit" aria-current="page">{{ $an }}</span>@else<a class="btn btn-secondaire btn-petit" href="{{ route('plan.index', ['annee' => $an]) }}">{{ $an }}</a>@endif
        @endforeach
        <form method="GET" class="ml-auto flex items-end gap-2">
            <div><label for="an" class="sr-only">Année</label><select id="an" name="annee" data-soumission-auto>@foreach ($annees as $a)<option @selected($a == $annee)>{{ $a }}</option>@endforeach</select></div>
            <button class="btn btn-secondaire btn-petit">Afficher</button>
        </form>
    </nav>

    <div class="grid gap-3 sm:grid-cols-4 mb-5">
        <x-kpi libelle="Formations prévues" :valeur="$total" />
        <x-kpi libelle="Programmées ou terminées" :valeur="$faites" :detail="$total ? round(100 * $faites / $total).' % du plan' : null" />
        <x-kpi libelle="Agents prévus" :valeur="$lignes->sum('nb_agents')" />
        @if ($gerer)<x-kpi libelle="Budget de l'année" :valeur="fcfa($lignes->sum(fn ($l) => $l->budget() ?? 0))" />@else<x-kpi libelle="Encore à programmer" :valeur="$etats['prevue'] ?? 0" />@endif
    </div>

    @if ($gerer)
        <p class="aide mb-4 no-print">Les actions se saisissent dans la <a href="{{ route('plan.triennal', $triennal?->annee_debut ?? \App\Models\PlanTriennal::debutDuCycle($annee)) }}">vue 3 ans</a>.
            Une demande d'un service s'ajoute au plan depuis sa fiche : « Accepter et inscrire au plan ».</p>
    @endif

    @if (! $total)
        <x-carte><x-vide :message="'Aucune formation prévue au plan '.$annee.($gerer ? '' : ' pour votre service').'.'" /></x-carte>
    @endif

    @foreach ($trimestres as $t => $titreT)
        @continue(! isset($parTrimestre[$t]))
        <x-carte :titre="$titreT.' ('.$parTrimestre[$t]->count().')'" sans-marge class="mb-5">
            <div class="overflow-x-auto"><table>
                <thead><tr><th>Période</th><th>Formation prévue</th><th>Lieu</th><th class="text-right">Agents</th>@if ($gerer)<th class="text-right">Budget</th>@endif<th>État</th>@if ($gerer)<th class="no-print"></th>@endif</tr></thead>
                <tbody>@foreach ($parTrimestre[$t] as $l)
                    @php $etat = $l->etat(); $f = $l->formation; @endphp
                    <tr>
                        <td class="whitespace-nowrap">{{ $l->libellePeriode() }}</td>
                        <td>{{ $l->intitule }}
                            <div class="text-xs text-encre-3">
                                @if ($l->action)Partie {{ $l->action->partie }}{{ $l->action->duree_jours ? ' — '.$l->action->duree_jours.' jours' : '' }}@endif
                                @if ($l->organisme) — {{ $l->organisme->raison_sociale }}@endif
                                @if ($l->service) — {{ $l->service->nom }}@endif
                                @if ($l->besoin) Demande @can('view', $l->besoin)<a href="{{ route('besoins.show', $l->besoin) }}">{{ $l->besoin->reference }}</a>@else{{ $l->besoin->reference }}@endcan @endif
                                @if ($triennal?->estValide() && $l->created_at->gt($triennal->valide_le)) <x-badge texte="Ajoutée après validation" couleur="orange" />@endif
                            </div></td>
                        <td>{{ $l->lieu }}</td>
                        <td class="text-right tabular-nums">{{ $l->nb_agents ?? '—' }}</td>
                        @if ($gerer)<td class="text-right tabular-nums">@if ($l->budget()){{ fcfa($l->budget()) }}@else<x-badge texte="À compléter" couleur="orange" />@endif</td>@endif
                        <td><x-badge :texte="PlanLigne::ETATS[$etat]" :couleur="$couleurs[$etat]" />
                            @if ($f && $f->estVisiblePar(auth()->user()))<div class="text-xs mt-1"><a href="{{ route('formations.show', $f) }}">{{ $f->reference }}</a>@if ($f->session) — {{ date_fr($f->session->date_debut) }}@endif</div>@endif</td>
                        @if ($gerer)
                            <td class="text-right whitespace-nowrap no-print">
                                @if (in_array($etat, ['prevue', 'annulee'], true))
                                    <x-dialogue-formulaire :id="'prog-'.$l->id" :url="route('plan.lignes.programmer', $l)" :titre="'Programmer « '.\Illuminate\Support\Str::limit($l->intitule, 60).' »'" bouton="Programmer" libelle="Programmer" classe-bouton="btn btn-primaire btn-petit">
                                        <p class="text-encre-2">La formation sera créée{{ $l->besoin && $l->besoin->statut === \App\Enums\StatutBesoin::AuPlan ? ' et les agents de la demande '.$l->besoin->reference.' y seront inscrits' : ' ; vous ajouterez ensuite les participants' }}.</p>
                                        <div class="grid grid-cols-2 gap-3">
                                            <div><label for="prog-{{ $l->id }}_d">Date de début <span class="text-erreur" aria-hidden="true">*</span></label><input id="prog-{{ $l->id }}_d" type="date" name="date_debut" required></div>
                                            <div><label for="prog-{{ $l->id }}_f">Date de fin <span class="text-erreur" aria-hidden="true">*</span></label><input id="prog-{{ $l->id }}_f" type="date" name="date_fin" required></div>
                                            <div><label for="prog-{{ $l->id }}_hd">Heure de début <span class="text-erreur" aria-hidden="true">*</span></label><input id="prog-{{ $l->id }}_hd" type="time" name="heure_debut" required></div>
                                            <div><label for="prog-{{ $l->id }}_hf">Heure de fin <span class="text-erreur" aria-hidden="true">*</span></label><input id="prog-{{ $l->id }}_hf" type="time" name="heure_fin" required></div>
                                        </div>
                                        <div><label for="prog-{{ $l->id }}_l">Lieu</label><input id="prog-{{ $l->id }}_l" type="text" name="lieu" maxlength="255" value="{{ $l->lieu === 'CF' ? 'Centre de formation de l\'INPS' : $l->lieu }}"></div>
                                        <div><label for="prog-{{ $l->id }}_o">Organisme formateur</label><select id="prog-{{ $l->id }}_o" name="organisme_id"><option value="">Aucun (formation interne)</option>@foreach ($organismes as $id => $nom)<option value="{{ $id }}" @selected($l->organisme_id == $id)>{{ $nom }}</option>@endforeach</select></div>
                                        @if ($l->besoin && $l->besoin->statut === \App\Enums\StatutBesoin::AuPlan)@include('formations._convoquer-aussitot')@endif
                                    </x-dialogue-formulaire>
                                @endif
                                @if ($etat === 'prevue')
                                    @if ($l->action)<a class="btn btn-secondaire btn-petit" href="{{ route('plan.actions.edit', $l->action) }}">Modifier</a>@endif
                                    <x-dialogue-motif :id="'ret-'.$l->id" :url="route('plan.lignes.destroy', $l)" :champs="['_method' => 'DELETE']" titre="Retirer du plan" bouton="Retirer" libelle="Retirer" :motif-requis="(bool) $l->besoin_id" classe-bouton="btn btn-discret btn-petit">
                                        <p>« {{ $l->intitule }} » sera retirée du plan {{ $annee }}.@if ($l->besoin_id) La demande {{ $l->besoin->reference }} redeviendra « Envoyée » et son auteur verra le motif.@endif</p>
                                    </x-dialogue-motif>
                                @endif
                            </td>
                        @endif
                    </tr>
                @endforeach</tbody>
            </table></div>
        </x-carte>
    @endforeach
</x-layout>
