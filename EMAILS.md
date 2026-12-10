# E-mails du site

## Alertes de sécurité (automatiques)

Envoyées au compte concerné : connexion depuis une nouvelle adresse, mots de passe ou codes refusés
en série, code de secours utilisé, double authentification activée ou réinitialisée, mot de passe ou
adresse modifiés. Les développeurs sont aussi prévenus des demandes et des échecs de déploiement.
Au plus 3 messages par heure pour un même sujet.

## Lettre d'information

- Inscription en bas du site, puis confirmation par un lien reçu par e-mail.
- Administration → Lettres de l'atelier → **Écrire aux inscrits** : brouillon, essai à soi-même, envoi.
- Envoi par lots de 40 à chaque passage de la tâche planifiée, sans doublon.
- Chaque lettre contient un lien de désinscription, qui efface l'adresse.

## Mise en service sur le serveur

Sans ces réglages, **aucun e-mail ne part** (`MAILER_DSN=null://null`).

1. Ouvrir un service d'envoi (SMTP) et déclarer SPF, DKIM et DMARC sur le domaine, sinon les messages
   finissent en indésirables.
2. Dans `.env.local` du serveur (identifiants à saisir soi-même, jamais dans git) :

       MAILER_DSN=smtp://UTILISATEUR:MOTDEPASSE@serveur.smtp:587
       SITE_EMAIL=atelier@votre-domaine.fr
       ATELIER_EMAIL=atelier@votre-domaine.fr
       DEFAULT_URI=https://votre-domaine.fr

   `DEFAULT_URI` sert à écrire les liens des lettres. Encoder les caractères spéciaux du mot de passe.
3. Ajouter la tâche planifiée (`crontab -e`) :

       * * * * * cd /var/www/demo.evanmoreau.fr && APP_ENV=prod php bin/console app:lettre:envoyer >/dev/null 2>&1

4. Adapter `--max=40` à la limite horaire du service d'envoi.
5. Vérifier : s'envoyer un essai depuis l'administration.

Les mentions légales doivent indiquer l'usage des adresses et le moyen de se désinscrire.
