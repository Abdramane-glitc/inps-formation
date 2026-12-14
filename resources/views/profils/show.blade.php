{{-- Lecture d'une fiche de profil (14/12/2026) : RH (vérification des diplômes, renvoi) ou responsable de structure (lecture seule). --}}
@php
    use App\Models\FicheProfil as F;
    $rh = auth()->user()->aPermission('profils.gerer');
    $verifiable = $rh && $fiche && in_array($fiche->statut, ['envoyee', 'verifiee'], true);
    $val = fn ($v) => ($v === null || $v === '') ? '—' : $v;
@endphp
<x-layout titre="Fiche de profil">
    <x-entete :titre="'Fiche de profil — '.$agent->nom_complet" :sous-titre="'Matricule '.$agent->matricule.($agent->fonction ? ' — '.$agent->fonction : '')">
        <a class="btn btn-secondaire" href="{{ route('profils.index') }}">Toutes les fiches</a>
        @if (auth()->user()->aUneDesPermissions('agents.voir_tous', 'agents.voir_service'))<a class="btn btn-secondaire" href="{{ route('agents.show', $agent) }}">Fiche de l'agent</a>@endif
    </x-entete>

    @if (! $fiche)
        <x-carte><x-vide message="Cet agent n'a pas encore rempli sa fiche de profil." /></x-carte>
    @else
        <div class="message message-info mb-5"><x-icone nom="info" class="h-5 w-5 flex-none" /><div>
            <p><strong>{{ $fiche->libelleStatut() }}</strong>
                @if ($fiche->envoyee_le) — envoyée le {{ date_fr($fiche->envoyee_le) }}@endif
                @if ($fiche->statut === 'verifiee' && $fiche->verifiee_le) — vérifiée le {{ date_fr($fiche->verifiee_le) }}{{ $fiche->verifieePar ? ' par '.$fiche->verifieePar->name : '' }}@endif
                — dernière modification le {{ date_fr($fiche->updated_at) }}</p>
            @if ($fiche->statut === 'a_corriger' && $fiche->commentaire_rh)<p class="mt-1">Demande de correction envoyée à l'agent : « {{ $fiche->commentaire_rh }} »</p>@endif
            @if ($fiche->statut === 'brouillon')<p class="mt-1">L'agent n'a pas encore envoyé sa fiche (ou la modifie) : elle peut être incomplète.</p>@endif
        </div></div>

        <x-carte titre="Identification et affectation" class="mb-5">
            <dl class="grid gap-x-6 gap-y-3 md:grid-cols-3 text-sm">
                <div><dt class="text-encre-3">Direction, agence ou centre</dt><dd>{{ $val($agent->direction?->nom ?? $agent->service?->direction?->nom) }}</dd></div>
                <div><dt class="text-encre-3">Service</dt><dd>{{ $val($agent->service?->nom) }}</dd></div>
                <div><dt class="text-encre-3">Service et division (déclaré)</dt><dd>{{ $val($fiche->service_division) }}</dd></div>
                <div><dt class="text-encre-3">Localité</dt><dd>{{ $val($fiche->localite) }}</dd></div>
                <div><dt class="text-encre-3">Catégorie et grade</dt><dd>{{ $val($fiche->categorie_grade) }}</dd></div>
                <div><dt class="text-encre-3">Contact de service</dt><dd>{{ $val($fiche->contact) }}</dd></div>
                <div><dt class="text-encre-3">Entrée à l'INPS</dt><dd>{{ $fiche->date_entree_inps ? date_fr($fiche->date_entree_inps) : '—' }}</dd></div>
                <div><dt class="text-encre-3">Prise de fonction au poste actuel</dt><dd>{{ $fiche->date_prise_fonction ? date_fr($fiche->date_prise_fonction) : '—' }}</dd></div>
            </dl>
        </x-carte>

        <form method="POST" action="{{ route('profils.verifier', $agent) }}" id="form-verifier">
            @csrf
            <x-carte titre="Diplômes" class="mb-5" sans-marge>
                @if ($fiche->lignes('diplomes') === [])
                    <x-vide message="Aucun diplôme déclaré." />
                @else
                    <div class="overflow-x-auto"><table>
                        <thead><tr><th>Diplôme</th><th>Établissement</th><th>Année</th><th>Reconnaissance déclarée</th><th>Avis de la DRH</th></tr></thead>
                        <tbody>@foreach ($fiche->lignes('diplomes') as $i => $d)
                            <tr>
                                <td><strong>{{ $d['intitule'] ?? '' }}</strong><div class="text-xs text-encre-3">{{ collect([$d['niveau'] ?? null, $d['specialite'] ?? null])->filter()->implode(' — ') }}</div></td>
                                <td>{{ $d['etablissement'] ?? '—' }}@if (! empty($d['pays']))<div class="text-xs text-encre-3">{{ $d['pays'] }}</div>@endif</td>
                                <td>{{ $d['annee'] ?? '—' }}</td>
                                <td>@if (($d['rubrique'] ?? '') === 'reconnu')Déjà reconnu par l'INPS{{ ! empty($d['reference']) ? ' — réf. '.$d['reference'] : '' }}@else{{ F::SITUATIONS[$d['situation'] ?? ''] ?? 'Non précisée' }}@endif</td>
                                <td>
                                    @if ($verifiable)
                                        <label class="sr-only" for="avis{{ $i }}">Avis sur {{ $d['intitule'] ?? 'le diplôme' }}</label>
                                        <select id="avis{{ $i }}" name="avis[{{ $i }}]"><option value="">— À vérifier —</option>@foreach (F::AVIS as $k => $l)<option value="{{ $k }}" @selected(($d['avis'] ?? '') === $k)>{{ $l }}</option>@endforeach</select>
                                    @elseif (! empty($d['avis']))<x-badge :texte="F::AVIS[$d['avis']]" :couleur="$d['avis'] === 'reconnu' ? 'vert' : 'rouge'" />
                                    @else — @endif
                                </td>
                            </tr>
                        @endforeach</tbody>
                    </table></div>
                @endif
            </x-carte>
        </form>

        <x-carte titre="Parcours professionnel" class="mb-5" sans-marge>
            @if ($fiche->lignes('experiences') === [])<x-vide message="Non renseigné." />@else
                <div class="overflow-x-auto"><table>
                    <thead><tr><th>Période</th><th>Organisme</th><th>Poste</th><th>Missions et réalisation</th></tr></thead>
                    <tbody>@foreach ($fiche->lignes('experiences') as $e)
                        <tr><td class="whitespace-nowrap">{{ $e['periode'] ?? '—' }}</td><td>{{ $e['organisme'] ?? '—' }}</td><td>{{ $e['poste'] ?? '—' }}</td><td class="whitespace-pre-line">{{ $e['missions'] ?? '—' }}</td></tr>
                    @endforeach</tbody>
                </table></div>
            @endif
        </x-carte>

        <x-carte titre="Formations continues et certifications" class="mb-5" sans-marge>
            @if ($formationsInps->isEmpty() && $fiche->lignes('formations') === [])<x-vide message="Aucune formation." />@else
                <div class="overflow-x-auto"><table>
                    <thead><tr><th>Formation</th><th>Organisme</th><th>Année</th><th>Durée</th><th>Attestation</th></tr></thead>
                    <tbody>
                        @foreach ($formationsInps as $i)
                            <tr><td>{{ $i->session->action->intitule }} <x-badge texte="Suivie à l'INPS" couleur="bleu" /></td><td>INPS</td><td>{{ $i->session->date_debut->format('Y') }}</td><td>—</td><td>—</td></tr>
                        @endforeach
                        @foreach ($fiche->lignes('formations') as $e)
                            <tr><td>{{ $e['intitule'] ?? '' }}</td><td>{{ $e['organisme'] ?? '—' }}</td><td>{{ $e['annee'] ?? '—' }}</td><td>{{ $e['duree'] ?? '—' }}</td><td>{{ ($e['attestation'] ?? '') === 'oui' ? 'Oui' : (($e['attestation'] ?? '') === 'non' ? 'Non' : '—') }}</td></tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
        </x-carte>

        <div class="grid gap-5 lg:grid-cols-2 mb-5">
            <x-carte titre="Compétences" sans-marge>
                @if ($fiche->lignes('competences') === [])<x-vide message="Non renseigné." />@else
                    <div class="overflow-x-auto"><table>
                        <thead><tr><th>Compétence</th><th>Niveau</th><th>Exemple</th></tr></thead>
                        <tbody>@foreach ($fiche->lignes('competences') as $e)
                            <tr><td>{{ $e['competence'] ?? '' }}@if (! empty($e['type']))<div class="text-xs text-encre-3">{{ F::TYPES_COMPETENCE[$e['type']] ?? '' }}</div>@endif</td>
                                <td>{{ F::NIVEAUX_COMPETENCE[$e['niveau'] ?? ''] ?? '—' }}</td><td>{{ $e['exemple'] ?? '—' }}</td></tr>
                        @endforeach</tbody>
                    </table></div>
                @endif
            </x-carte>
            <x-carte titre="Besoins de formation (par priorité)" sans-marge>
                @if ($fiche->lignes('besoins') === [])<x-vide message="Aucun besoin indiqué." />@else
                    <div class="overflow-x-auto"><table>
                        <thead><tr><th>#</th><th>Compétence à renforcer</th><th>Tâche à mieux réaliser</th></tr></thead>
                        <tbody>@foreach ($fiche->lignes('besoins') as $n => $e)
                            <tr><td>{{ $n + 1 }}</td><td>{{ $e['competence'] ?? '' }}</td><td>{{ $e['tache'] ?? '—' }}</td></tr>
                        @endforeach</tbody>
                    </table></div>
                @endif
            </x-carte>
        </div>

        @if ($verifiable)
            <x-carte titre="Décision de la DRH">
                <div class="grid gap-6 lg:grid-cols-2">
                    <div>
                        <p class="text-sm mb-3">Donnez votre avis sur chaque diplôme (tableau « Diplômes »), puis :</p>
                        <button class="btn btn-primaire" form="form-verifier">Fiche vérifiée</button>
                        <p class="aide mt-2">L'agent est prévenu. Il pourra encore mettre sa fiche à jour ; elle reviendra alors « À vérifier ».</p>
                    </div>
                    <form method="POST" action="{{ route('profils.renvoyer', $agent) }}">
                        @csrf
                        <x-champ nom="commentaire" libelle="Ou renvoyer la fiche à l'agent pour correction" type="textarea" :requis="true" aide="Expliquez ce qu'il doit corriger ou compléter. Il recevra ce message." />
                        <button class="btn btn-secondaire mt-3">Renvoyer à l'agent</button>
                    </form>
                </div>
            </x-carte>
        @endif
    @endif
</x-layout>
