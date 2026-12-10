# Sécurité de l'administration

Aucun site n'est sûr à 100 %. Cette liste réduit fortement les risques ; elle doit être tenue à jour.

## Ce que fait l'application

- Double authentification obligatoire (en développement, `ADMIN_2FA=0` la coupe ; ignoré en production) : code à 6 chiffres + 10 codes de secours à usage unique.
- 5 essais par quart d'heure pour le mot de passe comme pour le code.
- Session fermée après 1 h d'inactivité, 12 h au plus. Pas de « rester connectée ».
- Mot de passe : 14 caractères, refus des mots de passe faibles ou présents dans des fuites.
- Changer d'adresse e-mail demande le mot de passe actuel.
- En-têtes de sécurité (CSP sans script en ligne, anti-cadre, HSTS), pages d'administration jamais mises en cache.
- Photos réencodées à l'envoi, formulaires publics limités, textes de l'éditeur nettoyés.
- Journal des connexions : `var/log/securite.log` (production, 90 jours).

## Mise en production

1. Sauvegarder la base et `public/uploads/`.
2. `composer install --no-dev --optimize-autoloader` (retire le profileur et les comptes de démonstration).
3. `.env.local` :

       APP_ENV=prod
       APP_DEBUG=0
       APP_SECRET=<64 caractères aléatoires : php -r "echo bin2hex(random_bytes(32));">

   Changer `APP_SECRET` rend les clés de double authentification illisibles :
   utiliser alors `app:admin:reinitialiser-2fa`.
4. `php bin/console doctrine:migrations:migrate -n`, `asset-map:compile`, `cache:clear`, puis vider OPcache.
5. Créer le compte (`php bin/console app:admin:creer adresse@exemple.fr`) avec un mot de passe unique,
   se connecter **tout de suite** et activer la double authentification.
6. Droits : `.env.local` en 640, `var/` et `public/uploads/` seuls accessibles en écriture au serveur web.

## Serveur web (Caddy)

- Retirer la ligne `X-Frame-Options DENY` : elle écrase l'en-tête de l'application et bloque l'éditeur visuel.
- Derrière Cloudflare, transmettre la vraie adresse du visiteur, sinon les limites d'essais sont
  partagées entre tout le monde. Dans les options globales, déclarer les plages publiées sur
  https://www.cloudflare.com/ips/ :

      servers {
          trusted_proxies static <plages Cloudflare>
          client_ip_headers Cf-Connecting-Ip
      }

  et dans le site :

      php_fastcgi unix//run/php/php8.5-fpm.sock {
          env REMOTE_ADDR {client_ip}
      }

  Puis mettre `TRUSTED_PROXIES=` (vide) dans `.env.local`.

## À faire côté hébergement (hors code)

- Mises à jour automatiques du système ; `composer audit` à chaque déploiement.
- SSH par clé seulement, pare-feu, port web du serveur réservé à Cloudflare.
- Sauvegarde chiffrée hors du serveur, avec un essai de restauration.
- Double authentification sur Cloudflare, l'hébergeur, le registraire et la boîte e-mail.

## Dépannage

Téléphone et codes de secours perdus :

    php bin/console app:admin:reinitialiser-2fa adresse@exemple.fr
