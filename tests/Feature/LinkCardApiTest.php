<?php

namespace Tests\Feature;

use App\Models\LinkCard;
use App\Models\Ply;
use App\Models\PlyComment;
use App\Models\PostRequestContext;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LinkCardApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Origin', 'http://minaply.local');
    }

    public function test_card_uses_og_url_as_public_hash_id_and_falls_back_to_twitter_metadata(): void
    {
        Storage::fake('public');
        Http::fake([
            'https://93.184.216.34/article' => Http::response(<<<'HTML'
                <html><head>
                <meta property="og:url" content="https://93.184.216.34/canonical">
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

        $cardId = hash('sha256', 'https://93.184.216.34/canonical');
        $response->assertCreated()
            ->assertJsonPath('id', $cardId)
            ->assertJsonPath('domain', '93.184.216.34')
            ->assertJsonPath('description', 'Twitter description');
        $this->assertStringEndsWith("/storage/link-cards/$cardId.webp", $response->json('image_url'));
        Storage::disk('public')->assertExists("link-cards/$cardId.webp");
        $this->assertSame('image/webp', Storage::disk('public')->mimeType("link-cards/$cardId.webp"));
        $this->assertDatabaseHas('link_cards', [
            'url_hash' => $cardId,
            'url' => 'https://93.184.216.34/canonical',
            'image_url' => 'https://93.184.216.34/card.png',
            'image_path' => "link-cards/$cardId.webp",
        ]);

        $this->actingAs($user)->postJson(route('api.cards.store'), [
            'url' => 'https://93.184.216.34/article#another-fragment',
        ])->assertOk()->assertJsonPath('id', $cardId);
        $this->actingAs($user)->postJson(route('api.cards.store'), [
            'url' => 'https://93.184.216.34/canonical',
        ])->assertOk()->assertJsonPath('id', $cardId);
        Http::assertSentCount(2);
    }

    public function test_card_without_description_and_image_is_rejected(): void
    {
        Http::fake([
            'https://93.184.216.34/empty' => Http::response('<html><head><title>Empty</title></head></html>', 200, ['Content-Type' => 'text/html']),
        ]);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson(route('api.cards.store'), ['url' => 'https://93.184.216.34/empty'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('url');

        $this->assertDatabaseCount('link_cards', 0);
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

    public function test_local_network_url_is_rejected_without_requesting_it(): void
    {
        Http::fake();
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson(route('api.cards.store'), ['url' => 'http://127.0.0.1/private'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('url');

        Http::assertNothingSent();
    }

    public function test_repeated_plys_share_the_users_latest_rating(): void
    {
        $user = User::factory()->create();
        $card = LinkCard::query()->create([
            'url_hash' => str_repeat('a', 64),
            'url' => 'https://example.com/article',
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

    public function test_ply_accepts_zero_rating(): void
    {
        $user = User::factory()->create();
        $card = LinkCard::query()->create([
            'url_hash' => str_repeat('e', 64),
            'url' => 'https://example.com/zero-rating',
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

    public function test_ply_accepts_two_images_and_rejects_video_mixed_with_image(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $card = LinkCard::query()->create([
            'url_hash' => str_repeat('b', 64),
            'url' => 'https://example.com/article',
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

    public function test_feed_contains_every_users_plys_in_newest_first_order(): void
    {
        $firstUser = User::factory()->create(['display_name' => 'First User']);
        $secondUser = User::factory()->create(['display_name' => 'Second User']);
        $card = LinkCard::query()->create([
            'url_hash' => str_repeat('d', 64),
            'url' => 'https://example.com/feed',
            'domain' => 'example.com',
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
            'url' => 'https://example.com/ply-detail',
            'domain' => 'example.com',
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
            ->assertJsonPath('ply.id', $plyId)
            ->assertJsonPath('ply.user.display_name', 'Ply User')
            ->assertJsonPath('comments.0.body', 'plyへのコメント')
            ->assertJsonPath('comments.0.user.display_name', 'Comment User');

        $this->assertDatabaseCount('ply_comments', 1);
    }

    public function test_ply_and_comment_record_separate_request_contexts_that_can_expire(): void
    {
        $user = User::factory()->create();
        $card = LinkCard::query()->create([
            'url_hash' => str_repeat('9', 64),
            'url' => 'https://example.com/request-context',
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

    public function test_guest_cannot_register_card_or_post_ply(): void
    {
        $card = LinkCard::query()->create([
            'url_hash' => str_repeat('c', 64),
            'url' => 'https://example.com/article',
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
