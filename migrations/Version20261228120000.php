<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Admin-Bereich 2.0: Google-iCal-Kanal und Sync-Fehlerfelder auf rooms, guest_count auf bookings, Tabellen season_prices und settings';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE rooms ADD ical_url_google VARCHAR(500) DEFAULT NULL, ADD last_sync_google DATETIME DEFAULT NULL, ADD last_sync_error_booking VARCHAR(1000) DEFAULT NULL, ADD last_sync_error_homeaway VARCHAR(1000) DEFAULT NULL, ADD last_sync_error_google VARCHAR(1000) DEFAULT NULL');
        $this->addSql('ALTER TABLE bookings ADD guest_count INT DEFAULT NULL');
        $this->addSql('CREATE TABLE season_prices (id BINARY(16) NOT NULL, room_id BINARY(16) NOT NULL, name VARCHAR(100) NOT NULL, start_date DATE NOT NULL, end_date DATE NOT NULL, price_per_night NUMERIC(10, 2) NOT NULL, cleaning_fee NUMERIC(10, 2) DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX unique_season_range ON season_prices (room_id, start_date, end_date)');
        $this->addSql('CREATE INDEX idx_season_room_dates ON season_prices (room_id, start_date, end_date)');
        $this->addSql('CREATE TABLE settings (setting_key VARCHAR(100) NOT NULL, setting_value VARCHAR(500) DEFAULT NULL, updated_at DATETIME NOT NULL, PRIMARY KEY(setting_key))');
        $this->addSql('ALTER TABLE season_prices ADD CONSTRAINT FK_49910A2A54177093 FOREIGN KEY (room_id) REFERENCES rooms (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE season_prices DROP FOREIGN KEY FK_49910A2A54177093');
        $this->addSql('DROP TABLE season_prices');
        $this->addSql('DROP TABLE settings');
        $this->addSql('ALTER TABLE rooms DROP ical_url_google, DROP last_sync_google, DROP last_sync_error_booking, DROP last_sync_error_homeaway, DROP last_sync_error_google');
        $this->addSql('ALTER TABLE bookings DROP guest_count');
    }
}
