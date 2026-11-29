@php
    $soi = $u->exists && $u->id === auth()->id();
    $actuel = $u->exists ? $u->loadMissing('roles')->roles->first()?->id : null;
    $choisi = (int) old('role_id', $actuel);
@endphp
<x-layout titre="Compte utilisateur">
    <x-entete :titre="$u->exists ? $u->name : 'Nouveau compte'" :sous-titre="$u->exists ? $u->identifiant : 'Un mot de passe provisoire de 6 chiffres sera donné ; à sa première connexion, la personne choisira le sien.'">
        @if ($u->exists && app(\App\Services\SuppressionService::class)->obstacleCompte($u, auth()->user()) === null)
            <x-action-form :url="route('suppression.unique', ['comptes', $u->id])" methode="DELETE" libelle="Supprimer le compte" classe="btn btn-danger" confirmer="Supprimer définitivement ce compte jamais utilisé ?" />
        @endif
        @if ($u->exists && ! $soi)
            <x-action-form :url="route('admin.utilisateurs.reinitialiser', $u)" libelle="Nouveau mot de passe provisoire" classe="btn btn-secondaire" confirmer="Donner un nouveau mot de passe provisoire ? L'ancien mot de passe ne fonctionnera plus et les sessions de l'utilisateur seront fermées." />
            @if ($u->actif)
                <x-action-form :url="route('admin.utilisateurs.activation', $u)" libelle="Désactiver le compte" classe="btn btn-danger" :champs="['actif' => 0]" confirmer="Désactiver ce compte ? L'utilisateur sera déconnecté immédiatement." />
            @else
                <x-action-form :url="route('admin.utilisateurs.activation', $u)" libelle="Réactiver" classe="btn btn-secondaire" :champs="['actif' => 1]" />
            @endif
        @endif
    </x-entete>
    @if ($u->exists && ! $soi && $u->aCodeValide() && ! session('mot_de_passe_temporaire'))
        <div class="message message-info mb-5"><x-icone nom="cle" class="h-5 w-5 flex-none" /><div>
            Mot de passe provisoire pas encore utilisé : <code class="font-mono text-base font-semibold">{{ $u->code_activation_affiche }}</code>, valable jusqu'au {{ date_fr($u->code_activation_expire_le) }}.</div></div>
    @endif
    @if ($u->exists && \App\Support\Roles::estAgent($u))
        <x-carte titre="Compte d'agent">
            <p class="text-sm">Ce compte permet à l'agent de consulter ses formations, ses convocations et ses attestations. Il se connecte avec son matricule
                @if ($u->agent)(<strong>{{ $u->agent->matricule }}</strong>)@endif. Un nouveau mot de passe se donne depuis
                <a href="{{ route('agents.acces') }}">Personnel › Accès des agents</a>@if ($u->agent) ou <a href="{{ route('agents.show', $u->agent) }}">la fiche de l'agent</a>@endif.</p>
            <p class="text-sm mt-2">Dernière connexion : {{ $u->derniere_connexion_le ? date_fr($u->derniere_connexion_le, true) : 'jamais' }}.</p>
        </x-carte>
    @else
    <form method="POST" action="{{ $u->exists ? route('admin.utilisateurs.update', $u) : route('admin.utilisateurs.store') }}" class="space-y-5">
        @csrf @if ($u->exists) @method('PUT') @endif
        <x-carte titre="Identité">
            <div class="grille-form">
                <x-champ nom="name" libelle="Nom complet" :valeur="$u->name" :requis="true" />
                <x-champ nom="email" libelle="E-mail (identifiant de connexion)" type="email" :valeur="$u->email" :requis="true" />
            </div>
        </x-carte>
        <x-carte titre="Rôle">
            @if ($soi)<p class="mb-3 text-sm text-alerte">Vous ne pouvez pas modifier votre propre rôle.</p>@endif
            <fieldset class="grid gap-3 md:grid-cols-2" @disabled($soi)>
                <legend class="sr-only">Rôle du compte (un seul)</legend>
                @foreach ($roles as $role)
                    <label class="font-normal flex gap-3 items-start p-3 rounded border border-filet has-[:checked]:border-primaire has-[:checked]:bg-primaire-clair">
                        <input type="radio" name="role_id" value="{{ $role->id }}" @checked($choisi === $role->id) class="mt-1">
                        <span><span class="font-semibold">{{ $role->nom }}</span><span class="block text-sm text-encre-2">{{ $role->description }}</span>
                            <span class="block text-xs text-encre-3">{{ $role->code === \App\Support\Roles::DSI ? 'Tous les droits' : $role->permissions_count.' droit(s)' }}</span></span>
                    </label>
                @endforeach
            </fieldset>
            @if ($soi)<input type="hidden" name="role_id" value="{{ $choisi }}">@endif
            @error('role_id')<p class="erreur-champ"><x-icone nom="erreur" class="h-3.5 w-3.5 mt-0.5" />{{ $message }}</p>@enderror
            <p class="aide mt-2">Les droits de chaque rôle se règlent dans <a href="{{ route('admin.roles.index') }}">Rôles et droits</a>.</p>
            <div class="mt-4 max-w-3xl">
                <x-choix-service id="compte" nom-direction="direction_id" :valeur-service="$u->service_id" :valeur-direction="$u->direction_id"
                    option-vide="— Toute la direction —" option-direction-vide="— Aucune —"
                    aide="Choisissez d'abord la direction, puis un service. Laissez « Toute la direction » pour un directeur : il verra tous les services de sa direction. Au moins la direction est obligatoire pour un rôle qui voit « son service » (Responsable de structure)." />
            </div>
            <p class="aide mt-3">Toute modification est enregistrée dans le journal d'audit.</p>
        </x-carte>
        <div class="flex gap-2"><button class="btn btn-primaire">Enregistrer</button><a class="btn btn-secondaire" href="{{ route('admin.utilisateurs.index') }}">Retour</a></div>
    </form>
    @endif
</x-layout>
