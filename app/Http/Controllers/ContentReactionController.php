<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateContentReactionRequest;
use App\Models\Ply;
use App\Models\PlyComment;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class ContentReactionController extends Controller
{
    public function updatePly(UpdateContentReactionRequest $request, Ply $ply): JsonResponse
    {
        return $this->updateReaction($request, 'ply_id', $ply->id);
    }

    public function updatePlyComment(UpdateContentReactionRequest $request, PlyComment $plyComment): JsonResponse
    {
        return $this->updateReaction($request, 'ply_comment_id', $plyComment->id);
    }

    private function updateReaction(UpdateContentReactionRequest $request, string $targetColumn, int $targetId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var string|null $reaction */
        $reaction = $request->validated()['reaction'];

        $counts = db_transaction(function (string $connection) use ($user, $targetColumn, $targetId, $reaction) {
            $query = DB::connection($connection)->table('content_reactions')
                ->where('user_id', $user->id)
                ->where($targetColumn, $targetId);

            if ($reaction === null) {
                $query->delete();
            } else {
                $now = now();
                DB::connection($connection)->table('content_reactions')->upsert([[
                    'user_id' => $user->id,
                    'ply_id' => $targetColumn === 'ply_id' ? $targetId : null,
                    'ply_comment_id' => $targetColumn === 'ply_comment_id' ? $targetId : null,
                    'reaction' => $reaction,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]], ['user_id', $targetColumn], ['reaction', 'updated_at']);
            }

            $target = $targetColumn === 'ply_id' ? Ply::on($connection) : PlyComment::on($connection);
            return $target->whereKey($targetId)->firstOrFail(['good_reactions_count', 'bad_reactions_count']);
        });

        return response()->json([
            'good' => (int) $counts->good_reactions_count,
            'bad' => (int) $counts->bad_reactions_count,
            'current' => $reaction,
        ]);
    }
}
