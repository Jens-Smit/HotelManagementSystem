<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270301120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'iCal-Export: Token pro Wohnung (ical_export_token) für den öffentlichen Belegungs-Feed';
    }

    public function up(Schema $schema): void
    {
        // Erst nullable anlegen (Tabelle kann Zeilen enthalten), dann befüllen und auf NOT NULL ziehen
        $this->addSql('ALTER TABLE rooms ADD ical_export_token VARCHAR(64) DEFAULT NULL');
        $this->addSql('UPDATE rooms SET ical_export_token = REPLACE(UUID(), \'-\', \'\') WHERE ical_export_token IS NULL');
        $this->addSql('ALTER TABLE rooms MODIFY ical_export_token VARCHAR(64) NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_ROOMS_ICAL_EXPORT_TOKEN ON rooms (ical_export_token)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_ROOMS_ICAL_EXPORT_TOKEN ON rooms');
        $this->addSql('ALTER TABLE rooms DROP ical_export_token');
    }
}
