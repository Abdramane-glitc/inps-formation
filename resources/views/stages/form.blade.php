{{-- Demande de stage : stagiaire, demande et structures d'accueil (11/11/2026). --}}
@php
    use App\Models\Stage;
@endphp
<x-layout titre="Stage">
    <x-entete :titre="$s->exists ? 'Modifier le stage '.$s->reference : 'Nouvelle demande de stage'"
              sous-titre="Les informations du stagiaire, de sa demande et, dès qu'elles sont connues, les structures où il fera son stage." />
    <x-carte>
        <form method="POST" action="{{ $s->exists ? route('stages.update', $s) : route('stages.store') }}" class="space-y-6">
            @csrf @if ($s->exists) @method('PUT') @endif
            <fieldset class="grille-form">
                <legend class="font-semibold mb-2">Stagiaire</legend>
                <x-champ nom="civilite" libelle="Civilité" type="select" :valeur="$s->civilite" :options="['M' => 'Monsieur', 'Mme' => 'Madame']" vide="—" />
                <div class="hidden md:block"></div>
                <x-champ nom="prenom" libelle="Prénom(s)" :valeur="$s->prenom" :requis="true" />
                <x-champ nom="nom" libelle="Nom" :valeur="$s->nom" :requis="true" />
                <x-champ nom="telephone" libelle="Téléphone" :valeur="$s->telephone" :attrs="['inputmode' => 'tel']" />
                <x-champ nom="email" libelle="Adresse e-mail" type="email" :valeur="$s->email" />
                <x-champ nom="niveau_etude" libelle="Niveau d'étude" :valeur="$s->niveau_etude" aide="Exemple : DUT, Licence 3, Master 2." :attrs="['list' => 'niveaux']" />
                <datalist id="niveaux"><option>BT</option><option>BTS</option><option>DUT</option><option>Licence</option><option>Licence 3</option><option>Master 1</option><option>Master 2</option><option>Doctorat</option></datalist>
                <x-champ nom="filiere" libelle="Filière" :valeur="$s->filiere" aide="Exemple : Marketing, Comptabilité." />
                <x-champ class="md:col-span-2" nom="etablissement" libelle="École ou université" :valeur="$s->etablissement" />
            </fieldset>
            <fieldset class="grille-form">
                <legend class="font-semibold mb-2">Demande</legend>
                <x-champ nom="type" libelle="Type de stage" type="select" :valeur="$s->type" :options="Stage::typesExternes()" :vide="false" :requis="true" />
                <x-champ nom="date_demande" libelle="Demande reçue le" type="date" :valeur="$s->date_demande" :requis="true" />
                <x-champ class="md:col-span-2" nom="observations" libelle="Observations" type="textarea" :valeur="$s->observations" aide="Exemple : structure souhaitée, recommandation, pièces reçues." />
            </fieldset>

            @include('stages._structures', ['titre' => 'Structures d\'accueil (programme du stage)', 'obligatoire' => 'Obligatoire pour accepter le stage.'])
            <div class="flex gap-2"><button class="btn btn-primaire">Enregistrer</button><a class="btn btn-secondaire" href="{{ $s->exists ? route('stages.show', $s) : route('stages.index') }}">Annuler</a></div>
        </form>
    </x-carte>
</x-layout>
