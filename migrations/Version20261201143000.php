<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201143000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'SEO accompagnement : chef de projet et référent développeur.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE seo_accompaniment ADD project_manager_id INT DEFAULT NULL, ADD developer_referent_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE seo_accompaniment ADD CONSTRAINT FK_SEO_ACCOMPANIMENT_PROJECT_MANAGER FOREIGN KEY (project_manager_id) REFERENCES `user` (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE seo_accompaniment ADD CONSTRAINT FK_SEO_ACCOMPANIMENT_DEVELOPER_REFERENT FOREIGN KEY (developer_referent_id) REFERENCES `user` (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_SEO_ACCOMPANIMENT_PROJECT_MANAGER ON seo_accompaniment (project_manager_id)');
        $this->addSql('CREATE INDEX IDX_SEO_ACCOMPANIMENT_DEVELOPER_REFERENT ON seo_accompaniment (developer_referent_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE seo_accompaniment DROP FOREIGN KEY FK_SEO_ACCOMPANIMENT_PROJECT_MANAGER');
        $this->addSql('ALTER TABLE seo_accompaniment DROP FOREIGN KEY FK_SEO_ACCOMPANIMENT_DEVELOPER_REFERENT');
        $this->addSql('DROP INDEX IDX_SEO_ACCOMPANIMENT_PROJECT_MANAGER ON seo_accompaniment');
        $this->addSql('DROP INDEX IDX_SEO_ACCOMPANIMENT_DEVELOPER_REFERENT ON seo_accompaniment');
        $this->addSql('ALTER TABLE seo_accompaniment DROP project_manager_id, DROP developer_referent_id');
    }
}
