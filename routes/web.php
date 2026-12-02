<?php

use Illuminate\Support\Facades\Route;

/*
| Le serveur sert deux choses hors API : le back-office Filament (/admin, A1 à A11)
| et cette page d'accueil. L'application web des visiteurs est l'application Angular.
*/
Route::view('/', 'accueil');
