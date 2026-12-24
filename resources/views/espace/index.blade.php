@php
    use App\Enums\StatutSession as S;
    $aVenir = $inscriptions->filter(fn ($i) => ! in_array($i->session->statut, [S::Terminee, S::Annulee], true) && in_array($i->statut->value, ['inscrit', 'convoque', 'confirme'], true))->sortBy(fn ($i) => $i->session->date_debut);
    $passees = $inscriptions->reject(fn ($i) => $aVenir->contains('id', $i->id));
@endphp
<x-layout titre="Mon espace">
    <x-entete titre="Mes formations" :sous-titre="$agent ? $agent->nom_complet.' — matricule '.$agent->matricule.($agent->service ? ' — '.$agent->service->nom : '') : null" />
    @if (! $agent)
        <x-carte><p class="text-sm">Votre compte n'est associé à aucune fiche du référentiel du personnel. Contactez la Direction des ressources humaines.</p></x-carte>
    @else
        {{-- 14/12/2026 : fiche individuelle de profil professionnel --}}
        @php $profil = $agent->ficheProfil; @endphp
        <div class="message {{ ! $profil || in_array($profil->statut, ['brouillon', 'a_corriger'], true) ? 'message-alerte' : 'message-info' }} mb-5">
            <x-icone :nom="$profil && $profil->statut === 'verifiee' ? 'succes' : 'info'" class="h-5 w-5 flex-none" />
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2 w-full">
                <p class="flex-1 min-w-[14rem]"><strong>Ma fiche de profil professionnel</strong> —
                    @if (! $profil) pas encore remplie. La DRH vous demande de décrire vos diplômes, votre parcours et vos besoins de formation.
                    @else {{ $profil->libelleStatut() }}@if ($profil->statut === 'a_corriger') : la DRH vous demande une correction.@endif
                    @endif</p>
                <a class="btn {{ ! $profil || in_array($profil->statut, ['brouillon', 'a_corriger'], true) ? 'btn-primaire' : 'btn-secondaire' }} btn-petit" href="{{ route('espace.profil') }}">{{ $profil ? 'Ouvrir ma fiche' : 'Remplir ma fiche' }}</a>
            </div>
        </div>
        <x-carte titre="À venir" class="mb-5" sans-marge>
            @if ($aVenir->isEmpty())
                <x-vide message="Aucune formation prévue pour vous en ce moment." />
            @else
                <div class="overflow-x-auto"><table>
                    <thead><tr><th>Formation</th><th>Dates</th><th>Horaires</th><th>Lieu</th><th>Convocation</th></tr></thead>
                    <tbody>@foreach ($aVenir as $i)
                        <tr>
                            <td>{{ $i->session->action->intitule }}@include('espace._supports', ['action' => $i->session->action])</td>
                            <td class="whitespace-nowrap">{{ date_fr($i->session->date_debut) }} – {{ date_fr($i->session->date_fin) }}</td>
                            <td class="whitespace-nowrap">{{ $i->session->heure_debut ? substr((string) $i->session->heure_debut, 0, 5).' – '.substr((string) $i->session->heure_fin, 0, 5) : '—' }}</td>
                            <td>{{ $i->session->lieu ?? '—' }}</td>
                            <td>@if ($i->convoque_le)<a class="btn btn-primaire btn-petit" href="{{ route('espace.convocation', $i) }}">Télécharger ma convocation</a><div class="text-xs text-encre-3 mt-1">Reçue le {{ date_fr($i->convoque_le) }}</div>@else<span class="text-encre-3 text-sm">Pas encore envoyée</span>@endif</td>
                        </tr>
                    @endforeach</tbody>
                </table></div>
            @endif
        </x-carte>
        <x-carte titre="Formations suivies et passées" sans-marge>
            @if ($passees->isEmpty())
                <x-vide message="Aucune formation enregistrée à votre nom." />
            @else
                <div class="overflow-x-auto"><table>
                    <thead><tr><th>Formation</th><th>Dates</th><th>Lieu</th><th>Suivie</th><th>Attestation</th></tr></thead>
                    <tbody>@foreach ($passees as $i)
                        <tr>
                            <td>{{ $i->session->action->intitule }}<div class="text-xs text-encre-3">{{ $i->session->action->domaine?->nom }}</div>@include('espace._supports', ['action' => $i->session->action])</td>
                            <td class="whitespace-nowrap">{{ date_fr($i->session->date_debut) }} – {{ date_fr($i->session->date_fin) }}</td>
                            <td>{{ $i->session->lieu ?? '—' }}</td>
                            <td>@if ($i->session->statut === S::Annulee)<x-badge texte="Formation annulée" couleur="rouge" />@elseif ($i->resultat === 'achevee')<x-badge texte="Oui" couleur="vert" />@elseif ($i->resultat === 'non_achevee')<x-badge texte="Non" couleur="gris" />@else<x-badge :statut="$i->statut" />@endif</td>
                            <td>@if ($i->attestation?->estValide())<x-badge texte="Délivrée" couleur="vert" /><div class="text-xs text-encre-3 mt-1">{{ $i->attestation->reference }} — à retirer auprès de la RH</div>@else — @endif</td>
                        </tr>
                    @endforeach</tbody>
                </table></div>
            @endif
        </x-carte>
        {{-- Mes immersions (27/11/2026) : dates, structures et encadreurs ; l'évaluation n'est pas affichée --}}
        @php $immersions = $agent->immersions()->whereIn('statut', ['acceptee'])->with('affectations.direction', 'affectations.service.direction')->get(); @endphp
        @if ($immersions->isNotEmpty())
            <x-carte titre="Mes immersions" class="mt-5" sans-marge>
                @foreach ($immersions as $im)
                    <div class="p-3 @if (! $loop->first) border-t border-filet @endif">
                        <p class="font-semibold">{{ $im->reference }} — {{ $im->periodeLisible() ?? 'dates à préciser' }}
                            @if ($im->attestation_reference)<x-badge texte="Attestation délivrée" couleur="vert" />@endif</p>
                        <div class="overflow-x-auto mt-2"><table>
                            <thead><tr><th>Structure</th><th>Du</th><th>Au</th><th>Encadreur</th></tr></thead>
                            <tbody>@foreach ($im->affectations as $a)
                                <tr><td>{{ $a->libelleStructure() }}</td><td class="whitespace-nowrap">{{ date_fr($a->date_debut) }}</td><td class="whitespace-nowrap">{{ date_fr($a->date_fin) }}</td><td>{{ $a->encadreur ?? '—' }}</td></tr>
                            @endforeach</tbody>
                        </table></div>
                    </div>
                @endforeach
                <p class="p-3 text-xs text-encre-3 border-t border-filet">Une question sur votre immersion ? Adressez-vous à la Direction des ressources humaines.</p>
            </x-carte>
        @endif
        @php $diplomantes = $agent->formationsDiplomantes()->orderByDesc('annee_debut')->get(); @endphp
        @if ($diplomantes->isNotEmpty())
            <x-carte titre="Mes formations diplômantes" class="mt-5" sans-marge>
                @include('diplomantes._liste', ['liste' => $diplomantes, 'liens' => false])
                <p class="p-3 text-xs text-encre-3 border-t border-filet">Une information à corriger ? Adressez-vous à la Direction des ressources humaines.</p>
            </x-carte>
        @endif
    @endif
</x-layout>
