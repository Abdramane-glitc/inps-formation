{{--
    Pages d'erreur en français (30/11/2026), à la place des pages anglaises de Laravel (« Too Many Requests »…).
    Volontairement autonomes : ni base de données ni fichiers compilés, pour s'afficher même quand le serveur va mal.
    Le style en ligne est permis par la CSP (style-src 'unsafe-inline').
--}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $titre }} — INPS Formation</title>
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; background: #021B36; color: #fff;
               font-family: Inter, "Segoe UI", system-ui, -apple-system, sans-serif; padding: 24px; box-sizing: border-box; }
        .carte { max-width: 520px; }
        .code { font-size: 14px; font-weight: 600; letter-spacing: .08em; color: #8FB3E0; text-transform: uppercase; }
        h1 { font-size: 30px; line-height: 1.15; margin: 10px 0 14px; font-weight: 600; }
        p { font-size: 16px; line-height: 1.55; color: #D5E2F2; margin: 0 0 12px; }
        a.bouton { display: inline-block; margin-top: 14px; background: #064CFA; color: #fff; text-decoration: none; font-weight: 600;
                   padding: 11px 20px; border-radius: 8px; }
        a.bouton:hover { background: #0A3FC4; }
    </style>
</head>
<body>
    <main class="carte">
        <div class="code">Erreur {{ $code }}</div>
        <h1>{{ $titre }}</h1>
        @foreach ((array) $textes as $t)<p>{{ $t }}</p>@endforeach
        <a class="bouton" href="{{ $lien ?? url('/') }}">{{ $libelleLien ?? 'Retour à l\'accueil' }}</a>
    </main>
</body>
</html>
