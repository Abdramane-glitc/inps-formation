@php
    $verrouille = $role->exists && \App\Support\Roles::estVerrouille($role);
    $coches = collect(old('droits', $coches->all()));
@endphp
<x-layout :titre="$role->exists ? 'Rôle '.$role->nom : 'Nouveau rôle'">
    <x-entete :titre="$role->exists ? $role->nom : 'Nouveau rôle'"
        :sous-titre="$role->exists ? ($nbComptes.' compte(s) ont ce rôle : ils recevront aussitôt les droits cochés.') : 'Donnez un nom au rôle, puis cochez ce que les personnes qui l\'auront pourront faire.'" />
    @if ($verrouille)
        <div class="message message-info"><x-icone nom="info" class="h-5 w-5 flex-none" /><div>Ce rôle ne se modifie pas.</div></div>
    @else
    <form method="POST" action="{{ $role->exists ? route('admin.roles.update', $role) : route('admin.roles.store') }}" class="space-y-5">
        @csrf @if ($role->exists) @method('PUT') @endif
        <x-carte titre="Le rôle">
            <div class="grille-form">
                <x-champ nom="nom" libelle="Nom du rôle" :valeur="$role->nom" :requis="true" aide="Exemple : Assistante RH, Directeur, Auditeur…" />
                <x-champ nom="description" libelle="Description (facultatif)" :valeur="$role->description" aide="Ce que fait ce rôle, en une phrase." />
            </div>
        </x-carte>
        <x-carte titre="Droits du rôle">
            <p class="aide mb-3">Les droits « de son service » ne montrent que le service de la personne : un compte avec ce rôle devra alors avoir un service.
                La gestion des comptes et des rôles reste réservée à l'administrateur.</p>
            <div class="grid gap-5 md:grid-cols-2 lg:grid-cols-3">
                @foreach ($droits as $module => $liste)
                    <fieldset>
                        <legend class="font-semibold text-encre-2 text-sm mb-1">{{ $module }}</legend>
                        @foreach ($liste as $code => $libelle)
                            <label class="font-normal flex gap-2 items-start text-sm"><input type="checkbox" name="droits[]" value="{{ $code }}" @checked($coches->contains($code)) class="mt-1"> <span>{{ $libelle }}</span></label>
                        @endforeach
                    </fieldset>
                @endforeach
            </div>
            @error('droits.*')<p class="erreur-champ"><x-icone nom="erreur" class="h-3.5 w-3.5 mt-0.5" />{{ $message }}</p>@enderror
            <p class="aide mt-3">Toute modification est enregistrée dans le journal d'audit.</p>
        </x-carte>
        <div class="flex gap-2"><button class="btn btn-primaire">Enregistrer</button><a class="btn btn-secondaire" href="{{ route('admin.roles.index') }}">Retour</a></div>
    </form>
    @endif
</x-layout>
