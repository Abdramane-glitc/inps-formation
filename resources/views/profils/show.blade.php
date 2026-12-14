{{-- Lecture d'une fiche de profil (14/12/2026, version simplifiée) : RH (vérifier ou renvoyer) ou responsable de structure (lecture seule). --}}
@php
    use App\Models\FicheProfil as F;
    $rh = auth()->user()->aPermission('profils.gerer');
    $verifiable = $rh && $fiche && in_array($fiche->statut, ['envoyee', 'verifiee'], true);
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
                @if ($fiche->statut === 'verifiee' && $fiche->verifiee_le) — vérifiée le {{ date_fr($fiche->verifiee_le) }}{{ $fiche->verifieePar ? ' par '.$fiche->verifieePar->name : '' }}@endif</p>
            @if ($fiche->statut === 'a_corriger' && $fiche->commentaire_rh)<p class="mt-1">Demande de correction envoyée à l'agent : « {{ $fiche->commentaire_rh }} »</p>@endif
            @if ($fiche->statut === 'brouillon')<p class="mt-1">L'agent n'a pas encore envoyé sa fiche (ou la modifie) : elle peut être incomplète.</p>@endif
        </div></div>

        <x-carte titre="Informations" class="mb-5">
            <dl class="grid gap-x-6 gap-y-3 md:grid-cols-4 text-sm">
                <div><dt class="text-encre-3">Direction</dt><dd>{{ $agent->direction?->nom ?? $agent->service?->direction?->nom ?? '—' }}</dd></div>
                <div><dt class="text-encre-3">Service</dt><dd>{{ $agent->service?->nom ?? '—' }}</dd></div>
                <div><dt class="text-encre-3">Localité</dt><dd>{{ $fiche->localite ?: '—' }}</dd></div>
                <div><dt class="text-encre-3">Catégorie et grade</dt><dd>{{ $fiche->categorie_grade ?: '—' }}</dd></div>
            </dl>
        </x-carte>

        <div class="grid gap-5 lg:grid-cols-2 mb-5">
            <x-carte titre="Diplômes" sans-marge>
                @if ($fiche->lignes('diplomes') === [])<x-vide message="Aucun diplôme déclaré." />@else
                    <div class="overflow-x-auto"><table>
                        <thead><tr><th>Diplôme</th><th>Niveau</th><th>Année</th><th>Reconnu par l'INPS</th></tr></thead>
                        <tbody>@foreach ($fiche->lignes('diplomes') as $d)
                            @php $rec = $d['reconnaissance'] ?? null; @endphp
                            <tr><td>{{ $d['intitule'] ?? '' }}</td><td>{{ F::NIVEAUX_DIPLOME[$d['niveau'] ?? ''] ?? ($d['niveau'] ?? '—') }}</td><td>{{ $d['annee'] ?? '—' }}</td>
                                <td>@if ($rec)<x-badge :texte="F::RECONNAISSANCES[$rec] ?? $rec" :couleur="$rec === 'oui' ? 'vert' : ($rec === 'en_cours' ? 'orange' : 'gris')" />@else — @endif</td></tr>
                        @endforeach</tbody>
                    </table></div>
                @endif
            </x-carte>
            <x-carte titre="Compétences" sans-marge>
                @if ($fiche->lignes('competences') === [])<x-vide message="Non renseigné." />@else
                    <div class="overflow-x-auto"><table>
                        <thead><tr><th>Compétence</th><th>Niveau</th></tr></thead>
                        <tbody>@foreach ($fiche->lignes('competences') as $c)
                            <tr><td>{{ $c['competence'] ?? '' }}</td><td>{{ F::NIVEAUX_COMPETENCE[$c['niveau'] ?? ''] ?? '—' }}</td></tr>
                        @endforeach</tbody>
                    </table></div>
                @endif
            </x-carte>
        </div>

        <div class="grid gap-5 lg:grid-cols-2 mb-5">
            <x-carte titre="Formations souhaitées (par priorité)">
                @if ($fiche->lignes('besoins') === [])<p class="text-sm text-encre-3">Aucune.</p>@else
                    <ol class="list-decimal pl-5 text-sm space-y-1">@foreach ($fiche->lignes('besoins') as $b)<li>{{ $b['competence'] ?? '' }}</li>@endforeach</ol>
                @endif
            </x-carte>
            <x-carte titre="Parcours professionnel">
                <p class="text-sm whitespace-pre-line">{{ $fiche->parcours ?: 'Non renseigné.' }}</p>
            </x-carte>
        </div>

        @if ($verifiable)
            <x-carte titre="Décision de la DRH">
                <div class="grid gap-6 lg:grid-cols-2">
                    <form method="POST" action="{{ route('profils.verifier', $agent) }}">
                        @csrf
                        <p class="text-sm mb-3">La fiche est complète et exacte :</p>
                        <button class="btn btn-primaire">Fiche vérifiée</button>
                        <p class="aide mt-2">L'agent est prévenu. S'il met sa fiche à jour, elle reviendra « À vérifier ».</p>
                    </form>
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
