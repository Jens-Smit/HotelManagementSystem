<?php
declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Entity\Post;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Bereinigt den automatisch erzeugten Geo-Footer aus Beitrags-Contents:
 * "Geokoordinaten: <lat>, <lon>" und der Schätzungs-Hinweis, jeweils als
 * HTML-Absatz oder Textzeile.
 */
class RemoveGeoFooterFromPostsCommandTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        static::bootKernel();
        $this->entityManager = static::getContainer()->get('doctrine')->getManager();

        $schemaTool = new SchemaTool($this->entityManager);
        $metadatas = $this->entityManager->getMetadataFactory()->getAllMetadata();
        $schemaTool->dropSchema($metadatas);
        $schemaTool->createSchema($metadatas);
    }

    public function testRemovesGeoFooterAsHtmlParagraphs(): void
    {
        $post = $this->createPost(
            "<h2>Stralsund entdecken</h2><p>Ein Ausflug zum Alten Markt.</p>" .
            "<p>Geokoordinaten: 54.3123, 13.0959</p>" .
            "<p>Hinweis: Angaben ohne separate Prüfung sind Schätzungen und keine gesicherten Fakten.</p>"
        );

        $this->runCommand();

        $this->entityManager->clear();
        $fresh = $this->entityManager->find(Post::class, $post->getId());
        $this->assertStringNotContainsStringIgnoringCase('Geokoordinaten:', $fresh->getContent());
        $this->assertStringNotContainsStringIgnoringCase('Hinweis: Angaben', $fresh->getContent());
        $this->assertStringContainsString('Alten Markt', $fresh->getContent(), 'Der eigentliche Inhalt bleibt erhalten');
    }

    public function testRemovesGeoFooterAsPlainLinesAndKeepsContent(): void
    {
        $post = $this->createPost(
            "Der Stadthafen liegt zentral.\n" .
            "Geokoordinaten: 52.5236, 13.411 · Hinweis: Angaben ohne separate Prüfung sind Schätzungen und keine gesicherten Fakten."
        );

        $this->runCommand();

        $this->entityManager->clear();
        $fresh = $this->entityManager->find(Post::class, $post->getId());
        $this->assertStringContainsString('Stadthafen', $fresh->getContent());
        $this->assertStringNotContainsStringIgnoringCase('Geokoordinaten:', $fresh->getContent());
        $this->assertStringNotContainsStringIgnoringCase('Schätzungen', $fresh->getContent());
    }

    public function testSecondRunIsIdempotent(): void
    {
        $post = $this->createPost(
            "<p>Text bleibt.</p><p>Geokoordinaten: 54.3123, 13.0959</p>"
        );

        $this->runCommand();
        $this->entityManager->clear();
        $cleaned = $this->entityManager->find(Post::class, $post->getId())->getContent();

        $this->runCommand();
        $this->entityManager->clear();
        $again = $this->entityManager->find(Post::class, $post->getId())->getContent();

        $this->assertSame($cleaned, $again, 'Ein zweiter Lauf darf nichts mehr ändern');
    }

    public function testPostsWithoutFooterStayUntouched(): void
    {
        $original = '<p>Nur normaler Inhalt.</p>';
        $post = $this->createPost($original);

        $this->runCommand();

        $this->entityManager->clear();
        $fresh = $this->entityManager->find(Post::class, $post->getId());
        $this->assertSame($original, $fresh->getContent());
    }

    public function testDryRunDoesNotPersist(): void
    {
        $post = $this->createPost(
            '<p>Inhalt.</p><p>Geokoordinaten: 52.5236, 13.411</p>'
        );

        $this->runCommand(['--dry-run' => true]);

        $this->entityManager->clear();
        $fresh = $this->entityManager->find(Post::class, $post->getId());
        $this->assertStringContainsStringIgnoringCase('Geokoordinaten:', $fresh->getContent(), 'Dry-Run darf nichts speichern');
    }

    private function createPost(string $content): Post
    {
        $user = new \App\Entity\User();
        $user->setEmail('author-' . uniqid() . '@example.com');
        $user->setPassword('dummyhash');
        $this->entityManager->persist($user);

        $category = new \App\Entity\Category();
        $category->setName('Test ' . uniqid());
        $this->entityManager->persist($category);

        $post = new Post();
        $post->setTitle('Testbeitrag ' . uniqid());
        $post->setSlug('test-' . substr(bin2hex(random_bytes(6)), 0, 12));
        $post->setContent($content);
        $post->setAuthor($user);
        $post->setCategory($category);
        $post->setCreatedAt(new \DateTime());

        $this->entityManager->persist($post);
        $this->entityManager->flush();

        return $post;
    }

    /**
     * @param array<string, mixed> $options
     */
    private function runCommand(array $options = []): void
    {
        $application = new Application(static::$kernel ?? self::bootKernel());
        $command = $application->find('app:posts:remove-geo-footer');
        $tester = new CommandTester($command);
        $tester->execute($options);

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
    }
}
