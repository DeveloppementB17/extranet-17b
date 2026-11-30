<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'SEO : enveloppe annuelle en heures, suppression de l’enveloppe mensuelle.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE seo_accompaniment ADD yearly_hours INT DEFAULT 0 NOT NULL');
        $this->addSql('UPDATE seo_accompaniment SET yearly_hours = FLOOR(yearly_minutes / 60)');
        $this->addSql('ALTER TABLE seo_accompaniment DROP yearly_minutes, DROP monthly_minutes');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE seo_accompaniment ADD yearly_minutes INT DEFAULT 0 NOT NULL, ADD monthly_minutes INT DEFAULT 0 NOT NULL');
        $this->addSql('UPDATE seo_accompaniment SET yearly_minutes = yearly_hours * 60');
        $this->addSql('ALTER TABLE seo_accompaniment DROP yearly_hours');
    }
}
