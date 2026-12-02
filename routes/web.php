<?php

use Illuminate\Support\Facades\Route;

/*
| Le serveur sert, hors API : le back-office Filament (/admin, A1 à A11), cette page d'accueil,
| et une documentation interactive du contrat (/docs) pour essayer l'API dans le navigateur.
| L'application web des visiteurs est l'application Angular.
*/
Route::view('/', 'accueil');

Route::view('/docs', 'docs');

// Le contrat d'API (openapi.yaml), lu par /docs, avec ce serveur-ci comme adresse par défaut.
Route::get('/openapi.yaml', fn () => response(
    str_replace('default: http://localhost:8000', 'default: '.rtrim(url('/'), '/'), file_get_contents(base_path('openapi.yaml'))),
    200,
    ['Content-Type' => 'application/yaml'],
));
