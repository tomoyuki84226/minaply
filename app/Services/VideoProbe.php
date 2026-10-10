<?php

namespace App\Services;

use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

class VideoProbe
{
    /** @return array{width: int, height: int, duration_ms: int, video_codec: string, audio_codec: ?string} */
    public function inspect(string $path, string $mimeType): array
    {
        try {
            $metadata = $this->inspectWithFfprobe($path);
        } catch (Throwable) {
            $metadata = $this->inspectWithFfmpeg($path);
        }

        $this->assertCodecs($mimeType, $metadata['video_codec'], $metadata['audio_codec']);

        return $metadata;
    }

    /** @return array{width: int, height: int, duration_ms: int, video_codec: string, audio_codec: ?string} */
    private function inspectWithFfprobe(string $path): array
    {
        $process = new Process([
            (string) config('media.ffprobe_path'),
            '-v', 'error',
            '-show_entries', 'format=duration:stream=codec_type,codec_name,width,height',
            '-of', 'json',
            $path,
        ]);
        $process->setTimeout(30);
        $process->mustRun();
        $data = json_decode($process->getOutput(), true);

        if (! is_array($data) || ! isset($data['streams']) || ! is_array($data['streams'])) {
            throw new RuntimeException('動画情報を読み取れませんでした。');
        }

        $video = collect($data['streams'])->firstWhere('codec_type', 'video');
        $audio = collect($data['streams'])->firstWhere('codec_type', 'audio');

        if (! is_array($video) || (int) ($video['width'] ?? 0) < 1 || (int) ($video['height'] ?? 0) < 1) {
            throw new RuntimeException('映像を含む動画ファイルを選択してください。');
        }

        return [
            'width' => (int) $video['width'],
            'height' => (int) $video['height'],
            'duration_ms' => (int) round(((float) ($data['format']['duration'] ?? 0)) * 1000),
            'video_codec' => (string) ($video['codec_name'] ?? ''),
            'audio_codec' => is_array($audio) ? (string) ($audio['codec_name'] ?? '') : null,
        ];
    }

    /** @return array{width: int, height: int, duration_ms: int, video_codec: string, audio_codec: ?string} */
    private function inspectWithFfmpeg(string $path): array
    {
        $process = new Process([
            (string) config('media.ffmpeg_path'), '-hide_banner', '-i', $path,
            '-t', '0.01', '-f', 'null', '-',
        ]);
        $process->setTimeout(30);
        $process->run();
        $output = $process->getErrorOutput();

        if (! preg_match('/Stream #[^\r\n]*Video:\s*([a-zA-Z0-9_]+)[^\r\n]*?\b(\d{2,5})x(\d{2,5})\b/', $output, $video)) {
            throw new RuntimeException('動画情報を読み取れませんでした。');
        }

        preg_match('/Stream #[^\r\n]*Audio:\s*([a-zA-Z0-9_]+)/', $output, $audio);
        preg_match('/Duration:\s*(\d+):(\d+):([\d.]+)/', $output, $duration);
        $durationMs = $duration === [] ? 0 : (int) round(
            (((int) $duration[1] * 3600) + ((int) $duration[2] * 60) + (float) $duration[3]) * 1000,
        );

        return [
            'width' => (int) $video[2],
            'height' => (int) $video[3],
            'duration_ms' => $durationMs,
            'video_codec' => strtolower($video[1]),
            'audio_codec' => $audio === [] ? null : strtolower($audio[1]),
        ];
    }

    private function assertCodecs(string $mimeType, string $videoCodec, ?string $audioCodec): void
    {
        $allowed = match ($mimeType) {
            'video/mp4' => in_array($videoCodec, ['h264', 'av1'], true)
                && ($audioCodec === null || in_array($audioCodec, ['aac', 'opus'], true)),
            'video/webm' => in_array($videoCodec, ['vp8', 'vp9', 'av1'], true)
                && ($audioCodec === null || in_array($audioCodec, ['opus', 'vorbis'], true)),
            default => false,
        };

        if (! $allowed) {
            throw new RuntimeException('この動画の映像または音声コーデックには対応していません。');
        }
    }
}
