<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Lettre d\'information, confirmation des inscriptions, adresses de connexion connues';
    }

    public function up(Schema $schema): void
    {
        // les personnes déjà inscrites le restent
        $this->addSql('ALTER TABLE abonne_lettre ADD COLUMN confirme BOOLEAN DEFAULT 1 NOT NULL');
        $this->addSql('ALTER TABLE utilisateur ADD COLUMN ips_connues CLOB DEFAULT NULL');
        $this->addSql('CREATE TABLE campagne (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, sujet VARCHAR(150) NOT NULL, texte CLOB NOT NULL, statut VARCHAR(12) NOT NULL, cree_le DATETIME NOT NULL, curseur INTEGER NOT NULL, envoyes INTEGER NOT NULL, echecs INTEGER NOT NULL)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE campagne');
        $this->addSql('ALTER TABLE abonne_lettre DROP COLUMN confirme');
        $this->addSql('ALTER TABLE utilisateur DROP COLUMN ips_connues');
    }
}
