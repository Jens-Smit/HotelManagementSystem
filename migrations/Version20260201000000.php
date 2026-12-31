<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260201000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add frontend fields to rooms table: short_description, description, amenities, features, images, size_sqm, cleaning_fee, floor';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE rooms ADD short_description LONGTEXT DEFAULT NULL, ADD description LONGTEXT DEFAULT NULL, ADD amenities JSON DEFAULT NULL, ADD features JSON DEFAULT NULL, ADD images JSON DEFAULT NULL, ADD size_sqm INT DEFAULT NULL, ADD cleaning_fee NUMERIC(10, 2) DEFAULT NULL, ADD floor VARCHAR(100) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE rooms DROP short_description, DROP description, DROP amenities, DROP features, DROP images, DROP size_sqm, DROP cleaning_fee, DROP floor');
    }
}
