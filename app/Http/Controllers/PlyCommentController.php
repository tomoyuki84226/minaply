<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePlyCommentRequest;
use App\Jobs\ProcessAttachmentThumbnail;
use App\Models\Ply;
use App\Models\PlyComment;
use App\Models\PlyCommentAttachment;
use App\Models\User;
use App\Services\DeletedAttachmentStorage;
use App\Services\PostRequestContextRecorder;
use App\Support\IdGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class PlyCommentController extends Controller
{
    public function __construct(private readonly PostRequestContextRecorder $contextRecorder) {}

    public function store(StorePlyCommentRequest $request, Ply $ply): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $storedPaths = [];
        $attachmentIds = [];

        try {
            $comment = db_transaction(function (string $connection) use ($request, $ply, $user, &$storedPaths, &$attachmentIds): PlyComment {
                $context = $this->contextRecorder->record($connection, $request);

                $comment = PlyComment::on($connection)->create([
                    'comment_id' => IdGenerator::generate(),
                    'ply_id' => $ply->id,
                    'user_id' => $user->id,
                    'post_request_context_id' => $context->id,
                    'body' => $request->validated('body'),
                ]);

                foreach ($request->file('attachments', []) as $file) {
                    $path = $file->store("ply-comments/{$comment->comment_id}", 'public');
                    if (! is_string($path)) {
                        throw new RuntimeException('Attachment storage failed.');
                    }

                    $storedPaths[] = $path;
                    $attachment = PlyCommentAttachment::on($connection)->create([
                        'attachment_id' => IdGenerator::generate(),
                        'ply_comment_id' => $comment->id,
                        'media_type' => str_starts_with((string) $file->getMimeType(), 'video/') ? 'video' : 'image',
                        'path' => $path,
                        'mime_type' => $file->getMimeType(),
                        'size' => $file->getSize(),
                    ]);
                    $attachmentIds[] = $attachment->id;
                }

                return $comment;
            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($storedPaths);
            throw $exception;
        }

        foreach ($attachmentIds as $attachmentId) {
            ProcessAttachmentThumbnail::dispatch('comment', $attachmentId);
        }

        return response()->json(['id' => $comment->comment_id], 201);
    }

    public function destroy(
        Request $request,
        PlyComment $plyComment,
        DeletedAttachmentStorage $deletedAttachmentStorage,
    ): Response {
        $attachmentIds = db_transaction(function (string $connection) use ($request, $plyComment): array {
            $comment = PlyComment::on($connection)
                ->whereKey($plyComment->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $isOwner = (int) $comment->user_id === (int) $request->user()->getKey();
            abort_unless($isOwner || Gate::allows('moderate'), 403);
            $attachments = PlyCommentAttachment::on($connection)
                ->select(['id'])
                ->where('ply_comment_id', $comment->getKey())
                ->lockForUpdate()
                ->get();
            PlyCommentAttachment::on($connection)->whereKey($attachments->modelKeys())->delete();
            $comment->forceFill([
                'deleted_by_user_id' => $request->user()->getKey(),
                'deletion_reason' => $isOwner ? 'author' : 'moderator',
            ])->save();
            $comment->delete();

            return $attachments->modelKeys();
        });

        foreach ($attachmentIds as $attachmentId) {
            $deletedAttachmentStorage->archive('comment', (int) $attachmentId);
        }

        return response()->noContent();
    }

    public function destroyAttachments(
        Request $request,
        PlyComment $plyComment,
        DeletedAttachmentStorage $deletedAttachmentStorage,
    ): JsonResponse {
        $validated = $request->validate([
            'attachment_ids' => ['required', 'array', 'min:1', 'max:2'],
            'attachment_ids.*' => ['required', 'string', 'distinct'],
        ]);
        $attachmentIds = db_transaction(function (string $connection) use ($request, $plyComment, $validated): array {
            $comment = PlyComment::on($connection)
                ->whereKey($plyComment->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless((int) $comment->user_id === (int) $request->user()->getKey() || Gate::allows('moderate'), 403);
            $attachments = PlyCommentAttachment::on($connection)
                ->select(['id', 'attachment_id'])
                ->where('ply_comment_id', $comment->getKey())
                ->whereIn('attachment_id', $validated['attachment_ids'])
                ->lockForUpdate()
                ->get();
            if ($attachments->count() !== count($validated['attachment_ids'])) {
                throw ValidationException::withMessages(['attachment_ids' => '選択した添付ファイルを削除できません。']);
            }
            PlyCommentAttachment::on($connection)->whereKey($attachments->modelKeys())->delete();

            return $attachments->modelKeys();
        });

        foreach ($attachmentIds as $attachmentId) {
            $deletedAttachmentStorage->archive('comment', (int) $attachmentId);
        }

        return response()->json(['deleted_attachment_ids' => $validated['attachment_ids']]);
    }
}
