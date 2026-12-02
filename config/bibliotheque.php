<?php

return [

    /*
    | Identité de notre bibliothèque dans le réseau, remise par la plateforme (annuaire).
    | L'identifiant est stable ; le nom et la description se modifient dans le back-office.
    */
    'identifiant' => env('BIBLIOTHEQUE_IDENTIFIANT', 'ma-bibliotheque'),
    'nom' => env('BIBLIOTHEQUE_NOM', 'Ma bibliothèque de Babel'),

    // Version du contrat d'API respectée (openapi.yaml, info.version).
    'contrat' => '1.1.0',

    // Adresse publique de l'application web Angular, si elle est en ligne (sinon null).
    'application_web' => env('BABEL_APPLICATION_WEB') ?: null,

    /*
    | Plateforme du réseau. Le secret d'annonce ne sert qu'auprès de l'annuaire ; le jeton
    | réseau ne sert qu'à GET /textes-bannis. Ni l'un ni l'autre ne va en base ni dans git.
    */
    'annuaire' => [
        'url' => env('BABEL_ANNUAIRE', 'https://web-mmi2.iutbeziers.fr/~damien.marill/babel'),
        'secret' => env('BABEL_SECRET_ANNONCE'),
    ],
    'jeton_reseau' => env('BABEL_JETON_RESEAU'),

    // Un pair a 2 secondes pour répondre (règle commune 5, x-babel-delai-max-ms).
    'delai_pair_ms' => 2000,

    // Au 3e échec de suite, un pair passe hors ligne (livrable 4, choix 8).
    'echecs_avant_hors_ligne' => 3,

    // Durée maximale d'un lien court créé sans compte (limites.duree_lien_visiteur_jours).
    'duree_lien_visiteur_jours' => 30,

    // L'état d'une recherche réseau reste lisible au moins 10 minutes.
    'duree_etat_recherche_minutes' => 15,
];
