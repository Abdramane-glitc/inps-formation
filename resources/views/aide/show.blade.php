{{-- Aide (14/12/2026) : un guide d'utilisation, écrit dans resources/guides/{{ $cle }}.md. --}}
<x-layout :titre="$titre">
    <x-entete :titre="$titre" sous-titre="Comment utiliser l'application, étape par étape.">
        @if ($autres)<a class="btn btn-secondaire" href="{{ route('aide.index') }}">Tous les guides</a>@endif
        <button type="button" class="btn btn-secondaire" data-imprimer>Imprimer / PDF</button>
    </x-entete>

    <div class="grid gap-6 lg:grid-cols-[15rem_1fr] items-start">
        @if ($sommaire)
            <nav class="carte p-4 lg:sticky lg:top-20 no-print" aria-label="Sommaire du guide">
                <p class="titre-menu mb-2">Sommaire</p>
                <ol class="space-y-1.5 text-sm">
                    @foreach ($sommaire as $id => $intitule)
                        <li><a href="#{{ $id }}">{{ $intitule }}</a></li>
                    @endforeach
                </ol>
            </nav>
        @endif
        <article class="carte guide p-5 md:p-8 {{ $sommaire ? '' : 'lg:col-span-2' }}">
            {!! $contenu !!}
        </article>
    </div>
</x-layout>
