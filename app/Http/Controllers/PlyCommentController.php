<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePlyCommentRequest;
use App\Jobs\ProcessAttachmentThumbnail;
use App\Models\Ply;
use App\Models\PlyComment;
use App\Models\PlyCommentAttachment;
use App\Models\User;
use App\Services\PostRequestContextRecorder;
use App\Support\IdGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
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
}
