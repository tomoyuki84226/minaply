<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class LinkCardImageStorage
{
    private const WEBP_QUALITY = 90;

    private const MAX_PIXELS = 40_000_000;

    public function store(string $imageUrl, string $cardId, LinkCardFetcher $fetcher): string
    {
        $source = $fetcher->fetchImage($imageUrl);
        $size = @getimagesizefromstring($source);

        if ($size === false || ($size[0] * $size[1]) > self::MAX_PIXELS) {
            throw ValidationException::withMessages(['url' => 'カード画像を読み取れませんでした。']);
        }

        $image = @imagecreatefromstring($source);

        if ($image === false) {
            throw ValidationException::withMessages(['url' => 'カード画像を読み取れませんでした。']);
        }

        try {
            imagepalettetotruecolor($image);
            imagealphablending($image, false);
            imagesavealpha($image, true);

            ob_start();
            $converted = imagewebp($image, null, self::WEBP_QUALITY);
            $webp = ob_get_clean();
        } finally {
            imagedestroy($image);
        }

        if (! $converted || ! is_string($webp)) {
            throw new RuntimeException('Card image conversion failed.');
        }

        $path = "link-cards/$cardId.webp";

        if (! Storage::disk('public')->put($path, $webp)) {
            throw new RuntimeException('Card image storage failed.');
        }

        return $path;
    }
}
