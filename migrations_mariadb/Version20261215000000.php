<?php

declare(strict_types=1);

namespace DoctrineMigrationsMariaDb;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Structure complète de la base MariaDB (déploiement Docker). Aucune donnée : tables vides.
 * Les migrations du dossier migrations/ sont écrites pour SQLite (démo) et ne servent pas ici.
 */
final class Version20261215000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Structure initiale MariaDB, sans donnée';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\AbstractMySQLPlatform, 'Cette migration est réservée à MariaDB/MySQL.');
        $this->addSql('CREATE TABLE abonne_lettre (id INT AUTO_INCREMENT NOT NULL, email VARCHAR(180) NOT NULL, inscrit_le DATETIME NOT NULL, confirme TINYINT DEFAULT 1 NOT NULL, UNIQUE INDEX UNIQ_74DDC2BCE7927C74 (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE campagne (id INT AUTO_INCREMENT NOT NULL, sujet VARCHAR(150) NOT NULL, texte LONGTEXT NOT NULL, statut VARCHAR(12) NOT NULL, cree_le DATETIME NOT NULL, curseur INT NOT NULL, envoyes INT NOT NULL, echecs INT NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE contenu (cle VARCHAR(120) NOT NULL, valeur LONGTEXT NOT NULL, modifie_le DATETIME NOT NULL, PRIMARY KEY (cle)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE exposition (id INT AUTO_INCREMENT NOT NULL, type VARCHAR(30) NOT NULL, titre VARCHAR(160) NOT NULL, lieu VARCHAR(255) NOT NULL, debut DATE NOT NULL, fin DATE NOT NULL, note LONGTEXT NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE message (id INT AUTO_INCREMENT NOT NULL, objet VARCHAR(20) NOT NULL, nom VARCHAR(120) NOT NULL, email VARCHAR(180) NOT NULL, texte LONGTEXT NOT NULL, oeuvre_titre VARCHAR(160) DEFAULT NULL, details JSON NOT NULL, statut VARCHAR(10) NOT NULL, recu_le DATETIME NOT NULL, oeuvre_id INT DEFAULT NULL, INDEX IDX_B6BD307F88194DE8 (oeuvre_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE oeuvre (id INT AUTO_INCREMENT NOT NULL, slug VARCHAR(80) NOT NULL, titre VARCHAR(160) NOT NULL, annee INT DEFAULT NULL, statut VARCHAR(20) NOT NULL, prix INT DEFAULT NULL, largeur DOUBLE PRECISION NOT NULL, hauteur DOUBLE PRECISION NOT NULL, epaisseur DOUBLE PRECISION DEFAULT NULL, forme VARCHAR(10) NOT NULL, technique VARCHAR(255) NOT NULL, support VARCHAR(255) NOT NULL, histoire LONGTEXT NOT NULL, pensee LONGTEXT NOT NULL, photos JSON NOT NULL, seed INT NOT NULL, position INT NOT NULL, phare TINYINT DEFAULT 0 NOT NULL, accueil TINYINT DEFAULT 0 NOT NULL, parcours_annee INT DEFAULT NULL, parcours_lieu VARCHAR(160) DEFAULT NULL, parcours_mot LONGTEXT DEFAULT NULL, certificat JSON DEFAULT NULL, salle_id INT NOT NULL, UNIQUE INDEX UNIQ_35FE2EFE989D9B62 (slug), INDEX IDX_35FE2EFEDC304035 (salle_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE passkey (id INT AUTO_INCREMENT NOT NULL, identifiant VARCHAR(700) NOT NULL, cle_publique LONGTEXT NOT NULL, compteur INT NOT NULL, nom VARCHAR(80) NOT NULL, cree_le DATETIME NOT NULL, utilise_le DATETIME DEFAULT NULL, user_id INT NOT NULL, UNIQUE INDEX UNIQ_85347CC90409EC (identifiant), INDEX IDX_85347CA76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE salle (id INT AUTO_INCREMENT NOT NULL, slug VARCHAR(60) NOT NULL, nom VARCHAR(120) NOT NULL, accroche VARCHAR(255) NOT NULL, intro LONGTEXT NOT NULL, position INT NOT NULL, couverture VARCHAR(80) DEFAULT NULL, parent_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_4E977E5C989D9B62 (slug), INDEX IDX_4E977E5C727ACA70 (parent_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE utilisateur (id INT AUTO_INCREMENT NOT NULL, email VARCHAR(180) NOT NULL, nom VARCHAR(120) NOT NULL, roles JSON NOT NULL, password VARCHAR(255) NOT NULL, totp_cle VARCHAR(255) DEFAULT NULL, totp_dernier_pas INT DEFAULT NULL, codes_secours JSON DEFAULT NULL, ips_connues JSON DEFAULT NULL, UNIQUE INDEX UNIQ_1D1C63B3E7927C74 (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE messenger_messages (id BIGINT AUTO_INCREMENT NOT NULL, body LONGTEXT NOT NULL, headers LONGTEXT NOT NULL, queue_name VARCHAR(190) NOT NULL, created_at DATETIME NOT NULL, available_at DATETIME NOT NULL, delivered_at DATETIME DEFAULT NULL, INDEX IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750 (queue_name, available_at, delivered_at, id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE message ADD CONSTRAINT FK_B6BD307F88194DE8 FOREIGN KEY (oeuvre_id) REFERENCES oeuvre (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE oeuvre ADD CONSTRAINT FK_35FE2EFEDC304035 FOREIGN KEY (salle_id) REFERENCES salle (id)');
        $this->addSql('ALTER TABLE passkey ADD CONSTRAINT FK_85347CA76ED395 FOREIGN KEY (user_id) REFERENCES utilisateur (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE salle ADD CONSTRAINT FK_4E977E5C727ACA70 FOREIGN KEY (parent_id) REFERENCES salle (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('SET FOREIGN_KEY_CHECKS = 0');
        foreach (['passkey', 'message', 'oeuvre', 'salle', 'utilisateur', 'abonne_lettre', 'campagne', 'contenu', 'exposition', 'messenger_messages'] as $table) {
            $this->addSql('DROP TABLE IF EXISTS '.$table);
        }
        $this->addSql('SET FOREIGN_KEY_CHECKS = 1');
    }
}
