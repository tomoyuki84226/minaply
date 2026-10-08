<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class AvatarImageStorage
{
    private const MAX_FILE_SIZE = 200 * 1024;

    private const WEBP_QUALITY = 82;

    public function store(UploadedFile $avatar, string $userId): string
    {
        if ($avatar->getSize() < self::MAX_FILE_SIZE) {
            return $avatar->store("avatars/{$userId}", 'public');
        }

        $sourceContents = file_get_contents($avatar->getRealPath());
        $sourceImage = $sourceContents === false ? false : imagecreatefromstring($sourceContents);

        if ($sourceImage === false) {
            throw new RuntimeException('アバター画像を読み込めませんでした。');
        }

        try {
            $webp = $this->resizeToWebp($sourceImage);
        } finally {
            imagedestroy($sourceImage);
        }

        $path = "avatars/{$userId}/".Str::uuid().'.webp';

        if (! Storage::disk('public')->put($path, $webp)) {
            throw new RuntimeException('アバター画像を保存できませんでした。');
        }

        return $path;
    }

    private function resizeToWebp(\GdImage $sourceImage): string
    {
        $sourceWidth = imagesx($sourceImage);
        $sourceHeight = imagesy($sourceImage);
        $scale = 0.9;

        for ($attempt = 0; $attempt < 20; $attempt++) {
            $width = max(1, (int) floor($sourceWidth * $scale));
            $height = max(1, (int) floor($sourceHeight * $scale));
            $resizedImage = imagecreatetruecolor($width, $height);

            imagealphablending($resizedImage, false);
            imagesavealpha($resizedImage, true);
            $transparent = imagecolorallocatealpha($resizedImage, 0, 0, 0, 127);
            imagefill($resizedImage, 0, 0, $transparent);
            imagecopyresampled(
                $resizedImage,
                $sourceImage,
                0,
                0,
                0,
                0,
                $width,
                $height,
                $sourceWidth,
                $sourceHeight,
            );

            ob_start();
            $encoded = imagewebp($resizedImage, null, self::WEBP_QUALITY);
            $webp = ob_get_clean();
            imagedestroy($resizedImage);

            if (! $encoded || ! is_string($webp)) {
                throw new RuntimeException('アバター画像をWebPへ変換できませんでした。');
            }

            if (strlen($webp) <= self::MAX_FILE_SIZE) {
                return $webp;
            }

            $scale *= min(0.9, sqrt(self::MAX_FILE_SIZE / strlen($webp)) * 0.95);
        }

        throw new RuntimeException('アバター画像を規定サイズまで縮小できませんでした。');
    }
}
