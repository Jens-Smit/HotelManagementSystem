<?php
declare(strict_types=1);

namespace App\Tests\Unit\DataFixtures;

use App\DataFixtures\AppFixtures;
use App\Entity\Category;
use App\Entity\Post;
use App\Entity\Room;
use App\Entity\SeasonPrice;
use App\Entity\User;
use Doctrine\Persistence\ObjectManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AppFixturesTest extends TestCase
{
    public function testLoadPersistsDemoDataset(): void
    {
        $hasher = $this->createMock(UserPasswordHasherInterface::class);
        $hasher->method('hashPassword')->willReturn('hashed-password');

        $persisted = [];
        $manager = $this->createMock(ObjectManager::class);
        $manager->method('persist')->willReturnCallback(function ($entity) use (&$persisted) {
            $persisted[] = $entity;
        });
        $manager->expects($this->once())->method('flush');

        (new AppFixtures($hasher))->load($manager);

        // 2 User (Demo + Admin) + 1 Kategorie + 1 Post + 2 Ferienwohnungen + 14 Saisonzeiten
        $this->assertCount(20, $persisted);

        $users = array_values(array_filter($persisted, fn ($e) => $e instanceof User));
        $this->assertCount(2, $users);
        $this->assertSame('test@example.com', $users[0]->getEmail());
        $this->assertSame('hashed-password', $users[0]->getPassword());
        $this->assertSame('admin@example.com', $users[1]->getEmail());
        $this->assertContains('ROLE_ADMIN', $users[1]->getRoles());

        $rooms = array_values(array_filter($persisted, fn ($e) => $e instanceof Room));
        $this->assertCount(2, $rooms);
        $this->assertSame(
            ['Ferienwohnung 1', 'Ferienwohnung 2'],
            array_map(fn (Room $room) => $room->getName(), $rooms)
        );
        foreach ($rooms as $room) {
            $this->assertTrue($room->isActive(), 'Demo-Zimmer müssen aktiv sein');
            $this->assertNotSame('', $room->getSlug());
            $this->assertSame('105.00', $room->getBasePrice());
            $this->assertSame(4, $room->getCapacity());
            $this->assertSame('40.00', $room->getCleaningFee());
            $this->assertSame(50, $room->getSizeSqm());
            $this->assertNotEmpty($room->getShortDescription());
            $this->assertNotEmpty($room->getDescription());
            $this->assertCount(7, $room->getAmenities());
            $this->assertCount(7, $room->getFeatures());
            $this->assertCount(4, $room->getImages());
        }

        $seasons = array_values(array_filter($persisted, fn ($e) => $e instanceof SeasonPrice));
        $this->assertCount(14, $seasons, '7 Saisonzeiten je Ferienwohnung');
        foreach ($seasons as $season) {
            $this->assertNotSame('', $season->getName());
            $this->assertGreaterThan(0, (float) $season->getPricePerNight());
            $this->assertGreaterThan($season->getStartDate(), $season->getEndDate());
        }

        $posts = array_values(array_filter($persisted, fn ($e) => $e instanceof Post));
        $this->assertCount(1, $posts);
        $this->assertSame($users[0], $posts[0]->getAuthor());

        $categories = array_values(array_filter($persisted, fn ($e) => $e instanceof Category));
        $this->assertCount(1, $categories);
    }
}
