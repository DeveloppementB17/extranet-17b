<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Entreprises supplémentaires accessibles pour un compte client.
 */
final class Version20261202170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Table user_accessible_entreprise : multi-entreprises pour les comptes clients.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE user_accessible_entreprise (user_id INT NOT NULL, entreprise_id INT NOT NULL, INDEX IDX_UA_ENT_USER (user_id), INDEX IDX_UA_ENT_ENTREPRISE (entreprise_id), PRIMARY KEY (user_id, entreprise_id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE user_accessible_entreprise ADD CONSTRAINT FK_UA_ENT_USER FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user_accessible_entreprise ADD CONSTRAINT FK_UA_ENT_ENTREPRISE FOREIGN KEY (entreprise_id) REFERENCES entreprise (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user_accessible_entreprise DROP FOREIGN KEY FK_UA_ENT_USER');
        $this->addSql('ALTER TABLE user_accessible_entreprise DROP FOREIGN KEY FK_UA_ENT_ENTREPRISE');
        $this->addSql('DROP TABLE user_accessible_entreprise');
    }
}
