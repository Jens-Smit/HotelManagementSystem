<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Gleicht das Datenbank-Schema mit dem ORM-Mapping ab:
 * - Entfernt den Unique-Index unique_booking auf bookings. Überlappende
 *   Buchungen werden ausschließlich über die Konfliktprüfung mit
 *   pessimistischem Locking im BookingService verhindert; der Index
 *   blockierte legitime Folgebuchungen nach Storno desselben Zeitraums.
 * - Benennt Indizes auf die von Doctrine erwarteten Namen um und
 *   korrigiert Spaltentypen (u. a. Messenger-Tabellen).
 *
 * RENAME INDEX wird erst ab MySQL 8.0 / MariaDB 10.5.2 unterstützt und
 * ist daher durch CREATE INDEX + DROP INDEX ersetzt. Alle Index-Operationen
 * sind über information_schema-Abfragen idempotent, damit ein nach einem
 * Teil-Fehler (DDL committet implizit) wiederholter Lauf durchläuft.
 */
final class Version20270601120000 extends AbstractMigration
{
    /**
     * Löst den tatsächlich gespeicherten Index-Namen case-insensitiv auf
     * (MySQL legt FK-Indizes mit dem exakten Constraint-Namen an, z. B.
     * FK_service_season_season, während DROP INDEX den Namen exakt verlangt).
     */
    private function findIndexName(string $table, string $index): ?string
    {
        $name = $this->connection->fetchOne(
            'SELECT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND LOWER(INDEX_NAME) = ? GROUP BY INDEX_NAME LIMIT 1',
            [$table, strtolower($index)]
        );

        if ($name === null || $name === false || $name === '') {
            return null;
        }

        return (string) $name;
    }

    private function createIndex(string $index, string $table, array $columns, bool $unique = false): void
    {
        if ($this->findIndexName($table, $index) !== null) {
            return;
        }

        $columnList = implode(', ', $columns);
        $this->connection->executeStatement(sprintf('CREATE %sINDEX %s ON %s (%s)', $unique ? 'UNIQUE ' : '', $index, $table, $columnList));
    }

    private function dropIndex(string $index, string $table): void
    {
        $existing = $this->findIndexName($table, $index);

        if ($existing === null) {
            return;
        }

        $this->connection->executeStatement(sprintf('DROP INDEX %s ON %s', $existing, $table));
    }

    /**
     * Benennt einen Index um. Die Operationen werden direkt bei der Planung
     * ausgeführt und atomar kombiniert (DROP + ADD in einer ALTER-TABLE-
     * Anweisung), damit die Spalte nie ohne Index-Deckung bleibt und
     * automatische FK-Index-Änderungen durch die Datenbank (MariaDB ersetzt
     * den Auto-Index beim CREATE INDEX auf der FK-Spalte) nicht zu veralteten
     * Planungsständen führen.
     */
    private function renameIndex(string $oldIndex, string $newIndex, string $table, array $columns, bool $unique = false): void
    {
        $old = $this->findIndexName($table, $oldIndex);
        $new = $this->findIndexName($table, $newIndex);

        if ($old === null && $new === null) {
            $columnList = implode(', ', $columns);
            $this->connection->executeStatement(sprintf('CREATE %sINDEX %s ON %s (%s)', $unique ? 'UNIQUE ' : '', $newIndex, $table, $columnList));

            return;
        }

        if ($old !== null && $new !== null) {
            $this->connection->executeStatement(sprintf('DROP INDEX %s ON %s', $old, $table));

            return;
        }

        if ($new !== null || $old === null) {
            return;
        }

        $columnList = implode(', ', $columns);
        $this->connection->executeStatement(sprintf('ALTER TABLE %s DROP INDEX %s, ADD %sINDEX %s (%s)', $table, $old, $unique ? 'UNIQUE ' : '', $newIndex, $columnList));
    }

    public function getDescription(): string
    {
        return 'Schema-Abgleich mit dem ORM-Mapping: unique_booking entfernen, Indexnamen und Spaltentypen angleichen';
    }

    public function up(Schema $schema): void
    {
        $this->dropIndex('unique_booking', 'bookings');
        $this->addSql('ALTER TABLE guest_access_tokens CHANGE expires_at expires_at DATETIME NOT NULL, CHANGE created_at created_at DATETIME NOT NULL');
        $this->renameIndex('uniq_9d7b5e5bf9d6e34', 'UNIQ_DD79344B3BC57DA', 'guest_access_tokens', ['token_hash'], true);
        $this->dropIndex('idx_season_room_dates', 'season_prices');
        $this->addSql('ALTER TABLE season_prices CHANGE cleaning_fee cleaning_fee NUMERIC(10, 2) DEFAULT NULL, CHANGE extra_bed_price extra_bed_price NUMERIC(10, 2) DEFAULT NULL');
        $this->renameIndex('fk_service_season_season', 'IDX_220F29695AE2C2BD', 'service_season_prices', ['season_price_id']);
        $this->addSql('ALTER TABLE availability_snapshots CHANGE room_id room_id BINARY(16)');
        $this->addSql('ALTER TABLE bookings CHANGE guest_phone guest_phone VARCHAR(50) DEFAULT NULL, CHANGE external_id external_id VARCHAR(100) DEFAULT NULL, CHANGE payment_status payment_status VARCHAR(20) DEFAULT \'none\' NOT NULL, CHANGE deposit_amount deposit_amount NUMERIC(10, 2) DEFAULT NULL, CHANGE deposit_due_date deposit_due_date DATE DEFAULT NULL, CHANGE deposit_paid_at deposit_paid_at DATETIME DEFAULT NULL, CHANGE deposit_reminder_sent_at deposit_reminder_sent_at DATETIME DEFAULT NULL, CHANGE deposit_cancel_date deposit_cancel_date DATE DEFAULT NULL');
        $this->addSql('ALTER TABLE admin_invitations CHANGE expires_at expires_at DATETIME NOT NULL, CHANGE used_at used_at DATETIME DEFAULT NULL, CHANGE created_at created_at DATETIME NOT NULL');
        $this->renameIndex('uniq_6a409d55f9d6e34', 'UNIQ_BE3D59A7B3BC57DA', 'admin_invitations', ['token_hash'], true);
        $this->renameIndex('idx_6a409d557247258e', 'IDX_BE3D59A7A7B4A7E3', 'admin_invitations', ['invited_by_id']);
        $this->addSql('ALTER TABLE settings CHANGE setting_value setting_value VARCHAR(500) DEFAULT NULL');
        $this->addSql('ALTER TABLE payments CHANGE due_date due_date DATE DEFAULT NULL, CHANGE paid_at paid_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE message_templates CHANGE subject subject VARCHAR(200) DEFAULT NULL');
        $this->addSql('ALTER TABLE post CHANGE title_image title_image VARCHAR(255) DEFAULT NULL, CHANGE images images JSON DEFAULT NULL');
        $this->renameIndex('idx_room_service_room', 'IDX_D3D421AD54177093', 'room_services', ['room_id']);
        $this->renameIndex('fk_room_services_service', 'IDX_D3D421ADED5CA9E6', 'room_services', ['service_id']);
        $this->addSql('ALTER TABLE user CHANGE roles roles JSON NOT NULL, CHANGE reset_token_hash reset_token_hash VARCHAR(255) DEFAULT NULL, CHANGE reset_token_expires_at reset_token_expires_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE booking_services CHANGE service_id service_id BINARY(16) DEFAULT NULL');
        $this->renameIndex('fk_booking_service_service', 'IDX_48067FE4ED5CA9E6', 'booking_services', ['service_id']);
        $this->addSql('ALTER TABLE rooms CHANGE ical_url_booking ical_url_booking VARCHAR(500) DEFAULT NULL, CHANGE ical_url_homeaway ical_url_homeaway VARCHAR(500) DEFAULT NULL, CHANGE last_sync_booking last_sync_booking DATETIME DEFAULT NULL, CHANGE last_sync_homeaway last_sync_homeaway DATETIME DEFAULT NULL, CHANGE amenities amenities JSON DEFAULT NULL, CHANGE features features JSON DEFAULT NULL, CHANGE images images JSON DEFAULT NULL, CHANGE cleaning_fee cleaning_fee NUMERIC(10, 2) DEFAULT NULL, CHANGE floor floor VARCHAR(100) DEFAULT NULL, CHANGE ical_url_google ical_url_google VARCHAR(500) DEFAULT NULL, CHANGE last_sync_google last_sync_google DATETIME DEFAULT NULL, CHANGE last_sync_error_booking last_sync_error_booking VARCHAR(1000) DEFAULT NULL, CHANGE last_sync_error_homeaway last_sync_error_homeaway VARCHAR(1000) DEFAULT NULL, CHANGE last_sync_error_google last_sync_error_google VARCHAR(1000) DEFAULT NULL, CHANGE booking_com_extranet_url booking_com_extranet_url VARCHAR(500) DEFAULT NULL, CHANGE extra_bed_price extra_bed_price NUMERIC(10, 2) DEFAULT NULL');
        $this->renameIndex('uniq_rooms_ical_export_token', 'UNIQ_7CA11A96AB3E94C2', 'rooms', ['ical_export_token'], true);
        $this->dropIndex('idx_service_active', 'services');
        $this->dropIndex('IDX_75EA56E016BA31DB', 'messenger_messages');
        $this->dropIndex('IDX_75EA56E0E3BD61CE', 'messenger_messages');
        $this->dropIndex('IDX_75EA56E0FB7336F0', 'messenger_messages');
        $this->addSql('ALTER TABLE messenger_messages CHANGE delivered_at delivered_at DATETIME DEFAULT NULL');
        $this->createIndex('IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750', 'messenger_messages', ['queue_name', 'available_at', 'delivered_at', 'id']);
    }

    public function down(Schema $schema): void
    {
        $this->createIndex('unique_booking', 'bookings', ['room_id', 'start_date', 'end_date', 'status'], true);
        $this->createIndex('idx_season_room_dates', 'season_prices', ['room_id', 'start_date', 'end_date']);
        $this->createIndex('idx_service_active', 'services', ['is_active']);
        $this->dropIndex('IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750', 'messenger_messages');
        $this->createIndex('IDX_75EA56E016BA31DB', 'messenger_messages', ['available_at']);
        $this->createIndex('IDX_75EA56E0E3BD61CE', 'messenger_messages', ['available_at']);
        $this->createIndex('IDX_75EA56E0FB7336F0', 'messenger_messages', ['queue_name']);
        $this->renameIndex('UNIQ_DD79344B3BC57DA', 'uniq_9d7b5e5bf9d6e34', 'guest_access_tokens', ['token_hash'], true);
        $this->renameIndex('IDX_220F29695AE2C2BD', 'fk_service_season_season', 'service_season_prices', ['season_price_id']);
        $this->renameIndex('UNIQ_BE3D59A7B3BC57DA', 'uniq_6a409d55f9d6e34', 'admin_invitations', ['token_hash'], true);
        $this->renameIndex('IDX_BE3D59A7A7B4A7E3', 'idx_6a409d557247258e', 'admin_invitations', ['invited_by_id']);
        $this->renameIndex('IDX_D3D421AD54177093', 'idx_room_service_room', 'room_services', ['room_id']);
        $this->renameIndex('IDX_D3D421ADED5CA9E6', 'fk_room_services_service', 'room_services', ['service_id']);
        $this->renameIndex('IDX_48067FE4ED5CA9E6', 'fk_booking_service_service', 'booking_services', ['service_id']);
        $this->renameIndex('UNIQ_7CA11A96AB3E94C2', 'uniq_rooms_ical_export_token', 'rooms', ['ical_export_token'], true);
    }
}
