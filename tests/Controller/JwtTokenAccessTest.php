<?php
declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use Doctrine\ORM\Tools\SchemaTool;
use Lexik\Bundle\JWTAuthenticationBundle\Encoder\JWTEncoderInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Zugangskontrolle mit Access-Tokens: abgelaufene Token müssen mit 401
 * abgewiesen werden, gültige Tokens (Cookie und Authorization-Header)
 * müssen akzeptiert werden.
 */
class JwtTokenAccessTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        $this->client = static::createClient();

        $entityManager = $this->client->getContainer()->get('doctrine')->getManager();
        $schemaTool = new SchemaTool($entityManager);
        $metadatas = $entityManager->getMetadataFactory()->getAllMetadata();
        $schemaTool->dropSchema($metadatas);
        $schemaTool->createSchema($metadatas);

        $passwordHasher = $this->client->getContainer()->get(UserPasswordHasherInterface::class);
        $user = new User();
        $user->setEmail('token@example.com');
        $user->setRoles(['ROLE_ADMIN']);
        $user->setPassword($passwordHasher->hashPassword($user, 'password123'));
        $entityManager->persist($user);
        $entityManager->flush();
    }

    public function testExpiredTokenIsRejectedWith401(): void
    {
        /** @var JWTEncoderInterface $encoder */
        $encoder = $this->client->getContainer()->get('lexik_jwt_authentication.encoder');

        $expiredToken = $encoder->encode([
            'username' => 'token@example.com',
            'iat' => time() - 7200,
            'exp' => time() - 3600,
        ]);

        $this->client->getCookieJar()->set(new \Symfony\Component\BrowserKit\Cookie(
            'BEARER',
            $expiredToken,
            null,
            '/',
            'localhost'
        ));
        $this->client->request('GET', '/api/me');

        $this->assertResponseStatusCodeSame(401);
    }

    public function testValidTokenViaCookieGrantsAccess(): void
    {
        $token = $this->createValidToken();

        $this->client->getCookieJar()->set(new \Symfony\Component\BrowserKit\Cookie(
            'BEARER',
            $token,
            null,
            '/',
            'localhost'
        ));
        $this->client->request('GET', '/api/me');

        $this->assertResponseIsSuccessful();
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertSame('token@example.com', $data['user']['email']);
    }

    public function testValidTokenViaAuthorizationHeaderGrantsAccess(): void
    {
        $token = $this->createValidToken();

        $this->client->request('GET', '/api/me', [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
        ]);

        $this->assertResponseIsSuccessful();
    }

    private function createValidToken(): string
    {
        /** @var JWTEncoderInterface $encoder */
        $encoder = $this->client->getContainer()->get('lexik_jwt_authentication.encoder');

        return $encoder->encode([
            'username' => 'token@example.com',
            'iat' => time(),
            'exp' => time() + 3600,
        ]);
    }

    protected function tearDown(): void
    {
        self::ensureKernelShutdown();
        parent::tearDown();
    }
}
