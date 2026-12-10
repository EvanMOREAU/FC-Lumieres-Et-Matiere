<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261210135049 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Lettres de l\'atelier : messages reçus depuis le site';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE message (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, objet VARCHAR(20) NOT NULL, nom VARCHAR(120) NOT NULL, email VARCHAR(180) NOT NULL, texte CLOB NOT NULL, oeuvre_titre VARCHAR(160) DEFAULT NULL, details CLOB NOT NULL, statut VARCHAR(10) NOT NULL, recu_le DATETIME NOT NULL, oeuvre_id INTEGER DEFAULT NULL, CONSTRAINT FK_B6BD307F88194DE8 FOREIGN KEY (oeuvre_id) REFERENCES oeuvre (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_B6BD307F88194DE8 ON message (oeuvre_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE message');
    }
}
