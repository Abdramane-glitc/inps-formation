{{-- Fiche de profil professionnel, saisie par l'agent (14/12/2026, version simplifiée : 4 parties). --}}
@php
    use App\Models\FicheProfil as F;
    use App\Http\Controllers\FicheProfilController as C;
    $diplomes = $fiche->lignes('diplomes');
    $competences = $fiche->lignes('competences');
    $besoins = $fiche->lignes('besoins');
    $nbDiplomes = max(count($diplomes) + C::LIGNES_EN_PLUS, C::LIGNES_MIN['diplomes']);
    $nbCompetences = max(count($competences) + C::LIGNES_EN_PLUS, C::LIGNES_MIN['competences']);
    // Une ligne de diplôme ou de compétence ; $i = numéro, ou « __N__ » dans le modèle copié par « + Ajouter » (app.js)
    $ligneDiplome = fn ($i, array $d = []) => view('profils._ligne-diplome', ['i' => $i, 'd' => $d]);
    $ligneCompetence = fn ($i, array $c = []) => view('profils._ligne-competence', ['i' => $i, 'c' => $c]);
@endphp
<x-layout titre="Ma fiche de profil">
    <x-entete titre="Ma fiche de profil professionnel"
        sous-titre="Quelques minutes suffisent. La DRH s'en sert pour préparer le plan de formation." />

    @if ($fiche->exists)
        <div class="message {{ $fiche->statut === 'a_corriger' ? 'message-erreur' : 'message-info' }} mb-5">
            <x-icone :nom="$fiche->statut === 'verifiee' ? 'succes' : ($fiche->statut === 'a_corriger' ? 'attention' : 'info')" class="h-5 w-5 flex-none" />
            <div>
                <p><strong>État de votre fiche : {{ $fiche->libelleStatut() }}</strong>
                    @if ($fiche->envoyee_le) — envoyée le {{ date_fr($fiche->envoyee_le) }}@endif
                    @if ($fiche->statut === 'verifiee' && $fiche->verifiee_le), vérifiée le {{ date_fr($fiche->verifiee_le) }}@endif</p>
                @if ($fiche->statut === 'a_corriger' && $fiche->commentaire_rh)<p class="mt-1">Message de la DRH : « {{ $fiche->commentaire_rh }} ». Corrigez votre fiche puis renvoyez-la.</p>@endif
                @if ($fiche->statut === 'brouillon')<p class="mt-1">Votre fiche n'est pas encore envoyée à la DRH.</p>@endif
                @if ($fiche->statut === 'verifiee')<p class="mt-1">Vous pouvez encore la mettre à jour : elle sera de nouveau vérifiée par la DRH.</p>@endif
            </div>
        </div>
    @endif

    <form method="POST" action="{{ route('espace.profil.update') }}" class="space-y-5">
        @csrf @method('PUT')

        <x-carte titre="1. Mes informations">
            <dl class="grid gap-x-6 gap-y-2 md:grid-cols-3 text-sm mb-5">
                <div><dt class="text-encre-3">Matricule</dt><dd class="font-semibold">{{ $agent->matricule }}</dd></div>
                <div><dt class="text-encre-3">Nom et prénoms</dt><dd class="font-semibold">{{ $agent->nom }} {{ $agent->prenom }}</dd></div>
                <div><dt class="text-encre-3">Fonction</dt><dd class="font-semibold">{{ $agent->fonction ?: '—' }}</dd></div>
                <div><dt class="text-encre-3">Direction</dt><dd class="font-semibold">{{ $agent->direction?->nom ?? $agent->service?->direction?->nom ?? '—' }}</dd></div>
                <div><dt class="text-encre-3">Service</dt><dd class="font-semibold">{{ $agent->service?->nom ?? '—' }}</dd></div>
            </dl>
            <div class="grid gap-4 md:grid-cols-2">
                <x-champ nom="localite" libelle="Localité" :valeur="$fiche->localite" :requis="true" aide="Ville où vous travaillez (exemple : Bamako)." />
                <x-champ nom="categorie_grade" libelle="Catégorie et grade" :valeur="$fiche->categorie_grade" />
            </div>
            <p class="aide mt-3">Une information ci-dessus est fausse ? Signalez-le à la DRH.</p>
        </x-carte>

        <x-carte titre="2. Mes diplômes">
            <p class="aide mb-3">Une ligne par diplôme. Les lignes laissées vides sont ignorées.</p>
            @error('diplomes')<p class="text-erreur text-sm mb-3">{{ $message }}</p>@enderror
            <div data-lignes data-max="20" data-suivant="{{ $nbDiplomes }}">
                <div class="space-y-3" data-liste-lignes>
                    @for ($i = 0; $i < $nbDiplomes; $i++){!! $ligneDiplome($i, $diplomes[$i] ?? []) !!}@endfor
                </div>
                <template data-modele-ligne>{!! $ligneDiplome('__N__') !!}</template>
                <button type="button" class="btn btn-secondaire btn-petit mt-3" data-ajouter-ligne>+ Ajouter un diplôme</button>
            </div>
        </x-carte>

        <x-carte titre="3. Mes compétences">
            <p class="aide mb-3">Exemples : Excel, rédaction de courriers, comptabilité, anglais…</p>
            @error('competences')<p class="text-erreur text-sm mb-3">{{ $message }}</p>@enderror
            <div data-lignes data-max="30" data-suivant="{{ $nbCompetences }}">
                <div class="grid gap-3 md:grid-cols-2" data-liste-lignes>
                    @for ($i = 0; $i < $nbCompetences; $i++){!! $ligneCompetence($i, $competences[$i] ?? []) !!}@endfor
                </div>
                <template data-modele-ligne>{!! $ligneCompetence('__N__') !!}</template>
                <button type="button" class="btn btn-secondaire btn-petit mt-3" data-ajouter-ligne>+ Ajouter une compétence</button>
            </div>
        </x-carte>

        <x-carte titre="4. Mes besoins de formation">
            <p class="aide mb-3">Quelles formations souhaitez-vous suivre ? La plus importante en premier.</p>
            <div class="grid gap-3 md:grid-cols-3">
                @for ($i = 0; $i < F::BESOINS_MAX; $i++)
                    <x-champ :nom="'besoins['.$i.'][competence]'" :libelle="'Priorité '.($i + 1)" :valeur="$besoins[$i]['competence'] ?? null" />
                @endfor
            </div>
            <div class="mt-5">
                <x-champ nom="parcours" libelle="Mon parcours professionnel (facultatif)" type="textarea" :valeur="$fiche->parcours" :attrs="['rows' => 3]"
                    aide="Vos postes, à l'INPS et ailleurs, en quelques lignes. Exemple : depuis 2019, gestionnaire des prestations ; 2012-2018, agent de recouvrement." />
            </div>
        </x-carte>

        <x-carte>
            <x-champ nom="confirmation" type="checkbox" libelle="Je confirme l'exactitude des renseignements déclarés." :valeur="false" />
            @error('confirmation')<p class="text-erreur text-sm mt-2">{{ $message }}</p>@enderror
            @error('localite')<p class="text-erreur text-sm mt-2">{{ $message }}</p>@enderror
            <div class="flex flex-wrap gap-3 mt-5">
                <button class="btn btn-primaire" name="action" value="envoyer">{{ $fiche->envoyee_le ? 'Envoyer les modifications à la DRH' : 'Envoyer ma fiche à la DRH' }}</button>
                <button class="btn btn-secondaire" name="action" value="brouillon" formnovalidate>Enregistrer sans envoyer</button>
            </div>
        </x-carte>
    </form>
</x-layout>
