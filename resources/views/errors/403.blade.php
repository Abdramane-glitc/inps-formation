@php $precision = isset($exception) ? trim((string) $exception->getMessage()) : ''; @endphp
@include('errors.gabarit', ['code' => 403, 'titre' => 'Accès non autorisé',
    'textes' => [$precision !== '' && $precision !== 'This action is unauthorized.' ? $precision : 'Votre compte ne permet pas d\'ouvrir cette page.',
        'Si vous pensez que c\'est une erreur, adressez-vous au service informatique.']])
