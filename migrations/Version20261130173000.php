<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130173000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Module suivi SEO : types, accompagnements et interventions.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE seo_intervention_type (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(120) NOT NULL, position INT DEFAULT 0 NOT NULL, UNIQUE INDEX uniq_seo_intervention_type_name (name), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE seo_accompaniment (id INT AUTO_INCREMENT NOT NULL, entreprise_id INT NOT NULL, enabled TINYINT(1) DEFAULT 0 NOT NULL, yearly_minutes INT DEFAULT 0 NOT NULL, monthly_minutes INT DEFAULT 0 NOT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, updated_at DATETIME DEFAULT NULL, UNIQUE INDEX uniq_seo_accompaniment_entreprise (entreprise_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE seo_intervention (id INT AUTO_INCREMENT NOT NULL, type_id INT NOT NULL, entreprise_id INT NOT NULL, created_by_id INT NOT NULL, status VARCHAR(20) NOT NULL, title VARCHAR(255) DEFAULT NULL, description LONGTEXT DEFAULT NULL, duration_minutes INT DEFAULT NULL, gain VARCHAR(255) DEFAULT NULL, planned_at DATETIME DEFAULT NULL, done_at DATETIME DEFAULT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, INDEX idx_seo_intervention_status (status), INDEX idx_seo_intervention_done_at (done_at), INDEX IDX_SEO_INTERVENTION_TYPE (type_id), INDEX IDX_SEO_INTERVENTION_ENTREPRISE (entreprise_id), INDEX IDX_SEO_INTERVENTION_CREATED_BY (created_by_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE seo_accompaniment ADD CONSTRAINT FK_SEO_ACCOMPANIMENT_ENTREPRISE FOREIGN KEY (entreprise_id) REFERENCES entreprise (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE seo_intervention ADD CONSTRAINT FK_SEO_INTERVENTION_TYPE FOREIGN KEY (type_id) REFERENCES seo_intervention_type (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE seo_intervention ADD CONSTRAINT FK_SEO_INTERVENTION_ENTREPRISE FOREIGN KEY (entreprise_id) REFERENCES entreprise (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE seo_intervention ADD CONSTRAINT FK_SEO_INTERVENTION_CREATED_BY FOREIGN KEY (created_by_id) REFERENCES `user` (id) ON DELETE RESTRICT');

        $this->addSql("INSERT INTO seo_intervention_type (name, position) VALUES
            ('Audit technique', 10),
            ('Contenu', 20),
            ('Netlinking', 30),
            ('Technique', 40),
            ('Reporting', 50)
        ");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE seo_intervention DROP FOREIGN KEY FK_SEO_INTERVENTION_CREATED_BY');
        $this->addSql('ALTER TABLE seo_intervention DROP FOREIGN KEY FK_SEO_INTERVENTION_ENTREPRISE');
        $this->addSql('ALTER TABLE seo_intervention DROP FOREIGN KEY FK_SEO_INTERVENTION_TYPE');
        $this->addSql('ALTER TABLE seo_accompaniment DROP FOREIGN KEY FK_SEO_ACCOMPANIMENT_ENTREPRISE');
        $this->addSql('DROP TABLE seo_intervention');
        $this->addSql('DROP TABLE seo_accompaniment');
        $this->addSql('DROP TABLE seo_intervention_type');
    }
}
