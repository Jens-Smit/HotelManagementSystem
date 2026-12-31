<?php
declare(strict_types=1);

namespace App\Service;

use App\Entity\Room;
use Symfony\Component\HttpFoundation\File\Exception\UploadException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Bild-Verwaltung je Ferienwohnung: Upload unter UPLOAD_DIRECTORY/rooms/<slug>/,
 * Thumbnail-Erzeugung (GD), Reihenfolge und physisches Löschen entfernter Bilder.
 */
class RoomImageService
{
    public function __construct(
        private FileSecurityService $fileSecurityService,
        private string $uploadDirectory,
    ) {}

    /**
     * Speichert ein validiertes Bild und gibt die öffentliche URL zurück.
     */
    public function upload(Room $room, UploadedFile $file): string
    {
        $this->fileSecurityService->validateUploadedFile($file);

        $roomDir = $this->roomDirectory($room);
        if (!is_dir($roomDir)) {
            mkdir($roomDir, 0775, true);
        }

        $filename = bin2hex(random_bytes(16)) . '.' . $this->extensionFor($file);
        $target = $roomDir . '/' . $filename;

        try {
            $file->move($roomDir, $filename);
        } catch (UploadException $e) {
            throw new \RuntimeException('Upload fehlgeschlagen: ' . $e->getMessage());
        }

        if (!file_exists($target)) {
            throw new \RuntimeException('Datei konnte nicht gespeichert werden.');
        }

        $this->createThumbnail($target);

        return '/uploads/rooms/' . $room->getSlug() . '/' . $filename;
    }

    /**
     * Löscht die physische Datei zu einer Upload-URL, falls sie im eigenen Upload-Bereich liegt.
     * Externe URLs werden ignoriert (bleichen weiterhin funktionsfähig).
     */
    public function deleteByUrl(string $url): void
    {
        if (!str_starts_with($url, '/uploads/rooms/')) {
            return;
        }

        $relative = substr($url, strlen('/uploads/'));
        $path = $this->uploadDirectory . '/' . $relative;

        $realBase = realpath($this->uploadDirectory);
        $realPath = realpath($path);
        if ($realPath === false || $realBase === false || !str_starts_with($realPath, $realBase)) {
            return;
        }

        @unlink($realPath);

        $thumbnail = preg_replace('/(\.[^.]+)$/', '-thumb$1', $realPath);
        if (\is_string($thumbnail) && is_file($thumbnail)) {
            @unlink($thumbnail);
        }
    }

    /**
     * Bringt Room.images in die übergebene Reihenfolge und entfernt fehlende URLs.
     *
     * @param string[] $orderedUrls
     * @return string[]
     */
    public function reorder(Room $room, array $orderedUrls): array
    {
        $current = $room->getImages() ?? [];
        $known = array_values($current);

        $result = [];
        foreach ($orderedUrls as $url) {
            if (\in_array($url, $known, true) && !\in_array($url, $result, true)) {
                $result[] = $url;
            }
        }
        foreach ($known as $url) {
            if (!\in_array($url, $result, true)) {
                $result[] = $url;
            }
        }

        return $result;
    }

    private function roomDirectory(Room $room): string
    {
        return rtrim($this->uploadDirectory, '/') . '/rooms/' . $room->getSlug();
    }

    private function extensionFor(UploadedFile $file): string
    {
        return match ($file->getMimeType()) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'img',
        };
    }

    private function createThumbnail(string $path): void
    {
        if (!\function_exists('imagecreatetruecolor')) {
            return;
        }

        try {
            $info = @getimagesize($path);
            if ($info === false) {
                return;
            }
            [$width, $height] = $info;
            if ($width <= 0 || $height <= 0) {
                return;
            }

            $source = match ($info[2]) {
                IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
                IMAGETYPE_PNG => @imagecreatefrompng($path),
                IMAGETYPE_WEBP => @imagecreatefromwebp($path),
                default => null,
            };
            if (!$source) {
                return;
            }

            $maxDimension = 400;
            $scale = min($maxDimension / $width, $maxDimension / $height, 1);
            $thumbWidth = max(1, (int) round($width * $scale));
            $thumbHeight = max(1, (int) round($height * $scale));

            $thumbnail = imagecreatetruecolor($thumbWidth, $thumbHeight);
            imagecopyresampled($thumbnail, $source, 0, 0, 0, 0, $thumbWidth, $thumbHeight, $width, $height);

            $target = preg_replace('/(\.[^.]+)$/', '-thumb$1', $path);
            if (\is_string($target)) {
                match ($info[2]) {
                    IMAGETYPE_JPEG => imagejpeg($thumbnail, $target, 85),
                    IMAGETYPE_PNG => imagepng($thumbnail, $target, 6),
                    IMAGETYPE_WEBP => imagewebp($thumbnail, $target, 85),
                    default => null,
                };
            }

            imagedestroy($source);
            imagedestroy($thumbnail);
        } catch (\Exception) {
            // Thumbnail ist optional, Original bleibt erhalten
        }
    }
}
