<?php
declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Secure-Flag der Auth-Cookies (SECURE_COOKIES=true bzw. HTTPS-Request).
 */
class SecureCookieTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        putenv('SECURE_COOKIES=true');
        $_ENV['SECURE_COOKIES'] = 'true';
        $_SERVER['SECURE_COOKIES'] = 'true';

        self::ensureKernelShutdown();
        $this->client = static::createClient();

        $this->recreateSchema();
        $this->createAdminUser();
    }

    public function testLoginCookiesAreSecureWhenSecureCookiesEnabled(): void
    {
        $this->login('secure@example.com', 'password123');

        $setCookieHeaders = $this->client->getResponse()->headers->all('Set-Cookie');

        $this->assertNotEmpty($setCookieHeaders);
        $bearerCookie = null;
        $refreshCookie = null;
        foreach ($setCookieHeaders as $header) {
            if (str_starts_with($header, 'BEARER=')) {
                $bearerCookie = $header;
            }
            if (str_starts_with($header, 'refresh_token=')) {
                $refreshCookie = $header;
            }
        }

        $this->assertNotNull($bearerCookie);
        $this->assertNotNull($refreshCookie);
        $this->assertStringContainsString('secure', strtolower($bearerCookie), 'BEARER-Cookie muss das Secure-Flag tragen');
        $this->assertStringContainsString('secure', strtolower($refreshCookie), 'refresh_token-Cookie muss das Secure-Flag tragen');
    }

    public function testLoginCookiesAreInsecureByDefaultInDev(): void
    {
        putenv('SECURE_COOKIES=false');
        $_ENV['SECURE_COOKIES'] = 'false';
        $_SERVER['SECURE_COOKIES'] = 'false';

        self::ensureKernelShutdown();
        $this->client = static::createClient();

        $this->recreateSchema();
        $this->createAdminUser();
        $this->login('secure@example.com', 'password123');

        $setCookieHeaders = $this->client->getResponse()->headers->all('Set-Cookie');

        foreach ($setCookieHeaders as $header) {
            if (str_starts_with($header, 'BEARER=') || str_starts_with($header, 'refresh_token=')) {
                $this->assertStringNotContainsString('Secure', $header);
            }
        }
    }

    protected function tearDown(): void
    {
        putenv('SECURE_COOKIES=false');
        $_ENV['SECURE_COOKIES'] = 'false';
        $_SERVER['SECURE_COOKIES'] = 'false';
        self::ensureKernelShutdown();
        parent::tearDown();
    }

    private function recreateSchema(): void
    {
        $entityManager = $this->client->getContainer()->get('doctrine')->getManager();
        $schemaTool = new SchemaTool($entityManager);
        $metadatas = $entityManager->getMetadataFactory()->getAllMetadata();
        $schemaTool->dropSchema($metadatas);
        $schemaTool->createSchema($metadatas);
    }

    private function createAdminUser(): void
    {
        $entityManager = $this->client->getContainer()->get('doctrine')->getManager();
        $passwordHasher = $this->client->getContainer()->get(UserPasswordHasherInterface::class);

        $user = new User();
        $user->setEmail('secure@example.com');
        $user->setRoles(['ROLE_ADMIN']);
        $user->setPassword($passwordHasher->hashPassword($user, 'password123'));

        $entityManager->persist($user);
        $entityManager->flush();
    }

    private function login(string $email, string $password): void
    {
        $this->client->request('POST', '/api/login', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTPS' => 'off',
        ], json_encode(['email' => $email, 'password' => $password]));

        $this->assertResponseIsSuccessful();
    }
}
