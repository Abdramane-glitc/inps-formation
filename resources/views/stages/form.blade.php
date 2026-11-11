{{-- Demande de stage : stagiaire, demande et structures d'accueil (11/11/2026). --}}
@php
    use App\Models\Stage;
    $optDirections = $directions->mapWithKeys(fn ($d) => [$d->id => $d->nom.($d->sigle ? ' ('.$d->sigle.')' : '')]);
    $optServices = $services->mapWithKeys(fn ($sv) => [$sv->id => $sv->nom.($sv->direction ? ' — '.($sv->direction->sigle ?: $sv->direction->nom) : '')]);
    $nbLignes = \App\Http\Controllers\StageController::LIGNES;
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
                <x-champ nom="type" libelle="Type de stage" type="select" :valeur="$s->type" :options="liste_choix('stage_types')" :vide="false" :requis="true" />
                <x-champ nom="date_demande" libelle="Demande reçue le" type="date" :valeur="$s->date_demande" :requis="true" />
                <x-champ class="md:col-span-2" nom="observations" libelle="Observations" type="textarea" :valeur="$s->observations" aide="Exemple : structure souhaitée, recommandation, pièces reçues." />
            </fieldset>

            <fieldset>
                <legend class="font-semibold mb-1">Structures d'accueil (programme du stage)</legend>
                <p class="aide mb-3">Une ligne par structure, dans l'ordre. Choisissez la direction ou le service ; pour une agence ou un centre qui n'est pas dans la liste, écrivez-le dans « Autre structure ».
                    Les lignes vides sont ignorées. Obligatoire pour accepter le stage.</p>
                @error('affectations')<p class="text-erreur text-sm mb-2">{{ $message }}</p>@enderror
                <div class="space-y-4">
                    @for ($i = 0; $i < $nbLignes; $i++)
                        @php $l = $lignes[$i] ?? null; @endphp
                        <div class="rounded-md border border-filet p-3">
                            <p class="text-sm font-semibold mb-2">Structure {{ $i + 1 }}</p>
                            <div class="grid gap-3 md:grid-cols-3">
                                <x-champ :nom="'affectations['.$i.'][direction_id]'" libelle="Direction" type="select" :valeur="$l?->direction_id" :options="$optDirections" vide="—" />
                                <x-champ :nom="'affectations['.$i.'][service_id]'" libelle="Service (facultatif)" type="select" :valeur="$l?->service_id" :options="$optServices" vide="—" />
                                <x-champ :nom="'affectations['.$i.'][structure]'" libelle="Autre structure ou précision" :valeur="$l?->structure" aide="Ex. Agence principale Commune VI." />
                                <x-champ :nom="'affectations['.$i.'][date_debut]'" libelle="Du" type="date" :valeur="$l?->date_debut" />
                                <x-champ :nom="'affectations['.$i.'][date_fin]'" libelle="Au" type="date" :valeur="$l?->date_fin" />
                                <x-champ :nom="'affectations['.$i.'][encadreur]'" libelle="Encadreur" :valeur="$l?->encadreur" aide="Nom de la personne qui encadre le stagiaire." />
                            </div>
                        </div>
                    @endfor
                </div>
            </fieldset>
            <div class="flex gap-2"><button class="btn btn-primaire">Enregistrer</button><a class="btn btn-secondaire" href="{{ $s->exists ? route('stages.show', $s) : route('stages.index') }}">Annuler</a></div>
        </form>
    </x-carte>
</x-layout>
