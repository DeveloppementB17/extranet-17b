<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'SEO accompagnement : numéro de dossier.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE seo_accompaniment ADD dossier_number VARCHAR(120) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE seo_accompaniment DROP dossier_number');
    }
}
