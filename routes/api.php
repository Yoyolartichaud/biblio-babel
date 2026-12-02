<?php

use App\Http\Controllers\Api\App;
use App\Http\Controllers\Api\ReseauController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Le contrat d'API (openapi.yaml, version 1.1.0) : toutes les routes sous /api/v1.
|--------------------------------------------------------------------------
| Pas de ->where() sur {adresse} : une adresse mal écrite doit arriver jusqu'au
| contrôleur pour recevoir une erreur du contrat (« Pièges de Laravel »).
*/

Route::prefix('v1')->group(function () {

    // ---------------------------------------------------------------- Porte réseau (8 routes)
    Route::middleware('throttle:reseau')->controller(ReseauController::class)->group(function () {
        Route::get('identite', 'identite');                      // B6
        Route::get('pages/{adresse}', 'page');                   // B1
        Route::post('lectures', 'lectures');                     // B1
        Route::post('recherches', 'recherches');                 // B2
        Route::get('collections', 'collections');                // B3
        Route::get('collections/{id}', 'collection');            // B3
        Route::get('pages-populaires', 'pagesPopulaires');       // B4
        Route::get('textes-bannis', 'textesBannis');             // B5, A6 (jeton réseau)
    });

    // ---------------------------------------------------------------- Porte application (47 routes)
    Route::prefix('app')->middleware(['throttle:application', 'membre.optionnel'])->group(function () {

        // Bibliothèque et réseau (V13, V20, V21, A8, A9)
        Route::get('infos', [App\BibliothequeController::class, 'infos']);
        Route::get('bibliotheques', [App\BibliothequeController::class, 'index']);
        Route::get('bibliotheques/{identifiant}/collections', [App\BibliothequeController::class, 'collections']);
        Route::get('bibliotheques/{identifiant}/collections/{id}', [App\BibliothequeController::class, 'collection']);
        Route::get('bibliotheques/{identifiant}/pages-populaires', [App\BibliothequeController::class, 'pagesPopulaires']);

        // Comptes (V19, M1)
        Route::post('auth/inscription', [App\CompteController::class, 'inscription']);
        Route::post('auth/connexion', [App\CompteController::class, 'connexion']);

        // Lecture (V1, V9, V14, V16, M13) — /app/hasard avant les routes {adresse}
        Route::get('hasard', [App\LectureController::class, 'hasard']);
        Route::get('pages/{adresse}', [App\LectureController::class, 'page']);

        // Recherche (V4–V6, V15)
        Route::post('recherches', [App\RechercheController::class, 'locale']);
        Route::post('recherches-reseau', [App\RechercheController::class, 'lancerReseau']);
        Route::get('recherches-reseau/{identifiant}', [App\RechercheController::class, 'etatReseau']);

        // Liens courts (V11, V12) et signalements (V17), ouverts aux visiteurs
        Route::post('liens-courts', [App\LienCourtController::class, 'store']);
        Route::get('liens-courts/{slug}', [App\LienCourtController::class, 'show']);
        Route::post('signalements', [App\SignalementController::class, 'store']);

        // Membre connecté (jeton Sanctum)
        Route::middleware('membre')->group(function () {
            Route::post('auth/deconnexion', [App\CompteController::class, 'deconnexion']);
            Route::get('moi', [App\CompteController::class, 'moi']);
            Route::patch('moi', [App\CompteController::class, 'modifier']);
            Route::delete('moi', [App\CompteController::class, 'supprimer']);

            Route::put('pages/{adresse}/vote', [App\LectureController::class, 'voter']);
            Route::delete('pages/{adresse}/vote', [App\LectureController::class, 'retirerVote']);

            Route::get('moi/liens-courts', [App\LienCourtController::class, 'mes']);
            Route::delete('moi/liens-courts/{slug}', [App\LienCourtController::class, 'destroy']);

            Route::get('moi/marque-pages', [App\MarquePageController::class, 'index']);
            Route::post('moi/marque-pages', [App\MarquePageController::class, 'store']);
            Route::patch('moi/marque-pages/{id}', [App\MarquePageController::class, 'update']);
            Route::delete('moi/marque-pages/{id}', [App\MarquePageController::class, 'destroy']);

            Route::get('moi/collections', [App\CollectionController::class, 'index']);
            Route::post('moi/collections', [App\CollectionController::class, 'store']);
            Route::get('moi/collections/{id}', [App\CollectionController::class, 'show']);
            Route::patch('moi/collections/{id}', [App\CollectionController::class, 'update']);
            Route::delete('moi/collections/{id}', [App\CollectionController::class, 'destroy']);
            Route::post('moi/collections/{id}/pages', [App\CollectionController::class, 'ajouterPage']);
            Route::put('moi/collections/{id}/pages', [App\CollectionController::class, 'ordonner']);
            Route::delete('moi/collections/{id}/pages/{position}', [App\CollectionController::class, 'retirerPage']);

            Route::get('moi/annotations', [App\AnnotationController::class, 'index']);
            Route::post('moi/annotations', [App\AnnotationController::class, 'store']);
            Route::patch('moi/annotations/{id}', [App\AnnotationController::class, 'update']);
            Route::delete('moi/annotations/{id}', [App\AnnotationController::class, 'destroy']);

            Route::get('moi/signalements', [App\SignalementController::class, 'mes']);

            Route::get('moi/recherches', [App\HistoriqueController::class, 'recherches']);
            Route::delete('moi/recherches', [App\HistoriqueController::class, 'viderRecherches']);
            Route::delete('moi/recherches/{id}', [App\HistoriqueController::class, 'supprimerRecherche']);
            Route::get('moi/votes', [App\HistoriqueController::class, 'votes']);
            Route::get('moi/export', [App\HistoriqueController::class, 'export']);
            Route::post('moi/import', [App\HistoriqueController::class, 'import']);
            Route::get('moi/import', [App\HistoriqueController::class, 'etatImport']);
        });
    });
});
