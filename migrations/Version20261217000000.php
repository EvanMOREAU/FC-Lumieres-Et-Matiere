<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Photos des événements ; le statut « sur commande » disparaît (ces œuvres passent en vendues)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE photo_evenement (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, chemin VARCHAR(255) NOT NULL, largeur INTEGER NOT NULL, hauteur INTEGER NOT NULL, poids INTEGER NOT NULL, exposition_id INTEGER NOT NULL, CONSTRAINT FK_6D83E3F88ED476F FOREIGN KEY (exposition_id) REFERENCES exposition (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_6D83E3F88ED476F ON photo_evenement (exposition_id)');
        $this->addSql("UPDATE oeuvre SET statut = 'vendue' WHERE statut = 'commande'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE photo_evenement');
    }
}
