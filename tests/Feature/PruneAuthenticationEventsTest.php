<?php

namespace Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PruneAuthenticationEventsTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_removes_personal_data_after_180_days_and_events_after_one_year(): void
    {
        $now = CarbonImmutable::parse('2026-09-19 00:00:00', 'UTC');
        Date::setTestNow($now);

        $this->createAuthenticationEvent('expired', $now->subYear());
        $this->createAuthenticationEvent('anonymized', $now->subDays(180));
        $this->createAuthenticationEvent('recent', $now->subDays(180)->addSecond());

        $this->artisan('authentication-events:prune')
            ->expectsOutput('認証履歴を1件削除し、1件のIPアドレスとユーザーエージェントを削除しました。')
            ->assertSuccessful();

        $this->assertDatabaseMissing('authentication_events', [
            'provider_user_id' => 'expired',
        ]);
        $this->assertDatabaseHas('authentication_events', [
            'provider_user_id' => 'anonymized',
            'ip_address' => null,
            'user_agent' => null,
        ]);
        $this->assertDatabaseHas('authentication_events', [
            'provider_user_id' => 'recent',
            'ip_address' => '192.0.2.1',
            'user_agent' => 'Test User Agent',
        ]);

        Date::setTestNow();
    }

    public function test_it_is_scheduled_for_midnight_in_the_application_timezone(): void
    {
        $event = collect($this->app->make(Schedule::class)->events())
            ->first(fn ($event): bool => str_contains(
                (string) $event->command,
                'authentication-events:prune',
            ));

        $this->assertNotNull($event);
        $this->assertSame('0 0 * * *', $event->expression);
        $this->assertSame(config('app.timezone'), $event->timezone);
        $this->assertTrue($event->withoutOverlapping);
    }

    private function createAuthenticationEvent(string $providerUserId, CarbonImmutable $createdAt): void
    {
        DB::table('authentication_events')->insert([
            'event_type' => 'success',
            'login_method' => 'x',
            'provider_user_id' => $providerUserId,
            'request_id' => (string) Str::uuid(),
            'session_id_hash' => str_repeat('a', 64),
            'browser_id_hash' => str_repeat('b', 64),
            'ip_address' => '192.0.2.1',
            'user_agent' => 'Test User Agent',
            'created_at' => $createdAt,
        ]);
    }
}
