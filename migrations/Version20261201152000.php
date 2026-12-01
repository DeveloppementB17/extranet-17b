<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201152000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute une description / guide WYSIWYG aux types d’intervention SEO.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE seo_intervention_type ADD description LONGTEXT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE seo_intervention_type DROP description');
    }
}
