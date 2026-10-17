<?php

namespace App\Jobs;

use App\Models\PlyAttachment;
use App\Models\PlyCommentAttachment;
use App\Services\AttachmentThumbnailProcessor;
use App\Services\DeletedAttachmentStorage;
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

    public function handle(
        AttachmentThumbnailProcessor $processor,
        ?DeletedAttachmentStorage $deletedAttachmentStorage = null,
    ): void {
        $attachment = $this->findAttachment();

        if ($attachment === null) {
            return;
        }

        $attachment->forceFill(['status' => 'processing'])->save();
        $processor->process($attachment);

        if ($attachment->deleted_at !== null) {
            ($deletedAttachmentStorage ?? app(DeletedAttachmentStorage::class))
                ->archive($this->attachmentType, $this->attachmentId);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $attachment = $this->findAttachment();
        $attachment?->forceFill(['status' => 'failed'])->save();

        if ($attachment?->deleted_at !== null) {
            app(DeletedAttachmentStorage::class)->archive($this->attachmentType, $this->attachmentId);
        }
    }

    private function findAttachment(): PlyAttachment|PlyCommentAttachment|null
    {
        $model = match ($this->attachmentType) {
            'ply' => PlyAttachment::class,
            'comment' => PlyCommentAttachment::class,
            default => null,
        };

        return $model === null ? null : $model::query()->withTrashed()->find($this->attachmentId);
    }
}
