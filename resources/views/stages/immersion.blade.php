{{-- Immersion des agents de l'INPS (27/11/2026) : agents cochés (création, une immersion par agent) et rotation dans les structures. --}}
<x-layout titre="Immersion">
    <x-entete :titre="$s->exists ? 'Modifier l\'immersion '.$s->reference : 'Nouvelle immersion'"
              :sous-titre="$s->exists ? 'Rotation de '.$s->nom_complet.' dans les structures de l\'Institut.' : 'Cochez le ou les agents, puis indiquez une seule fois les structures où ils seront accueillis. Une immersion est créée pour chaque agent, directement programmée.'" />
    <form method="POST" action="{{ $s->exists ? route('stages.update', $s) : route('stages.store') }}" class="space-y-5">
        @csrf @if ($s->exists) @method('PUT') @endif
        <input type="hidden" name="type" value="immersion">

        <x-carte :titre="$s->exists ? 'Agent' : 'Agents en immersion'">
            @if ($s->exists)
                <dl class="dl-grille">
                    <dt>Agent</dt><dd>@if ($s->agent)<a href="{{ route('agents.show', $s->agent) }}">{{ $s->agent->nom_complet }}</a> — matricule {{ $s->agent->matricule }}@else{{ $s->nom_complet }}@endif</dd>
                </dl>
                <p class="aide mt-2">L'agent d'une immersion ne change pas : pour un autre agent, créez une nouvelle immersion.</p>
            @elseif ($nbAgents > 0)
                <x-choix-agents :liste="$agents" :choisis="$agentsChoisis" :url="route('agents.choisir')" id="agents" :erreur="$errors->has('agents')" />
                @error('agents')<p class="erreur-champ"><x-icone nom="erreur" class="h-3.5 w-3.5 mt-0.5" />{{ $message }}</p>@else<p class="aide">Cochez chaque agent : les nouvelles recrues d'une même promotion peuvent être programmées ensemble.</p>@enderror
            @else
                <div class="message message-alerte"><x-icone nom="attention" class="h-5 w-5 flex-none" /><div>Aucun agent n'est enregistré : ajoutez-les d'abord dans « Personnel ».</div></div>
            @endif
        </x-carte>

        <x-carte titre="Programme">
            <div class="space-y-6">
                <div class="grille-form">
                    <x-champ nom="date_programme" libelle="Date du programme d'immersion" type="date" :valeur="$s->date_programme" :requis="true" />
                    <x-champ class="md:col-span-2" nom="observations" libelle="Observations" type="textarea" :valeur="$s->observations" aide="Exemple : promotion de recrutement, consignes particulières." />
                </div>
                @include('stages._structures', ['titre' => 'Rotation dans les structures', 'obligatoire' => 'Au moins une structure est obligatoire.', 'qui' => 'l\'agent'])
            </div>
        </x-carte>
        <div class="flex gap-2"><button class="btn btn-primaire">{{ $s->exists ? 'Enregistrer' : 'Programmer l\'immersion' }}</button><a class="btn btn-secondaire" href="{{ $s->exists ? route('stages.show', $s) : route('stages.index') }}">Annuler</a></div>
    </form>
</x-layout>
