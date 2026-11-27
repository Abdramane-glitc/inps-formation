@php use App\Models\FormationDiplomante as D; @endphp
<x-layout titre="Formation diplômante">
    <x-entete :titre="$d->exists ? 'Modifier la formation diplômante '.$d->reference : 'Nouvelle formation diplômante'" sous-titre="Les montants et l'autorisation ne sont visibles que par la RH." />
    <x-carte>
        <form method="POST" action="{{ $d->exists ? route('diplomantes.update', $d) : route('diplomantes.store') }}" class="space-y-6">
            @csrf @if ($d->exists) @method('PUT') @endif
            <fieldset class="grille-form">
                <legend class="font-semibold mb-2">Agent et diplôme</legend>
                <x-champ class="md:col-span-2" nom="agent_id" libelle="Agent" type="select" :valeur="$d->agent_id" :options="$agents->mapWithKeys(fn ($a) => [$a->id => $a->matricule.' — '.$a->nom_complet])" :requis="true" />
                <x-champ nom="niveau" libelle="Niveau du diplôme" type="select" :valeur="$d->niveau" :options="liste_choix('diplomante_niveaux')" :requis="true" />
                <x-champ nom="intitule" libelle="Diplôme préparé (intitulé)" :valeur="$d->intitule" :requis="true" aide="Par exemple : Gestion des ressources humaines." />
                <x-champ class="md:col-span-2" nom="domaine" libelle="Domaine / filière" :valeur="$d->domaine" aide="Par exemple : Sciences de gestion." />
            </fieldset>
            <fieldset class="grille-form">
                <legend class="font-semibold mb-2">Établissement</legend>
                <x-champ class="md:col-span-2" nom="etablissement" libelle="Établissement" :valeur="$d->etablissement" :requis="true" />
                <x-champ nom="ville" libelle="Ville" :valeur="$d->ville" />
                <x-champ nom="pays" libelle="Pays" :valeur="$d->pays ?? ($d->exists ? null : 'Mali')" />
            </fieldset>
            <fieldset class="grille-form">
                <legend class="font-semibold mb-2">Déroulement</legend>
                <x-champ nom="annee_debut" libelle="Année académique (année de début)" type="number" :valeur="$d->annee_debut" :requis="true" :attrs="['min' => 1980, 'max' => 2100]" aide="2026 pour l'année 2026-2027." />
                <x-champ nom="mode" libelle="Régime de formation" type="select" :valeur="$d->mode" :options="liste_choix('diplomante_modes')" :vide="false" :requis="true" />
                <x-champ nom="date_debut" libelle="Date de début" type="date" :valeur="$d->date_debut" />
                <x-champ nom="date_fin_prevue" libelle="Date de fin prévisionnelle" type="date" :valeur="$d->date_fin_prevue" />
                <x-champ nom="duree_annees" libelle="Durée prévue (années)" type="number" :valeur="$d->duree_annees" :attrs="['min' => 1, 'max' => 10]" aide="Calculée à partir des dates si elle est laissée vide." />
            </fieldset>
            <fieldset class="grille-form">
                <legend class="font-semibold mb-2">Financement</legend>
                <x-champ nom="cout_total" libelle="Coût total (FCFA)" type="number" :valeur="$d->cout_total" :attrs="['min' => 0, 'step' => 1]" />
                <x-champ nom="prise_en_charge_inps" libelle="Prise en charge INPS (FCFA)" type="number" :valeur="$d->prise_en_charge_inps" :attrs="['min' => 0, 'step' => 1]" aide="La contribution de l'agent est calculée : coût total − prise en charge INPS." />
                <x-champ nom="prise_en_charge" libelle="Type de prise en charge" type="select" :valeur="$d->prise_en_charge" :options="liste_choix('diplomante_prises_en_charge')" vide="— Déduit des montants —" aide="Laissez « Déduit des montants » si vous avez saisi le coût et la prise en charge INPS. Choisissez « Bourse ou partenaire » si c'est le cas." />
            </fieldset>
            <fieldset class="grille-form">
                <legend class="font-semibold mb-2">Suivi</legend>
                <x-champ nom="situation" libelle="Statut de la formation" type="select" :valeur="$d->situation" :options="D::SITUATIONS" :vide="false" :requis="true" />
                <x-champ nom="progression" libelle="Progression (%)" type="number" :valeur="$d->progression" :attrs="['min' => 0, 'max' => 100]" aide="De 0 à 100. Exemple : 50 pour la moitié du cursus." />
                <x-champ nom="date_obtention" libelle="Date d'obtention du diplôme" type="date" :valeur="$d->date_obtention" aide="Seulement si le statut est « Diplôme obtenu »." />
                <x-champ nom="mention" libelle="Résultat / mention" type="select" :valeur="$d->mention" :options="liste_choix('diplomante_mentions')" vide="—" aide="Seulement si le statut est « Diplôme obtenu »." />
            </fieldset>
            <fieldset class="grille-form">
                <legend class="font-semibold mb-2">Autorisation</legend>
                <x-champ nom="autorisation_reference" libelle="Référence de l'autorisation" :valeur="$d->autorisation_reference" aide="Numéro de la décision ou de l'autorisation. La pièce peut être jointe dans « Documents »." />
                <x-champ nom="autorisation_date" libelle="Date de l'autorisation" type="date" :valeur="$d->autorisation_date" />
                <x-champ class="md:col-span-2" nom="observations" libelle="Observations" type="textarea" :valeur="$d->observations" />
            </fieldset>
            <div class="flex gap-2"><button class="btn btn-primaire">Enregistrer</button><a class="btn btn-secondaire" href="{{ $d->exists ? route('diplomantes.show', $d) : route('diplomantes.index') }}">Annuler</a></div>
        </form>
    </x-carte>
</x-layout>
