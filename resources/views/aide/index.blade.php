{{-- Aide (14/12/2026) : liste des guides, pour les comptes qui en voient plusieurs (RH, Administrateur). --}}
<x-layout titre="Aide">
    <x-entete titre="Aide" sous-titre="Guides d'utilisation de l'application, un par profil. Ils peuvent être imprimés pour être remis aux utilisateurs." />

    @if ($guides)
        <div class="grid gap-4 md:grid-cols-2">
            @foreach ($guides as $cle => $titre)
                <a href="{{ route('aide.show', $cle) }}" class="carte p-5 flex items-start gap-3 no-underline hover:border-inps">
                    <x-icone nom="aide" class="h-6 w-6 text-inps mt-0.5" />
                    <span>
                        <span class="block font-semibold text-encre">{{ $titre }}</span>
                        @if (in_array($cle, $siens, true))<span class="mt-1 inline-block"><x-badge texte="Votre profil" couleur="bleu" /></span>@endif
                    </span>
                </a>
            @endforeach
        </div>
    @else
        <x-carte><x-vide message="Pour toute question, adressez-vous au service informatique." /></x-carte>
    @endif
</x-layout>
