<?php

use App\Jobs\ConvertirAdressesImportees;
use App\Models\Annotation;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\MarquePage;
use App\Models\Utilisateur;
use App\Services\Moderation;
use App\Services\Reseau;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schedule;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/*
| Le premier administrateur est créé à l'installation, hors interface (livrable 1, Administrateur).
| Les suivants sont promus depuis le back-office (A3).
*/
Artisan::command('babel:admin', function () {
    $pseudo = text('Pseudo', required: true, validate: fn ($v) => mb_strlen($v) > 30 ? '30 caractères au plus.'
        : (Utilisateur::where('pseudo', $v)->exists() ? 'Pseudo déjà pris.' : null));
    $email = text('Email', required: true, validate: fn ($v) => ! filter_var($v, FILTER_VALIDATE_EMAIL) ? 'Email invalide.'
        : (Utilisateur::where('email', $v)->exists() ? 'Email déjà utilisé.' : null));
    $motDePasse = password('Mot de passe (8 caractères au moins)', required: true, validate: fn ($v) => strlen($v) < 8 ? 'Trop court.' : null);

    Utilisateur::create(['pseudo' => $pseudo, 'email' => $email, 'mot_de_passe_hache' => Hash::make($motDePasse), 'role' => 'admin']);

    $this->info("Administrateur « {$pseudo} » créé. Back-office : ".url('/admin'));
})->purpose('Créer le premier administrateur de la bibliothèque');

/*
| Tâches de fond du réseau (« php artisan schedule:work » en développement, lancé par « composer run dev »).
*/
Artisan::command('babel:annuaire', function (Reseau $reseau) {
    $n = $reseau->annoncer();
    $n === null
        ? $this->warn('Annonce impossible : BABEL_SECRET_ANNONCE vide, annuaire injoignable ou annonce refusée (voir les journaux).')
        : $this->info("Annonce faite, {$n} pair(s) connu(s).");
})->purpose("S'annoncer à l'annuaire (POST /api/v1/annonce) et récupérer la liste des pairs");

Artisan::command('babel:controler-pairs', function (Reseau $reseau) {
    $reseau->controlerPairs();
    $this->info('Pairs contrôlés.');
})->purpose('Contrôler identité et empreinte de clé de chaque pair (A9)');

Artisan::command('babel:relever-bannis', function (Reseau $reseau) {
    $this->info($reseau->releverTextesBannis().' nouveau(x) texte(s) proposé(s).');
})->purpose('Relever les textes bannis des pairs avec le jeton réseau (B5, A7)');

Artisan::command('babel:revoir-publications', function (Moderation $moderation) {
    $this->info($moderation->revoirPublications().' adresse(s) marquée(s).');
})->purpose('Relire les pages publiées et marquer celles qui contiennent un texte banni (livrable 3, étape 2)');

Artisan::command('babel:convertir-imports', function () {
    $ids = MarquePage::where('a_convertir', true)->pluck('utilisateur_id')
        ->merge(Annotation::where('a_convertir', true)->pluck('utilisateur_id'))
        ->merge(Collection::whereIn('id', CollectionPage::where('a_convertir', true)->select('collection_id'))->pluck('utilisateur_id'))
        ->unique();
    $ids->each(fn ($id) => ConvertirAdressesImportees::dispatch($id));
    $this->info($ids->count().' compte(s) à convertir.');
})->purpose('Retenter la conversion des adresses importées (M12)');

Schedule::command('babel:annuaire')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('babel:controler-pairs')->everyMinute()->withoutOverlapping();
Schedule::command('babel:relever-bannis')->everyTenMinutes()->withoutOverlapping();
Schedule::command('babel:revoir-publications')->hourly()->withoutOverlapping();
Schedule::command('babel:convertir-imports')->everyThirtyMinutes()->withoutOverlapping();
