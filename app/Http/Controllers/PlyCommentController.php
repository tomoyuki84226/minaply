<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePlyCommentRequest;
use App\Models\Ply;
use App\Models\PlyComment;
use App\Models\User;
use App\Services\PostRequestContextRecorder;
use App\Support\IdGenerator;
use Illuminate\Http\JsonResponse;

class PlyCommentController extends Controller
{
    public function __construct(private readonly PostRequestContextRecorder $contextRecorder) {}

    public function store(StorePlyCommentRequest $request, Ply $ply): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $comment = db_transaction(function (string $connection) use ($request, $ply, $user): PlyComment {
            $context = $this->contextRecorder->record($connection, $request);

            return PlyComment::on($connection)->create([
                'comment_id' => IdGenerator::generate(),
                'ply_id' => $ply->id,
                'user_id' => $user->id,
                'post_request_context_id' => $context->id,
                'body' => $request->validated('body'),
            ]);
        });

        return response()->json(['id' => $comment->comment_id], 201);
    }
}
