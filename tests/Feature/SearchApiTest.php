<?php

namespace Tests\Feature;

use App\Models\LinkCard;
use App\Models\Ply;
use App\Models\User;
use App\Support\IdGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SearchApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_tabs_search_only_the_requested_type_and_apply_visibility_rules(): void
    {
        $user = User::factory()->create(['display_name' => '京都', 'bio' => '写真']);
        User::factory()->create(['display_name' => '京都', 'bio' => '写真', 'status' => 'deleted']);
        User::factory()->create(['display_name' => '京都', 'bio' => null]);
        $card = LinkCard::query()->create([
            'url_hash' => hash('sha256', 'https://example.org/'),
            'domain' => 'example.org', 'path' => '', 'title' => '京都の写真',
        ]);
        $ply = Ply::query()->create([
            'ply_id' => IdGenerator::generate(), 'body' => '京都で写真を撮りました',
            'link_card_id' => $card->id, 'user_id' => $user->id,
        ]);
        $removed = $ply->replicate();
        $removed->ply_id = IdGenerator::generate();
        $removed->save();
        $removed->delete();

        foreach (['card' => $card->url_hash, 'user' => $user->user_id] as $type => $id) {
            $this->getJson(route('api.search', ['q' => '京都　写真', 'type' => $type]))
                ->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', $id);
        }
        $feed = $this->actingAs($user)->getJson(route('api.feed.index'))->assertOk();
        $this->getJson(route('api.search', ['q' => '京都　写真', 'type' => 'ply']))
            ->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.ply.id', $ply->ply_id)
            ->assertJsonPath('items.0', $feed->json('items.0'));
        $this->getJson(route('api.search', ['q' => 'example 京都']))
            ->assertOk()->assertJsonPath('items.0.id', $card->url_hash);
        $this->getJson(route('api.search', ['q' => '京都', 'type' => 'unknown']))->assertUnprocessable();
    }

    public function test_results_after_the_first_fifty_are_available_on_the_next_page(): void
    {
        $first = User::factory()->create(['display_name' => '検索対象']);
        User::factory()->count(50)->create(['display_name' => '検索対象']);
        $params = ['q' => '対象', 'type' => 'user'];
        $this->getJson(route('api.search', $params))
            ->assertOk()->assertJsonCount(50, 'items')->assertJsonPath('has_more', true);
        $this->getJson(route('api.search', $params + ['page' => 2]))
            ->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('has_more', false)
            ->assertJsonPath('items.0.id', $first->user_id);
    }

    public function test_card_tiles_show_ratings_including_zero_and_count_visible_plys(): void
    {
        $card = LinkCard::query()->create([
            'url_hash' => hash('sha256', 'https://example.org/'), 'domain' => 'example.org', 'path' => '',
        ]);
        $search = route('api.search', ['q' => 'example.org']);
        $this->getJson($search)->assertOk()
            ->assertJsonPath('items.0.rating_average', null)
            ->assertJsonPath('items.0.rating_count', 0)
            ->assertJsonPath('items.0.comment_count', 0);

        foreach ([0, 5] as $score) {
            $user = User::factory()->create();
            $card->ratings()->create(['user_id' => $user->id, 'rating' => $score]);
            $ply = $card->plys()->create(['ply_id' => IdGenerator::generate(), 'user_id' => $user->id, 'body' => '感想']);
            if ($score === 0) {
                $ply->delete();
            }
        }
        $this->getJson($search)->assertOk()
            ->assertJsonPath('items.0.rating_average', 2.5)
            ->assertJsonPath('items.0.rating_count', 2)
            ->assertJsonPath('items.0.comment_count', 1);
    }
}
