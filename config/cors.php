<?php

/*
| CORS : l'application Angular (localhost:4200) n'a pas la même origine que ce serveur.
| Toutes les origines sont acceptées sur /api/* : le contrat veut qu'une application Angular
| écrite contre lui fonctionne avec n'importe quelle bibliothèque, et l'authentification passe
| par un jeton dans l'en-tête Authorization (jamais par cookie), donc pas de credentials.
*/
return [
    'paths' => ['api/*'],
    'allowed_methods' => ['*'],
    'allowed_origins' => ['*'],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    // Lisibles par le navigateur : le délai d'un 429, le nom du fichier d'export.
    'exposed_headers' => ['Retry-After', 'Content-Disposition'],
    'max_age' => 3600,
    'supports_credentials' => false,
];
