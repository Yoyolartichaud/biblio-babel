<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Essayer l'API · {{ \App\Models\Bibliotheque::where('est_locale', true)->value('nom') ?? 'Bibliothèque de Babel' }}</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/swagger-ui-dist@5.17.14/swagger-ui.css">
    <style>
        body { margin: 0; background: #fafafa; }
        .aide { font-family: system-ui, sans-serif; max-width: 1460px; margin: 0 auto; padding: 12px 20px; font-size: 14px; color: #3b4151; }
        .aide code { background: #eee; padding: 1px 4px; border-radius: 3px; }
    </style>
</head>
<body>
    <div class="aide">
        <strong>Mode d'emploi.</strong>
        Ouvrez une route, cliquez sur <em>Try it out</em>, puis <em>Execute</em>.
        Pour les routes « membre » : faites <code>POST /app/auth/inscription</code> (ou <code>/connexion</code>),
        copiez le <code>jeton</code> reçu, puis cliquez sur <em>Authorize</em> (cadenas) et collez-le dans <em>jetonMembre</em>.
    </div>
    <div id="swagger"></div>

    <script src="https://cdn.jsdelivr.net/npm/swagger-ui-dist@5.17.14/swagger-ui-bundle.js"></script>
    <script>
        SwaggerUIBundle({
            url: '{{ url('/openapi.yaml') }}?v=' + Date.now(),
            dom_id: '#swagger',
            deepLinking: true,
            persistAuthorization: true,
            tryItOutEnabled: true,
            // Les requêtes partent vers ce serveur-ci, quelle que soit l'URL par défaut du contrat.
            requestInterceptor: (req) => {
                req.url = req.url.replace(/^https?:\/\/[^/]+\/api\/v1/, window.location.origin + '/api/v1');
                req.headers['ngrok-skip-browser-warning'] = '1';
                return req;
            },
        });
    </script>
</body>
</html>
