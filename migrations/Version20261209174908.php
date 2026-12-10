<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261209174908 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE abonne_lettre (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, email VARCHAR(180) NOT NULL, inscrit_le DATETIME NOT NULL)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_74DDC2BCE7927C74 ON abonne_lettre (email)');
        $this->addSql('CREATE TABLE contenu (cle VARCHAR(120) NOT NULL, valeur CLOB NOT NULL, modifie_le DATETIME NOT NULL, PRIMARY KEY (cle))');
        $this->addSql('CREATE TABLE exposition (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, type VARCHAR(30) NOT NULL, titre VARCHAR(160) NOT NULL, lieu VARCHAR(255) NOT NULL, debut DATE NOT NULL, fin DATE NOT NULL, note CLOB NOT NULL)');
        $this->addSql('CREATE TABLE oeuvre (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, slug VARCHAR(80) NOT NULL, titre VARCHAR(160) NOT NULL, annee INTEGER DEFAULT NULL, statut VARCHAR(20) NOT NULL, prix INTEGER DEFAULT NULL, largeur DOUBLE PRECISION NOT NULL, hauteur DOUBLE PRECISION NOT NULL, epaisseur DOUBLE PRECISION DEFAULT NULL, forme VARCHAR(10) NOT NULL, technique VARCHAR(255) NOT NULL, support VARCHAR(255) NOT NULL, histoire CLOB NOT NULL, pensee CLOB NOT NULL, photos CLOB NOT NULL, seed INTEGER NOT NULL, position INTEGER NOT NULL, parcours_annee INTEGER DEFAULT NULL, parcours_lieu VARCHAR(160) DEFAULT NULL, parcours_mot CLOB DEFAULT NULL, salle_id INTEGER NOT NULL, CONSTRAINT FK_35FE2EFEDC304035 FOREIGN KEY (salle_id) REFERENCES salle (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_35FE2EFE989D9B62 ON oeuvre (slug)');
        $this->addSql('CREATE INDEX IDX_35FE2EFEDC304035 ON oeuvre (salle_id)');
        $this->addSql('CREATE TABLE salle (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, slug VARCHAR(60) NOT NULL, nom VARCHAR(120) NOT NULL, accroche VARCHAR(255) NOT NULL, intro CLOB NOT NULL, position INTEGER NOT NULL, couverture VARCHAR(80) DEFAULT NULL, parent_id INTEGER DEFAULT NULL, CONSTRAINT FK_4E977E5C727ACA70 FOREIGN KEY (parent_id) REFERENCES salle (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_4E977E5C989D9B62 ON salle (slug)');
        $this->addSql('CREATE INDEX IDX_4E977E5C727ACA70 ON salle (parent_id)');
        $this->addSql('CREATE TABLE utilisateur (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, email VARCHAR(180) NOT NULL, nom VARCHAR(120) NOT NULL, roles CLOB NOT NULL, password VARCHAR(255) NOT NULL)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_1D1C63B3E7927C74 ON utilisateur (email)');
        $this->addSql('CREATE TABLE messenger_messages (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, body CLOB NOT NULL, headers CLOB NOT NULL, queue_name VARCHAR(190) NOT NULL, created_at DATETIME NOT NULL, available_at DATETIME NOT NULL, delivered_at DATETIME DEFAULT NULL)');
        $this->addSql('CREATE INDEX IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750 ON messenger_messages (queue_name, available_at, delivered_at, id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE abonne_lettre');
        $this->addSql('DROP TABLE contenu');
        $this->addSql('DROP TABLE exposition');
        $this->addSql('DROP TABLE oeuvre');
        $this->addSql('DROP TABLE salle');
        $this->addSql('DROP TABLE utilisateur');
        $this->addSql('DROP TABLE messenger_messages');
    }
}
