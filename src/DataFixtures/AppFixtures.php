<?php

namespace App\DataFixtures;

use App\Entity\User;
use App\Entity\Category;
use App\Entity\Post;
use App\Entity\Room;
use App\Entity\SeasonPrice;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AppFixtures extends Fixture
{
    private UserPasswordHasherInterface $hasher;

    public function __construct(UserPasswordHasherInterface $hasher)
    {
        $this->hasher = $hasher;
    }

    public function load(ObjectManager $manager): void
    {
        // Beispiel-User
        $user = new User();
        $user->setEmail('test@example.com');
        $user->setPassword($this->hasher->hashPassword($user, 'password123'));
        $manager->persist($user);

        // Admin-User für den Admin-Bereich
        $admin = new User();
        $admin->setEmail('admin@example.com');
        $admin->setPassword($this->hasher->hashPassword($admin, 'password123'));
        $admin->setRoles(['ROLE_ADMIN']);
        $manager->persist($admin);

        // Beispiel-Kategorie
        $category = new Category();
        $category->setName('Allgemein');
        $manager->persist($category);

        // Beispiel-Post (damit es was zum Abrufen gibt)
        $post = new Post();
        $post->setTitle('Erster Testpost');
        $post->setContent('Inhalt für Testzwecke.');
        $post->setAuthor($user);
        $post->setCategory($category);
        $post->setSlug('erster-testpost');
        $post->setCreatedAt(new \DateTime());
        $manager->persist($post);

        /*
         * Inhalte der Live-Website hansestadt-stralsund-fewo.de:
         * Zwei identisch ausgestattete Ferienwohnungen in der Badstüberstraße
         * (Haus von 2012 am Ende der mittelalterlichen Stadtmauer).
         * Preise: pro Nacht für 2 Personen, oberer Wert der Preisspannen.
         */
        $roomsData = [
            [
                'name' => 'Ferienwohnung 1',
                'slug' => 'ferienwohnung-1',
                'price' => '105.00',
                'capacity' => 4,
                'shortDescription' => 'Gemütliche Ferienwohnung in der Badstüberstraße – unserem 2012 nach neuesten ökologischen Baustandards errichteten Haus am Ende der mittelalterlichen Stadtmauer.',
                'description' => 'Unsere Ferienwohnung ist ausgestattet mit einem 180 cm × 200 cm Bett, Tageslichtbad mit Dusche, WC und Waschtisch, einem Wohnzimmer mit Essbereich, Schlafsofa (168 cm × 198 cm Liegefläche) und Sat-TV sowie einer Küche mit Geschirrspülmaschine, Backofen und den üblichen Haushaltsutensilien.',
                'amenities' => [
                    '50 m² Wohnfläche',
                    'Bett 180 × 200 cm',
                    'bis 4 Personen (Aufbettung)',
                    'Küche mit Geschirrspüler',
                    'Sat-TV',
                    'Gratis WLAN',
                    'Tageslichtbad',
                ],
                'features' => [
                    'Bett (180 × 200 cm)',
                    'Tageslichtbad mit Dusche, WC und Waschtisch',
                    'Wohnzimmer mit Essbereich und Schlafsofa (168 × 198 cm Liegefläche)',
                    'Sat-TV',
                    'Küche mit Geschirrspülmaschine, Backofen und den üblichen Haushaltsutensilien',
                    'Bettwäsche und Handtücher inklusive',
                    'Kostenfreier PKW-Stellplatz',
                ],
                'images' => [
                    '/img/20220219_120342-e1647161339593-768x576.jpg',
                    '/img/20220219_120327-1-e1647161380769-768x576.jpg',
                    '/img/20220219_120645-e1647161438905-768x1024.jpg',
                    '/img/20191106_102418-768x576.jpg',
                ],
                'sizeSqm' => 50,
                'cleaningFee' => '40.00',
            ],
            [
                'name' => 'Ferienwohnung 2',
                'slug' => 'ferienwohnung-2',
                'price' => '105.00',
                'capacity' => 4,
                'shortDescription' => 'Die zweite, identisch ausgestattete Ferienwohnung im selben Haus – gleicher Komfort, gleiche Lage in der historischen Altstadt.',
                'description' => 'Auch diese Ferienwohnung ist ausgestattet mit einem 180 cm × 200 cm Bett, Tageslichtbad mit Dusche, WC und Waschtisch, einem Wohnzimmer mit Essbereich, Schlafsofa (168 cm × 198 cm Liegefläche) und Sat-TV sowie einer Küche mit Geschirrspülmaschine, Backofen und den üblichen Haushaltsutensilien.',
                'amenities' => [
                    '50 m² Wohnfläche',
                    'Bett 180 × 200 cm',
                    'bis 4 Personen (Aufbettung)',
                    'Küche mit Geschirrspüler',
                    'Sat-TV',
                    'Gratis WLAN',
                    'Tageslichtbad',
                ],
                'features' => [
                    'Bett (180 × 200 cm)',
                    'Tageslichtbad mit Dusche, WC und Waschtisch',
                    'Wohnzimmer mit Essbereich und Schlafsofa (168 × 198 cm Liegefläche)',
                    'Sat-TV',
                    'Küche mit Geschirrspülmaschine, Backofen und den üblichen Haushaltsutensilien',
                    'Bettwäsche und Handtücher inklusive',
                    'Kostenfreier PKW-Stellplatz',
                ],
                'images' => [
                    '/img/20220219_120438-e1647161302702-768x576.jpg',
                    '/img/20220219_120327-e1647161353981-768x576.jpg',
                    '/img/20220219_120652-e1647161416279-768x1024.jpg',
                    '/img/100_3147-768x1024.jpg',
                ],
                'sizeSqm' => 50,
                'cleaningFee' => '40.00',
            ],
        ];

        $rooms = [];
        foreach ($roomsData as $data) {
            $room = new Room();
            $room->setName($data['name']);
            $room->setSlug($data['slug']);
            $room->setBasePrice($data['price']);
            $room->setCapacity($data['capacity']);
            $room->setShortDescription($data['shortDescription']);
            $room->setDescription($data['description']);
            $room->setAmenities($data['amenities']);
            $room->setFeatures($data['features']);
            $room->setImages($data['images']);
            $room->setSizeSqm($data['sizeSqm']);
            $room->setCleaningFee($data['cleaningFee']);
            $room->setIsActive(true);
            $room->setCreatedAt(new \DateTime());
            $room->setUpdatedAt(new \DateTime());

            $manager->persist($room);
            $rooms[] = $room;
        }

        /*
         * Saisonzeiten und Preise der Live-Website.
         * Preisspannen der Website: Nebensaison 55–65 €, Vor-/Nachsaison 65–75 €,
         * Hauptsaison 85–105 € – hinterlegt ist jeweils der obere Wert.
         * Zeitraum: aktuelle Jahressaison (ab Dezember 2026) plus Gesamtjahr 2027.
         * endDate = letzter Übernachtungstag, Abreisetag zählt nicht.
         */
        $seasonsData = [
            ['name' => 'Hauptsaison (Jahreswechsel)', 'start' => '2026-12-23', 'end' => '2027-01-02', 'price' => '105.00'],
            ['name' => 'Nebensaison', 'start' => '2027-01-03', 'end' => '2027-03-31', 'price' => '65.00'],
            ['name' => 'Vor-/Nachsaison', 'start' => '2027-04-01', 'end' => '2027-06-20', 'price' => '75.00'],
            ['name' => 'Hauptsaison', 'start' => '2027-06-21', 'end' => '2027-09-19', 'price' => '105.00'],
            ['name' => 'Vor-/Nachsaison', 'start' => '2027-09-20', 'end' => '2027-10-31', 'price' => '75.00'],
            ['name' => 'Nebensaison', 'start' => '2027-11-01', 'end' => '2027-12-22', 'price' => '65.00'],
            ['name' => 'Hauptsaison (Jahreswechsel)', 'start' => '2027-12-23', 'end' => '2028-01-02', 'price' => '105.00'],
        ];

        foreach ($rooms as $room) {
            foreach ($seasonsData as $season) {
                $seasonPrice = new SeasonPrice();
                $seasonPrice->setRoom($room);
                $seasonPrice->setName($season['name']);
                $seasonPrice->setStartDate(new \DateTime($season['start']));
                $seasonPrice->setEndDate(new \DateTime($season['end']));
                $seasonPrice->setPricePerNight($season['price']);
                $manager->persist($seasonPrice);
            }
        }

        $manager->flush();
    }
}
