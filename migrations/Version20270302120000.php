<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270302120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Booking.com-Extranet-Deep-Link je Wohnung für den Sperr-Assistenten im Admin-Bereich';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE rooms ADD booking_com_extranet_url VARCHAR(500) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE rooms DROP booking_com_extranet_url');
    }
}
