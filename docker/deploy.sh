#!/usr/bin/env bash
# Met le site à jour depuis origin/main. À lancer sur le serveur (ou par la clé SSH de GitHub Actions).
#   bash /opt/fclumiere/docker/deploy.sh              # seulement s'il y a une nouvelle version
#   bash /opt/fclumiere/docker/deploy.sh --rebuild    # reconstruit même sans nouveauté
# En cas d'échec : retour à l'image et au code précédents, et à la base si la version apportait une migration.
# Tout est dans des fonctions : le script peut ainsi se remplacer lui-même pendant la mise à jour.
set -Eeuo pipefail

IMAGE=fc-lumiere-et-matiere-app
APP=FC-lumiere-et-matiere-app
SITE_HOST="${SITE_HOST:-fclumiereetmatiere.com}"
SAUVEGARDES="${DEST:-$HOME/backups/fclumiere}"

dire() { printf '\n> %s\n' "$*"; }
mourir() { echo "ERREUR : $*" >&2; exit 1; }

saine() {
  for _ in $(seq 1 90); do
    [ "$(docker inspect -f '{{.State.Health.Status}}' "$APP" 2>/dev/null || true)" = healthy ] && return 0
    sleep 2
  done
  return 1
}

repond() {
  local port code=""
  port="$(sed -n 's/^APP_PORT=//p' .env | tr -cd '0-9')"
  for _ in $(seq 1 10); do
    code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 10 -H "Host: $SITE_HOST" -H 'X-Forwarded-Proto: https' "http://127.0.0.1:${port:-8081}/" || true)"
    [ "$code" = 200 ] && return 0
    sleep 3
  done
  echo "Le site répond « $code » au lieu de 200." >&2
  return 1
}

restaurer_base() {
  dire "Restauration de la base depuis $DUMP"
  docker compose stop app
  docker compose exec -T db sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" -e "DROP DATABASE \`$MARIADB_DATABASE\`; CREATE DATABASE \`$MARIADB_DATABASE\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"'
  gunzip -c "$DUMP" | docker compose exec -T db sh -c 'exec mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE"'
}

retour_arriere() {
  local rc=$?
  trap - EXIT
  set +e
  [ "$rc" -ne 0 ] || exit 0
  [ "$ARME" = 1 ] || exit "$rc"
  echo "ÉCHEC : retour à la version précédente." >&2
  docker compose logs --tail 40 app >&2
  git reset --hard "$ANCIEN"
  docker tag "$IMAGE:previous" "$IMAGE:latest"
  if [ "$ARRETE" = 0 ]; then
    echo "Le site n'a pas été touché : il reste sur la version précédente." >&2
    exit "$rc"
  fi
  # la base n'est remise en arrière que si la nouvelle version a pu lancer ses migrations
  if [ "$LANCE" = 1 ] && [ "$AVEC_MIGRATION" = 1 ]; then
    restaurer_base || echo "La base n'a PAS été restaurée : voir $DUMP" >&2
  fi
  docker compose up -d --no-build --force-recreate app
  if saine && repond; then echo "Version précédente de nouveau en ligne." >&2
  else echo "Le site ne répond toujours pas : intervention manuelle nécessaire." >&2; fi
  exit "$rc"
}

principal() {
  cd "$(dirname "${BASH_SOURCE[0]}")"
  exec 9>/tmp/fclumiere-deploiement.lock
  flock -w 600 9 || mourir "un autre déploiement est en cours."

  [ -f .env ] || mourir "docker/.env introuvable."
  [ -z "$(git status --porcelain --untracked-files=no)" ] || mourir "des fichiers suivis sont modifiés sur le serveur (git status)."
  docker image inspect "$IMAGE:latest" >/dev/null 2>&1 || mourir "premier déploiement à faire à la main (docker compose up -d --build)."

  git fetch --quiet --prune origin main
  ANCIEN="$(git rev-parse HEAD)"
  NOUVEAU="$(git rev-parse origin/main)"
  if [ "$ANCIEN" = "$NOUVEAU" ] && [ "${1:-}" != --rebuild ]; then
    dire "Déjà à jour ($(git rev-parse --short HEAD))."
    return 0
  fi
  git merge-base --is-ancestor "$ANCIEN" "$NOUVEAU" || mourir "origin/main ne prolonge pas la version en ligne (historique réécrit ?)."

  dire "Mise à jour $(git rev-parse --short "$ANCIEN") -> $(git rev-parse --short "$NOUVEAU")"
  AVEC_MIGRATION=0
  git diff --quiet "$ANCIEN" "$NOUVEAU" -- ../migrations_mariadb || AVEC_MIGRATION=1
  DUMP=""
  ARME=0
  ARRETE=0
  LANCE=0
  trap retour_arriere EXIT

  docker tag "$IMAGE:latest" "$IMAGE:previous"
  ARME=1
  git merge --ff-only --quiet "$NOUVEAU"

  # le site reste en ligne pendant la construction de la nouvelle image
  dire "Construction de l'image"
  docker compose build app

  dire "Sauvegarde"
  # avec une migration, le site est arrêté d'abord : rien ne doit être écrit après la sauvegarde
  if [ "$AVEC_MIGRATION" = 1 ]; then
    cible="$SAUVEGARDES/avant-maj-$(date +%Y%m%d-%H%M%S).sql.gz"
    umask 077; mkdir -p "$SAUVEGARDES"
    ARRETE=1
    docker compose stop app
    docker compose exec -T db sh -c 'exec mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" --single-transaction --default-character-set=utf8mb4 "$MARIADB_DATABASE"' | gzip -9 > "$cible"
    gzip -t "$cible"
    DUMP="$cible"   # seulement une fois la sauvegarde vérifiée
    umask 022
    ls -1t "$SAUVEGARDES"/avant-maj-*.sql.gz | tail -n +6 | xargs -r rm -f
  else
    echo "Pas de migration : la base n'est pas touchée."
  fi

  dire "Redémarrage"
  ARRETE=1
  LANCE=1
  docker compose up -d --no-build
  saine || mourir "le conteneur n'est pas devenu sain."
  repond || mourir "le site ne répond pas."
  ARME=0

  # place disque : anciennes images de ce site seulement, et cache de construction ancien
  docker image prune -f --filter label=fr.fclumiere=app >/dev/null || true
  docker builder prune -f --filter until=168h >/dev/null || true
  dire "Terminé : $(git log -1 --format='%h %s') est en ligne."
}

principal "$@"; exit
