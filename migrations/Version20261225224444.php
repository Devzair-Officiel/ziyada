<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Image du haut de l'accueil gérée depuis l'admin (page « Haut de l'accueil »).
 */
final class Version20261225224444 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Setting : ajoute les colonnes de l\'image du haut de l\'accueil (clés des variantes paysage et portrait, dimensions, portrait envoyé à part).';
    }

    public function up(Schema $schema): void
    {
        // Généré par migrations:diff, relu : ajouts seuls, colonnes facultatives ou avec valeur par
        // défaut, aucune donnée existante touchée (le Setting existant reste sans image).
        $this->addSql('ALTER TABLE setting ADD home_hero_image_key VARCHAR(32) DEFAULT NULL');
        $this->addSql('ALTER TABLE setting ADD home_hero_image_width INT DEFAULT NULL');
        $this->addSql('ALTER TABLE setting ADD home_hero_image_height INT DEFAULT NULL');
        $this->addSql('ALTER TABLE setting ADD home_hero_portrait_key VARCHAR(32) DEFAULT NULL');
        $this->addSql('ALTER TABLE setting ADD home_hero_portrait_custom BOOLEAN DEFAULT false NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // Les fichiers déjà générés sous public/assets/images/home/ ne sont pas supprimés.
        $this->addSql('ALTER TABLE setting DROP home_hero_image_key');
        $this->addSql('ALTER TABLE setting DROP home_hero_image_width');
        $this->addSql('ALTER TABLE setting DROP home_hero_image_height');
        $this->addSql('ALTER TABLE setting DROP home_hero_portrait_key');
        $this->addSql('ALTER TABLE setting DROP home_hero_portrait_custom');
    }
}
