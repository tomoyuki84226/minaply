<?php

namespace App\Jobs;

use App\Models\PlyAttachment;
use App\Models\PlyCommentAttachment;
use App\Services\AttachmentThumbnailProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ProcessAttachmentThumbnail implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(
        public readonly string $attachmentType,
        public readonly int $attachmentId,
    ) {}

    public function handle(AttachmentThumbnailProcessor $processor): void
    {
        $attachment = $this->findAttachment();

        if ($attachment === null) {
            return;
        }

        $attachment->forceFill(['status' => 'processing'])->save();
        $processor->process($attachment);
    }

    public function failed(?Throwable $exception): void
    {
        $this->findAttachment()?->forceFill(['status' => 'failed'])->save();
    }

    private function findAttachment(): PlyAttachment|PlyCommentAttachment|null
    {
        $model = match ($this->attachmentType) {
            'ply' => PlyAttachment::class,
            'comment' => PlyCommentAttachment::class,
            default => null,
        };

        return $model === null ? null : $model::query()->find($this->attachmentId);
    }
}
