#!/usr/bin/env bash
# Met le site à jour depuis GitHub. Lancé chaque minute par cron (voir DEPLOIEMENT.md).
# Il ne reçoit rien du site : seulement la présence de .deploiement/demandes/{maintenant,automatique}.
# Tout est dans main() pour que le script puisse se remplacer lui-même pendant la mise à jour.

main() {
  set -uo pipefail
  umask 002
  export PATH="$PATH:/usr/local/bin:/usr/bin:/bin"
  export APP_ENV=prod APP_DEBUG=0 COMPOSER_NO_INTERACTION=1 GIT_TERMINAL_PROMPT=0
  # pas de cache Composer : le disque est compté, les bibliothèques sont retéléchargées au besoin
  export COMPOSER_CACHE_DIR=/dev/null

  RACINE="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
  cd "$RACINE" || exit 1
  DEMANDES="$RACINE/.deploiement/demandes"
  ETAT="$RACINE/.deploiement/etat"
  mkdir -p "$ETAT" "$DEMANDES"

  BRANCHE="${DEPLOIEMENT_BRANCHE:-main}"
  FPM="${DEPLOIEMENT_FPM:-/run/php/php8.5-fpm.sock}"

  exec 9>"$ETAT/verrou"
  flock -n 9 || exit 0
  touch "$ETAT/vu"

  # sauvegardes planifiées et demandées depuis la page « Sauvegardes » (ne bloque jamais la mise à jour)
  bash "$RACINE/bin/sauvegarder.sh" auto >> "$ETAT/sauvegardes.log" 2>&1
  [ -f "$ETAT/sauvegardes.log" ] && tail -n 60 "$ETAT/sauvegardes.log" > "$ETAT/sauvegardes.log.tmp" && mv "$ETAT/sauvegardes.log.tmp" "$ETAT/sauvegardes.log"

  git() { command git -c core.hooksPath=/dev/null "$@"; }

  git fetch --quiet origin "$BRANCHE" || exit 1
  ANCIEN="$(git rev-parse HEAD)"
  NOUVEAU="$(git rev-parse "origin/$BRANCHE")"
  git log -1 --format='%h · %s' HEAD > "$ETAT/en-ligne"
  git log --format='%h · %s' "HEAD..$NOUVEAU" | head -20 > "$ETAT/nouveautes"

  DEMANDE=0
  [ -f "$DEMANDES/maintenant" ] && DEMANDE=1
  rm -f "$DEMANDES/maintenant"
  if [ "$DEMANDE" = 0 ]; then
    [ -f "$DEMANDES/automatique" ] || exit 0
    [ "$ANCIEN" != "$NOUVEAU" ] || exit 0
    # une version qui a échoué n'est pas réessayée toute seule
    [ "$(cat "$ETAT/refusee" 2>/dev/null)" != "$NOUVEAU" ] || exit 0
  fi

  exec > "$ETAT/journal.log" 2>&1
  echo en_cours > "$ETAT/etat"
  echo "$(date '+%d/%m/%Y %H:%M') : mise à jour vers $(git log -1 --format='%h %s' "$NOUVEAU")"

  if [ -n "$(git status --porcelain --untracked-files=no)" ]; then
    echo "ARRÊT : des fichiers ont été modifiés directement sur le serveur :"
    git status --short --untracked-files=no
    echo echec > "$ETAT/etat"
    exit 1
  fi
  if ! git merge-base --is-ancestor "$ANCIEN" "$NOUVEAU"; then
    echo "ARRÊT : la branche GitHub ne prolonge pas la version en ligne (historique réécrit ?)."
    echo echec > "$ETAT/etat"
    exit 1
  fi

  # Sauvegarde complète avant toute modification : la base ET les fichiers du site.
  SAUV_BASE=""
  SAUV_SITE=""
  if [ -f var/data_prod.db ]; then
    echo "> sauvegarde de la base"
    if ! SAUV_BASE="$(bash bin/sauvegarder.sh base maj)"; then
      echo "ARRÊT : sauvegarde de la base impossible."
      echo echec > "$ETAT/etat"
      exit 1
    fi
  fi
  echo "> sauvegarde des fichiers du site"
  if ! SAUV_SITE="$(bash bin/sauvegarder.sh site maj)"; then
    echo "ARRÊT : sauvegarde des fichiers impossible."
    echo echec > "$ETAT/etat"
    exit 1
  fi

  if git merge --ff-only --quiet "$NOUVEAU" && installer; then
    rm -f "$ETAT/refusee"
    echo ok > "$ETAT/etat"
    echo "Terminé."
  else
    echo "ÉCHEC : retour à la version précédente."
    git reset --hard --quiet "$ANCIEN"
    # on recharge les sauvegardes faites juste avant (fichiers, puis base)
    [ -n "$SAUV_SITE" ] && { bash bin/sauvegarder.sh restaurer "$(basename "$SAUV_SITE")" || echo "ATTENTION : fichiers non restaurés."; }
    [ -n "$SAUV_BASE" ] && { bash bin/sauvegarder.sh restaurer "$(basename "$SAUV_BASE")" || echo "ATTENTION : base non restaurée."; }
    installer sans-migration || echo "ATTENTION : la remise en état a elle aussi échoué, intervenir à la main."
    echo "$NOUVEAU" > "$ETAT/refusee"
    echo echec > "$ETAT/etat"
    php bin/console app:alerte "Déploiement en échec" "La version précédente a été remise. Voir le journal sur la page Déploiement." || true
  fi
  git log -1 --format='%h · %s' HEAD > "$ETAT/en-ligne"
  git log --format='%h · %s' "HEAD..$NOUVEAU" | head -20 > "$ETAT/nouveautes"
}

# Installe la version présente dans le dossier. Chaque étape doit réussir.
installer() {
  # le serveur web peut écrire dans le cache : on le jette avant d'exécuter quoi que ce soit
  rm -rf var/cache/prod &&
  etape composer install --no-dev --optimize-autoloader --no-progress &&
  { [ "${1:-}" = sans-migration ] || etape php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration; } &&
  etape php bin/console asset-map:compile &&
  etape php bin/console cache:clear &&
  vider_opcache &&
  verifier
}

etape() {
  echo "> $*"
  "$@"
}

# PHP-FPM ne relit pas les fichiers modifiés : on lui demande de vider son cache, sans sudo.
vider_opcache() {
  [ -S "$FPM" ] || { echo "> OPcache : pas de socket $FPM, rien à vider"; return 0; }
  local script="$ETAT/opcache.php"
  echo '<?php echo opcache_reset() ? "OPCACHE-OK" : "OPCACHE-KO";' > "$script"
  chmod 644 "$script"
  echo "> vidage d'OPcache"
  SCRIPT_FILENAME="$script" REQUEST_METHOD=GET cgi-fcgi -bind -connect "$FPM" | grep -q OPCACHE-OK
}

# Si DEPLOIEMENT_URL est défini, le site doit répondre après la mise à jour.
verifier() {
  [ -n "${DEPLOIEMENT_URL:-}" ] || return 0
  echo "> vérification de $DEPLOIEMENT_URL"
  curl -fsS -o /dev/null --max-time 30 "$DEPLOIEMENT_URL"
}

main "$@"
exit
