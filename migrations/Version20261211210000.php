<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261211210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Clés d\'accès (passkeys) des comptes';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE passkey (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, user_id INTEGER NOT NULL, identifiant VARCHAR(700) NOT NULL, cle_publique CLOB NOT NULL, compteur INTEGER NOT NULL, nom VARCHAR(80) NOT NULL, cree_le DATETIME NOT NULL, utilise_le DATETIME DEFAULT NULL, CONSTRAINT FK_PASSKEY_USER FOREIGN KEY (user_id) REFERENCES utilisateur (id) ON UPDATE NO ACTION ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_85347CC90409EC ON passkey (identifiant)');
        $this->addSql('CREATE INDEX IDX_85347CA76ED395 ON passkey (user_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE passkey');
    }
}
