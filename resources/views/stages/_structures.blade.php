{{-- Lignes « structure d'accueil » d'un stage ou d'une immersion (partagé, 27/11/2026). --}}
@php
    $optDirections = $directions->mapWithKeys(fn ($d) => [$d->id => $d->nom.($d->sigle ? ' ('.$d->sigle.')' : '')]);
    $optServices = $services->mapWithKeys(fn ($sv) => [$sv->id => $sv->nom.($sv->direction ? ' — '.($sv->direction->sigle ?: $sv->direction->nom) : '')]);
    $nbLignes = \App\Http\Controllers\StageController::LIGNES;
@endphp
            <fieldset>
                <legend class="font-semibold mb-1">{{ $titre }}</legend>
                <p class="aide mb-3">Une ligne par structure, dans l'ordre. Choisissez la direction ou le service ; pour une agence ou un centre qui n'est pas dans la liste, écrivez-le dans « Autre structure ».
                    Les lignes vides sont ignorées. {{ $obligatoire }}</p>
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
                                <x-champ :nom="'affectations['.$i.'][encadreur]'" libelle="Encadreur" :valeur="$l?->encadreur" :aide="'Nom de la personne qui encadre '.($qui ?? 'le stagiaire').'.'" />
                            </div>
                        </div>
                    @endfor
                </div>
            </fieldset>
