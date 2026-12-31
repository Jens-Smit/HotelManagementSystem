<?php
declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

class AdminImageUploadTest extends AdminApiTestCase
{
    private string $roomDir = '';

    protected function tearDown(): void
    {
        if ('' !== $this->roomDir && is_dir($this->roomDir)) {
            foreach (glob($this->roomDir . '/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($this->roomDir);
        }
        parent::tearDown();
    }

    public function testAdminCanUploadImage(): void
    {
        $room = $this->createRoom('Upload Wohnung', 'upload-wohnung');
        $this->roomDir = $this->uploadBase() . '/rooms/upload-wohnung';
        $this->loginAdmin();

        $file = $this->createPngUpload('bild.png');
        $this->client->request('POST', '/api/admin/rooms/' . $room->getId()->toRfc4122() . '/images', [], ['image' => $file]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $data = $this->responseData();
        $this->assertTrue($data['success']);
        $url = $data['data']['url'];
        $this->assertMatchesRegularExpression('#^/uploads/rooms/upload-wohnung/[a-f0-9]{32}\.png$#', $url);

        $path = $this->uploadBase() . substr($url, strlen('/uploads'));
        $this->assertFileExists($path);
        $this->assertSame([$url], $data['data']['images']);

        // Thumbnail wurde erzeugt, Original bleibt erhalten
        $thumbnail = preg_replace('/(\.[^.]+)$/', '-thumb$1', $path);
        $this->assertFileExists($thumbnail);
    }

    public function testAdminCanUploadJpegImageAndCreateThumbnail(): void
    {
        $room = $this->createRoom('JPEG Wohnung', 'jpeg-wohnung');
        $this->roomDir = $this->uploadBase() . '/rooms/jpeg-wohnung';
        $this->loginAdmin();

        $tmpFile = tempnam(sys_get_temp_dir(), 'jpeg');
        $image = imagecreatetruecolor(150, 150);
        imagefill($image, 0, 0, imagecolorallocate($image, 200, 180, 150));
        imagejpeg($image, $tmpFile);
        imagedestroy($image);

        $file = new UploadedFile($tmpFile, 'bild.jpg', 'image/jpeg', null, true);
        $this->client->request('POST', '/api/admin/rooms/' . $room->getId()->toRfc4122() . '/images', [], ['image' => $file]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $url = $this->responseData()['data']['url'];
        $this->assertMatchesRegularExpression('#^/uploads/rooms/jpeg-wohnung/[a-f0-9]{32}\.jpg$#', $url);

        $path = $this->uploadBase() . substr($url, strlen('/uploads'));
        $this->assertFileExists($path);
        $this->assertFileExists(preg_replace('/(\.[^.]+)$/', '-thumb$1', $path));
    }

    public function testUploadRejectsWrongFileType(): void
    {
        $room = $this->createRoom('Upload Wohnung', 'upload-wohnung');
        $this->roomDir = $this->uploadBase() . '/rooms/upload-wohnung';
        $this->loginAdmin();

        $tmpFile = tempnam(sys_get_temp_dir(), 'test') . '.txt';
        file_put_contents($tmpFile, 'kein bild');
        $file = new UploadedFile($tmpFile, 'evil.php.jpg', 'text/plain', null, true);

        $this->client->request('POST', '/api/admin/rooms/' . $room->getId()->toRfc4122() . '/images', [], ['image' => $file]);
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $this->assertSame('INVALID_FILE', $this->responseData()['error']);
        @unlink($tmpFile);
    }

    public function testOrderAndDeleteArePersisted(): void
    {
        $room = $this->createRoom('Upload Wohnung', 'upload-wohnung');
        $this->roomDir = $this->uploadBase() . '/rooms/upload-wohnung';
        $this->loginAdmin();
        $roomId = $room->getId()->toRfc4122();

        $external = '/img/vorhandenes-bild.jpg';
        $room->setImages([$external]);
        $em = $this->client->getContainer()->get('doctrine')->getManager();
        $em->flush();

        $file = $this->createPngUpload('bild.png');
        $this->client->request('POST', "/api/admin/rooms/{$roomId}/images", [], ['image' => $file]);
        $uploadedUrl = $this->responseData()['data']['url'];

        // Reihenfolge tauschen: Upload zuerst
        $this->requestJson('PUT', "/api/admin/rooms/{$roomId}/images", ['images' => [$uploadedUrl, $external]]);
        $this->assertResponseIsSuccessful();
        $this->assertSame([$uploadedUrl, $external], $this->responseData()['data']['images']);

        // Unbekannte URLs werden ignoriert, bekannte bleiben erhalten
        $this->requestJson('PUT', "/api/admin/rooms/{$roomId}/images", ['images' => ['https://fremd.example.com/x.jpg', $uploadedUrl]]);
        $this->assertSame([$uploadedUrl, $external], $this->responseData()['data']['images']);

        // Upload löschen: physisch weg, externe URL bleibt im Array
        $this->requestJson('DELETE', "/api/admin/rooms/{$roomId}/images", ['url' => $uploadedUrl]);
        $this->assertResponseIsSuccessful();
        $this->assertSame([$external], $this->responseData()['data']['images']);
        $this->assertFileDoesNotExist($this->uploadBase() . substr($uploadedUrl, strlen('/uploads')));

        // Externe URL löschen: bleibt funktionsfähig, kein Dateizugriff nötig
        $this->requestJson('DELETE', "/api/admin/rooms/{$roomId}/images", ['url' => $external]);
        $this->assertResponseIsSuccessful();
        $this->assertSame([], $this->responseData()['data']['images']);
    }

    public function testUploadRequiresAdminRole(): void
    {
        $room = $this->createRoom();
        $file = $this->createPngUpload('bild.png');
        $this->client->request('POST', '/api/admin/rooms/' . $room->getId()->toRfc4122() . '/images', [], ['image' => $file]);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    private function uploadBase(): string
    {
        return (string) $this->client->getContainer()->getParameter('app.upload_directory');
    }

    private function createPngUpload(string $filename): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'img') . '.png';
        $image = imagecreatetruecolor(150, 150);
        imagefill($image, 0, 0, imagecolorallocate($image, 200, 180, 150));
        imagepng($image, $path);
        imagedestroy($image);

        return new UploadedFile($path, $filename, 'image/png', null, true);
    }
}
