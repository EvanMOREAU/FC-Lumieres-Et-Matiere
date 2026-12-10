<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Double authentification des comptes d\'administration';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE utilisateur ADD COLUMN totp_cle VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE utilisateur ADD COLUMN totp_dernier_pas INTEGER DEFAULT NULL');
        $this->addSql('ALTER TABLE utilisateur ADD COLUMN codes_secours CLOB DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE utilisateur DROP COLUMN totp_cle');
        $this->addSql('ALTER TABLE utilisateur DROP COLUMN totp_dernier_pas');
        $this->addSql('ALTER TABLE utilisateur DROP COLUMN codes_secours');
    }
}
