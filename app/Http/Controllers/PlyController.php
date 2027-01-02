<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePlyRequest;
use App\Jobs\ProcessAttachmentThumbnail;
use App\Models\LinkCard;
use App\Models\LinkCardRating;
use App\Models\Ply;
use App\Models\PlyAttachment;
use App\Models\PlyComment;
use App\Models\User;
use App\Services\DeletedAttachmentStorage;
use App\Services\PlyListing;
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

class PlyController extends Controller
{
    private const PAGE_SIZE = 30;

    public function __construct(private readonly PostRequestContextRecorder $contextRecorder, private readonly PlyListing $listing) {}

    public function feed(Request $request): JsonResponse
    {
        /** @var User|null $currentUser */
        $currentUser = $request->user();
        $plys = $this->listing->query($currentUser)->cursorPaginate(self::PAGE_SIZE);

        return response()->json([
            'items' => $this->listing->items($plys->getCollection(), $currentUser),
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
            ->withCount(['comments', ...$this->listing->reactionCountRelations()])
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
            'plys' => $plyCollection->map(fn (Ply $ply): array => $this->listing->plyResponse(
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
        $ply->loadCount(['comments', ...$this->listing->reactionCountRelations()]);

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
            ->withCount($this->listing->reactionCountRelations())
            ->orderBy('created_at')
            ->orderBy('id');

        if (Gate::allows('moderate')) {
            $commentQuery->withTrashed();
        }

        $comments = $commentQuery->cursorPaginate(self::PAGE_SIZE);

        return response()->json([
            'card' => $this->listing->cardResponse($ply->card),
            'ply' => $this->listing->plyResponse($ply, $rating, $currentUser?->id),
            'comments' => $comments->getCollection()
                ->map(fn (PlyComment $comment): array => $this->listing->commentResponse($comment, $currentUser?->id))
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

}
