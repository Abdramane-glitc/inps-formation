<x-layout titre="Mon mot de passe">
    <x-entete :titre="$premiere ? 'Choisissez votre mot de passe' : 'Changer mon mot de passe'"
        :sous-titre="$premiere ? 'Vous vous êtes connecté avec le mot de passe provisoire : il ne servira plus. Choisissez le vôtre pour les prochaines connexions.' : null" />
    <x-carte class="max-w-lg">
        <form method="POST" action="{{ route('mot-de-passe.update') }}" class="space-y-4">
            @csrf @method('PUT')
            @unless ($premiere)
                <x-champ nom="mot_de_passe_actuel" libelle="Mot de passe actuel" type="password" :requis="true" :basculer="true" :attrs="['autocomplete' => 'current-password']" />
            @endunless
            <x-champ nom="password" libelle="Nouveau mot de passe" type="password" :requis="true" :basculer="true" :aide="'Au moins '.config('inps.securite.mot_de_passe_longueur', 8).' caractères, avec au moins une lettre et un chiffre (exemple : formation2026).'" :attrs="['autocomplete' => 'new-password']" />
            <x-champ nom="password_confirmation" libelle="Confirmation" type="password" :requis="true" :attrs="['autocomplete' => 'new-password']" />
            @unless ($premiere)<p class="text-xs text-slate-500">Vos autres sessions ouvertes seront fermées.</p>@endunless
            <button class="btn btn-primaire">Enregistrer</button>
        </form>
    </x-carte>
</x-layout>
