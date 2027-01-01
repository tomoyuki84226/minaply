<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePlyRequest;
use App\Jobs\ProcessAttachmentThumbnail;
use App\Models\LinkCard;
use App\Models\LinkCardRating;
use App\Models\Ply;
use App\Models\PlyAttachment;
use App\Models\PlyComment;
use App\Models\PlyCommentAttachment;
use App\Models\User;
use App\Services\DeletedAttachmentStorage;
use App\Services\PostRequestContextRecorder;
use App\Support\IdGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class PlyController extends Controller
{
    private const PAGE_SIZE = 30;

    public function __construct(private readonly PostRequestContextRecorder $contextRecorder) {}

    public function feed(Request $request): JsonResponse
    {
        /** @var User|null $currentUser */
        $currentUser = $request->user();
        $relations = [
            'card:id,url_hash,domain,path,title,description,image_path,created_at',
            'user:id,user_id,display_name,avatar_url',
            'attachments:id,attachment_id,ply_id,media_type,path,thumbnail_path,mime_type,size,width,height,duration_ms,status',
        ];
        if ($currentUser !== null) {
            $relations['reactions'] = fn ($query) => $query
                ->select(['id', 'ply_id', 'reaction'])
                ->where('user_id', $currentUser->id);
        }

        $plyQuery = Ply::query()
            ->select(['id', 'ply_id', 'link_card_id', 'user_id', 'body', 'created_at', 'deleted_at'])
            ->with($relations)
            ->withCount($this->reactionCountRelations())
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if (Gate::allows('moderate')) {
            $plyQuery->withTrashed();
        }

        $plys = $plyQuery->cursorPaginate(self::PAGE_SIZE);

        $ratings = $this->ratingsFor($plys->getCollection());

        return response()->json([
            'items' => $plys->getCollection()->map(fn (Ply $ply): array => [
                'card' => $this->cardResponse($ply->card),
                'ply' => $this->plyResponse(
                    $ply,
                    $ratings->get($this->ratingKey($ply->link_card_id, $ply->user_id))?->rating,
                    $currentUser?->id,
                ),
            ])->values(),
            'next_cursor' => $plys->nextCursor()?->encode(),
            'has_more' => $plys->hasMorePages(),
        ]);
    }

    public function index(Request $request, LinkCard $linkCard): JsonResponse
    {
        /** @var User|null $currentUser */
        $currentUser = $request->user();
        $relations = [
            'user:id,user_id,display_name,avatar_url',
            'attachments:id,attachment_id,ply_id,media_type,path,thumbnail_path,mime_type,size,width,height,duration_ms,status',
        ];
        if ($currentUser !== null) {
            $relations['reactions'] = fn ($query) => $query
                ->select(['id', 'ply_id', 'reaction'])
                ->where('user_id', $currentUser->id);
        }

        $plyQuery = Ply::query()
            ->select(['id', 'ply_id', 'link_card_id', 'user_id', 'body', 'created_at', 'deleted_at'])
            ->where('link_card_id', $linkCard->id)
            ->with($relations)
            ->withCount($this->reactionCountRelations())
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if (Gate::allows('moderate')) {
            $plyQuery->withTrashed();
        }

        $plys = $plyQuery->cursorPaginate(self::PAGE_SIZE);

        $plyCollection = $plys->getCollection();

        $ratings = LinkCardRating::query()
            ->select(['user_id', 'rating'])
            ->where('link_card_id', $linkCard->id)
            ->whereIn('user_id', $plyCollection->pluck('user_id')->unique())
            ->get()
            ->keyBy('user_id');

        $currentRating = $currentUser === null
            ? null
            : LinkCardRating::query()
                ->where('link_card_id', $linkCard->id)
                ->where('user_id', $currentUser->id)
                ->value('rating');

        return response()->json([
            'rating' => $currentRating === null ? null : (int) $currentRating,
            'rating_summary' => $this->ratingSummary($linkCard),
            'comment_count' => Ply::query()->where('link_card_id', $linkCard->id)->count(),
            'plys' => $plyCollection->map(fn (Ply $ply): array => $this->plyResponse(
                $ply,
                $ratings->get($ply->user_id)?->rating,
                $currentUser?->id,
            ))->values(),
            'next_cursor' => $plys->nextCursor()?->encode(),
            'has_more' => $plys->hasMorePages(),
        ]);
    }

    public function show(Request $request, Ply $ply): JsonResponse
    {
        /** @var User|null $currentUser */
        $currentUser = $request->user();
        abort_if($ply->trashed() && ! Gate::allows('moderate'), 404);
        $plyRelations = [
            'card:id,url_hash,domain,path,title,description,image_path,created_at',
            'user:id,user_id,display_name,avatar_url',
            'attachments:id,attachment_id,ply_id,media_type,path,thumbnail_path,mime_type,size,width,height,duration_ms,status',
        ];
        if ($currentUser !== null) {
            $plyRelations['reactions'] = fn ($query) => $query
                ->select(['id', 'ply_id', 'reaction'])
                ->where('user_id', $currentUser->id);
        }
        $ply->load($plyRelations);
        $ply->loadCount($this->reactionCountRelations());

        $rating = LinkCardRating::query()
            ->where('link_card_id', $ply->link_card_id)
            ->where('user_id', $ply->user_id)
            ->value('rating');

        $commentRelations = [
            'user:id,user_id,display_name,avatar_url',
            'attachments:id,attachment_id,ply_comment_id,media_type,path,thumbnail_path,mime_type,size,width,height,duration_ms,status',
        ];
        if ($currentUser !== null) {
            $commentRelations['reactions'] = fn ($query) => $query
                ->select(['id', 'ply_comment_id', 'reaction'])
                ->where('user_id', $currentUser->id);
        }

        $commentQuery = PlyComment::query()
            ->select(['id', 'comment_id', 'ply_id', 'user_id', 'body', 'created_at', 'deleted_at'])
            ->where('ply_id', $ply->id)
            ->with($commentRelations)
            ->withCount($this->reactionCountRelations())
            ->orderBy('created_at')
            ->orderBy('id');

        if (Gate::allows('moderate')) {
            $commentQuery->withTrashed();
        }

        $comments = $commentQuery->cursorPaginate(self::PAGE_SIZE);

        return response()->json([
            'card' => $this->cardResponse($ply->card),
            'ply' => $this->plyResponse($ply, $rating, $currentUser?->id),
            'comments' => $comments->getCollection()
                ->map(fn (PlyComment $comment): array => $this->commentResponse($comment, $currentUser?->id))
                ->values(),
            'next_cursor' => $comments->nextCursor()?->encode(),
            'has_more' => $comments->hasMorePages(),
        ]);
    }

    public function updateRating(Request $request, LinkCard $linkCard): JsonResponse
    {
        $validated = $request->validate(['rating' => ['required', 'integer', 'between:0,5']]);
        $rating = (int) $validated['rating'];
        db_transaction(function (string $connection) use ($request, $linkCard, $rating): void {
            $this->saveRating($connection, $linkCard, $request->user()->id, $rating);
        });

        return response()->json(['rating' => $rating, 'rating_summary' => $this->ratingSummary($linkCard)]);
    }

    private function ratingSummary(LinkCard $card): array
    {
        $counts = array_fill(0, 6, 0);
        $points = 0;
        foreach ($card->ratings()->selectRaw('rating, count(rating) as total')->groupBy('rating')->get() as $row) {
            $counts[$row->rating] = (int) $row->total;
            $points += $row->rating * $counts[$row->rating];
        }
        $total = array_sum($counts);
        $nonzeroCount = $total - $counts[0];

        return [
            'count' => $total,
            'average' => $total === 0 ? null : round($points / $total, 2),
            'average_without_zero' => $nonzeroCount === 0 ? null : round($points / $nonzeroCount, 2),
            'counts' => $counts,
        ];
    }

    private function saveRating(string $connection, LinkCard $card, int $userId, int $rating): void
    {
        LinkCardRating::on($connection)->upsert([[
            'link_card_id' => $card->id,
            'user_id' => $userId,
            'rating' => $rating,
        ]], ['user_id', 'link_card_id'], ['rating', 'updated_at']);
    }

    public function store(StorePlyRequest $request, LinkCard $linkCard): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $storedPaths = [];
        $attachmentIds = [];

        try {
            $ply = db_transaction(function (string $connection) use ($request, $validated, $linkCard, $user, &$storedPaths, &$attachmentIds): Ply {
                $context = $this->contextRecorder->record($connection, $request);
                if (isset($validated['rating'])) {
                    $this->saveRating($connection, $linkCard, $user->id, (int) $validated['rating']);
                }

                $ply = Ply::on($connection)->create([
                    'ply_id' => IdGenerator::generate(),
                    'link_card_id' => $linkCard->id,
                    'user_id' => $user->id,
                    'post_request_context_id' => $context->id,
                    'body' => $validated['body'],
                ]);

                foreach ($request->file('attachments', []) as $file) {
                    $path = $file->store("plys/{$ply->ply_id}", 'public');
                    if (! is_string($path)) {
                        throw new RuntimeException('Attachment storage failed.');
                    }

                    $storedPaths[] = $path;
                    $attachment = PlyAttachment::on($connection)->create([
                        'attachment_id' => IdGenerator::generate(),
                        'ply_id' => $ply->id,
                        'media_type' => str_starts_with((string) $file->getMimeType(), 'video/') ? 'video' : 'image',
                        'path' => $path,
                        'mime_type' => $file->getMimeType(),
                        'size' => $file->getSize(),
                    ]);
                    $attachmentIds[] = $attachment->id;
                }

                return $ply;
            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($storedPaths);
            throw $exception;
        }

        foreach ($attachmentIds as $attachmentId) {
            ProcessAttachmentThumbnail::dispatch('ply', $attachmentId);
        }

        return response()->json(['id' => $ply->ply_id], 201);
    }

    public function destroy(Request $request, Ply $ply, DeletedAttachmentStorage $deletedAttachmentStorage): Response
    {
        $attachmentIds = db_transaction(function (string $connection) use ($request, $ply): array {
            $lockedPly = Ply::on($connection)->whereKey($ply->getKey())->lockForUpdate()->firstOrFail();
            $isOwner = (int) $lockedPly->user_id === (int) $request->user()->getKey();
            abort_unless($isOwner || Gate::allows('moderate'), 403);
            $attachments = PlyAttachment::on($connection)
                ->select(['id'])->where('ply_id', $lockedPly->getKey())->lockForUpdate()->get();
            PlyAttachment::on($connection)->whereKey($attachments->modelKeys())->delete();
            $lockedPly->forceFill([
                'deleted_by_user_id' => $request->user()->getKey(),
                'deletion_reason' => $isOwner ? 'author' : 'moderator',
            ])->save();
            $lockedPly->delete();

            return $attachments->modelKeys();
        });

        foreach ($attachmentIds as $attachmentId) {
            $deletedAttachmentStorage->archive('ply', (int) $attachmentId);
        }

        return response()->noContent();
    }

    public function destroyAttachments(Request $request, Ply $ply, DeletedAttachmentStorage $deletedAttachmentStorage): JsonResponse
    {
        $validated = $request->validate([
            'attachment_ids' => ['required', 'array', 'min:1', 'max:2'],
            'attachment_ids.*' => ['required', 'string', 'distinct'],
        ]);
        $attachmentIds = db_transaction(function (string $connection) use ($request, $ply, $validated): array {
            $lockedPly = Ply::on($connection)->whereKey($ply->getKey())->lockForUpdate()->firstOrFail();
            abort_unless((int) $lockedPly->user_id === (int) $request->user()->getKey() || Gate::allows('moderate'), 403);
            $attachments = PlyAttachment::on($connection)
                ->select(['id', 'attachment_id'])
                ->where('ply_id', $lockedPly->getKey())
                ->whereIn('attachment_id', $validated['attachment_ids'])
                ->lockForUpdate()->get();
            if ($attachments->count() !== count($validated['attachment_ids'])) {
                throw ValidationException::withMessages(['attachment_ids' => '選択した添付ファイルを削除できません。']);
            }
            PlyAttachment::on($connection)->whereKey($attachments->modelKeys())->delete();

            return $attachments->modelKeys();
        });

        foreach ($attachmentIds as $attachmentId) {
            $deletedAttachmentStorage->archive('ply', (int) $attachmentId);
        }

        return response()->json(['deleted_attachment_ids' => $validated['attachment_ids']]);
    }

    /** @param Collection<int, Ply> $plys */
    private function ratingsFor($plys): Collection
    {
        return LinkCardRating::query()
            ->select(['link_card_id', 'user_id', 'rating'])
            ->whereIn('link_card_id', $plys->pluck('link_card_id')->unique())
            ->whereIn('user_id', $plys->pluck('user_id')->unique())
            ->get()
            ->keyBy(fn (LinkCardRating $rating): string => $this->ratingKey($rating->link_card_id, $rating->user_id));
    }

    private function ratingKey(int $cardId, int $userId): string
    {
        return "$cardId:$userId";
    }

    /** @return array<string, mixed> */
    private function cardResponse(LinkCard $card): array
    {
        return [
            'id' => $card->url_hash,
            'url' => $card->url,
            'domain' => $card->domain,
            'title' => $card->title,
            'description' => $card->description,
            'image_url' => $card->image_path === null ? null : Storage::disk('public')->url($card->image_path),
            'created_at' => $card->created_at,
        ];
    }

    /** @return array<string, mixed> */
    private function plyResponse(Ply $ply, ?int $rating, ?int $currentUserId): array
    {
        $deleted = $ply->trashed();

        return [
            'id' => $ply->ply_id,
            'body' => $ply->body,
            'rating' => $rating,
            'reactions' => $deleted ? ['good' => 0, 'bad' => 0, 'current' => null] : $this->reactionResponse($ply),
            'created_at' => $ply->created_at,
            'deleted' => $deleted,
            'is_owner' => ! $deleted && $currentUserId !== null && (int) $ply->user_id === $currentUserId,
            'user' => [
                'user_id' => $ply->user->user_id,
                'display_name' => $ply->user->display_name,
                'avatar_url' => $ply->user->avatar_url,
            ],
            'attachments' => $deleted ? [] : $ply->attachments->map(fn (PlyAttachment $attachment): array => $this->attachmentResponse($attachment))->values(),
        ];
    }

    /** @return array<string, mixed> */
    private function commentResponse(PlyComment $comment, ?int $currentUserId): array
    {
        $deleted = $comment->trashed();

        return [
            'id' => $comment->comment_id,
            'body' => $comment->body,
            'reactions' => $deleted ? ['good' => 0, 'bad' => 0, 'current' => null] : $this->reactionResponse($comment),
            'created_at' => $comment->created_at,
            'deleted' => $deleted,
            'is_owner' => ! $deleted && $currentUserId !== null && (int) $comment->user_id === $currentUserId,
            'user' => [
                'user_id' => $comment->user->user_id,
                'display_name' => $comment->user->display_name,
                'avatar_url' => $comment->user->avatar_url,
            ],
            'attachments' => $deleted ? [] : $comment->attachments->map(
                fn (PlyCommentAttachment $attachment): array => $this->attachmentResponse($attachment),
            )->values(),
        ];
    }

    /** @return array<string, mixed> */
    private function attachmentResponse(PlyAttachment|PlyCommentAttachment $attachment): array
    {
        return [
            'id' => $attachment->attachment_id,
            'media_type' => $attachment->media_type,
            'url' => Storage::disk('public')->url($attachment->path),
            'thumbnail_url' => $attachment->thumbnail_path === null
                ? null
                : Storage::disk('public')->url($attachment->thumbnail_path),
            'mime_type' => $attachment->mime_type,
            'size' => $attachment->size,
            'width' => $attachment->width,
            'height' => $attachment->height,
            'duration_ms' => $attachment->duration_ms,
            'status' => $attachment->status,
        ];
    }

    /** @return array<string, callable> */
    private function reactionCountRelations(): array
    {
        return [
            'reactions as good_reactions_count' => fn ($query) => $query->where('reaction', 'good'),
            'reactions as bad_reactions_count' => fn ($query) => $query->where('reaction', 'bad'),
        ];
    }

    /** @return array{good: int, bad: int, current: string|null} */
    private function reactionResponse(Ply|PlyComment $content): array
    {
        $current = $content->relationLoaded('reactions')
            ? $content->getRelation('reactions')->first()?->reaction
            : null;

        return [
            'good' => (int) $content->getAttribute('good_reactions_count'),
            'bad' => (int) $content->getAttribute('bad_reactions_count'),
            'current' => $current,
        ];
    }
}
