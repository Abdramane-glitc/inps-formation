@php use App\Models\FormationDiplomante as D; @endphp
<x-layout :titre="$d->reference">
    <x-entete :titre="$d->libelle('niveau').' — '.$d->intitule" :sous-titre="$d->reference.' — '.$d->agent->nom_complet">
        <a class="btn btn-secondaire" href="{{ route('diplomantes.edit', $d) }}">Modifier</a>
        <x-action-form :url="route('diplomantes.destroy', $d)" methode="DELETE" libelle="Supprimer" classe="btn btn-danger" confirmer="Supprimer définitivement cette formation diplômante et retirer ses pièces jointes ?" />
    </x-entete>
    <div class="grid gap-5 lg:grid-cols-3 mb-5">
        <x-carte titre="Agent">
            <dl class="dl-grille">
                <dt>Nom</dt><dd>@permission('agents.voir_tous')<a href="{{ route('agents.show', $d->agent) }}">{{ $d->agent->nom_complet }}</a>@else{{ $d->agent->nom_complet }}@endpermission</dd>
                <dt>Matricule</dt><dd>{{ $d->agent->matricule }}</dd>
                <dt>Direction</dt><dd>{{ $d->agent->direction?->nom ?? '—' }}</dd>
                <dt>Service</dt><dd>{{ $d->agent->service?->nom ?? '—' }}</dd>
                @if ($d->agent->fonction)<dt>Fonction</dt><dd>{{ $d->agent->fonction }}</dd>@endif
                @if ($d->sexe)<dt>Sexe</dt><dd>{{ $d->sexe }}</dd>@endif
            </dl>
        </x-carte>
        <x-carte titre="Formation" class="lg:col-span-2">
            <dl class="dl-grille">
                <dt>Diplôme</dt><dd>{{ $d->libelle('niveau') }} — {{ $d->intitule }}</dd>
                @if ($d->domaine)<dt>Domaine / filière</dt><dd>{{ $d->domaine }}</dd>@endif
                <dt>Établissement</dt><dd>{{ $d->etablissement }}{{ $d->ville || $d->pays ? ' ('.collect([$d->ville, $d->pays])->filter()->implode(', ').')' : '' }}</dd>
                <dt>Année académique</dt><dd>{{ $d->annee_academique }}{{ $d->duree_annees ? ' — durée prévue : '.$d->duree_annees.' an'.($d->duree_annees > 1 ? 's' : '') : '' }}</dd>
                @if ($d->date_debut || $d->date_fin_prevue)<dt>Dates</dt><dd>du {{ date_fr($d->date_debut) ?: '—' }} au {{ date_fr($d->date_fin_prevue) ?: '—' }} (fin prévisionnelle)</dd>@endif
                <dt>Régime</dt><dd>{{ $d->libelle('mode') }}</dd>
                <dt>Statut</dt><dd><x-badge :texte="$d->libelle('situation')" :couleur="D::COULEURS[$d->situation] ?? 'gris'" />@if ($d->date_obtention) le {{ date_fr($d->date_obtention) }}@endif{{ $d->mention ? ' — mention : '.$d->libelle('mention') : '' }}</dd>
                @if ($d->progression !== null)<dt>Progression</dt><dd><div class="flex items-center gap-2 max-w-xs"><div class="jauge flex-1" aria-hidden="true"><span style="width: {{ $d->progression }}%"></span></div><span class="tabular-nums">{{ $d->progression }} %</span></div></dd>@endif
                @if ($d->observations)<dt>Observations</dt><dd class="whitespace-pre-line">{{ $d->observations }}</dd>@endif
                <dt>Prise en charge</dt><dd>{{ $d->prise_en_charge ? $d->libelle('prise_en_charge') : '—' }}</dd>
                @if ($d->cout_total !== null || $d->prise_en_charge_inps !== null)
                    <dt>Financement</dt><dd>Coût total : {{ fcfa($d->cout_total) }} — prise en charge INPS : {{ fcfa($d->prise_en_charge_inps) }} — contribution de l'agent : <strong>{{ fcfa($d->contribution_agent) }}</strong></dd>
                @endif
                @if ($d->autorisation_reference || $d->autorisation_date)<dt>Autorisation</dt><dd>{{ $d->autorisation_reference ?? '—' }}{{ $d->autorisation_date ? ' du '.date_fr($d->autorisation_date) : '' }}</dd>@endif
                <dt>Enregistrée</dt><dd>le {{ date_fr($d->created_at) }}{{ $d->createur ? ' par '.$d->createur->name : '' }}</dd>
            </dl>
        </x-carte>
    </div>
    <x-documents :objet="$d" type="diplomante" :documents="$d->documents" :categories="$categoriesDoc" :peut-deposer="true" />
</x-layout>
