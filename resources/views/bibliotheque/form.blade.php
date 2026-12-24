{{-- Bibliothèque (24/12/2026) : ajout ou modification d'un document (RH). --}}
@php
    $r = $ressource;
    $nouveau = ! $r->exists;
    $proposition ??= false; // étape 3 : formulaire du responsable de structure
    $titre = $proposition ? 'Proposer un document' : ($nouveau ? 'Ajouter un document' : 'Modifier le document');
    $retour = $proposition ? route('bibliotheque.index') : ($nouveau ? route('bibliotheque.gestion') : route('bibliotheque.show', $r));
    $action = $proposition ? route('bibliotheque.proposer.store') : ($nouveau ? route('bibliotheque.store') : route('bibliotheque.update', $r));
@endphp
<x-layout :titre="$titre">
    <p class="text-sm mb-3"><a href="{{ $retour }}">← Retour</a></p>
    <x-entete :titre="$titre" :sous-titre="$proposition
        ? 'Proposez un document de l\'INPS utile au personnel (guide, manuel, support, rapport…). La RH le vérifie, puis le publie ou vous explique pourquoi elle ne le fait pas.'
        : 'Seuls les documents de l\'INPS, validés par l\'Institut, ont leur place dans la bibliothèque.'" />

    <form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="space-y-5 max-w-3xl">
        @csrf
        @unless ($nouveau) @method('PUT') @endunless

        <x-carte titre="Le fichier" icone="bibliotheque">
            @if (! $nouveau && $r->document)
                <p class="text-sm mb-3">Fichier actuel : <strong>{{ strtoupper($r->format()) }}</strong>, {{ $r->document->tailleLisible() }}. Pour le remplacer par une nouvelle version, choisissez un autre fichier ; sinon, laissez vide.</p>
            @endif
            <label for="fichier">{{ $nouveau ? 'Fichier' : 'Nouveau fichier (facultatif)' }}@if ($nouveau) <span class="text-erreur" aria-hidden="true">*</span>@endif</label>
            <input id="fichier" type="file" name="fichier" @required($nouveau) accept="{{ collect($formats)->map(fn ($f) => '.'.$f)->implode(',') }}" @error('fichier') aria-invalid="true" @enderror aria-describedby="fichier_aide">
            <p id="fichier_aide" class="aide">Formats : {{ strtoupper(implode(', ', $formats)) }}. Taille maximale : {{ $tailleMax }} Mo. Le PDF est conseillé : il s'ouvre partout.</p>
            @error('fichier')<p class="erreur-champ">{{ $message }}</p>@enderror
        </x-carte>

        <x-carte titre="Les informations">
            <div class="grid gap-4 md:grid-cols-2">
                <x-champ nom="titre" libelle="Titre" :valeur="$r->titre" requis class="md:col-span-2" :attrs="['maxlength' => 255]" />
                <x-champ nom="type_id" libelle="Type de document" type="select" :options="$types->pluck('libelle', 'id')" :valeur="$r->type_id" requis />
                <x-champ nom="domaine_id" libelle="Thème" type="select" :options="$domaines->pluck('nom', 'id')" :valeur="$r->domaine_id" vide="— Aucun —" />
                <x-champ nom="auteur" libelle="Auteur ou service" :valeur="$r->auteur" aide="Exemple : Direction des ressources humaines." />
                <x-champ nom="annee" libelle="Année" type="number" :valeur="$r->annee" :attrs="['min' => 1960, 'max' => now()->year + 1]" />
                <x-champ nom="resume" libelle="Résumé" type="textarea" :valeur="$r->resume" class="md:col-span-2" :attrs="['rows' => 4]" aide="En quelques phrases : de quoi parle ce document, à qui il sert." />
                <x-champ nom="mots_cles" libelle="Mots-clés" :valeur="$r->mots_cles" class="md:col-span-2" aide="Séparés par des virgules. Exemple : cotisations, immatriculation, employeurs." />
            </div>
        </x-carte>

        <div class="flex flex-wrap gap-2">
            @if ($proposition)
                <button type="submit" class="btn btn-primaire">Envoyer à la RH</button>
            @elseif ($nouveau)
                <button type="submit" name="publier" value="1" class="btn btn-primaire">Ajouter et publier</button>
                <button type="submit" class="btn btn-secondaire">Enregistrer en brouillon</button>
            @else
                <button type="submit" class="btn btn-primaire">Enregistrer</button>
            @endif
        </div>
    </form>
</x-layout>
