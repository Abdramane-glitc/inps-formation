@php use App\Support\Roles; @endphp
<x-layout titre="Rôles et droits">
    <x-entete titre="Rôles et droits" sous-titre="Les droits se donnent aux rôles, et chaque compte a un seul rôle. Modifier un rôle change aussitôt les droits de tous les comptes qui l'ont.">
        <a class="btn btn-primaire" href="{{ route('admin.roles.create') }}">Nouveau rôle</a>
    </x-entete>

    <x-carte titre="Les rôles ({{ $roles->count() }})" sans-marge>
        <div class="overflow-x-auto"><table>
            <thead><tr><th>Rôle</th><th>Description</th><th class="text-right">Droits</th><th class="text-right">Comptes actifs</th><th></th></tr></thead>
            <tbody>@foreach ($roles as $role)
                <tr>
                    <td class="font-semibold">{{ $role->nom }}@if (Roles::estVerrouille($role))<span class="block text-xs font-normal text-encre-3">Ne se modifie pas</span>@endif</td>
                    <td class="text-sm">{{ $role->description }}</td>
                    <td class="text-right">{{ $role->code === Roles::DSI ? 'Tous' : $role->permissions->count() }}</td>
                    <td class="text-right">@if ($role->code === Roles::AGENT)<a href="{{ route('agents.acces') }}">{{ $role->actifs_count }}</a>@else<a href="{{ route('admin.utilisateurs.index', ['role' => $role->code]) }}">{{ $role->actifs_count }}</a>@endif</td>
                    <td class="text-right whitespace-nowrap">
                        @unless (Roles::estVerrouille($role))
                            <a class="btn btn-secondaire btn-petit" href="{{ route('admin.roles.edit', $role) }}">Modifier</a>
                            @if ($role->users_count === 0)
                                <x-action-form :url="route('admin.roles.destroy', $role)" methode="DELETE" libelle="Supprimer" classe="btn btn-danger btn-petit" :confirmer="'Supprimer le rôle « '.$role->nom.' » ?'" />
                            @endif
                        @endunless
                    </td>
                </tr>
            @endforeach</tbody>
        </table></div>
    </x-carte>

    @php $tableau = $roles->where('code', '!=', Roles::AGENT); @endphp
    <x-carte titre="Qui peut faire quoi" sans-marge class="mt-5">
        <div class="overflow-x-auto"><table>
            <thead><tr><th>Droit</th>@foreach ($tableau as $role)<th class="text-center w-32">{{ $role->nom }}</th>@endforeach</tr></thead>
            <tbody>@foreach ($permissions as $module => $liste)
                <tr class="bg-fond"><th colspan="{{ 1 + $tableau->count() }}" class="text-left text-sm font-semibold">{{ $module }}</th></tr>
                @foreach ($liste as $perm)
                    <tr><td>{{ $perm->libelle }}</td>
                        @foreach ($tableau as $role)
                            <td class="text-center">@if ($role->permissions->contains('code', $perm->code))<span class="text-ok font-semibold" aria-label="Oui">✓</span>@else<span class="text-encre-3" aria-label="Non">—</span>@endif</td>
                        @endforeach
                    </tr>
                @endforeach
            @endforeach</tbody>
        </table></div>
    </x-carte>
</x-layout>
