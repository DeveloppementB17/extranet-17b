<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130183000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'SEO interventions : suppression du champ gain.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE seo_intervention DROP gain');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE seo_intervention ADD gain VARCHAR(255) DEFAULT NULL');
    }
}
