{{-- Fiche individuelle de profil professionnel, saisie par l'agent (14/12/2026). Reprend le formulaire Google de la DRH. --}}
@php
    use App\Models\FicheProfil as F;
    use App\Http\Controllers\FicheProfilController as C;
    $nb = fn (int $deja, string $cle) => max($deja + C::LIGNES_EN_PLUS, C::LIGNES_MIN[$cle]);
    $reconnus = array_values($fiche->diplomesDe('reconnu'));
    $autres = array_values($fiche->diplomesDe('autre'));
    $nbReconnus = $nb(count($reconnus), 'reconnu');
    $nbAutres = $nb(count($autres), 'autre');
    $experiences = $fiche->lignes('experiences');
    $formations = $fiche->lignes('formations');
    $competences = $fiche->lignes('competences');
    $besoins = $fiche->lignes('besoins');
@endphp
<x-layout titre="Ma fiche de profil">
    <x-entete titre="Ma fiche de profil professionnel"
        sous-titre="La DRH recense les qualifications et les expériences des agents pour préparer le plan de formation. Renseignez votre propre parcours ; la DRH vérifie la reconnaissance des diplômes." />

    @if ($fiche->exists)
        <div class="message {{ $fiche->statut === 'a_corriger' ? 'message-erreur' : 'message-info' }} mb-5">
            <x-icone :nom="$fiche->statut === 'verifiee' ? 'succes' : ($fiche->statut === 'a_corriger' ? 'attention' : 'info')" class="h-5 w-5 flex-none" />
            <div>
                <p><strong>État de votre fiche : {{ $fiche->libelleStatut() }}</strong>
                    @if ($fiche->envoyee_le) — envoyée le {{ date_fr($fiche->envoyee_le) }}@endif
                    @if ($fiche->statut === 'verifiee' && $fiche->verifiee_le), vérifiée le {{ date_fr($fiche->verifiee_le) }}@endif</p>
                @if ($fiche->statut === 'a_corriger' && $fiche->commentaire_rh)<p class="mt-1">Message de la DRH : « {{ $fiche->commentaire_rh }} ». Corrigez votre fiche puis renvoyez-la.</p>@endif
                @if ($fiche->statut === 'brouillon')<p class="mt-1">Votre fiche n'est pas encore envoyée : la DRH ne la voit pas comme terminée.</p>@endif
                @if ($fiche->statut === 'verifiee')<p class="mt-1">Vous pouvez encore la mettre à jour : elle sera de nouveau vérifiée par la DRH.</p>@endif
            </div>
        </div>
    @endif

    <form method="POST" action="{{ route('espace.profil.update') }}" class="space-y-5">
        @csrf @method('PUT')

        <x-carte titre="1. Identification et affectation">
            <p class="aide mb-3">Ces informations viennent du fichier du personnel. Si l'une d'elles est fausse, signalez-le à la DRH.</p>
            <dl class="grid gap-x-6 gap-y-2 md:grid-cols-3 text-sm mb-5">
                <div><dt class="text-encre-3">Matricule</dt><dd class="font-semibold">{{ $agent->matricule }}</dd></div>
                <div><dt class="text-encre-3">Nom et prénoms</dt><dd class="font-semibold">{{ $agent->nom }} {{ $agent->prenom }}</dd></div>
                <div><dt class="text-encre-3">Fonction actuelle</dt><dd class="font-semibold">{{ $agent->fonction ?: '—' }}</dd></div>
                <div><dt class="text-encre-3">Direction, agence ou centre</dt><dd class="font-semibold">{{ $agent->direction?->nom ?? $agent->service?->direction?->nom ?? '—' }}</dd></div>
                <div><dt class="text-encre-3">Service</dt><dd class="font-semibold">{{ $agent->service?->nom ?? '—' }}</dd></div>
            </dl>
            <div class="grid gap-4 md:grid-cols-3">
                <x-champ nom="localite" libelle="Localité" :valeur="$fiche->localite" :requis="true" aide="Ville où vous travaillez (exemple : Bamako, Kayes)." />
                <x-champ nom="service_division" libelle="Service et division" :valeur="$fiche->service_division" aide="Si votre service n'apparaît pas ci-dessus, ou pour préciser la division." />
                <x-champ nom="categorie_grade" libelle="Catégorie et grade" :valeur="$fiche->categorie_grade" />
                <x-champ nom="contact" libelle="Courriel professionnel ou téléphone de service" :valeur="$fiche->contact" />
                <x-champ nom="date_entree_inps" libelle="Date d'entrée à l'INPS" type="date" :valeur="$fiche->date_entree_inps" />
                <x-champ nom="date_prise_fonction" libelle="Date de prise de fonction au poste actuel" type="date" :valeur="$fiche->date_prise_fonction" />
            </div>
        </x-carte>

        <x-carte titre="2. Diplômes reconnus par l'INPS">
            <p class="aide mb-3">Un bloc par diplôme déjà reconnu par l'INPS. Laissez vide si vous n'en avez pas. Les blocs vides sont ignorés ; d'autres blocs apparaissent après l'enregistrement.</p>
            @error('diplomes')<p class="text-erreur text-sm mb-3">{{ $message }}</p>@enderror
            <div class="space-y-4">
                @for ($i = 0; $i < $nbReconnus; $i++)
                    @php $d = $reconnus[$i] ?? []; $k = 'diplomes['.$i.']'; @endphp
                    <div class="rounded-md border border-filet p-3">
                        <p class="text-sm font-semibold mb-2">Diplôme reconnu {{ $i + 1 }}</p>
                        <input type="hidden" name="{{ $k }}[rubrique]" value="reconnu">
                        <div class="grid gap-3 md:grid-cols-3">
                            <x-champ :nom="$k.'[intitule]'" libelle="Intitulé du diplôme" :valeur="$d['intitule'] ?? null" />
                            <x-champ :nom="$k.'[niveau]'" libelle="Niveau" :valeur="$d['niveau'] ?? null" aide="Exemple : Licence, Master, BTS." />
                            <x-champ :nom="$k.'[specialite]'" libelle="Spécialité ou filière" :valeur="$d['specialite'] ?? null" />
                            <x-champ :nom="$k.'[etablissement]'" libelle="Établissement de délivrance" :valeur="$d['etablissement'] ?? null" />
                            <x-champ :nom="$k.'[pays]'" libelle="Pays" :valeur="$d['pays'] ?? null" />
                            <x-champ :nom="$k.'[annee]'" libelle="Année d'obtention" :valeur="$d['annee'] ?? null" :attrs="['inputmode' => 'numeric', 'maxlength' => 4]" />
                            <x-champ :nom="$k.'[reference]'" libelle="Référence de reconnaissance par l'INPS, si disponible" :valeur="$d['reference'] ?? null" class="md:col-span-3" />
                        </div>
                        @if (! empty($d['avis']))<p class="text-xs text-encre-3 mt-2">Avis de la DRH : {{ F::AVIS[$d['avis']] }}</p>@endif
                    </div>
                @endfor
            </div>
        </x-carte>

        <x-carte titre="3. Autres diplômes obtenus">
            <p class="aide mb-3">Diplômes pas encore reconnus par l'INPS. Laissez vide si vous n'en avez pas.</p>
            <div class="space-y-4">
                @for ($j = 0; $j < $nbAutres; $j++)
                    @php $d = $autres[$j] ?? []; $k = 'diplomes['.($nbReconnus + $j).']'; @endphp
                    <div class="rounded-md border border-filet p-3">
                        <p class="text-sm font-semibold mb-2">Autre diplôme {{ $j + 1 }}</p>
                        <input type="hidden" name="{{ $k }}[rubrique]" value="autre">
                        <div class="grid gap-3 md:grid-cols-3">
                            <x-champ :nom="$k.'[intitule]'" libelle="Intitulé du diplôme" :valeur="$d['intitule'] ?? null" />
                            <x-champ :nom="$k.'[niveau]'" libelle="Niveau" :valeur="$d['niveau'] ?? null" />
                            <x-champ :nom="$k.'[specialite]'" libelle="Spécialité ou filière" :valeur="$d['specialite'] ?? null" />
                            <x-champ :nom="$k.'[etablissement]'" libelle="Établissement de délivrance" :valeur="$d['etablissement'] ?? null" />
                            <x-champ :nom="$k.'[pays]'" libelle="Pays" :valeur="$d['pays'] ?? null" />
                            <x-champ :nom="$k.'[annee]'" libelle="Année d'obtention" :valeur="$d['annee'] ?? null" :attrs="['inputmode' => 'numeric', 'maxlength' => 4]" />
                            <x-champ :nom="$k.'[situation]'" libelle="Demande de reconnaissance" type="select" :valeur="$d['situation'] ?? null" :options="F::SITUATIONS" vide="—" class="md:col-span-3" />
                        </div>
                        @if (! empty($d['avis']))<p class="text-xs text-encre-3 mt-2">Avis de la DRH : {{ F::AVIS[$d['avis']] }}</p>@endif
                    </div>
                @endfor
            </div>
        </x-carte>

        <x-carte titre="4. Parcours professionnel, à l'INPS et ailleurs">
            <p class="aide mb-3">Commencez par le poste actuel. Pour chaque expérience : la période, l'organisme, le poste, les missions et une réalisation.</p>
            @error('experiences')<p class="text-erreur text-sm mb-3">{{ $message }}</p>@enderror
            <div class="space-y-4">
                @for ($i = 0; $i < $nb(count($experiences), 'experiences'); $i++)
                    @php $e = $experiences[$i] ?? []; $k = 'experiences['.$i.']'; @endphp
                    <div class="rounded-md border border-filet p-3">
                        <p class="text-sm font-semibold mb-2">{{ $i === 0 ? 'Poste actuel' : 'Expérience '.($i + 1) }}</p>
                        <div class="grid gap-3 md:grid-cols-3">
                            <x-champ :nom="$k.'[periode]'" libelle="Période" :valeur="$e['periode'] ?? null" aide="Exemple : depuis 2019, ou 2012 – 2018." />
                            <x-champ :nom="$k.'[organisme]'" libelle="Organisme" :valeur="$e['organisme'] ?? null" />
                            <x-champ :nom="$k.'[poste]'" libelle="Poste" :valeur="$e['poste'] ?? null" />
                            <x-champ :nom="$k.'[missions]'" libelle="Missions et une réalisation" type="textarea" :valeur="$e['missions'] ?? null" class="md:col-span-3" :attrs="['rows' => 2]" />
                        </div>
                    </div>
                @endfor
            </div>
        </x-carte>

        <x-carte titre="5. Formations continues et certifications">
            @if ($formationsInps->isNotEmpty())
                <p class="aide mb-2">Déjà connues de l'application (formations suivies à l'INPS) : inutile de les ressaisir.</p>
                <ul class="text-sm mb-4 list-disc pl-5">@foreach ($formationsInps as $i)<li>{{ $i->session->action->intitule }} — {{ $i->session->date_debut->format('Y') }}</li>@endforeach</ul>
            @endif
            <p class="aide mb-3">Autres formations et certifications : intitulé, organisme, année, durée et attestation obtenue.</p>
            <div class="space-y-3">
                @for ($i = 0; $i < $nb(count($formations), 'formations'); $i++)
                    @php $e = $formations[$i] ?? []; $k = 'formations['.$i.']'; @endphp
                    <div class="grid gap-3 md:grid-cols-5 rounded-md border border-filet p-3">
                        <x-champ :nom="$k.'[intitule]'" libelle="Intitulé" :valeur="$e['intitule'] ?? null" class="md:col-span-2" />
                        <x-champ :nom="$k.'[organisme]'" libelle="Organisme" :valeur="$e['organisme'] ?? null" />
                        <x-champ :nom="$k.'[annee]'" libelle="Année" :valeur="$e['annee'] ?? null" />
                        <x-champ :nom="$k.'[duree]'" libelle="Durée" :valeur="$e['duree'] ?? null" aide="Ex. 3 jours." />
                        <x-champ :nom="$k.'[attestation]'" libelle="Attestation obtenue" type="select" :valeur="$e['attestation'] ?? null" :options="['oui' => 'Oui', 'non' => 'Non']" vide="—" />
                    </div>
                @endfor
            </div>
        </x-carte>

        <x-carte titre="6. Compétences professionnelles, numériques et linguistiques">
            <p class="aide mb-3">Pour chaque compétence, précisez votre niveau et un exemple d'utilisation.</p>
            @error('competences')<p class="text-erreur text-sm mb-3">{{ $message }}</p>@enderror
            <div class="space-y-3">
                @for ($i = 0; $i < $nb(count($competences), 'competences'); $i++)
                    @php $e = $competences[$i] ?? []; $k = 'competences['.$i.']'; @endphp
                    <div class="grid gap-3 md:grid-cols-4 rounded-md border border-filet p-3">
                        <x-champ :nom="$k.'[competence]'" libelle="Compétence" :valeur="$e['competence'] ?? null" aide="Ex. Excel, rédaction, anglais." />
                        <x-champ :nom="$k.'[type]'" libelle="Domaine" type="select" :valeur="$e['type'] ?? null" :options="F::TYPES_COMPETENCE" vide="—" />
                        <x-champ :nom="$k.'[niveau]'" libelle="Niveau" type="select" :valeur="$e['niveau'] ?? null" :options="F::NIVEAUX_COMPETENCE" vide="—" />
                        <x-champ :nom="$k.'[exemple]'" libelle="Exemple d'utilisation" :valeur="$e['exemple'] ?? null" />
                    </div>
                @endfor
            </div>
        </x-carte>

        <x-carte titre="7. Besoins de formation, par ordre de priorité">
            <p class="aide mb-3">Le plus important d'abord : la compétence à renforcer et la tâche que vous souhaitez mieux réaliser.</p>
            <div class="space-y-3">
                @for ($i = 0; $i < $nb(count($besoins), 'besoins'); $i++)
                    @php $e = $besoins[$i] ?? []; $k = 'besoins['.$i.']'; @endphp
                    <div class="grid gap-3 md:grid-cols-2 rounded-md border border-filet p-3">
                        <x-champ :nom="$k.'[competence]'" :libelle="'Priorité '.($i + 1).' — compétence à renforcer'" :valeur="$e['competence'] ?? null" />
                        <x-champ :nom="$k.'[tache]'" libelle="Tâche à mieux réaliser" :valeur="$e['tache'] ?? null" />
                    </div>
                @endfor
            </div>
        </x-carte>

        <x-carte titre="8. Confirmation">
            <x-champ nom="confirmation" type="checkbox" libelle="Je confirme l'exactitude des renseignements déclarés." :valeur="false" />
            @error('confirmation')<p class="text-erreur text-sm mt-2">{{ $message }}</p>@enderror
            @error('localite')<p class="text-erreur text-sm mt-2">{{ $message }}</p>@enderror
            <div class="flex flex-wrap gap-3 mt-5">
                <button class="btn btn-primaire" name="action" value="envoyer">{{ $fiche->envoyee_le ? 'Envoyer les modifications à la DRH' : 'Envoyer ma fiche à la DRH' }}</button>
                <button class="btn btn-secondaire" name="action" value="brouillon" formnovalidate>Enregistrer le brouillon</button>
            </div>
            <p class="aide mt-2">Le brouillon peut rester incomplet. À l'envoi, la DRH est prévenue et vérifie votre fiche.</p>
        </x-carte>
    </form>
</x-layout>
