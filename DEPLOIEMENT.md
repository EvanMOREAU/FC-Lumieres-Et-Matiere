# Déploiement automatique depuis GitHub

## Fonctionnement

- Page **Administration → Déploiement**, visible du seul rôle développeur, avec mot de passe à chaque action.
- Le site ne lance aucune commande : il dépose un fichier dans `.deploiement/demandes/`.
- `bin/deployer.sh`, lancé chaque minute par cron, fait la mise à jour : **sauvegarde de la base et des fichiers du site**,
  `git merge --ff-only`, `composer install --no-dev`, migrations, assets, caches, OPcache.
- En cas d'échec : retour au code, **rechargement des sauvegardes** (fichiers puis base) faites juste avant ; la version fautive n'est pas réessayée seule.
- « Automatique » installe toute nouvelle version poussée sur la branche. Désactivé par défaut.

Qui peut pousser sur la branche suivie peut exécuter du code sur le serveur : activer la double
authentification sur GitHub et protéger la branche `main`.

## Installation sur le serveur (une seule fois)

Prérequis : cette version du code est poussée sur `main`.

```bash
cd /var/www/demo.evanmoreau.fr

# 1. Sauvegarde complète, hors du dossier du site
mkdir -p ~/backups && tar czf ~/backups/avant-deploiement-auto-$(date +%F).tgz --exclude=vendor .

# 2. Repartir d'un dépôt propre. ATTENTION : efface les fichiers modifiés à la main sur le serveur.
#    .env.local, var/ et public/uploads/ ne sont pas touchés (ignorés par git).
git status --short
git fetch origin && git reset --hard origin/main

# 3. Seuls var/, public/uploads/ et les demandes doivent être modifiables par le serveur web.
#    Les sauvegardes sont lisibles (pas modifiables) par le serveur web : il les propose en téléchargement.
mkdir -p .deploiement/demandes .deploiement/etat .deploiement/sauvegardes
chmod -R g-w . && chmod -R g+w var public/uploads .deploiement/demandes
chgrp www-data .deploiement/demandes .deploiement/sauvegardes
chmod 2750 .deploiement/sauvegardes

# 4. Première mise à jour, à la main
touch .deploiement/demandes/maintenant && bash bin/deployer.sh; cat .deploiement/etat/journal.log

# 5. Tâche planifiée (compte propriétaire des fichiers, sans sudo)
(crontab -l 2>/dev/null; echo '* * * * * DEPLOIEMENT_URL=https://demo.evanmoreau.fr/ bash /var/www/demo.evanmoreau.fr/bin/deployer.sh') | crontab -

# 6. Se donner le rôle développeur, puis se reconnecter
php bin/console app:admin:developpeur adresse@exemple.fr
```

Autres réglages possibles dans la ligne cron : `DEPLOIEMENT_BRANCHE` (défaut `main`),
`DEPLOIEMENT_FPM` (défaut `/run/php/php8.5-fpm.sock`).

## Sauvegardes

Page **Administration → Sauvegardes** (développeur, mot de passe à chaque action) :

- **Fréquence et nombre à garder**, séparément pour la base de données et pour les fichiers du site
  (code, `.env.local`, photos envoyées ; sans `vendor/`, `var/` ni `.git`). Par défaut : base chaque jour (7 gardées),
  site chaque semaine (4 gardées).
- **Sauvegarder maintenant**, et **télécharger** n'importe quelle sauvegarde (chaque téléchargement est journalisé
  et signalé par e-mail aux développeurs). Ces fichiers contiennent des données confidentielles.
- Les sauvegardes sont faites par `bin/sauvegarder.sh`, appelé par `bin/deployer.sh` à chaque passage du cron :
  aucune tâche planifiée supplémentaire. Les réglages sont lus dans `.deploiement/demandes/sauvegardes.conf` (nombres seulement).
- Le nombre à garder vaut pour **toutes** les sauvegardes d'un type (automatiques, à la demande, avant mise à jour) :
  au-delà, les plus anciennes sont effacées, sans autre limite de durée.
- Les fichiers sont dans `.deploiement/sauvegardes/` : `base-<origine>-<date>.db.gz` et `site-<origine>-<date>.tgz`.

Remettre une sauvegarde à la main (puis `php bin/console cache:clear --env=prod`) :

```bash
bash bin/sauvegarder.sh restaurer base-auto-20261211-030001.db.gz
bash bin/sauvegarder.sh restaurer site-maj-20261211-101500.tgz
```

## Espace disque

- Le déploiement n'utilise pas de cache Composer. Sur un serveur déjà installé, vider l'ancien une fois :
  `composer clear-cache`.

## Comptes et clés d'accès

- **Administration → Comptes** (développeur) : créer un compte d'administration (mot de passe provisoire affiché une
  seule fois) et retirer un compte. Le rôle développeur ne se donne que sur le serveur (`app:admin:developpeur`).
- **Administration → Sécurité** : chaque compte peut enregistrer des **clés d'accès** (passkeys). Sur la page de
  connexion, « Me connecter avec une clé d'accès » remplace le mot de passe *et* le code à 6 chiffres
  (la clé exige l'empreinte, le visage ou le code de l'appareil). Il faut **https** (ou `localhost`) ; la clé est liée
  au nom de domaine du site : changer de domaine oblige à en enregistrer de nouvelles.

## Dépannage

- Journal : `.deploiement/etat/journal.log` (aussi visible sur la page).
- Journal des sauvegardes : `.deploiement/etat/sauvegardes.log` (aussi visible sur la page Sauvegardes).
- Sur un serveur déjà installé : créer `.deploiement/sauvegardes` comme à l'étape 3, puis `php bin/console doctrine:migrations:migrate`.
