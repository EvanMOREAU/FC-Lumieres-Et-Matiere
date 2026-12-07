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
| Nom, artiste, e-mail, atelier, réseaux sociaux, bandeau « ébauche » | `config/packages/twig.yaml` (`globals`) |
| Salles, œuvres, expositions (contenus d'exemple) | `src/DataFixtures/AppFixtures.php`, puis en base |
| Destinataire des messages du site | `ATELIER_EMAIL` / `SITE_EMAIL` dans `.env.local` |
| Envoi des e-mails | `MAILER_DSN` dans `.env.local` (par défaut `null://null` : rien n'est envoyé) |
| Gabarits | `templates/` (`partials/` pour l'en-tête, le pied, la carte d'œuvre et la salle) |
| Styles et scripts | `assets/styles/site.css`, `assets/js/` (AssetMapper, sans build) |

### Photos des œuvres

Chaque œuvre a un champ `photos` (JSON) : `ensemble`, `detail`, `situation`, `aube`, `midi`, `crepuscule`.
Les valeurs sont des chemins servis par `asset()` (ex. `uploads/oeuvres/maree-d-or.jpg` dans `public/`).
Tant qu'une vue manque, le visuel génératif de la maquette la remplace. Avec les trois photos `aube`, `midi` et `crepuscule`, le sélecteur de lumière de la fiche bascule sur les vraies photos.

## Pages

`/` accueil · `/galeries` · `/galerie?salle=…&regard=disponible` · `/oeuvre/{slug}` · `/collections-privees` · `/artiste` · `/atelier` · `/expositions` (+ `.ics` par exposition) · `/commandes` · `/contact` · `/mentions-legales` · `/conditions-de-vente`

## Mise en production

```bash
composer install --no-dev --optimize-autoloader
APP_ENV=prod php bin/console doctrine:migrations:migrate -n
APP_ENV=prod php bin/console asset-map:compile
APP_ENV=prod php bin/console cache:clear
```

Avant la mise en ligne : passer `ebauche: false` dans `twig.yaml`, remplir les [crochets], configurer `MAILER_DSN`, rédiger les mentions légales et les conditions de vente.
Les polices sont chargées depuis Google Fonts (`@import` en tête de `site.css`) : à héberger localement pour se passer de ce tiers (RGPD).
