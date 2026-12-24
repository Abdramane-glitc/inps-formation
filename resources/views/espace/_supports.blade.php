{{-- 24/12/2026 : supports de la formation, pris dans la bibliothèque (documents publiés seulement). Attend $action. --}}
@if ($action->ressources->isNotEmpty())
    <div class="mt-1.5 flex flex-wrap gap-x-3 gap-y-1 text-sm">
        @foreach ($action->ressources as $res)
            <a href="{{ route('bibliotheque.show', $res) }}" class="inline-flex items-center gap-1"><x-icone nom="bibliotheque" class="h-3.5 w-3.5" /> {{ $res->titre }}</a>
        @endforeach
    </div>
@endif
