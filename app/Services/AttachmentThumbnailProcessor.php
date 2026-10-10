<?php

namespace App\Services;

use App\Models\PlyAttachment;
use App\Models\PlyCommentAttachment;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\Process;

class AttachmentThumbnailProcessor
{
    public function __construct(private readonly VideoProbe $videoProbe) {}

    public function process(PlyAttachment|PlyCommentAttachment $attachment): void
    {
        if ($attachment->media_type === 'image') {
            $this->processImage($attachment);

            return;
        }

        $this->processVideo($attachment);
    }

    private function processImage(PlyAttachment|PlyCommentAttachment $attachment): void
    {
        $contents = Storage::disk('public')->get($attachment->path);
        $source = @imagecreatefromstring($contents);

        if ($source === false) {
            throw new RuntimeException('画像を読み込めませんでした。');
        }

        try {
            $source = $this->orientImage($source, $contents, $attachment->mime_type);
            $sourceWidth = imagesx($source);
            $sourceHeight = imagesy($source);
            $maxPixels = (int) config('media.image_max_pixels');
            $originalScale = min(1, sqrt($maxPixels / ($sourceWidth * $sourceHeight)));
            $originalWidth = max(1, (int) floor($sourceWidth * $originalScale));
            $originalHeight = max(1, (int) floor($sourceHeight * $originalScale));
            $original = $this->resizeImage($source, $originalWidth, $originalHeight);

            try {
                $originalWebp = $this->encodeWebp(
                    $original,
                    (int) config('media.image_quality'),
                    '表示用画像をWebPへ変換できませんでした。',
                );
                $thumbnailScale = min(
                    1,
                    (int) config('media.thumbnail_max_dimension') / max($originalWidth, $originalHeight),
                );
                $thumbnailWidth = max(1, (int) floor($originalWidth * $thumbnailScale));
                $thumbnailHeight = max(1, (int) floor($originalHeight * $thumbnailScale));
                $thumbnail = $this->resizeImage($original, $thumbnailWidth, $thumbnailHeight);

                try {
                    $thumbnailWebp = $this->encodeWebp(
                        $thumbnail,
                        (int) config('media.thumbnail_quality'),
                        '画像サムネイルを作成できませんでした。',
                    );
                } finally {
                    imagedestroy($thumbnail);
                }

                $this->saveImage(
                    $attachment,
                    $originalWebp,
                    $thumbnailWebp,
                    $originalWidth,
                    $originalHeight,
                );
            } finally {
                imagedestroy($original);
            }
        } finally {
            imagedestroy($source);
        }
    }

    private function resizeImage(\GdImage $source, int $width, int $height): \GdImage
    {
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagecopyresampled(
            $image,
            $source,
            0,
            0,
            0,
            0,
            $width,
            $height,
            imagesx($source),
            imagesy($source),
        );

        return $image;
    }

    private function encodeWebp(\GdImage $image, int $quality, string $errorMessage): string
    {
        imagealphablending($image, false);
        imagesavealpha($image, true);
        ob_start();
        $encoded = imagewebp($image, null, $quality);
        $webp = ob_get_clean();

        if (! $encoded || ! is_string($webp)) {
            throw new RuntimeException($errorMessage);
        }

        return $webp;
    }

    private function saveImage(
        PlyAttachment|PlyCommentAttachment $attachment,
        string $originalWebp,
        string $thumbnailWebp,
        int $width,
        int $height,
    ): void {
        $disk = Storage::disk('public');
        $previousPath = $attachment->path;
        $originalPath = "attachments/originals/{$attachment->attachment_id}.webp";
        $thumbnailPath = "attachments/thumbnails/{$attachment->attachment_id}.webp";

        if (! $disk->put($originalPath, $originalWebp)) {
            throw new RuntimeException('表示用画像を保存できませんでした。');
        }

        if (! $disk->put($thumbnailPath, $thumbnailWebp)) {
            if ($originalPath !== $previousPath) {
                $disk->delete($originalPath);
            }
            throw new RuntimeException('画像サムネイルを保存できませんでした。');
        }

        $attachment->forceFill([
            'path' => $originalPath,
            'thumbnail_path' => $thumbnailPath,
            'mime_type' => 'image/webp',
            'size' => strlen($originalWebp),
            'thumbnail_size' => strlen($thumbnailWebp),
            'width' => $width,
            'height' => $height,
            'duration_ms' => null,
            'status' => 'ready',
        ])->save();

        if ($previousPath !== $originalPath) {
            $disk->delete($previousPath);
        }
    }

    private function orientImage(\GdImage $source, string $contents, string $mimeType): \GdImage
    {
        if ($mimeType !== 'image/jpeg' || ! function_exists('exif_read_data')) {
            return $source;
        }

        $temporaryPath = tempnam(sys_get_temp_dir(), 'minaply-image-orientation-');
        if ($temporaryPath === false) {
            return $source;
        }

        try {
            if (file_put_contents($temporaryPath, $contents) === false) {
                return $source;
            }
            $orientation = @exif_read_data($temporaryPath)['Orientation'] ?? 1;
        } finally {
            @unlink($temporaryPath);
        }

        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($angle === 0) {
            return $source;
        }

        $oriented = imagerotate($source, $angle, 0);
        if ($oriented === false) {
            throw new RuntimeException('画像の向きを補正できませんでした。');
        }

        imagedestroy($source);

        return $oriented;
    }

    private function processVideo(PlyAttachment|PlyCommentAttachment $attachment): void
    {
        $sourcePath = tempnam(sys_get_temp_dir(), 'minaply-video-source-');
        $thumbnailPath = tempnam(sys_get_temp_dir(), 'minaply-video-thumbnail-');

        if ($sourcePath === false || $thumbnailPath === false) {
            throw new RuntimeException('動画処理用の一時ファイルを作成できませんでした。');
        }

        try {
            if (file_put_contents($sourcePath, Storage::disk('public')->get($attachment->path)) === false) {
                throw new RuntimeException('動画を読み込めませんでした。');
            }

            $metadata = $this->videoProbe->inspect($sourcePath, $attachment->mime_type);
            $seekSeconds = $metadata['duration_ms'] > 0 && $metadata['duration_ms'] < 1000
                ? max(0.01, ($metadata['duration_ms'] / 1000) / 2)
                : 1;
            $maxDimension = (int) config('media.thumbnail_max_dimension');
            $process = new Process([
                (string) config('media.ffmpeg_path'),
                '-y',
                '-ss', (string) $seekSeconds,
                '-i', $sourcePath,
                '-frames:v', '1',
                '-vf', "scale=min({$maxDimension}\,iw):min({$maxDimension}\,ih):force_original_aspect_ratio=decrease",
                '-f', 'image2',
                '-vcodec', 'png',
                $thumbnailPath,
            ]);
            $process->setTimeout(60);
            $process->run();
            $image = $process->isSuccessful() ? @imagecreatefrompng($thumbnailPath) : false;

            if ($image === false) {
                throw new RuntimeException('動画サムネイルを作成できませんでした。');
            }

            try {
                ob_start();
                $encoded = imagewebp($image, null, (int) config('media.thumbnail_quality'));
                $webp = ob_get_clean();
            } finally {
                imagedestroy($image);
            }

            if (! $encoded || ! is_string($webp)) {
                throw new RuntimeException('動画サムネイルをWebPへ変換できませんでした。');
            }

            $this->saveThumbnail($attachment, $webp, $metadata['width'], $metadata['height'], $metadata['duration_ms']);
        } finally {
            @unlink($sourcePath);
            @unlink($thumbnailPath);
        }
    }

    private function saveThumbnail(
        PlyAttachment|PlyCommentAttachment $attachment,
        string $webp,
        int $width,
        int $height,
        ?int $durationMs,
    ): void {
        $thumbnailPath = "attachments/thumbnails/{$attachment->attachment_id}.webp";

        if (! Storage::disk('public')->put($thumbnailPath, $webp)) {
            throw new RuntimeException('サムネイルを保存できませんでした。');
        }

        $attachment->forceFill([
            'thumbnail_path' => $thumbnailPath,
            'thumbnail_size' => strlen($webp),
            'width' => $width,
            'height' => $height,
            'duration_ms' => $durationMs,
            'status' => 'ready',
        ])->save();
    }
}
