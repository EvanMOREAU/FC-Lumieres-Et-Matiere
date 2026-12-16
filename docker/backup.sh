#!/usr/bin/env bash
# Sauvegarde sur le serveur : base MariaDB + photos envoyées. Lancée chaque nuit par fclumiere-backup.timer.
# Variables : DEST (défaut ~/backups/fclumiere), GARDER_BASE (14), GARDER_PHOTOS (2).
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")"
DEST="${DEST:-$HOME/backups/fclumiere}"
GARDER_BASE="${GARDER_BASE:-14}"
GARDER_PHOTOS="${GARDER_PHOTOS:-2}"
horo="$(date +%Y%m%d-%H%M%S)"
umask 077
mkdir -p "$DEST"
trap 'rm -f "$DEST"/*.partiel' EXIT

# Le mot de passe root est lu DANS le conteneur : il n'apparaît ni ici ni dans la liste des processus.
docker compose exec -T db sh -c 'exec mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" --single-transaction --default-character-set=utf8mb4 "$MARIADB_DATABASE"' \
  | gzip -9 > "$DEST/base-$horo.sql.gz.partiel"
gzip -t "$DEST/base-$horo.sql.gz.partiel"
mv "$DEST/base-$horo.sql.gz.partiel" "$DEST/base-$horo.sql.gz"

docker compose exec -T app tar cf - -C /var/www/html/public uploads > "$DEST/photos-$horo.tar.partiel"
mv "$DEST/photos-$horo.tar.partiel" "$DEST/photos-$horo.tar"

# on ne garde que les plus récentes
ls -1t "$DEST"/base-*.sql.gz | tail -n +"$((GARDER_BASE + 1))" | xargs -r rm -f
ls -1t "$DEST"/photos-*.tar | tail -n +"$((GARDER_PHOTOS + 1))" | xargs -r rm -f
echo "$(date -Is) OK $DEST/base-$horo.sql.gz"
