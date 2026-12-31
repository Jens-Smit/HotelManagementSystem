<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270401120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Aufbettung (Anzahl je Wohnung, Preis pro Person/Nacht mit Saison-Override) und globale Services mit Wohnungszuweisung, Saison-Preisen und Pflicht/Optional-Flag';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE rooms ADD extra_beds INT DEFAULT NULL, ADD extra_bed_price NUMERIC(10, 2) DEFAULT NULL');
        $this->addSql('ALTER TABLE season_prices ADD extra_bed_price NUMERIC(10, 2) DEFAULT NULL');
        $this->addSql('ALTER TABLE bookings ADD extra_beds INT DEFAULT NULL');

        $this->addSql('CREATE TABLE services (id BINARY(16) NOT NULL, name VARCHAR(100) NOT NULL, description LONGTEXT DEFAULT NULL, pricing_type VARCHAR(40) NOT NULL, base_price NUMERIC(10, 2) NOT NULL, is_required TINYINT(1) NOT NULL, is_active TINYINT(1) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, INDEX idx_service_active (is_active), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4');

        $this->addSql('CREATE TABLE room_services (id BINARY(16) NOT NULL, room_id BINARY(16) NOT NULL, service_id BINARY(16) NOT NULL, INDEX idx_room_service_room (room_id), UNIQUE INDEX unique_room_service (room_id, service_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4');

        $this->addSql('CREATE TABLE service_season_prices (id BINARY(16) NOT NULL, service_id BINARY(16) NOT NULL, season_price_id BINARY(16) NOT NULL, price NUMERIC(10, 2) NOT NULL, UNIQUE INDEX unique_service_season (service_id, season_price_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4');

        $this->addSql('CREATE TABLE booking_services (id BINARY(16) NOT NULL, booking_id BINARY(16) NOT NULL, service_id BINARY(16) DEFAULT NULL, service_name VARCHAR(100) NOT NULL, pricing_type VARCHAR(40) NOT NULL, unit_price NUMERIC(10, 2) NOT NULL, quantity INT NOT NULL, total_price NUMERIC(10, 2) NOT NULL, INDEX idx_booking_service_booking (booking_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4');

        $this->addSql('ALTER TABLE room_services ADD CONSTRAINT FK_room_services_room FOREIGN KEY (room_id) REFERENCES rooms (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE room_services ADD CONSTRAINT FK_room_services_service FOREIGN KEY (service_id) REFERENCES services (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE service_season_prices ADD CONSTRAINT FK_service_season_service FOREIGN KEY (service_id) REFERENCES services (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE service_season_prices ADD CONSTRAINT FK_service_season_season FOREIGN KEY (season_price_id) REFERENCES season_prices (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE booking_services ADD CONSTRAINT FK_booking_service_booking FOREIGN KEY (booking_id) REFERENCES bookings (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE booking_services ADD CONSTRAINT FK_booking_service_service FOREIGN KEY (service_id) REFERENCES services (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE booking_services DROP FOREIGN KEY FK_booking_service_service');
        $this->addSql('ALTER TABLE booking_services DROP FOREIGN KEY FK_booking_service_booking');
        $this->addSql('ALTER TABLE service_season_prices DROP FOREIGN KEY FK_service_season_season');
        $this->addSql('ALTER TABLE service_season_prices DROP FOREIGN KEY FK_service_season_service');
        $this->addSql('ALTER TABLE room_services DROP FOREIGN KEY FK_room_services_service');
        $this->addSql('ALTER TABLE room_services DROP FOREIGN KEY FK_room_services_room');
        $this->addSql('DROP TABLE booking_services');
        $this->addSql('DROP TABLE service_season_prices');
        $this->addSql('DROP TABLE room_services');
        $this->addSql('DROP TABLE services');
        $this->addSql('ALTER TABLE bookings DROP extra_beds');
        $this->addSql('ALTER TABLE season_prices DROP extra_bed_price');
        $this->addSql('ALTER TABLE rooms DROP extra_beds, DROP extra_bed_price');
    }
}
