<?php

namespace App\Http\Controllers;

use App\Enums\UserStatus;
use App\Models\LinkCard;
use App\Models\User;
use App\Services\KeywordSearch;
use App\Services\PlyListing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class SearchController extends Controller
{
    private const PAGE_SIZE = 50;

    public function __invoke(Request $request, PlyListing $listing): JsonResponse
    {
        $input = $request->validate([
            'q' => ['required', 'string', 'max:2048'],
            'type' => ['sometimes', 'in:card,user,ply'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:2147483647'],
        ]);

        switch ($input['type'] ?? 'card') {
            case 'user':
                $query = User::query()->select(['user_id', 'display_name', 'bio', 'avatar_url'])
                    ->where('status', '!=', UserStatus::Deleted);
                KeywordSearch::filter($query, $input['q'], ['display_name', 'bio']);
                $item = fn (User $user) => [
                    'id' => $user->user_id, 'title' => $user->display_name ?: $user->user_id,
                    'description' => $user->bio, 'image_url' => $user->avatar_url,
                ];
                break;
            case 'ply':
                $user = $request->user();
                $query = $listing->query($user);
                KeywordSearch::filter($query, $input['q'], ['body']);
                $page = $query->simplePaginate(self::PAGE_SIZE);

                return response()->json([
                    'items' => $listing->items($page->getCollection(), $user),
                    'has_more' => $page->hasMorePages(),
                ]);
            default:
                $query = LinkCard::query()->select(['url_hash', 'title', 'domain', 'image_path'])
                    ->withCount(['ratings', 'plys as comment_count'])
                    ->withAvg('ratings', 'rating');
                KeywordSearch::filter($query, $input['q'], ['domain', 'title']);
                $item = fn (LinkCard $card) => [
                    'id' => $card->url_hash, 'title' => $card->title ?: $card->domain,
                    'description' => $card->domain,
                    'image_url' => $card->image_path ? Storage::disk('public')->url($card->image_path) : null,
                    'rating_average' => $card->ratings_avg_rating === null ? null : round((float) $card->ratings_avg_rating, 2),
                    'rating_count' => (int) $card->ratings_count,
                    'comment_count' => (int) $card->comment_count,
                ];
        }

        $page = $query->latest()->orderByDesc('id')->simplePaginate(self::PAGE_SIZE);

        return response()->json(['items' => $page->getCollection()->map($item), 'has_more' => $page->hasMorePages()]);
    }
}
