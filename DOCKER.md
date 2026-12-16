# Déploiement Docker (production)

Deux conteneurs, sur un réseau privé :

| Conteneur | Rôle | Image |
|---|---|---|
| `FC-lumiere-et-matiere-app` | le site (PHP 8.4 + Apache) | construite depuis `Dockerfile` |
| `FC-lumiere-et-matiere-db` | la base de données | `mariadb:11.8` (réglages : `docker/db/fc.cnf`) |

Seul le site est joignable de l'extérieur (port `APP_PORT`, sur `127.0.0.1` par défaut). La base n'expose aucun port.

**La base démarre vide** : seule la structure (tables) est créée, par `migrations_mariadb/`. Aucune donnée fictive,
aucune fixture, aucun compte. Les migrations de `migrations/` sont écrites pour SQLite (démo) et ne servent pas ici.

Volumes persistants : `fc-lumiere-et-matiere-db-data` (base), `…-uploads` (photos), `…-logs` (journal de sécurité).

## Première installation

```bash
git clone https://github.com/EvanMOREAU/FC-Lumieres-Et-Matiere.git && cd FC-Lumieres-Et-Matiere/docker
cp .env.example .env        # remplir APP_SECRET (openssl rand -hex 32), mots de passe, SITE_URL, e-mails
docker compose up -d --build
docker logs -f FC-lumiere-et-matiere-app     # attendre « Migrations … » puis Apache
```

Créer le premier compte d'administration (demande le mot de passe, 14 caractères minimum) :

```bash
docker exec -it FC-lumiere-et-matiere-app php bin/console app:admin:creer adresse@exemple.fr "Prénom"
docker exec -it FC-lumiere-et-matiere-app php bin/console app:admin:developpeur adresse@exemple.fr
```

## HTTPS

Le cookie de session est `Secure` : le site doit être servi en HTTPS, par un répartiteur placé devant
(Nginx, Caddy, Traefik, Cloudflare…) qui envoie vers `127.0.0.1:8081` avec `X-Forwarded-For` et `X-Forwarded-Proto`.
`TRUSTED_PROXIES` vaut par défaut `PRIVATE_SUBNETS` ; à resserrer sur l'adresse du répartiteur si besoin.

## Mise à jour manuelle

```bash
git pull && cd docker && docker compose up -d --build
```

Le conteneur applique les migrations MariaDB au démarrage. Les volumes (base, photos) sont conservés.

## Sauvegarde de la base

```bash
docker exec FC-lumiere-et-matiere-db sh -c 'mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" --single-transaction "$MARIADB_DATABASE"' | gzip > fc-$(date +%F).sql.gz
```

Les photos sont dans le volume `fc-lumiere-et-matiere-uploads`. Stockage limité : garder peu de sauvegardes et les copier hors du serveur.

## À savoir

- Les pages **Administration → Déploiement** et **Sauvegardes** reposent sur `bin/deployer.sh` / `bin/sauvegarder.sh` (git + SQLite + cron)
  et ne fonctionnent pas dans Docker. La mise à jour passe par GitHub Actions (`.github/workflows/`), qui lance `docker/deploy.sh` sur le serveur.
- Sauvegardes du serveur : `docker/backup.sh` et `docker/systemd/`.
- Toute modification d'entité demande une migration dans `migrations_mariadb/` (vérifié par la CI).
- Aucun e-mail ne part tant que `MAILER_DSN` n'est pas renseigné.
