<?php

namespace App\Services;

use App\Models\PlyAttachment;
use App\Models\PlyCommentAttachment;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class DeletedAttachmentStorage
{
    public function archive(string $attachmentType, int $attachmentId): void
    {
        $attachment = $this->find($attachmentType, $attachmentId);

        if ($attachment->deleted_at === null || in_array($attachment->status, ['pending', 'processing'], true)) {
            return;
        }

        $publicDisk = Storage::disk('public');
        $archiveDiskName = (string) config('media.deleted_attachment_disk');
        $archiveDisk = Storage::disk($archiveDiskName);
        $archivePath = $attachment->archive_path;

        if ($attachment->thumbnail_path !== null) {
            $archivePath ??= "attachments/deleted/{$attachment->attachment_id}.webp";

            if (! $archiveDisk->exists($archivePath)) {
                if (! $publicDisk->exists($attachment->thumbnail_path)) {
                    throw new RuntimeException('保持する削除済み添付ファイルが見つかりませんでした。');
                }

                if (! $archiveDisk->put($archivePath, $publicDisk->get($attachment->thumbnail_path))) {
                    throw new RuntimeException('削除済み添付ファイルを非公開領域へ保存できませんでした。');
                }
            }

            $attachment->forceFill([
                'archive_disk' => $archiveDiskName,
                'archive_path' => $archivePath,
            ])->save();
        }

        $publicDisk->delete(array_values(array_unique(array_filter([
            $attachment->path,
            $attachment->thumbnail_path,
            "attachments/thumbnails/{$attachment->attachment_id}.webp",
        ]))));
    }

    private function find(string $attachmentType, int $attachmentId): PlyAttachment|PlyCommentAttachment
    {
        $model = match ($attachmentType) {
            'ply' => PlyAttachment::class,
            'comment' => PlyCommentAttachment::class,
            default => null,
        };

        if ($model === null) {
            throw (new ModelNotFoundException)->setModel(PlyAttachment::class, [$attachmentId]);
        }

        return $model::query()->withTrashed()->findOrFail($attachmentId);
    }
}
