<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270110120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Teilzahlung per Überweisung: Zahlungsstatus/Anzahlungsfelder auf bookings, Rechnungen (payments) und Vorlagen (message_templates)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE bookings ADD payment_status VARCHAR(20) DEFAULT \'none\' NOT NULL, ADD deposit_amount NUMERIC(10, 2) DEFAULT NULL, ADD deposit_due_date DATE DEFAULT NULL, ADD deposit_paid_at DATETIME DEFAULT NULL, ADD deposit_reminder_sent_at DATETIME DEFAULT NULL, ADD deposit_cancel_date DATE DEFAULT NULL');
        $this->addSql('CREATE TABLE payments (id BINARY(16) NOT NULL, booking_id BINARY(16) NOT NULL, type VARCHAR(20) NOT NULL, invoice_number VARCHAR(30) NOT NULL, amount NUMERIC(10, 2) NOT NULL, status VARCHAR(20) NOT NULL, due_date DATE DEFAULT NULL, paid_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, INDEX idx_payment_booking (booking_id), UNIQUE INDEX unique_invoice_number (invoice_number), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE payments ADD CONSTRAINT FK_PAYMENTS_BOOKING FOREIGN KEY (booking_id) REFERENCES bookings (id) ON DELETE CASCADE');
        $this->addSql('CREATE TABLE message_templates (id BINARY(16) NOT NULL, template_key VARCHAR(64) NOT NULL, name VARCHAR(120) NOT NULL, type VARCHAR(20) NOT NULL, subject VARCHAR(200) DEFAULT NULL, body LONGTEXT NOT NULL, description LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE INDEX unique_template_key (template_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE bookings DROP payment_status, DROP deposit_amount, DROP deposit_due_date, DROP deposit_paid_at, DROP deposit_reminder_sent_at, DROP deposit_cancel_date');
        $this->addSql('ALTER TABLE payments DROP FOREIGN KEY FK_PAYMENTS_BOOKING');
        $this->addSql('DROP TABLE payments');
        $this->addSql('DROP TABLE message_templates');
    }
}
