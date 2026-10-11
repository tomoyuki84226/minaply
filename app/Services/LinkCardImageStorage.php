<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class LinkCardImageStorage
{
    private const WEBP_QUALITY = 90;

    private const MAX_PIXELS = 40_000_000;

    public function __construct(private LinkCardFailureLogger $failureLogger) {}

    public function store(string $imageUrl, string $cardId, LinkCardFetcher $fetcher): string
    {
        $source = $fetcher->fetchImage($imageUrl);
        $size = @getimagesizefromstring($source);

        if ($size === false || ($size[0] * $size[1]) > self::MAX_PIXELS) {
            $this->failValidation($imageUrl, 'image_decode', 'カード画像を読み取れませんでした。');
        }

        $image = @imagecreatefromstring($source);

        if ($image === false) {
            $this->failValidation($imageUrl, 'image_decode', 'カード画像を読み取れませんでした。');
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
            $exception = new RuntimeException('Card image conversion failed.');
            $this->failureLogger->log($imageUrl, 'image_conversion', $exception);

            throw $exception;
        }

        $path = "link-cards/$cardId.webp";

        try {
            if (! Storage::disk('public')->put($path, $webp)) {
                throw new RuntimeException('Card image storage failed.');
            }
        } catch (Throwable $exception) {
            $this->failureLogger->log($imageUrl, 'image_storage', $exception);

            throw $exception;
        }

        return $path;
    }

    private function failValidation(string $url, string $stage, string $message): never
    {
        $exception = ValidationException::withMessages(['url' => $message]);
        $this->failureLogger->log($url, $stage, $exception);

        throw $exception;
    }
}
