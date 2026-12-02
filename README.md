# Bibliothèque de Babel — serveur Laravel

Serveur d'une bibliothèque du réseau de Babel (R5.06, BUT MMI 3, IUT de Béziers).
Il respecte le **contrat d'API commun 1.1.0** (`openapi.yaml`) :

| Porte | Préfixe | Pour qui |
| --- | --- | --- |
| Porte réseau (8 routes) | `/api/v1` | les autres bibliothèques, l'annuaire, le testeur de conformité |
| Porte application (47 routes) | `/api/v1/app` | l'application web Angular (jeton Sanctum) |
| Back-office Filament | `/admin` | l'administrateur (stories A1 à A11) |

## Installation

Prérequis : PHP 8.3 ou plus avec l'extension **gmp**, Composer, Node (facultatif, pour Vite).

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan babel:cle          # crée BABEL_KEY dans .env (une seule fois, à sauvegarder)
php artisan babel:verifier     # doit finir par « Tout est prêt »
touch database/database.sqlite
php artisan migrate:fresh --seed
php artisan test
```

Le seeder crée la ligne de notre bibliothèque, les réglages par défaut et une collection publique de
démonstration (le testeur de conformité en exige au moins une).

Premier administrateur (hors interface, comme le prévoit le cahier des charges) :

```bash
php artisan babel:admin
```

## Lancer

```bash
composer run dev
```

Lance ensemble le serveur (`serve`), la file d'attente (`queue:listen`), le serveur temps réel
(`reverb:start`), le planificateur (`schedule:work`) et Vite.

## Rejoindre le réseau

Dans `.env` (valeurs remises par la plateforme, **jamais dans git**) :

```dotenv
APP_URL=https://xxxx.ngrok-free.app       # URL publique du serveur
BIBLIOTHEQUE_IDENTIFIANT=…               # identifiant stable donné par l'annuaire
BABEL_ANNUAIRE=https://web-mmi2.iutbeziers.fr/~damien.marill/babel
BABEL_SECRET_ANNONCE=babel_…             # ne sert qu'auprès de l'annuaire
BABEL_JETON_RESEAU=…                     # ouvre GET /textes-bannis chez les pairs
```

`php artisan babel:annuaire` s'annonce tout de suite ; le planificateur le refait toutes les 5 minutes.

## Tâches planifiées

| Commande | Fréquence | Rôle |
| --- | --- | --- |
| `babel:annuaire` | 5 min | `POST /api/v1/annonce`, mise à jour des pairs |
| `babel:controler-pairs` | 1 min | identité et empreinte de clé des pairs (A9), hors ligne au 3e échec |
| `babel:relever-bannis` | 10 min | textes bannis des pairs, en « proposé » (B5, A7) |
| `babel:revoir-publications` | 1 h | relit les pages publiées contre les textes bannis (livrable 3, étape 2) |
| `babel:convertir-imports` | 30 min | retente la conversion des adresses importées (M12) |

## Organisation du code

| Dossier | Contenu |
| --- | --- |
| `app/Babel` | le cœur sans Laravel : `Validateur` (F5), `Normaliseur` (F3), `Tirage` (F7), `Adresse`, forme des erreurs |
| `app/Services` | lecture ici ou chez un pair, recherche (F2+F3), recherche réseau, modération, découverte, annuaire, export |
| `app/Http/Controllers/Api` | `ReseauController` (porte réseau) et `App/*` (porte application) |
| `app/Http/Requests` | les FormRequests : règles de validation, 404 sur la ressource d'un autre avant toute validation |
| `app/Http/Resources` | le format JSON exact des schémas du contrat |
| `app/Policies` | qui voit, modifie ou supprime quoi (refus rendu en 404, jamais 403) |
| `app/Jobs`, `app/Events` | une tâche par pair pendant une recherche réseau ; événements `resultat` et `terminee` (Reverb) |
| `app/Filament` | le back-office |
| `tests` | 89 tests : unitaires (F3, F5, F7 sur 10 000 tirages), les deux portes, réseau simulé, validation, back-office et ses actions, commandes. **Chaque réponse de `/api/v1` en test est validée contre le schéma d'`openapi.yaml`** (`tests/TestCase.php`) |

Le moteur `but-mmi-beziers/babel-moteur` est injecté (`Moteur`), jamais instancié ; sa clé ne sort jamais du
serveur, seule son empreinte est publiée. Les fonctions `localiser` (F4) et `voisine` (F6) appartiennent à
l'application Angular : `GET /api/v1/app/infos` lui donne le dernier hexagone.
# biblio-babel
