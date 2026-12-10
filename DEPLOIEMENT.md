# Déploiement automatique depuis GitHub

## Fonctionnement

- Page **Administration → Déploiement**, visible du seul rôle développeur, avec mot de passe à chaque action.
- Le site ne lance aucune commande : il dépose un fichier dans `.deploiement/demandes/`.
- `bin/deployer.sh`, lancé chaque minute par cron, fait la mise à jour : sauvegarde de la base,
  `git merge --ff-only`, `composer install --no-dev`, migrations, assets, caches, OPcache.
- En cas d'échec : retour au code et à la base d'avant ; la version fautive n'est pas réessayée seule.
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

# 3. Seuls var/, public/uploads/ et les demandes doivent être modifiables par le serveur web
mkdir -p .deploiement/demandes .deploiement/etat
chmod -R g-w . && chmod -R g+w var public/uploads .deploiement/demandes
chgrp www-data .deploiement/demandes

# 4. Première mise à jour, à la main
touch .deploiement/demandes/maintenant && bash bin/deployer.sh; cat .deploiement/etat/journal.log

# 5. Tâche planifiée (compte propriétaire des fichiers, sans sudo)
(crontab -l 2>/dev/null; echo '* * * * * DEPLOIEMENT_URL=https://demo.evanmoreau.fr/ bash /var/www/demo.evanmoreau.fr/bin/deployer.sh') | crontab -

# 6. Se donner le rôle développeur, puis se reconnecter
php bin/console app:admin:developpeur adresse@exemple.fr
```

Autres réglages possibles dans la ligne cron : `DEPLOIEMENT_BRANCHE` (défaut `main`),
`DEPLOIEMENT_FPM` (défaut `/run/php/php8.5-fpm.sock`).

## Dépannage

- Journal : `.deploiement/etat/journal.log` (aussi visible sur la page).
- Sauvegardes de la base : `var/sauvegardes/` (les 10 dernières).
