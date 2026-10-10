<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePlyCommentRequest;
use App\Models\Ply;
use App\Models\PlyComment;
use App\Models\User;
use App\Support\IdGenerator;
use Illuminate\Http\JsonResponse;

class PlyCommentController extends Controller
{
    public function store(StorePlyCommentRequest $request, Ply $ply): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $comment = db_transaction(fn (string $connection): PlyComment => PlyComment::on($connection)->create([
            'comment_id' => IdGenerator::generate(),
            'ply_id' => $ply->id,
            'user_id' => $user->id,
            'body' => $request->validated('body'),
        ]));

        return response()->json(['id' => $comment->comment_id], 201);
    }
}
