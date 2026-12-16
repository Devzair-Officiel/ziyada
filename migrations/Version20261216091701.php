<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261216091701 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Produit bien-être : ajoute ingrédients, conseils d\'utilisation, précautions d\'emploi et contenance ; supprime les 12 champs miel (dégustation, texture, couleur, analyse).';
    }

    public function up(Schema $schema): void
    {
        // Généré par migrations:diff, puis corrigé : DBAL proposait RENAME COLUMN lab_analysis TO
        // ingredients (et net_quantity TO tasting_intensity dans down()), ce qui aurait recopié des
        // données d'une colonne dans l'autre. Ajouts et suppressions explicites à la place.
        $this->addSql('ALTER TABLE product ADD ingredients TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE product ADD usage_instructions TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE product ADD precautions TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE product ADD net_quantity INT DEFAULT NULL');
        $this->addSql('ALTER TABLE product ADD net_quantity_unit VARCHAR(20) DEFAULT NULL');
        $this->addSql('ALTER TABLE product DROP tasting_profile');
        $this->addSql('ALTER TABLE product DROP tasting_intensity');
        $this->addSql('ALTER TABLE product DROP tasting_aromatic');
        $this->addSql('ALTER TABLE product DROP tasting_sweetness');
        $this->addSql('ALTER TABLE product DROP tasting_fluidity');
        $this->addSql('ALTER TABLE product DROP tasting_tags');
        $this->addSql('ALTER TABLE product DROP texture_label');
        $this->addSql('ALTER TABLE product DROP color_label');
        $this->addSql('ALTER TABLE product DROP aromatic_notes');
        $this->addSql('ALTER TABLE product DROP tasting_suggestion');
        $this->addSql('ALTER TABLE product DROP has_lab_analysis');
        $this->addSql('ALTER TABLE product DROP lab_analysis');
    }

    public function down(Schema $schema): void
    {
        // Colonnes recréées vides : les données supprimées par up() ne reviennent pas.
        $this->addSql('ALTER TABLE product ADD tasting_profile VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE product ADD tasting_intensity INT DEFAULT NULL');
        $this->addSql('ALTER TABLE product ADD tasting_aromatic INT DEFAULT NULL');
        $this->addSql('ALTER TABLE product ADD tasting_sweetness INT DEFAULT NULL');
        $this->addSql('ALTER TABLE product ADD tasting_fluidity INT DEFAULT NULL');
        $this->addSql('ALTER TABLE product ADD tasting_tags VARCHAR(500) DEFAULT NULL');
        $this->addSql('ALTER TABLE product ADD texture_label VARCHAR(150) DEFAULT NULL');
        $this->addSql('ALTER TABLE product ADD color_label VARCHAR(80) DEFAULT NULL');
        $this->addSql('ALTER TABLE product ADD aromatic_notes VARCHAR(500) DEFAULT NULL');
        $this->addSql('ALTER TABLE product ADD tasting_suggestion VARCHAR(500) DEFAULT NULL');
        $this->addSql('ALTER TABLE product ADD has_lab_analysis BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE product ADD lab_analysis TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE product DROP ingredients');
        $this->addSql('ALTER TABLE product DROP usage_instructions');
        $this->addSql('ALTER TABLE product DROP precautions');
        $this->addSql('ALTER TABLE product DROP net_quantity');
        $this->addSql('ALTER TABLE product DROP net_quantity_unit');
    }
}
