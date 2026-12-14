{{-- Fiche de profil professionnel, saisie par l'agent (14/12/2026, version simplifiée : 4 parties). --}}
@php
    use App\Models\FicheProfil as F;
    use App\Http\Controllers\FicheProfilController as C;
    $diplomes = $fiche->lignes('diplomes');
    $competences = $fiche->lignes('competences');
    $besoins = $fiche->lignes('besoins');
    $nbDiplomes = max(count($diplomes) + C::LIGNES_EN_PLUS, C::LIGNES_MIN['diplomes']);
    $nbCompetences = max(count($competences) + C::LIGNES_EN_PLUS, C::LIGNES_MIN['competences']);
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
            <p class="aide mb-3">Une ligne par diplôme. Laissez les lignes vides si vous n'en avez pas besoin.</p>
            @error('diplomes')<p class="text-erreur text-sm mb-3">{{ $message }}</p>@enderror
            <div class="space-y-3">
                @for ($i = 0; $i < $nbDiplomes; $i++)
                    @php $d = $diplomes[$i] ?? []; $k = 'diplomes['.$i.']'; @endphp
                    <div class="grid gap-3 md:grid-cols-[2fr_1fr_0.7fr_1.2fr] rounded-md border border-filet p-3">
                        <x-champ :nom="$k.'[intitule]'" libelle="Intitulé du diplôme" :valeur="$d['intitule'] ?? null" />
                        <x-champ :nom="$k.'[niveau]'" libelle="Niveau" type="select" :valeur="$d['niveau'] ?? null" :options="F::NIVEAUX_DIPLOME" vide="—" />
                        <x-champ :nom="$k.'[annee]'" libelle="Année" :valeur="$d['annee'] ?? null" :attrs="['inputmode' => 'numeric', 'maxlength' => 4]" />
                        <x-champ :nom="$k.'[reconnaissance]'" libelle="Reconnu par l'INPS ?" type="select" :valeur="$d['reconnaissance'] ?? null" :options="F::RECONNAISSANCES" vide="—" />
                    </div>
                @endfor
            </div>
        </x-carte>

        <x-carte titre="3. Mes compétences">
            <p class="aide mb-3">Exemples : Excel, rédaction de courriers, comptabilité, anglais…</p>
            @error('competences')<p class="text-erreur text-sm mb-3">{{ $message }}</p>@enderror
            <div class="grid gap-3 md:grid-cols-2">
                @for ($i = 0; $i < $nbCompetences; $i++)
                    @php $c = $competences[$i] ?? []; $k = 'competences['.$i.']'; @endphp
                    <div class="grid gap-3 grid-cols-[2fr_1fr] rounded-md border border-filet p-3">
                        <x-champ :nom="$k.'[competence]'" libelle="Compétence" :valeur="$c['competence'] ?? null" />
                        <x-champ :nom="$k.'[niveau]'" libelle="Niveau" type="select" :valeur="$c['niveau'] ?? null" :options="F::NIVEAUX_COMPETENCE" vide="—" />
                    </div>
                @endfor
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
