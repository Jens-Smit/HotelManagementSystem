<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270105120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Mindestaufenthalt: min_stay_nights auf season_prices, default_min_stay_nights auf rooms';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE season_prices ADD min_stay_nights INT DEFAULT NULL');
        $this->addSql('ALTER TABLE rooms ADD default_min_stay_nights INT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE season_prices DROP min_stay_nights');
        $this->addSql('ALTER TABLE rooms DROP default_min_stay_nights');
    }
}
