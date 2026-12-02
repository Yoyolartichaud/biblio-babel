<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Livrable 3 : les tables de la bibliothèque. Aucune ne contient de page :
 * le moteur recalcule le texte à partir de l'adresse.
 */
return new class extends Migration
{
    public function up(): void
    {
        // BIBLIOTHEQUE : la nôtre (est_locale) et les pairs. Identifiant stable, URL qui change.
        Schema::create('bibliotheques', function (Blueprint $table) {
            $table->id();
            $table->string('identifiant', 40)->unique();
            $table->string('nom');
            $table->text('description')->nullable();
            $table->string('url_actuelle')->nullable();
            $table->boolean('est_locale')->default(false);
            $table->string('etat', 12)->default('inconnu'); // en_ligne | hors_ligne | inconnu
            $table->unsignedInteger('echecs_consecutifs')->default(0);
            $table->timestamp('dernier_contact_le')->nullable();
            $table->timestamp('vue_annuaire_le')->nullable();
            $table->string('empreinte_cle', 64)->nullable();
            $table->timestamp('cle_changee_le')->nullable();
            $table->string('application_web')->nullable();
        });

        // TEXTE_BANNI : le texte lui-même, normalisé (règles 16 à 18).
        Schema::create('textes_bannis', function (Blueprint $table) {
            $table->id();
            $table->string('texte', 3200);
            $table->string('empreinte', 64)->unique(); // SHA-256 du texte : évite les doublons
            $table->text('motif')->nullable();
            $table->foreignId('origine_id')->constrained('bibliotheques');
            $table->string('statut', 10); // propose | applique | rejete
            $table->timestamp('decide_le')->nullable();
            $table->timestamp('cree_le')->useCurrent();
        });

        // ADRESSE : une adresse n'est enregistrée qu'une fois (règle 2). page nulle = livre entier.
        Schema::create('adresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bibliotheque_id')->constrained('bibliotheques');
            $table->text('hexagone'); // jusqu'à 3 004 caractères : pas d'index dessus
            $table->unsignedTinyInteger('mur');
            $table->unsignedTinyInteger('etagere');
            $table->unsignedTinyInteger('volume');
            $table->unsignedSmallInteger('page')->nullable();
            $table->string('empreinte', 64);      // SHA-256 de l'adresse
            $table->string('empreinte_livre', 64)->index();
            $table->foreignId('texte_banni_id')->nullable()->constrained('textes_bannis')->nullOnDelete();
            $table->timestamp('cree_le')->useCurrent();
            $table->unique(['bibliotheque_id', 'empreinte']);
        });

        Schema::create('marque_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('utilisateur_id')->constrained('utilisateurs')->cascadeOnDelete();
            $table->foreignId('adresse_id')->constrained('adresses');
            $table->string('titre', 100)->nullable();
            $table->boolean('a_convertir')->default(false); // adresse importée pas encore retrouvée ici (M12)
            $table->timestamp('cree_le')->useCurrent();
            $table->unique(['utilisateur_id', 'adresse_id']); // règle 7
        });

        Schema::create('collections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('utilisateur_id')->constrained('utilisateurs')->cascadeOnDelete();
            $table->string('nom', 100);
            $table->text('description')->nullable();
            $table->boolean('est_publique')->default(false);
            $table->timestamp('masque_le')->nullable();
            $table->timestamp('cree_le')->useCurrent();
            $table->timestamp('maj_le')->useCurrent();
        });

        // Règle 8 : clé (collection_id, position), une même page peut revenir deux fois.
        Schema::create('collection_pages', function (Blueprint $table) {
            $table->foreignId('collection_id')->constrained('collections')->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->foreignId('adresse_id')->constrained('adresses');
            $table->boolean('a_convertir')->default(false);
            $table->primary(['collection_id', 'position']);
        });

        Schema::create('annotations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('utilisateur_id')->constrained('utilisateurs')->cascadeOnDelete();
            $table->foreignId('adresse_id')->constrained('adresses');
            $table->string('contenu', 2000); // règle 9 : au plus 2 000 caractères
            $table->boolean('est_publique')->default(false);
            $table->boolean('a_convertir')->default(false);
            $table->timestamp('masque_le')->nullable();
            $table->timestamp('cree_le')->useCurrent();
            $table->timestamp('maj_le')->useCurrent();
        });

        Schema::create('votes', function (Blueprint $table) {
            $table->foreignId('utilisateur_id')->constrained('utilisateurs')->cascadeOnDelete();
            $table->foreignId('adresse_id')->constrained('adresses');
            $table->tinyInteger('valeur'); // +1 ou −1
            $table->timestamp('cree_le')->useCurrent();
            $table->primary(['utilisateur_id', 'adresse_id']); // règle 10
        });

        // Règle 11 : exactement une cible (adresse ou collection) ; sans compte, il expire.
        Schema::create('liens_courts', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 8)->unique();
            $table->foreignId('utilisateur_id')->nullable()->constrained('utilisateurs')->cascadeOnDelete();
            $table->foreignId('collection_id')->nullable()->constrained('collections')->cascadeOnDelete();
            $table->foreignId('adresse_id')->nullable()->constrained('adresses');
            $table->string('passage', 3200)->nullable();
            $table->unsignedInteger('visites')->default(0);
            $table->timestamp('expire_le')->nullable();
            $table->timestamp('masque_le')->nullable();
            $table->timestamp('cree_le')->useCurrent();
        });

        // Règle 13 : un signalement vise exactement un contenu publié, par une vraie clé étrangère.
        Schema::create('signalements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('annotation_id')->nullable()->constrained('annotations')->cascadeOnDelete();
            $table->foreignId('collection_id')->nullable()->constrained('collections')->cascadeOnDelete();
            $table->foreignId('lien_court_id')->nullable()->constrained('liens_courts')->cascadeOnDelete();
            $table->foreignId('auteur_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->text('motif')->nullable();
            $table->string('statut', 12)->default('en_attente'); // en_attente | traite | rejete
            $table->foreignId('traite_par_id')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->timestamp('traite_le')->nullable();
            $table->timestamp('cree_le')->useCurrent();
        });

        // Règle 12 : seulement les recherches des membres.
        Schema::create('recherches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('utilisateur_id')->constrained('utilisateurs')->cascadeOnDelete();
            $table->string('texte', 3200);
            $table->string('mode', 5);    // exact | bruit
            $table->string('portee', 6);  // locale | reseau
            $table->timestamp('cree_le')->useCurrent();
        });

        // Règle 21 : des compteurs par jour.
        Schema::create('activite_jours', function (Blueprint $table) {
            $table->date('jour')->primary();
            $table->unsignedInteger('pages_lues')->default(0);
            $table->unsignedInteger('recherches')->default(0);
        });

        // Règle 22 : paires clé/valeur. Ni la clé du moteur ni le jeton réseau.
        Schema::create('reglages', function (Blueprint $table) {
            $table->string('cle', 60)->primary();
            $table->text('valeur')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['reglages', 'activite_jours', 'recherches', 'signalements', 'liens_courts', 'votes',
            'annotations', 'collection_pages', 'collections', 'marque_pages', 'adresses', 'textes_bannis',
            'bibliotheques'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
