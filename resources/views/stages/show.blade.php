{{-- Fiche d'un stage (11/11/2026) : demande → programme → stage → rapport → évaluation → attestation. --}}
@php
    use App\Models\Stage;
    use App\Models\StageEvaluation as E;
    $etape = $s->etape();
    [$libEtape, $coul] = Stage::ETAPES[$etape];
    $accepte = $s->statut === 'acceptee';
    $e = $s->evaluation;
    $immersion = $s->estImmersion();
    if ($immersion) {
        // Immersion (27/11/2026) : pas de demande, rapport facultatif
        $position = match ($etape) { 'a_venir' => 0, 'en_cours' => 1, 'immersion_terminee', 'rapport_depose' => 2, 'attestation' => 3, default => -1 };
        $etapes = ['Programmée', 'Immersion en cours', 'Immersion terminée', 'Attestation délivrée'];
    } else {
        $position = match ($etape) { 'demande' => 0, 'a_venir' => 1, 'en_cours' => 2, 'rapport_attendu', 'rapport_retard' => 3, 'rapport_depose' => 4, 'attestation' => 5, default => -1 };
        $etapes = ['Demande reçue', 'Programme établi', 'Stage en cours', 'Rapport déposé', 'Attestation délivrée'];
    }
    $parcours = collect($etapes)->map(fn ($l, $i) => [$l, $position > $i ? 'fait' : ($position === $i ? 'encours' : 'afaire')])->all();
    $supprimable = in_array($s->statut, ['recue', 'refusee'], true) || ($immersion && ! $s->attestation_reference && ! $s->rapport_depose_le && ! $e);
@endphp
<x-layout :titre="$s->reference">
    <x-entete :titre="$s->nom_complet" :sous-titre="$s->reference.' — '.$s->libelleType()">
        <x-badge :texte="$libEtape" :couleur="$coul" />
        @if (! $s->attestation_reference && $s->statut !== 'annulee')<a class="btn btn-secondaire" href="{{ route('stages.edit', $s) }}">Modifier</a>@endif
        @if ($supprimable)
            <x-action-form :url="route('stages.destroy', $s)" methode="DELETE" libelle="Supprimer" classe="btn btn-discret" :confirmer="$immersion ? 'Supprimer définitivement cette immersion (saisie par erreur) et ses pièces jointes ?' : 'Supprimer définitivement cette demande de stage et ses pièces jointes ?'" />
        @endif
    </x-entete>

    @if ($position >= 0)<x-parcours :etapes="$parcours" :titre="$immersion ? 'Étapes de l\'immersion' : 'Étapes du stage'" />@endif

    {{-- Que faire maintenant ? --}}
    <x-carte titre="À faire" class="mb-5">
        <div class="flex flex-wrap items-center gap-2 text-sm">
            @if ($s->statut === 'recue')
                <p class="w-full text-encre-2 mb-1">Étudiez la demande, puis acceptez-la (le programme de stage sera prêt) ou refusez-la.
                    @if ($s->affectations->isEmpty())<strong>Pour accepter, indiquez d'abord les structures d'accueil avec « Modifier ».</strong>@endif</p>
                <x-dialogue-formulaire id="accepter" :url="route('stages.accepter', $s)" titre="Accepter la demande de stage" libelle="Accepter" bouton="Accepter" classe-bouton="btn btn-primaire">
                    <p class="text-encre-2">Le stage sera « accepté » et le programme de stage pourra être imprimé.</p>
                    <div><label for="acc_d">Date du programme de stage <span class="text-erreur" aria-hidden="true">*</span></label><input id="acc_d" type="date" name="date_programme" required value="{{ today()->format('Y-m-d') }}"></div>
                </x-dialogue-formulaire>
                <x-dialogue-motif id="refuser" :url="route('stages.refuser', $s)" titre="Refuser la demande de stage" libelle="Refuser" bouton="Refuser" classe-bouton="btn btn-secondaire">
                    <p>La demande de {{ $s->nom_complet }} sera refusée.</p>
                </x-dialogue-motif>
            @elseif ($accepte)
                <a class="btn btn-secondaire" href="{{ route('stages.pdf.programme', $s) }}" data-sans-chargement>{{ $immersion ? 'Programme d\'immersion (PDF)' : 'Programme de stage (PDF)' }}</a>
                <a class="btn btn-secondaire" href="{{ route('stages.pdf.evaluation', $s) }}" data-sans-chargement>{{ $e ? 'Fiche d\'évaluation remplie (PDF)' : 'Fiche d\'évaluation à remettre à l\'encadreur (PDF)' }}</a>
                @if (! $s->attestation_reference)
                    <x-dialogue-formulaire id="rapport" :url="route('stages.rapport', $s)" :titre="$immersion ? 'Dépôt du rapport d\'immersion (facultatif)' : 'Dépôt du rapport de stage'" libelle="Enregistrer" :bouton="$s->rapport_depose_le ? 'Corriger le dépôt du rapport' : ($immersion ? 'Rapport déposé (facultatif)' : 'Rapport déposé')" :classe-bouton="$s->rapport_depose_le || $immersion ? 'btn btn-secondaire' : 'btn btn-primaire'">
                        <p class="text-encre-2">À remplir quand {{ $immersion ? 'l\'agent' : 'le stagiaire' }} remet son rapport. Vous pouvez joindre le rapport plus bas, dans « Documents ».@if ($immersion) Pour une immersion, le rapport n'est pas obligatoire.@endif</p>
                        <div><label for="rap_d">Rapport déposé le</label><input id="rap_d" type="date" name="rapport_depose_le" max="{{ today()->format('Y-m-d') }}" value="{{ ($s->rapport_depose_le ?? today())->format('Y-m-d') }}">
                            <p class="aide">Videz la date pour retirer un dépôt enregistré par erreur.</p></div>
                    </x-dialogue-formulaire>
                @endif
                <a class="btn {{ $e || $immersion ? 'btn-secondaire' : 'btn-primaire' }}" href="{{ route('stages.evaluation', $s) }}">{{ $e ? 'Modifier l\'évaluation' : ($immersion ? 'Saisir l\'évaluation (facultatif)' : 'Saisir l\'évaluation') }}</a>
                @php $nomAttestation = $immersion ? 'attestation de fin d\'immersion' : 'attestation de stage'; @endphp
                @if ($s->attestation_reference)
                    <a class="btn btn-primaire" href="{{ route('stages.pdf.attestation', $s) }}" data-sans-chargement>{{ ucfirst($nomAttestation) }} (PDF)</a>
                @elseif ($s->attestationPossible())
                    <x-action-form :url="route('stages.attestation', $s)" :libelle="'Délivrer l\'' . $nomAttestation" classe="btn btn-primaire" :confirmer="'Délivrer l\'' . $nomAttestation . ' à '.$s->nom_complet.' ?'" />
                @else
                    <span class="text-encre-3">{{ $immersion ? 'L\'attestation de fin d\'immersion pourra être délivrée à la fin de l\'immersion.' : 'L\'attestation pourra être délivrée quand le rapport sera déposé.' }}</span>
                @endif
                @if (! $s->attestation_reference)
                    <x-dialogue-motif id="annuler" :url="route('stages.annuler', $s)" :titre="'Annuler '.($immersion ? 'l\'immersion' : 'le stage')" :libelle="'Annuler '.($immersion ? 'l\'immersion' : 'le stage')" :bouton="'Annuler '.($immersion ? 'l\'immersion' : 'le stage')" classe-bouton="btn btn-discret">
                        <p>{{ $immersion ? 'L\'immersion' : 'Le stage' }} de {{ $s->nom_complet }} sera annulé{{ $immersion ? 'e' : '' }} (désistement, abandon…).</p>
                    </x-dialogue-motif>
                @endif
            @else
                <p class="text-encre-2">{{ $s->statut === 'refusee' ? 'Demande refusée' : ($immersion ? 'Immersion annulée' : 'Stage annulé') }}{{ $s->decide_le ? ' le '.date_fr($s->decide_le) : '' }}{{ $s->decideur ? ' par '.$s->decideur->name : '' }}.@if ($s->motif) Motif : « {{ $s->motif }} ».@endif</p>
                <x-action-form :url="route('stages.rouvrir', $s)" :libelle="$immersion ? 'Reprogrammer l\'immersion' : 'Rouvrir la demande'" classe="btn btn-secondaire" />
            @endif
        </div>
    </x-carte>

    <div class="grid gap-5 lg:grid-cols-3 mb-5">
        @if ($immersion)
            <x-carte titre="Agent">
                <dl class="dl-grille">
                    <dt>Nom</dt><dd>{{ $s->nomOfficiel() }}</dd>
                    @if ($s->agent)
                        <dt>Matricule</dt><dd><a href="{{ route('agents.show', $s->agent) }}">{{ $s->agent->matricule }}</a></dd>
                        @if ($s->agent->fonction)<dt>Fonction</dt><dd>{{ $s->agent->fonction }}</dd>@endif
                        <dt>Structure</dt><dd>{{ $s->agent->service?->nom ?? $s->agent->direction?->nom ?? '—' }}</dd>
                    @endif
                    <dt>Téléphone</dt><dd>{{ $s->telephone ?? '—' }}</dd>
                </dl>
            </x-carte>
        @else
            <x-carte titre="Stagiaire">
                <dl class="dl-grille">
                    <dt>Nom</dt><dd>{{ $s->nomOfficiel() }}</dd>
                    <dt>Téléphone</dt><dd>{{ $s->telephone ?? '—' }}</dd>
                    @if ($s->email)<dt>E-mail</dt><dd>{{ $s->email }}</dd>@endif
                    <dt>Niveau</dt><dd>{{ $s->niveau_etude ?? '—' }}</dd>
                    <dt>Filière</dt><dd>{{ $s->filiere ?? '—' }}</dd>
                    <dt>École</dt><dd>{{ $s->etablissement ?? '—' }}</dd>
                </dl>
            </x-carte>
        @endif
        <x-carte :titre="$immersion ? 'Immersion' : 'Stage'" class="lg:col-span-2">
            <dl class="dl-grille">
                <dt>Type</dt><dd>{{ $s->libelleType() }}</dd>
                @if ($immersion)
                    <dt>Programmée</dt><dd>le {{ date_fr($s->date_demande) }}{{ $s->createur ? ' par '.$s->createur->name : '' }}</dd>
                @else
                    <dt>Demande reçue</dt><dd>le {{ date_fr($s->date_demande) }}{{ $s->createur ? ' (saisie par '.$s->createur->name.')' : '' }}</dd>
                @endif
                @if ($accepte || $s->date_programme)<dt>Programme</dt><dd>{{ $s->date_programme ? 'établi le '.date_fr($s->date_programme) : '—' }}</dd>@endif
                <dt>Période</dt><dd>{{ $s->periodeLisible() ?? 'à préciser' }}{{ $s->dureeLisible() ? ' — '.$s->dureeLisible() : '' }}</dd>
                @if ($accepte)
                    <dt>Rapport</dt><dd>@if ($s->rapport_depose_le)déposé le {{ date_fr($s->rapport_depose_le) }}@elseif ($immersion)facultatif, non déposé@elseif ($s->date_fin)attendu au plus tard le {{ date_fr($s->limiteRapport()) }} ({{ Stage::delaiRapport() }} jours après la fin)@else — @endif</dd>
                    <dt>Attestation</dt><dd>{{ $s->attestation_reference ? $s->attestation_reference.', délivrée le '.date_fr($s->attestation_le) : 'non délivrée' }}</dd>
                @endif
                @if ($s->observations)<dt>Observations</dt><dd class="whitespace-pre-line">{{ $s->observations }}</dd>@endif
            </dl>
        </x-carte>
    </div>

    <x-carte titre="Structures d'accueil" sans-marge class="mb-5">
        @if ($s->affectations->isEmpty())
            <x-vide message="Aucune structure d'accueil indiquée. Utilisez « Modifier » pour établir le programme du stage." />
        @else
            <div class="overflow-x-auto"><table>
                <thead><tr><th>Structure</th><th>Du</th><th>Au</th><th>Encadreur</th></tr></thead>
                <tbody>@foreach ($s->affectations as $a)
                    <tr><td>{{ $a->libelleStructure() }}</td><td class="whitespace-nowrap">{{ date_fr($a->date_debut) }}</td><td class="whitespace-nowrap">{{ date_fr($a->date_fin) }}</td><td>{{ $a->encadreur ?? '—' }}</td></tr>
                @endforeach</tbody>
            </table></div>
        @endif
    </x-carte>

    @if ($e)
        <x-carte titre="Évaluation du stagiaire" class="mb-5">
            <div class="grid gap-3 sm:grid-cols-4 mb-4">
                @foreach (E::PARTIES as $p => [$titre])<x-kpi :libelle="$titre" :valeur="E::format($e->sousTotal($p)).' / 20'" />@endforeach
                <x-kpi libelle="Total" :valeur="E::format($e->total()).' / 60'" :detail="liste_choix('stage_appreciations')[$e->appreciation] ?? ''" />
            </div>
            <dl class="dl-grille">
                @if ($e->encadreur)<dt>Encadreur</dt><dd>{{ $e->encadreur }}</dd>@endif
                @if ($e->points_forts)<dt>Points forts</dt><dd class="whitespace-pre-line">{{ $e->points_forts }}</dd>@endif
                @if ($e->points_ameliorer)<dt>À améliorer</dt><dd class="whitespace-pre-line">{{ $e->points_ameliorer }}</dd>@endif
                @if ($e->avis_global)<dt>Avis global</dt><dd class="whitespace-pre-line">{{ $e->avis_global }}</dd>@endif
                <dt>Saisie</dt><dd>{{ $e->date_evaluation ? 'fiche du '.date_fr($e->date_evaluation).', ' : '' }}reportée le {{ date_fr($e->updated_at) }}{{ $e->saisiePar ? ' par '.$e->saisiePar->name : '' }}</dd>
            </dl>
        </x-carte>
    @endif

    <x-documents :objet="$s" type="stage" :documents="$s->documents" :categories="$categoriesDoc" :peut-deposer="true" />
</x-layout>
