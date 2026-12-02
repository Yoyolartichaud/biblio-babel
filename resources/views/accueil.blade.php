<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ \App\Models\Bibliotheque::where('est_locale', true)->value('nom') ?? 'Bibliothèque de Babel' }}</title>
    <style>
        body { font-family: Georgia, serif; max-width: 40rem; margin: 4rem auto; padding: 0 1rem; color: #292524; background: #fafaf9; }
        code { background: #f5f5f4; padding: .1rem .3rem; border-radius: .2rem; }
        a { color: #92400e; }
    </style>
</head>
<body>
    <h1>{{ \App\Models\Bibliotheque::where('est_locale', true)->value('nom') ?? 'Bibliothèque de Babel' }}</h1>
    <p>Serveur d'une bibliothèque du réseau de Babel (contrat d'API {{ config('bibliotheque.contrat') }}).</p>
    <ul>
        <li>Porte réseau : <a href="{{ url('/api/v1/identite') }}"><code>/api/v1/identite</code></a></li>
        <li>Porte application : <code>/api/v1/app/…</code> (application web Angular)</li>
        <li>Back-office : <a href="{{ url('/admin') }}"><code>/admin</code></a></li>
    </ul>
</body>
</html>
