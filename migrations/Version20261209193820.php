<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261209193820 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE oeuvre ADD COLUMN phare BOOLEAN DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE oeuvre ADD COLUMN accueil BOOLEAN DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TEMPORARY TABLE __temp__oeuvre AS SELECT id, slug, titre, annee, statut, prix, largeur, hauteur, epaisseur, forme, technique, support, histoire, pensee, photos, seed, position, parcours_annee, parcours_lieu, parcours_mot, salle_id FROM oeuvre');
        $this->addSql('DROP TABLE oeuvre');
        $this->addSql('CREATE TABLE oeuvre (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, slug VARCHAR(80) NOT NULL, titre VARCHAR(160) NOT NULL, annee INTEGER DEFAULT NULL, statut VARCHAR(20) NOT NULL, prix INTEGER DEFAULT NULL, largeur DOUBLE PRECISION NOT NULL, hauteur DOUBLE PRECISION NOT NULL, epaisseur DOUBLE PRECISION DEFAULT NULL, forme VARCHAR(10) NOT NULL, technique VARCHAR(255) NOT NULL, support VARCHAR(255) NOT NULL, histoire CLOB NOT NULL, pensee CLOB NOT NULL, photos CLOB NOT NULL, seed INTEGER NOT NULL, position INTEGER NOT NULL, parcours_annee INTEGER DEFAULT NULL, parcours_lieu VARCHAR(160) DEFAULT NULL, parcours_mot CLOB DEFAULT NULL, salle_id INTEGER NOT NULL, CONSTRAINT FK_35FE2EFEDC304035 FOREIGN KEY (salle_id) REFERENCES salle (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO oeuvre (id, slug, titre, annee, statut, prix, largeur, hauteur, epaisseur, forme, technique, support, histoire, pensee, photos, seed, position, parcours_annee, parcours_lieu, parcours_mot, salle_id) SELECT id, slug, titre, annee, statut, prix, largeur, hauteur, epaisseur, forme, technique, support, histoire, pensee, photos, seed, position, parcours_annee, parcours_lieu, parcours_mot, salle_id FROM __temp__oeuvre');
        $this->addSql('DROP TABLE __temp__oeuvre');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_35FE2EFE989D9B62 ON oeuvre (slug)');
        $this->addSql('CREATE INDEX IDX_35FE2EFEDC304035 ON oeuvre (salle_id)');
    }
}
