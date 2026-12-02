<?php

namespace Database\Seeders;

use App\Babel\Adresse;
use App\Models\AdresseEnregistree;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\Reglage;
use App\Models\Utilisateur;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Installation : la ligne locale de BIBLIOTHEQUE, les réglages par défaut, et une collection
 * publique de démonstration (le testeur de conformité en exige au moins une).
 * Le premier administrateur se crée hors interface : php artisan babel:admin
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $locale = Bibliotheque::updateOrCreate(
            ['est_locale' => true],
            [
                'identifiant' => config('bibliotheque.identifiant'),
                'nom' => config('bibliotheque.nom'),
                'url_actuelle' => config('app.url'),
                'etat' => 'en_ligne',
            ],
        );

        Reglage::firstOrCreate(['cle' => Reglage::INSCRIPTIONS], ['valeur' => '1']);
        Reglage::firstOrCreate(['cle' => Reglage::QUOTA_API], ['valeur' => '60']);

        // Quelques membres fabriqués (factories), avec une collection publique et une annotation publique.
        if (! app()->environment(['production', 'testing']) && Utilisateur::count() === 0) {
            Utilisateur::factory(3)->create()->each(function (Utilisateur $membre) {
                Collection::factory()->for($membre)->publique()->avecPages(3)->create();
                Annotation::factory()->for($membre)->publique()->create();
            });
        }

        // Un compte de démonstration (mot de passe aléatoire, jamais affiché) et sa collection publique.
        $demo = Utilisateur::firstOrCreate(
            ['email' => 'demo@babel.invalid'],
            ['pseudo' => 'demo', 'mot_de_passe_hache' => Hash::make(Str::random(40)), 'role' => 'membre'],
        );
        if (! $demo->collections()->exists()) {
            $collection = Collection::create([
                'utilisateur_id' => $demo->id,
                'nom' => 'Les premières pages',
                'description' => 'Le tout début de la bibliothèque.',
                'est_publique' => true,
            ]);
            foreach (['0-w1-s1-v1:1', '0-w1-s1-v1:2'] as $i => $texte) {
                $adresse = AdresseEnregistree::pour(Adresse::depuisTexte($texte), $locale);
                CollectionPage::create(['collection_id' => $collection->id, 'position' => $i + 1, 'adresse_id' => $adresse->id]);
            }
        }
    }
}
