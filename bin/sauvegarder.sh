#!/usr/bin/env bash
# Sauvegardes de la base et du site. Voir DEPLOIEMENT.md.
#
#   sauvegarder.sh auto                    traite les demandes de la page « Sauvegardes » et les sauvegardes planifiées
#   sauvegarder.sh base|site [origine]     fait une sauvegarde et affiche le chemin du fichier (origine : auto, manuelle, maj)
#   sauvegarder.sh restaurer <fichier>     remet une sauvegarde (la base ou les fichiers du site)
#
# Les réglages (fréquence, nombre à garder) sont écrits par la page dans .deploiement/demandes/sauvegardes.conf.
# Ils ne sont jamais « exécutés » : seuls des nombres en sont lus.

set -uo pipefail
umask 027
export PATH="$PATH:/usr/local/bin:/usr/bin:/bin"

RACINE="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$RACINE" || exit 1
SAUV="$RACINE/.deploiement/sauvegardes"
DEMANDES="$RACINE/.deploiement/demandes"
CONF="$DEMANDES/sauvegardes.conf"
BASE_BDD="$RACINE/var/data_prod.db"

journal() { echo "$(date '+%d/%m/%Y %H:%M') : $*" >&2; }

# Un nombre lu dans le fichier de réglages, sinon la valeur par défaut.
reglage() {
  local v
  v="$(grep -m1 "^$1=" "$CONF" 2>/dev/null | cut -d= -f2 | tr -cd '0-9')"
  echo "${v:-$2}"
}

horodatage() { date +%Y%m%d-%H%M%S; }

sauvegarder_base() {
  local origine="${1:-manuelle}" cible tmp
  [ -f "$BASE_BDD" ] || { journal "base : pas de fichier $BASE_BDD, rien à sauvegarder."; return 2; }
  mkdir -p "$SAUV" || return 1
  cible="$SAUV/base-$origine-$(horodatage).db.gz"
  tmp="$SAUV/.base-$$.db"
  rm -f "$tmp"
  # copie cohérente même si le site écrit en même temps
  if ! php -r '(new PDO("sqlite:" . $argv[1]))->exec("VACUUM INTO " . var_export($argv[2], true));' "$BASE_BDD" "$tmp"; then
    rm -f "$tmp"; journal "base : échec de la copie."; return 1
  fi
  if ! gzip -c "$tmp" > "$cible.partiel"; then
    rm -f "$tmp" "$cible.partiel"; journal "base : échec de la compression."; return 1
  fi
  rm -f "$tmp"
  mv "$cible.partiel" "$cible" && journal "base : $(basename "$cible") ($(du -h "$cible" | cut -f1))." || return 1
  echo "$cible"
}

sauvegarder_site() {
  local origine="${1:-manuelle}" cible code
  mkdir -p "$SAUV" || return 1
  cible="$SAUV/site-$origine-$(horodatage).tgz"
  # le code, .env.local et les photos envoyées. Pas de vendor, de cache, de .git ni des sauvegardes elles-mêmes.
  tar czf "$cible.partiel" -C "$RACINE" \
    --exclude=./vendor --exclude=./var --exclude=./.git --exclude=./.deploiement \
    --exclude=./public/assets --exclude=./node_modules .
  code=$?
  # 1 = un fichier a changé pendant la lecture : sans gravité
  if [ "$code" -gt 1 ]; then
    rm -f "$cible.partiel"; journal "site : échec de l'archive (code $code)."; return 1
  fi
  mv "$cible.partiel" "$cible" && journal "site : $(basename "$cible") ($(du -h "$cible" | cut -f1))." || return 1
  echo "$cible"
}

# Garde les $2 sauvegardes les plus récentes d'un type ($1 = base ou site), qu'elles soient
# automatiques, à la demande ou faites avant une mise à jour : c'est le nombre choisi sur la page.
purger() {
  [ "$2" -ge 1 ] || return 0
  ls -1t "$SAUV"/"$1"-{auto,manuelle,maj}-*gz 2>/dev/null | tail -n +"$(($2 + 1))" | xargs -r rm -f
}

# Les copies de la base faites juste avant une restauration : les 3 dernières.
purger_avant_restauration() {
  ls -1t "$SAUV"/base-avant-restauration-* 2>/dev/null | tail -n +4 | xargs -r rm -f
}

# Âge, en secondes, de la plus récente sauvegarde de ce type (très grand s'il n'y en a pas).
age_derniere() {
  local f
  f="$(ls -1t "$SAUV"/"$1"-* 2>/dev/null | head -1)"
  [ -n "$f" ] || { echo 99999999; return; }
  echo "$(($(date +%s) - $(stat -c %Y "$f")))"
}

auto() {
  local type
  mkdir -p "$SAUV" "$DEMANDES"
  for type in base site; do
    if [ -f "$DEMANDES/sauvegarde-$type" ]; then
      rm -f "$DEMANDES/sauvegarde-$type"
      "sauvegarder_$type" manuelle > /dev/null
    fi
    local defaut_h=24 defaut_n=7
    [ "$type" = site ] && { defaut_h=168; defaut_n=4; }
    local heures garde
    heures="$(reglage "${type}_frequence_h" "$defaut_h")"
    garde="$(reglage "${type}_garde" "$defaut_n")"
    # 2 minutes de marge : une sauvegarde « chaque jour » ne dérive pas d'une minute par jour
    if [ "$heures" -ge 1 ] && [ "$(age_derniere "$type-auto")" -ge $((heures * 3600 - 120)) ]; then
      "sauvegarder_$type" auto > /dev/null
    fi
    purger "$type" "$garde"
  done
  purger_avant_restauration
}

restaurer() {
  local nom fichier
  nom="$(basename "${1:-}")"
  fichier="$SAUV/$nom"
  [ -f "$fichier" ] || { journal "restauration : $nom introuvable."; return 1; }
  case "$nom" in
    base-*.db.gz)
      # on garde l'état actuel au cas où
      [ -f "$BASE_BDD" ] && cp "$BASE_BDD" "$SAUV/base-avant-restauration-$(horodatage).db" 
      gzip -dc "$fichier" > "$BASE_BDD.restauration" && mv "$BASE_BDD.restauration" "$BASE_BDD" || { rm -f "$BASE_BDD.restauration"; return 1; }
      rm -f "$BASE_BDD-wal" "$BASE_BDD-shm"
      journal "restauration : base remise depuis $nom." ;;
    site-*.tgz)
      tar xzf "$fichier" -C "$RACINE" || return 1
      journal "restauration : fichiers du site remis depuis $nom." ;;
    *) journal "restauration : fichier non reconnu ($nom)."; return 1 ;;
  esac
}

case "${1:-}" in
  auto) auto ;;
  base) sauvegarder_base "${2:-manuelle}" ;;
  site) sauvegarder_site "${2:-manuelle}" ;;
  restaurer) restaurer "${2:-}" ;;
  *) echo "Usage : $0 auto | base [origine] | site [origine] | restaurer <fichier>" >&2; exit 2 ;;
esac
