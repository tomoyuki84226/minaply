<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLinkCardRequest;
use App\Models\LinkCard;
use App\Models\LinkCardSource;
use App\Services\LinkCardFetcher;
use App\Services\LinkCardImageStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class LinkCardController extends Controller
{
    private const CARD_COLUMNS = ['id', 'url_hash', 'domain', 'path', 'title', 'description', 'image_url', 'image_path', 'created_at'];

    public function index(Request $request, LinkCardFetcher $fetcher): JsonResponse
    {
        $query = $request->validate(['q' => ['sometimes', 'required', 'string', 'max:2048']])['q'] ?? null;
        if ($query !== null && preg_match('~^[a-z][a-z0-9+.-]*://~i', $query)) {
            $card = $this->findKnownCard($fetcher->hashInputUrl($query));

            return response()->json(['cards' => $card ? [$this->cardResponse($card)] : []]);
        }

        $cards = LinkCard::query()->select(self::CARD_COLUMNS);
        if ($query !== null) {
            $terms = preg_split('/\s+/u', $query, -1, PREG_SPLIT_NO_EMPTY);
            if (!$terms) {
                return response()->json(['cards' => []]);
            }
            $postgres = DB::getDriverName() === 'pgsql';
            foreach (array_unique($terms) as $term) {
                $pattern = '%'.strtr(strtolower($term), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
                $cards->where(function ($match) use ($term, $pattern, $postgres) {
                    $match->whereRaw("lower(domain) LIKE ? ESCAPE '!'", [$pattern]);
                    if ($postgres) {
                        $match->orWhereRaw('title &@ ?', [$term]);
                    } else {
                        $match->orWhereRaw("lower(title) LIKE ? ESCAPE '!'", [$pattern]);
                    }
                });
            }
        }
        $cards = $cards->latest()->orderByDesc('id')->limit($query === null ? 50 : 20)->get();

        return response()->json([
            'cards' => $cards->map(fn (LinkCard $card): array => $this->cardResponse($card))->values(),
        ]);
    }

    public function show(LinkCard $linkCard): JsonResponse
    {
        return response()->json($this->cardResponse($linkCard));
    }

    public function store(
        StoreLinkCardRequest $request,
        LinkCardFetcher $fetcher,
        LinkCardImageStorage $imageStorage,
    ): JsonResponse {
        $inputUrl = $request->validated('url');
        $sourceId = $fetcher->hashInputUrl($inputUrl);
        $knownCard = $this->findKnownCard($sourceId);
        if ($knownCard !== null) {
            return response()->json($this->cardResponse($knownCard));
        }

        $metadata = $fetcher->fetch($inputUrl);
        $existingCard = LinkCard::query()
            ->select(self::CARD_COLUMNS)
            ->where('url_hash', $metadata['url_hash'])
            ->first();

        if ($existingCard !== null) {
            LinkCardSource::query()->firstOrCreate(
                ['id' => $sourceId],
                ['link_card_id' => $existingCard->id],
            );

            return response()->json($this->cardResponse($existingCard));
        }

        $imagePath = null;

        if ($metadata['image_url'] !== null) {
            $imagePath = LinkCard::query()
                ->where('image_url', $metadata['image_url'])
                ->whereNotNull('image_path')
                ->orderBy('id')
                ->value('image_path');

            $imagePath ??= $imageStorage->store($metadata['image_url'], $metadata['url_hash'], $fetcher);
        }

        $card = db_transaction(function (string $connection) use ($imagePath, $metadata, $sourceId): LinkCard {
            $parts = parse_url($metadata['url']);
            $path = substr($parts['path'] ?? '/', 1);

            $card = LinkCard::on($connection)->firstOrCreate(
                ['url_hash' => $metadata['url_hash']],
                [
                    'domain' => $metadata['domain'],
                    'path' => $path.(isset($parts['query']) ? '?'.$parts['query'] : ''),
                    'title' => $metadata['title'],
                    'description' => $metadata['description'],
                    'image_url' => $metadata['image_url'],
                    'image_path' => $imagePath,
                ],
            );

            LinkCardSource::on($connection)->firstOrCreate(
                ['id' => $sourceId],
                ['link_card_id' => $card->id],
            );

            return $card;
        });

        return response()->json($this->cardResponse($card), 201);
    }

    private function findKnownCard(string $sourceId): ?LinkCard
    {
        $cardId = LinkCardSource::query()->whereKey($sourceId)->value('link_card_id');
        $cards = LinkCard::query()->select(self::CARD_COLUMNS);

        return $cardId === null
            ? $cards->where('url_hash', $sourceId)->first()
            : $cards->findOrFail($cardId);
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
            'image_url' => $card->image_path === null
                ? null
                : Storage::disk('public')->url($card->image_path),
            'created_at' => $card->created_at,
        ];
    }
}
