<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLinkCardRequest;
use App\Models\LinkCard;
use App\Models\LinkCardSource;
use App\Services\LinkCardFetcher;
use App\Services\LinkCardImageStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;

class LinkCardController extends Controller
{
    public function index(): JsonResponse
    {
        $cards = LinkCard::query()
            ->select(['id', 'url_hash', 'domain', 'path', 'title', 'description', 'image_url', 'image_path', 'created_at'])
            ->latest()
            ->limit(50)
            ->get();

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
        $knownCardId = LinkCardSource::query()
            ->whereKey($sourceId)
            ->value('link_card_id');

        if ($knownCardId === null) {
            $knownCardId = LinkCard::query()
                ->where('url_hash', $sourceId)
                ->value('id');
        }

        if ($knownCardId !== null) {
            $knownCard = LinkCard::query()
                ->select(['id', 'url_hash', 'domain', 'path', 'title', 'description', 'image_url', 'image_path', 'created_at'])
                ->findOrFail($knownCardId);

            return response()->json($this->cardResponse($knownCard));
        }

        $metadata = $fetcher->fetch($inputUrl);
        $existingCard = LinkCard::query()
            ->select(['id', 'url_hash', 'domain', 'path', 'title', 'description', 'image_url', 'image_path', 'created_at'])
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
