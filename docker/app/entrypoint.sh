#!/bin/sh
# Démarrage du conteneur FC-lumiere-et-matiere-app :
# attend la base, crée/met à jour la STRUCTURE (aucune donnée), prépare le cache, puis lance Apache.
set -eu

cd /var/www/html

for requise in APP_SECRET DATABASE_URL; do
  eval "valeur=\${$requise:-}"
  [ -n "$valeur" ] || { echo "ERREUR : la variable $requise est vide." >&2; exit 1; }
done

# volumes montés : le serveur web doit pouvoir y écrire
mkdir -p var/cache var/log public/uploads .deploiement
chown -R www-data:www-data var public/uploads .deploiement

if [ "${1:-}" = "apache2-foreground" ]; then
  echo "Migrations de la base MariaDB…"
  essai=0
  until php bin/console doctrine:migrations:migrate --configuration=config/migrations_mariadb.php \
        --no-interaction --allow-no-migration; do
    essai=$((essai + 1))
    [ "$essai" -lt 30 ] || { echo "ERREUR : base inaccessible ou migration en échec." >&2; exit 1; }
    echo "Base pas prête, nouvel essai dans 3 s ($essai/30)…"
    sleep 3
  done

  php bin/console cache:clear --no-warmup --no-interaction
  php bin/console cache:warmup --no-interaction
  chown -R www-data:www-data var
fi

exec "$@"
