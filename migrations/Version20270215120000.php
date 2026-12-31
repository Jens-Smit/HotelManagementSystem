<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270215120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Login- und Rechteerweiterung: Admin-Einladungen (admin_invitations) und Gäste-Magic-Link-Tokens (guest_access_tokens)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE admin_invitations (id INT AUTO_INCREMENT NOT NULL, email VARCHAR(180) NOT NULL, token_hash VARCHAR(128) NOT NULL, expires_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', used_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', invited_by_id INT DEFAULT NULL, created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_6A409D557247258E (invited_by_id), INDEX idx_admin_invitation_token (token_hash), UNIQUE INDEX UNIQ_6A409D55F9D6E34 (token_hash), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE admin_invitations ADD CONSTRAINT FK_6A409D557247258E FOREIGN KEY (invited_by_id) REFERENCES `user` (id) ON DELETE SET NULL');
        $this->addSql('CREATE TABLE guest_access_tokens (id INT AUTO_INCREMENT NOT NULL, guest_email VARCHAR(180) NOT NULL, token_hash VARCHAR(128) NOT NULL, expires_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX idx_guest_access_token (token_hash), UNIQUE INDEX UNIQ_9D7B5E5BF9D6E34 (token_hash), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE admin_invitations DROP FOREIGN KEY FK_6A409D557247258E');
        $this->addSql('DROP TABLE admin_invitations');
        $this->addSql('DROP TABLE guest_access_tokens');
    }
}
