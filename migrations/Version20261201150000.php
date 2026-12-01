<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Référent par sujet SEO, types d’optis techniques et priorité site CDP.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE seo_intervention_type ADD developer_referent_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE seo_intervention_type ADD CONSTRAINT FK_SEO_TYPE_DEVELOPER_REFERENT FOREIGN KEY (developer_referent_id) REFERENCES `user` (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_SEO_TYPE_DEVELOPER_REFERENT ON seo_intervention_type (developer_referent_id)');

        $this->addSql('ALTER TABLE seo_accompaniment ADD priority TINYINT(1) DEFAULT 0 NOT NULL');

        // Realigne le catalogue sur les sujets d’optis annoncés aux CDP (ids seed initiaux).
        $this->addSql("UPDATE seo_intervention_type SET name = 'robots.txt', position = 10 WHERE id = 1");
        $this->addSql("UPDATE seo_intervention_type SET name = 'Sitemap', position = 20 WHERE id = 2");
        $this->addSql("UPDATE seo_intervention_type SET name = 'Schémas', position = 30 WHERE id = 3");
        $this->addSql("UPDATE seo_intervention_type SET name = 'Temps de chargement', position = 40 WHERE id = 4");
        $this->addSql("UPDATE seo_intervention_type SET name = 'Accessibilité', position = 50 WHERE id = 5");
        $this->addSql("INSERT INTO seo_intervention_type (name, position)
            SELECT 'Contenu', 60 FROM DUAL
            WHERE NOT EXISTS (SELECT 1 FROM seo_intervention_type WHERE name = 'Contenu')");
        $this->addSql("INSERT INTO seo_intervention_type (name, position)
            SELECT 'Netlinking', 70 FROM DUAL
            WHERE NOT EXISTS (SELECT 1 FROM seo_intervention_type WHERE name = 'Netlinking')");
        $this->addSql("INSERT INTO seo_intervention_type (name, position)
            SELECT 'Autres', 80 FROM DUAL
            WHERE NOT EXISTS (SELECT 1 FROM seo_intervention_type WHERE name = 'Autres')");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE seo_accompaniment DROP priority');
        $this->addSql('ALTER TABLE seo_intervention_type DROP FOREIGN KEY FK_SEO_TYPE_DEVELOPER_REFERENT');
        $this->addSql('DROP INDEX IDX_SEO_TYPE_DEVELOPER_REFERENT ON seo_intervention_type');
        $this->addSql('ALTER TABLE seo_intervention_type DROP developer_referent_id');

        $this->addSql("UPDATE seo_intervention_type SET name = 'Audit technique', position = 10 WHERE id = 1");
        $this->addSql("UPDATE seo_intervention_type SET name = 'Contenu', position = 20 WHERE id = 2");
        $this->addSql("UPDATE seo_intervention_type SET name = 'Netlinking', position = 30 WHERE id = 3");
        $this->addSql("UPDATE seo_intervention_type SET name = 'Technique', position = 40 WHERE id = 4");
        $this->addSql("UPDATE seo_intervention_type SET name = 'Reporting', position = 50 WHERE id = 5");
        $this->addSql("DELETE FROM seo_intervention_type WHERE name IN ('Autres') AND NOT EXISTS (
            SELECT 1 FROM seo_intervention i WHERE i.type_id = seo_intervention_type.id
        )");
    }
}
