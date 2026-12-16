<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Système d’alertes entreprise (extensible) — config + suivi d’envoi email.
 */
final class Version20261216120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tables entreprise_alert_config et entreprise_alert_dispatch (alertes crédits temps et futures).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE entreprise_alert_config (id INT AUTO_INCREMENT NOT NULL, entreprise_id INT NOT NULL, type VARCHAR(64) NOT NULL, enabled TINYINT(1) DEFAULT 0 NOT NULL, settings JSON NOT NULL, recipient_emails JSON NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, INDEX IDX_EAC_ENTREPRISE (entreprise_id), UNIQUE INDEX uniq_entreprise_alert_type (entreprise_id, type), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE entreprise_alert_dispatch (id INT AUTO_INCREMENT NOT NULL, config_id INT NOT NULL, reference_key VARCHAR(120) NOT NULL, fingerprint VARCHAR(64) NOT NULL, email_sent_at DATETIME NOT NULL, resolved_at DATETIME DEFAULT NULL, payload JSON NOT NULL, INDEX IDX_EAD_CONFIG (config_id), INDEX idx_alert_dispatch_lookup (config_id, reference_key, fingerprint), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE entreprise_alert_config ADD CONSTRAINT FK_EAC_ENTREPRISE FOREIGN KEY (entreprise_id) REFERENCES entreprise (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE entreprise_alert_dispatch ADD CONSTRAINT FK_EAD_CONFIG FOREIGN KEY (config_id) REFERENCES entreprise_alert_config (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE entreprise_alert_dispatch DROP FOREIGN KEY FK_EAD_CONFIG');
        $this->addSql('ALTER TABLE entreprise_alert_config DROP FOREIGN KEY FK_EAC_ENTREPRISE');
        $this->addSql('DROP TABLE entreprise_alert_dispatch');
        $this->addSql('DROP TABLE entreprise_alert_config');
    }
}
