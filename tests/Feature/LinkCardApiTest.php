<?php

namespace Tests\Feature;

use App\Jobs\ProcessAttachmentThumbnail;
use App\Models\LinkCard;
use App\Models\Ply;
use App\Models\PlyAttachment;
use App\Models\PlyComment;
use App\Models\PostRequestContext;
use App\Models\User;
use App\Services\AttachmentThumbnailProcessor;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request as GuzzleRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Symfony\Component\Process\Process as SystemProcess;
use Tests\TestCase;

class LinkCardApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Origin', 'http://minaply.local');
    }

    public function test_guest_can_search_saved_cards_by_domain_title_and_url(): void
    {
        Http::fake();
        $url = 'https://example.org/article';
        $card = LinkCard::query()->create([
            'url_hash' => hash('sha256', $url),
            'domain' => 'example.org',
            'path' => 'article',
            'title' => '京都の美術館を巡る',
        ]);

        foreach (['AMPLE.ORG', '美術館', 'AMPLE.ORG　 京都', '美術館 京都', $url.'#section'] as $query) {
            $this->getJson(route('api.cards.index', ['q' => $query]))
                ->assertOk()->assertJsonCount(1, 'cards')->assertJsonPath('cards.0.id', $card->url_hash);
        }
        foreach (['%', 'AMPLE.ORG 大阪', '大阪 京都', 'https://example.org/unknown'] as $query) {
            $this->getJson(route('api.cards.index', ['q' => $query]))
                ->assertOk()->assertJsonCount(0, 'cards');
        }
        Http::assertNothingSent();
        $this->assertDatabaseCount('link_cards', 1);
    }

    public function test_card_search_returns_at_most_twenty_matches(): void
    {
        foreach (range(1, 21) as $id) {
            LinkCard::query()->create([
                'url_hash' => hash('sha256', "https://example.org/$id"),
                'domain' => 'example.org',
                'path' => (string) $id,
                'title' => '京都の美術館',
            ]);
        }
        $this->getJson(route('api.cards.index', ['q' => 'example 京都']))
            ->assertOk()->assertJsonCount(20, 'cards');
    }

    public function test_card_uses_og_url_as_public_hash_id_and_falls_back_to_twitter_metadata(): void
    {
        Storage::fake('public');
        Http::fake([
            'https://93.184.216.34/article' => Http::response(<<<'HTML'
                <html><head>
                <meta property="og:url" content="https://93.184.216.34:443/canonical?q=1">
                <meta property="og:title" content="OG title">
                <meta name="twitter:title" content="Twitter title">
                <title>HTML title</title>
                <meta name="twitter:description" content="Twitter description">
                <meta name="twitter:image" content="/card.png">
                </head></html>
                HTML, 200, ['Content-Type' => 'text/html']),
            'https://93.184.216.34/card.png' => Http::response($this->pngContents(), 200, ['Content-Type' => 'image/png']),
        ]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson(route('api.cards.store'), [
            'url' => 'https://93.184.216.34/article#fragment',
        ]);

        $cardId = hash('sha256', 'https://93.184.216.34/canonical?q=1');
        $response->assertCreated()
            ->assertJsonPath('id', $cardId)
            ->assertJsonPath('domain', '93.184.216.34')
            ->assertJsonPath('url', 'https://93.184.216.34/canonical?q=1')
            ->assertJsonPath('title', 'OG title')
            ->assertJsonPath('description', 'Twitter description');
        $this->assertStringEndsWith("/storage/link-cards/$cardId.webp", $response->json('image_url'));
        Storage::disk('public')->assertExists("link-cards/$cardId.webp");
        $this->assertSame('image/webp', Storage::disk('public')->mimeType("link-cards/$cardId.webp"));
        $this->assertDatabaseHas('link_cards', [
            'url_hash' => $cardId,
            'domain' => '93.184.216.34',
            'path' => 'canonical?q=1',
            'title' => 'OG title',
            'image_url' => 'https://93.184.216.34/card.png',
            'image_path' => "link-cards/$cardId.webp",
        ]);

        $this->actingAs($user)->postJson(route('api.cards.store'), [
            'url' => 'https://93.184.216.34/article#another-fragment',
        ])->assertOk()->assertJsonPath('id', $cardId);
        $this->actingAs($user)->postJson(route('api.cards.store'), [
            'url' => 'https://93.184.216.34/canonical?q=1',
        ])->assertOk()->assertJsonPath('id', $cardId);
        Http::assertSentCount(2);

        foreach (Http::recorded() as [$request]) {
            $this->assertSame('2.0', $request->toPsrRequest()->getProtocolVersion());
        }
    }

    public function test_card_title_falls_back_to_twitter_title_then_title_element(): void
    {
        Http::fake([
            'https://93.184.216.34/twitter-title' => Http::response(<<<'HTML'
                <html><head>
                <meta name="twitter:title" content="Twitter title">
                <title>HTML title</title>
                <meta property="og:description" content="Description">
                </head></html>
                HTML, 200, ['Content-Type' => 'text/html']),
            'https://93.184.216.34/html-title' => Http::response(<<<'HTML'
                <html><head>
                <title>  HTML title  </title>
                <meta property="og:description" content="Description">
                </head></html>
                HTML, 200, ['Content-Type' => 'text/html']),
        ]);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson(route('api.cards.store'), ['url' => 'https://93.184.216.34/twitter-title'])
            ->assertCreated()
            ->assertJsonPath('title', 'Twitter title');

        $this->actingAs($user)
            ->postJson(route('api.cards.store'), ['url' => 'https://93.184.216.34/html-title'])
            ->assertCreated()
            ->assertJsonPath('title', 'HTML title');
    }

    public function test_card_uses_metadata_from_canonical_link_destination(): void
    {
        Http::fake([
            'https://93.184.216.34/source/page' => Http::response(<<<'HTML'
                <html><head>
                <link rel="alternate CANONICAL" href="../destination">
                <title>Source title</title>
                </head></html>
                HTML, 200, ['Content-Type' => 'text/html']),
            'https://93.184.216.34/destination' => Http::response(<<<'HTML'
                <html><head>
                <meta property="og:title" content="Destination title">
                <meta property="og:description" content="Destination description">
                </head></html>
                HTML, 200, ['Content-Type' => 'text/html']),
        ]);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson(route('api.cards.store'), ['url' => 'https://93.184.216.34/source/page'])
            ->assertCreated()
            ->assertJsonPath('id', hash('sha256', 'https://93.184.216.34/destination'))
            ->assertJsonPath('url', 'https://93.184.216.34/destination')
            ->assertJsonPath('domain', '93.184.216.34')
            ->assertJsonPath('title', 'Destination title')
            ->assertJsonPath('description', 'Destination description');

        Http::assertSentCount(2);
    }

    public function test_card_reuses_stored_image_when_image_url_matches_an_existing_card(): void
    {
        Storage::fake('public');
        Http::fake([
            'https://93.184.216.34/first' => Http::response(<<<'HTML'
                <html><head>
                <meta property="og:description" content="First description">
                <meta property="og:image" content="/shared.png">
                </head></html>
                HTML, 200, ['Content-Type' => 'text/html']),
            'https://93.184.216.34/second' => Http::response(<<<'HTML'
                <html><head>
                <meta property="og:description" content="Second description">
                <meta property="og:image" content="/shared.png">
                </head></html>
                HTML, 200, ['Content-Type' => 'text/html']),
            'https://93.184.216.34/shared.png' => Http::response($this->pngContents(), 200, ['Content-Type' => 'image/png']),
        ]);
        $user = User::factory()->create();

        $firstResponse = $this->actingAs($user)
            ->postJson(route('api.cards.store'), ['url' => 'https://93.184.216.34/first'])
            ->assertCreated();
        $secondResponse = $this->actingAs($user)
            ->postJson(route('api.cards.store'), ['url' => 'https://93.184.216.34/second'])
            ->assertCreated();

        $firstCardId = hash('sha256', 'https://93.184.216.34/first');
        $secondCardId = hash('sha256', 'https://93.184.216.34/second');
        $this->assertSame($firstResponse->json('image_url'), $secondResponse->json('image_url'));
        Storage::disk('public')->assertExists("link-cards/$firstCardId.webp");
        Storage::disk('public')->assertMissing("link-cards/$secondCardId.webp");
        $this->assertDatabaseHas('link_cards', [
            'url_hash' => $secondCardId,
            'image_url' => 'https://93.184.216.34/shared.png',
            'image_path' => "link-cards/$firstCardId.webp",
        ]);
        Http::assertSentCount(3);
    }

    public function test_card_falls_back_to_source_metadata_when_canonical_destination_has_no_card(): void
    {
        Storage::fake('public');
        Http::fake([
            'https://93.184.216.34/source' => Http::response(<<<'HTML'
                <html><head>
                <link rel="canonical" href="https://93.184.216.35/destination">
                <meta property="og:title" content="Source title">
                <meta property="og:description" content="Source description">
                <meta property="og:image" content="/source-card.png">
                </head></html>
                HTML, 200, ['Content-Type' => 'text/html']),
            'https://93.184.216.35/destination' => Http::response(
                '<html><head><title>Destination without card</title></head></html>',
                200,
                ['Content-Type' => 'text/html'],
            ),
            'https://93.184.216.34/source-card.png' => Http::response($this->pngContents(), 200, ['Content-Type' => 'image/png']),
        ]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->postJson(route('api.cards.store'), ['url' => 'https://93.184.216.34/source'])
            ->assertCreated()
            ->assertJsonPath('id', hash('sha256', 'https://93.184.216.35/destination'))
            ->assertJsonPath('url', 'https://93.184.216.35/destination')
            ->assertJsonPath('domain', '93.184.216.35')
            ->assertJsonPath('title', 'Source title')
            ->assertJsonPath('description', 'Source description');

        $cardId = hash('sha256', 'https://93.184.216.35/destination');
        $this->assertStringEndsWith("/storage/link-cards/$cardId.webp", $response->json('image_url'));
        $this->assertDatabaseHas('link_cards', [
            'url_hash' => $cardId,
            'path' => 'destination',
            'domain' => '93.184.216.35',
            'title' => 'Source title',
            'description' => 'Source description',
            'image_url' => 'https://93.184.216.34/source-card.png',
        ]);
        Http::assertSentCount(3);
    }

    public function test_card_without_description_and_image_is_rejected(): void
    {
        Log::spy();
        Log::shouldReceive('channel')->with('link_card')->andReturnSelf();
        Http::fake([
            'https://93.184.216.34/empty' => Http::response('<html><head><title>Empty</title></head></html>', 200, ['Content-Type' => 'text/html']),
        ]);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson(route('api.cards.store'), ['url' => 'https://93.184.216.34/empty'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('url');

        $this->assertDatabaseCount('link_cards', 0);
        Log::shouldHaveReceived('warning')
            ->once()
            ->with(
                'URLカードを取得できませんでした。',
                Mockery::on(fn (array $context): bool => $context === [
                    'url' => 'https://93.184.216.34/empty',
                    'stage' => 'card_metadata_validation',
                    'reason' => '説明または画像のカード情報がないURLは登録できません。',
                    'exception' => 'Illuminate\\Validation\\ValidationException',
                ]),
            );
    }

    public function test_card_image_fetch_failure_logs_url_stage_and_reason(): void
    {
        Log::spy();
        Log::shouldReceive('channel')->with('link_card')->andReturnSelf();
        Storage::fake('public');
        Http::fake([
            'https://93.184.216.34/article' => Http::response(<<<'HTML'
                <html><head>
                <meta property="og:description" content="Description">
                <meta property="og:image" content="/card.svg">
                </head></html>
                HTML, 200, ['Content-Type' => 'text/html']),
            'https://93.184.216.34/card.svg' => Http::response('<svg></svg>', 200, ['Content-Type' => 'image/svg+xml']),
        ]);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson(route('api.cards.store'), ['url' => 'https://93.184.216.34/article'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('url');

        $this->assertDatabaseCount('link_cards', 0);
        Log::shouldHaveReceived('warning')
            ->once()
            ->with(
                'URLカードを取得できませんでした。',
                Mockery::on(fn (array $context): bool => $context === [
                    'url' => 'https://93.184.216.34/card.svg',
                    'stage' => 'image_response_validation',
                    'reason' => '対応していない形式のカード画像です。',
                    'exception' => 'Illuminate\\Validation\\ValidationException',
                    'http_status' => 200,
                    'content_type' => 'image/svg+xml',
                    'response_bytes' => 11,
                ]),
            );
    }

    public function test_card_connection_failure_logs_curl_error_details(): void
    {
        Log::spy();
        Log::shouldReceive('channel')->with('link_card')->andReturnSelf();
        $loggedContext = null;
        Log::shouldReceive('warning')
            ->once()
            ->with('URLカードを取得できませんでした。', Mockery::capture($loggedContext));
        $url = 'https://93.184.216.34/timeout';
        $curlException = new ConnectException(
            'cURL error 28: Operation timed out',
            new GuzzleRequest('GET', $url),
            null,
            ['errno' => 28, 'error' => 'Operation timed out'],
        );
        Http::fake(fn () => throw new ConnectionException($curlException->getMessage(), 0, $curlException));
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson(route('api.cards.store'), ['url' => $url])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('url');

        $this->assertSame([
            'url' => $url,
            'stage' => 'page_request',
            'reason' => 'cURL error 28: Operation timed out',
            'exception' => ConnectionException::class,
            'curl_errno' => 28,
            'curl_error' => 'Operation timed out',
        ], $loggedContext);
    }

    public function test_card_description_preserves_utf8_from_response_charset(): void
    {
        Http::fake([
            'https://93.184.216.34/japanese' => Http::response(<<<'HTML'
                <html><head>
                <meta property="og:description" content="日本語の説明です">
                </head></html>
                HTML, 200, ['Content-Type' => 'text/html; charset=utf-8']),
        ]);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson(route('api.cards.store'), ['url' => 'https://93.184.216.34/japanese'])
            ->assertCreated()
            ->assertJsonPath('description', '日本語の説明です');
    }

    public function test_card_description_converts_html_meta_charset_to_utf8(): void
    {
        $html = <<<'HTML'
            <html><head>
            <meta charset="Shift_JIS">
            <meta property="og:description" content="日本語の説明です">
            </head></html>
            HTML;
        Http::fake([
            'https://93.184.216.34/shift-jis' => Http::response(
                mb_convert_encoding($html, 'SJIS-win', 'UTF-8'),
                200,
                ['Content-Type' => 'text/html'],
            ),
        ]);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson(route('api.cards.store'), ['url' => 'https://93.184.216.34/shift-jis'])
            ->assertCreated()
            ->assertJsonPath('description', '日本語の説明です');
    }

    public function test_input_url_is_hashed_when_redirected_page_has_no_og_url(): void
    {
        Storage::fake('public');
        Http::fake([
            'https://93.184.216.34/entered' => Http::response('', 302, ['Location' => '/actual/page']),
            'https://93.184.216.34/actual/page' => Http::response(<<<'HTML'
                <html><head>
                <meta property="og:description" content="Redirected page">
                <meta property="og:image" content="card.png">
                </head></html>
                HTML, 200, ['Content-Type' => 'text/html']),
            'https://93.184.216.34/actual/card.png' => Http::response($this->pngContents(), 200, ['Content-Type' => 'image/png']),
        ]);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson(route('api.cards.store'), ['url' => 'https://93.184.216.34/entered'])
            ->assertCreated()
            ->assertJsonPath('id', hash('sha256', 'https://93.184.216.34/entered'))
            ->assertJsonPath('url', 'https://93.184.216.34/entered')
            ->assertJsonPath('image_url', fn (string $url): bool => str_ends_with($url, '.webp'));
    }

    public function test_disallowed_card_urls_are_rejected_without_requesting_them(): void
    {
        Http::fake();
        $user = User::factory()->create();

        foreach (['http://93.184.216.34/', 'https://93.184.216.34:8443/', 'https://127.0.0.1/private'] as $url) {
            $this->actingAs($user)
                ->postJson(route('api.cards.store'), ['url' => $url])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('url');
        }

        Http::assertNothingSent();
    }

    public function test_repeated_plys_share_the_users_latest_rating(): void
    {
        $user = User::factory()->create();
        $card = LinkCard::query()->create([
            'url_hash' => str_repeat('a', 64),
            'path' => 'article',
            'domain' => 'example.com',
            'description' => 'Description',
        ]);

        $firstResponse = $this->actingAs($user)->postJson(route('api.cards.plys.store', $card), [
            'body' => '最初のコメント',
            'rating' => 2,
        ])->assertCreated();
        $firstPlyId = $firstResponse->json('id');
        $this->assertMatchesRegularExpression('/^[0-9A-Za-z]{22}$/', $firstPlyId);
        $this->actingAs($user)->postJson(route('api.cards.plys.store', $card), [
            'body' => '次のコメント',
            'rating' => 5,
        ])->assertCreated();

        $this->actingAs($user)
            ->getJson(route('api.cards.plys.index', $card))
            ->assertOk()
            ->assertJsonPath('rating', 5)
            ->assertJsonPath('plys.1.id', $firstPlyId)
            ->assertJsonPath('plys.0.rating', 5)
            ->assertJsonPath('plys.1.rating', 5);
        $this->assertDatabaseHas('plys', ['ply_id' => $firstPlyId]);
        $this->assertDatabaseCount('link_card_ratings', 1);
        $this->assertDatabaseCount('plys', 2);
    }

    public function test_card_rating_and_comment_can_be_saved_independently(): void
    {
        $card = LinkCard::query()->create([
            'url_hash' => str_repeat('b', 64),
            'path' => 'independent',
            'domain' => 'example.com',
            'description' => 'Card',
        ]);
        $ratingUrl = route('api.cards.rating.update', $card);
        $this->putJson($ratingUrl, ['rating' => 3])->assertUnauthorized();
        $this->actingAs(User::factory()->create());
        $this->putJson($ratingUrl, ['rating' => 6])->assertUnprocessable();
        $postUrl = route('api.cards.plys.store', $card);
        $listUrl = route('api.cards.plys.index', $card);
        $this->postJson($postUrl, ['body' => '評価前'])->assertCreated();
        $this->getJson($listUrl)->assertJsonPath('plys.0.rating', null)
            ->assertJsonPath('rating_summary.counts', [0, 0, 0, 0, 0, 0]);
        $this->putJson($ratingUrl, ['rating' => 0])->assertOk()
            ->assertJsonPath('rating_summary.average_without_zero', null)
            ->assertJsonPath('rating_summary.counts', [1, 0, 0, 0, 0, 0]);
        $this->assertDatabaseCount('plys', 1);
        $this->postJson($postUrl, ['body' => '評価後'])->assertCreated();
        $this->getJson($listUrl)->assertJsonPath('rating', 0)->assertJsonPath('plys.1.rating', 0);
        $this->putJson($ratingUrl, ['rating' => 5])->assertOk();
        $this->getJson($listUrl)->assertJsonPath('plys.0.rating', 5)->assertJsonPath('plys.1.rating', 5)
            ->assertJsonPath('rating_summary.counts', [0, 0, 0, 0, 0, 1]);
        $this->assertDatabaseCount('link_card_ratings', 1);
        $this->actingAs(User::factory()->create())->putJson($ratingUrl, ['rating' => 0])->assertOk()
            ->assertJsonPath('rating_summary.average', 2.5)
            ->assertJsonPath('rating_summary.average_without_zero', 5);
    }

    public function test_ply_accepts_zero_rating(): void
    {
        $user = User::factory()->create();
        $card = LinkCard::query()->create([
            'url_hash' => str_repeat('e', 64),
            'path' => 'zero-rating',
            'domain' => 'example.com',
            'description' => 'Zero rating card',
        ]);

        $this->actingAs($user)
            ->postJson(route('api.cards.plys.store', $card), [
                'body' => '評価なし相当のコメント',
                'rating' => 0,
            ])
            ->assertCreated();

        $this->actingAs($user)
            ->getJson(route('api.cards.plys.index', $card))
            ->assertOk()
            ->assertJsonPath('rating', 0)
            ->assertJsonPath('plys.0.rating', 0);

        $this->assertDatabaseHas('link_card_ratings', [
            'user_id' => $user->id,
            'link_card_id' => $card->id,
            'rating' => 0,
        ]);
    }

    public function test_ply_lists_are_cursor_paginated_thirty_at_a_time_in_newest_first_order(): void
    {
        $user = User::factory()->create();
        $card = LinkCard::query()->create([
            'url_hash' => str_repeat('p', 64),
            'path' => 'paginated-plys',
            'domain' => 'example.com',
            'description' => 'Paginated plys',
        ]);

        foreach (range(1, 31) as $number) {
            Ply::query()->create([
                'ply_id' => str_pad((string) $number, 22, 'p', STR_PAD_LEFT),
                'link_card_id' => $card->id,
                'user_id' => $user->id,
                'body' => "ply {$number}",
            ]);
        }

        foreach ([
            route('api.feed.index') => 'items',
            route('api.cards.plys.index', $card) => 'plys',
        ] as $url => $itemKey) {
            $firstPage = $this->getJson($url)
                ->assertOk()
                ->assertJsonCount(30, $itemKey)
                ->assertJsonPath('has_more', true);

            $bodyPath = $itemKey === 'items' ? 'ply.body' : 'body';
            $firstPage
                ->assertJsonPath("{$itemKey}.0.{$bodyPath}", 'ply 31')
                ->assertJsonPath("{$itemKey}.29.{$bodyPath}", 'ply 2');

            $cursor = $firstPage->json('next_cursor');
            $this->assertIsString($cursor);

            $this->getJson($url.'?'.http_build_query(['cursor' => $cursor]))
                ->assertOk()
                ->assertJsonCount(1, $itemKey)
                ->assertJsonPath("{$itemKey}.0.{$bodyPath}", 'ply 1')
                ->assertJsonPath('next_cursor', null)
                ->assertJsonPath('has_more', false);
        }
    }

    public function test_ply_accepts_two_images_and_rejects_video_mixed_with_image(): void
    {
        Storage::fake('public');
        Queue::fake();
        $user = User::factory()->create();
        $card = LinkCard::query()->create([
            'url_hash' => str_repeat('b', 64),
            'path' => 'article',
            'domain' => 'example.com',
            'image_url' => 'https://example.com/card.png',
        ]);

        $this->actingAs($user)->post(route('api.cards.plys.store', $card), [
            'body' => '画像付きコメント',
            'rating' => 4,
            'attachments' => [
                UploadedFile::fake()->image('first.png'),
                UploadedFile::fake()->image('second.jpg'),
            ],
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->assertDatabaseCount('ply_attachments', 2);
        Queue::assertPushed(ProcessAttachmentThumbnail::class, 2);

        $this->actingAs($user)->post(route('api.cards.plys.store', $card), [
            'body' => '混在コメント',
            'rating' => 3,
            'attachments' => [
                UploadedFile::fake()->image('image.png'),
                UploadedFile::fake()->create('movie.mp4', 100, 'video/mp4'),
            ],
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('attachments');
    }

    public function test_comment_accepts_the_same_attachments_as_ply_and_exposes_processing_state(): void
    {
        Storage::fake('public');
        Queue::fake();
        $user = User::factory()->create();
        $card = LinkCard::query()->create([
            'url_hash' => str_repeat('7', 64),
            'path' => 'comment-attachments',
            'domain' => 'example.com',
            'description' => 'Comment attachment card',
        ]);
        $plyId = $this->actingAs($user)->postJson(route('api.cards.plys.store', $card), [
            'body' => '添付先',
            'rating' => 3,
        ])->assertCreated()->json('id');

        $this->post(route('api.plys.comments.store', $plyId), [
            'body' => '画像付きコメント',
            'attachments' => [
                UploadedFile::fake()->image('first.png'),
                UploadedFile::fake()->image('second.jpg'),
            ],
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->assertDatabaseCount('ply_comment_attachments', 2);
        Queue::assertPushed(ProcessAttachmentThumbnail::class, 2);
        $this->getJson(route('api.plys.show', $plyId))
            ->assertOk()
            ->assertJsonCount(2, 'comments.0.attachments')
            ->assertJsonPath('comments.0.attachments.0.status', 'pending')
            ->assertJsonPath('comments.0.attachments.0.thumbnail_url', null);

        $this->post(route('api.plys.comments.store', $plyId), [
            'body' => '混在コメント',
            'attachments' => [
                UploadedFile::fake()->image('image.png'),
                UploadedFile::fake()->create('movie.mp4', 100, 'video/mp4'),
            ],
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('attachments');
    }

    public function test_attachment_worker_creates_webp_thumbnail_for_image(): void
    {
        Storage::fake('public');
        Queue::fake();
        $user = User::factory()->create();
        $card = LinkCard::query()->create([
            'url_hash' => str_repeat('8', 64),
            'path' => 'thumbnail',
            'domain' => 'example.com',
            'description' => 'Thumbnail card',
        ]);

        $this->actingAs($user)->post(route('api.cards.plys.store', $card), [
            'body' => 'サムネイル対象',
            'rating' => 4,
            'attachments' => [UploadedFile::fake()->image('large.png', 1400, 700)],
        ], ['Accept' => 'application/json'])->assertCreated();
        $attachment = PlyAttachment::query()->sole();
        $uploadedPath = $attachment->path;

        (new ProcessAttachmentThumbnail('ply', $attachment->id))->handle(app(AttachmentThumbnailProcessor::class));
        $attachment->refresh();

        $this->assertSame('ready', $attachment->status);
        $this->assertSame('image/webp', $attachment->mime_type);
        $this->assertStringEndsWith("/{$attachment->attachment_id}.webp", $attachment->path);
        $this->assertSame(1400, $attachment->width);
        $this->assertSame(700, $attachment->height);
        Storage::disk('public')->assertMissing($uploadedPath);
        Storage::disk('public')->assertExists($attachment->path);
        $this->assertNotNull($attachment->thumbnail_path);
        Storage::disk('public')->assertExists($attachment->thumbnail_path);
        $thumbnail = imagecreatefromstring(Storage::disk('public')->get($attachment->thumbnail_path));
        $this->assertNotFalse($thumbnail);
        $this->assertSame(1280, imagesx($thumbnail));
        imagedestroy($thumbnail);
    }

    public function test_image_original_is_reduced_to_four_million_pixels_and_keeps_alpha(): void
    {
        Storage::fake('public');
        Queue::fake();
        $path = sys_get_temp_dir().'/minaply-transparent-'.bin2hex(random_bytes(6)).'.png';
        $image = imagecreatetruecolor(3000, 2000);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagefilledrectangle($image, 1000, 750, 2000, 1250, imagecolorallocatealpha($image, 20, 100, 180, 0));
        imagepng($image, $path);
        imagedestroy($image);

        try {
            $user = User::factory()->create();
            $card = LinkCard::query()->create([
                'url_hash' => str_repeat('5', 64),
                'path' => 'large-transparent-image',
                'domain' => 'example.com',
                'description' => 'Large transparent image card',
            ]);
            $this->actingAs($user)->post(route('api.cards.plys.store', $card), [
                'body' => '透過画像の縮小対象',
                'rating' => 4,
                'attachments' => [new UploadedFile($path, 'transparent.png', 'image/png', null, true)],
            ], ['Accept' => 'application/json'])->assertCreated();
            $attachment = PlyAttachment::query()->sole();

            (new ProcessAttachmentThumbnail('ply', $attachment->id))->handle(app(AttachmentThumbnailProcessor::class));
            $attachment->refresh();
            $processed = imagecreatefromstring(Storage::disk('public')->get($attachment->path));

            $this->assertNotFalse($processed);
            $this->assertLessThanOrEqual(4_000_000, imagesx($processed) * imagesy($processed));
            $this->assertEqualsWithDelta(1.5, imagesx($processed) / imagesy($processed), 0.01);
            $this->assertGreaterThan(100, (imagecolorat($processed, 0, 0) >> 24) & 0x7F);
            imagedestroy($processed);
        } finally {
            @unlink($path);
        }
    }

    public function test_attachment_worker_creates_webp_thumbnail_for_h264_video(): void
    {
        Storage::fake('public');
        Queue::fake();
        $path = sys_get_temp_dir().'/minaply-upload-'.bin2hex(random_bytes(6)).'.mp4';
        $generator = new SystemProcess([
            (string) config('media.ffmpeg_path'), '-hide_banner', '-y',
            '-f', 'lavfi', '-i', 'color=c=black:s=64x48:d=2',
            '-c:v', 'libx264', '-pix_fmt', 'yuv420p', $path,
        ]);
        $generator->setTimeout(30);
        $generator->run();

        if (! $generator->isSuccessful()) {
            throw new RuntimeException('テスト動画を生成できませんでした: '.$generator->getErrorOutput());
        }

        try {
            $user = User::factory()->create();
            $card = LinkCard::query()->create([
                'url_hash' => str_repeat('6', 64),
                'path' => 'video-thumbnail',
                'domain' => 'example.com',
                'description' => 'Video thumbnail card',
            ]);
            $this->actingAs($user)->post(route('api.cards.plys.store', $card), [
                'body' => '動画サムネイル対象',
                'rating' => 4,
                'attachments' => [new UploadedFile($path, 'sample.mp4', 'video/mp4', null, true)],
            ], ['Accept' => 'application/json'])->assertCreated();
            $attachment = PlyAttachment::query()->sole();

            (new ProcessAttachmentThumbnail('ply', $attachment->id))->handle(app(AttachmentThumbnailProcessor::class));
            $attachment->refresh();

            $this->assertSame('ready', $attachment->status);
            $this->assertSame(64, $attachment->width);
            $this->assertSame(48, $attachment->height);
            $this->assertGreaterThanOrEqual(1900, $attachment->duration_ms);
            $this->assertNotNull($attachment->thumbnail_path);
            Storage::disk('public')->assertExists($attachment->thumbnail_path);
        } finally {
            @unlink($path);
        }
    }

    public function test_feed_contains_every_users_plys_in_newest_first_order(): void
    {
        $firstUser = User::factory()->create(['display_name' => 'First User']);
        $secondUser = User::factory()->create(['display_name' => 'Second User']);
        $card = LinkCard::query()->create([
            'url_hash' => str_repeat('d', 64),
            'path' => 'feed',
            'domain' => 'example.com',
            'title' => 'Feed title',
            'description' => 'Feed card',
        ]);

        $this->actingAs($firstUser)->postJson(route('api.cards.plys.store', $card), [
            'body' => '先のコメント',
            'rating' => 2,
        ])->assertCreated();
        $this->actingAs($secondUser)->postJson(route('api.cards.plys.store', $card), [
            'body' => '後のコメント',
            'rating' => 4,
        ])->assertCreated();

        $this->getJson(route('api.feed.index'))
            ->assertOk()
            ->assertJsonCount(2, 'items')
            ->assertJsonPath('items.0.card.id', $card->url_hash)
            ->assertJsonPath('items.0.card.title', 'Feed title')
            ->assertJsonPath('items.0.ply.body', '後のコメント')
            ->assertJsonPath('items.0.ply.rating', 4)
            ->assertJsonPath('items.0.ply.user.display_name', 'Second User')
            ->assertJsonPath('items.1.ply.body', '先のコメント')
            ->assertJsonPath('items.1.ply.rating', 2);
    }

    public function test_ply_detail_contains_card_ply_and_comments_with_users(): void
    {
        $plyUser = User::factory()->create(['display_name' => 'Ply User']);
        $commentUser = User::factory()->create(['display_name' => 'Comment User']);
        $card = LinkCard::query()->create([
            'url_hash' => str_repeat('f', 64),
            'path' => 'ply-detail',
            'domain' => 'example.com',
            'title' => 'Ply detail title',
            'description' => 'Ply detail card',
        ]);

        $plyId = $this->actingAs($plyUser)->postJson(route('api.cards.plys.store', $card), [
            'body' => '対象のply',
            'rating' => 3,
        ])->assertCreated()->json('id');

        $this->actingAs($commentUser)
            ->postJson(route('api.plys.comments.store', $plyId), ['body' => 'plyへのコメント'])
            ->assertCreated();

        $this->getJson(route('api.plys.show', $plyId))
            ->assertOk()
            ->assertJsonPath('card.id', $card->url_hash)
            ->assertJsonPath('card.title', 'Ply detail title')
            ->assertJsonPath('ply.id', $plyId)
            ->assertJsonPath('ply.user.display_name', 'Ply User')
            ->assertJsonPath('comments.0.body', 'plyへのコメント')
            ->assertJsonPath('comments.0.user.display_name', 'Comment User');

        $this->assertDatabaseCount('ply_comments', 1);
    }

    public function test_ply_comments_are_cursor_paginated_thirty_at_a_time_in_oldest_first_order(): void
    {
        $user = User::factory()->create();
        $card = LinkCard::query()->create([
            'url_hash' => str_repeat('q', 64),
            'path' => 'paginated-comments',
            'domain' => 'example.com',
            'description' => 'Paginated comments',
        ]);
        $ply = Ply::query()->create([
            'ply_id' => str_repeat('r', 22),
            'link_card_id' => $card->id,
            'user_id' => $user->id,
            'body' => 'コメント対象',
        ]);

        foreach (range(1, 31) as $number) {
            PlyComment::query()->create([
                'comment_id' => str_pad((string) $number, 22, 'c', STR_PAD_LEFT),
                'ply_id' => $ply->id,
                'user_id' => $user->id,
                'body' => "comment {$number}",
            ]);
        }

        $firstPage = $this->getJson(route('api.plys.show', $ply))
            ->assertOk()
            ->assertJsonCount(30, 'comments')
            ->assertJsonPath('comments.0.body', 'comment 1')
            ->assertJsonPath('comments.29.body', 'comment 30')
            ->assertJsonPath('has_more', true);

        $cursor = $firstPage->json('next_cursor');
        $this->assertIsString($cursor);

        $this->getJson(route('api.plys.show', $ply).'?'.http_build_query(['cursor' => $cursor]))
            ->assertOk()
            ->assertJsonCount(1, 'comments')
            ->assertJsonPath('comments.0.body', 'comment 31')
            ->assertJsonPath('next_cursor', null)
            ->assertJsonPath('has_more', false);
    }

    public function test_users_can_react_to_plys_and_comments_and_change_or_remove_their_reaction(): void
    {
        $author = User::factory()->create();
        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();
        $card = LinkCard::query()->create([
            'url_hash' => str_repeat('4', 64),
            'path' => 'reactions',
            'domain' => 'example.com',
            'description' => 'Reaction card',
        ]);

        $plyId = $this->actingAs($author)->postJson(route('api.cards.plys.store', $card), [
            'body' => '評価対象のply',
            'rating' => 3,
        ])->assertCreated()->json('id');
        $this->postJson(route('api.plys.comments.store', $plyId), [
            'body' => '評価対象のコメント',
        ])->assertCreated();
        $commentId = PlyComment::query()->sole()->comment_id;

        $this->app['auth']->forgetGuards();
        $this->patchJson(route('api.plys.reaction.update', $plyId), ['reaction' => 'good'])
            ->assertUnauthorized();

        $this->actingAs($firstUser)
            ->patchJson(route('api.plys.reaction.update', $plyId), ['reaction' => 'good'])
            ->assertOk()
            ->assertExactJson(['good' => 1, 'bad' => 0, 'current' => 'good']);
        $this->patchJson(route('api.ply-comments.reaction.update', $commentId), ['reaction' => 'bad'])
            ->assertOk()
            ->assertExactJson(['good' => 0, 'bad' => 1, 'current' => 'bad']);

        $this->actingAs($secondUser)
            ->patchJson(route('api.plys.reaction.update', $plyId), ['reaction' => 'bad'])
            ->assertOk()
            ->assertExactJson(['good' => 1, 'bad' => 1, 'current' => 'bad']);

        $this->actingAs($firstUser)
            ->getJson(route('api.plys.show', $plyId))
            ->assertOk()
            ->assertJsonPath('ply.reactions.good', 1)
            ->assertJsonPath('ply.reactions.bad', 1)
            ->assertJsonPath('ply.reactions.current', 'good')
            ->assertJsonPath('comments.0.reactions.good', 0)
            ->assertJsonPath('comments.0.reactions.bad', 1)
            ->assertJsonPath('comments.0.reactions.current', 'bad');

        $this->patchJson(route('api.plys.reaction.update', $plyId), ['reaction' => 'bad'])
            ->assertOk()
            ->assertExactJson(['good' => 0, 'bad' => 2, 'current' => 'bad']);
        $this->patchJson(route('api.plys.reaction.update', $plyId), ['reaction' => null])
            ->assertOk()
            ->assertExactJson(['good' => 0, 'bad' => 1, 'current' => null]);

        $this->assertDatabaseCount('content_reactions', 2);
    }

    public function test_ply_and_comment_record_separate_request_contexts_that_can_expire(): void
    {
        $user = User::factory()->create();
        $card = LinkCard::query()->create([
            'url_hash' => str_repeat('9', 64),
            'path' => 'request-context',
            'domain' => 'example.com',
            'description' => 'Request context card',
        ]);

        $plyResponse = $this->actingAs($user)
            ->withHeader('User-Agent', 'Minaply context test')
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->postJson(route('api.cards.plys.store', $card), [
                'body' => 'コンテキスト付きply',
                'rating' => 3,
            ])
            ->assertCreated();
        $plyId = $plyResponse->json('id');
        $browserIdCookie = $plyResponse->getCookie('browser_id');
        $this->assertNotNull($browserIdCookie);

        $this->actingAs($user)
            ->postJson(route('api.plys.comments.store', $plyId), ['body' => 'コンテキスト付きコメント'])
            ->assertCreated();

        $ply = Ply::query()->where('ply_id', $plyId)->sole();
        $comment = PlyComment::query()->sole();
        $plyContext = PostRequestContext::query()->findOrFail($ply->post_request_context_id);

        $this->assertNotSame($ply->post_request_context_id, $comment->post_request_context_id);
        $this->assertSame(hash('sha256', $browserIdCookie->getValue()), $plyContext->browser_id_hash);
        $this->assertSame('203.0.113.10', $plyContext->ip_address);
        $this->assertSame('Minaply context test', $plyContext->user_agent);
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $plyContext->request_id);

        PostRequestContext::query()->delete();

        $this->assertNull($ply->fresh()->post_request_context_id);
        $this->assertNull($comment->fresh()->post_request_context_id);
    }

    public function test_owner_and_moderator_can_soft_delete_plys_and_comments_while_other_users_cannot(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $moderator = User::factory()->create();
        $moderator->moderatorMembership()->create();
        $card = LinkCard::query()->create([
            'url_hash' => str_repeat('d', 64),
            'path' => 'delete-content',
            'domain' => 'example.com',
            'description' => 'Delete content',
        ]);
        $plyId = $this->actingAs($owner)->postJson(route('api.cards.plys.store', $card), [
            'body' => '削除対象ply',
            'rating' => 4,
        ])->assertCreated()->json('id');
        $commentId = $this->actingAs($owner)->postJson(route('api.plys.comments.store', $plyId), [
            'body' => '削除対象コメント',
        ])->assertCreated()->json('id');

        $this->actingAs($other)->deleteJson(route('api.ply-comments.destroy', $commentId))->assertForbidden();
        $this->actingAs($moderator)->deleteJson(route('api.ply-comments.destroy', $commentId))->assertNoContent();
        $this->assertSoftDeleted('ply_comments', [
            'comment_id' => $commentId,
            'deleted_by_user_id' => $moderator->id,
            'deletion_reason' => 'moderator',
        ]);
        $this->actingAs($owner)->deleteJson(route('api.plys.destroy', $plyId))->assertNoContent();
        $this->assertSoftDeleted('plys', [
            'ply_id' => $plyId,
            'deleted_by_user_id' => $owner->id,
            'deletion_reason' => 'author',
        ]);
        $this->assertDatabaseHas('link_card_ratings', ['user_id' => $owner->id, 'link_card_id' => $card->id, 'rating' => 4]);
        $this->assertDatabaseHas('ply_comments', ['comment_id' => $commentId]);

        $this->app['auth']->forgetGuards();
        $this->getJson(route('api.plys.show', $plyId))->assertNotFound();
        $this->actingAs($moderator)->getJson(route('api.plys.show', $plyId))
            ->assertOk()
            ->assertJsonPath('ply.deleted', true)
            ->assertJsonPath('ply.body', '削除対象ply')
            ->assertJsonPath('ply.attachments', [])
            ->assertJsonPath('comments.0.deleted', true)
            ->assertJsonPath('comments.0.body', '削除対象コメント');
    }

    public function test_selected_attachments_are_soft_deleted_archived_and_removed_from_public_storage(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $owner = User::factory()->create();
        $card = LinkCard::query()->create([
            'url_hash' => str_repeat('e', 64),
            'path' => 'delete-attachment',
            'domain' => 'example.com',
            'description' => 'Delete attachment',
        ]);
        $ply = Ply::query()->create([
            'ply_id' => str_repeat('a', 22),
            'link_card_id' => $card->id,
            'user_id' => $owner->id,
            'body' => '添付削除',
        ]);
        Storage::disk('public')->put('original.webp', 'original');
        Storage::disk('public')->put('thumbnail.webp', 'thumbnail');
        $attachment = PlyAttachment::query()->create([
            'attachment_id' => str_repeat('b', 22),
            'ply_id' => $ply->id,
            'media_type' => 'image',
            'path' => 'original.webp',
            'thumbnail_path' => 'thumbnail.webp',
            'mime_type' => 'image/webp',
            'size' => 8,
            'thumbnail_size' => 9,
            'status' => 'ready',
        ]);

        $this->actingAs($owner)->deleteJson(route('api.plys.attachments.destroy', $ply), [
            'attachment_ids' => [$attachment->attachment_id],
        ])->assertOk()->assertExactJson(['deleted_attachment_ids' => [$attachment->attachment_id]]);

        $attachment = PlyAttachment::query()->withTrashed()->findOrFail($attachment->id);
        $this->assertNotNull($attachment->deleted_at);
        $this->assertSame('local', $attachment->archive_disk);
        Storage::disk('local')->assertExists($attachment->archive_path);
        Storage::disk('public')->assertMissing('original.webp');
        Storage::disk('public')->assertMissing('thumbnail.webp');
    }

    public function test_guest_cannot_register_card_or_post_ply(): void
    {
        $card = LinkCard::query()->create([
            'url_hash' => str_repeat('c', 64),
            'path' => 'article',
            'domain' => 'example.com',
            'description' => 'Description',
        ]);

        $this->postJson(route('api.cards.store'), ['url' => 'https://example.com'])->assertUnauthorized();
        $this->postJson(route('api.cards.plys.store', $card), ['body' => 'Guest', 'rating' => 3])->assertUnauthorized();
    }

    private function pngContents(): string
    {
        $image = imagecreatetruecolor(8, 8);
        imagefill($image, 0, 0, imagecolorallocate($image, 20, 100, 180));
        ob_start();
        imagepng($image);
        $contents = ob_get_clean();
        imagedestroy($image);

        return is_string($contents) ? $contents : '';
    }
}
