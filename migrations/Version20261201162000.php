<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201162000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute le mois/année de renouvellement SEO (Date RDV -1).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE seo_accompaniment ADD renewal_month INT DEFAULT NULL, ADD renewal_year INT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE seo_accompaniment DROP renewal_month, DROP renewal_year');
    }
}
