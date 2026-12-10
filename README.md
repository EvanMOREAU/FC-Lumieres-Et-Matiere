# FC Lumière & Matière — site Symfony

Intégration de la maquette (`../Maquette`) sur **Symfony 7.4 LTS** (pack `webapp`), PHP ≥ 8.2.

## Démarrer en local

```bash
composer install
php bin/console doctrine:migrations:migrate -n
php bin/console doctrine:fixtures:load -n      # contenus de la maquette
php -S 127.0.0.1:8000 -t public                 # ou : symfony serve
```

Base SQLite : `var/data_dev.db` (voir `DATABASE_URL` dans `.env`).

## Où modifier quoi

| Quoi | Où |
|---|---|
| Nom, artiste, e-mail, atelier, réseaux sociaux | `config/packages/twig.yaml` (`globals`) |
| Galeries, œuvres, expositions | `src/DataFixtures/AppFixtures.php` (structure), puis en base |
| Destinataire des messages du site | `ATELIER_EMAIL` / `SITE_EMAIL` dans `.env.local` |
| Envoi des e-mails | `MAILER_DSN` dans `.env.local` (par défaut `null://null` : rien n'est envoyé) |
| Gabarits | `templates/` (`partials/` pour l'en-tête, le pied, la carte d'œuvre et la tuile de galerie) |
| Styles et scripts | `assets/styles/site.css`, `assets/js/` (AssetMapper, sans build) |

### Salles et œuvres

Six salles, comme dans la maquette : Océan, Minéral, Ciels & Horizons, Baleines, Celtes, Peinture à l'huile (`Salle`, avec une œuvre de couverture).
Les œuvres (`Oeuvre`) ont un statut : disponible, en collection privée, ou réalisée sur commande.
Les contenus de `src/DataFixtures/AppFixtures.php` sont ceux de la maquette : **des exemples**, à remplacer par l'inventaire réel (tout ce qui est entre [crochets] est à compléter).

### Photos des œuvres

Tant qu'une photo manque, un visuel génératif (`assets/js/art.js`, déterminé par `Oeuvre::seed` et la salle) la remplace et est signalé comme tel.
`Oeuvre::photos` accepte les vues `ensemble`, `detail`, `situation`, et `aube` / `midi` / `crepuscule` (les trois ensemble remplacent la lumière simulée de la fiche).

## Administration (back-office)

L'espace d'administration est accessible sur `/connexion` (puis `/admin`). Il permet à l'artiste d'alimenter tout le site sans toucher au code :

- **Modifier mon site** : éditeur visuel. Le site s'ouvre dans un cadre ; un clic sur un texte le rend modifiable, un clic sur une photo permet d'en envoyer une nouvelle. Les textes modifiés sont stockés en base (table `contenu`), le texte d'origine reste la valeur par défaut dans les gabarits.
- **Œuvres**, **Catégories** (avec sous-catégories) et **Événements** : créés et modifiés via des assistants pas à pas.
- **Réglages**, **Mon compte**, **Lettres de l'atelier** (messages de contact et demandes de commande, avec l'œuvre concernée ; inscrits aux nouvelles, export CSV).

Les photos envoyées sont redimensionnées (2400 px max) et converties en WebP, dans le navigateur avant l'envoi puis sur le serveur, nettoyées de leurs métadonnées et rangées dans `public/uploads/` (non versionné : à sauvegarder en production).

### Comptes

- En développement, `php bin/console doctrine:fixtures:load` crée un administrateur à partir de `ADMIN_EMAIL` et `ADMIN_PASSWORD` définis dans `.env.local` (⚠ cette commande vide toute la base).
- En production : `php bin/console app:admin:creer`.
- La connexion est limitée à 5 tentatives par minute ; les formulaires sont protégés par CSRF.
