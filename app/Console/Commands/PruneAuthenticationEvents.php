<?php

namespace App\Console\Commands;

use App\Models\AuthenticationEvent;
use Illuminate\Console\Command;

class PruneAuthenticationEvents extends Command
{
    protected $signature = 'authentication-events:prune';

    protected $description = 'Remove expired authentication events and their IP addresses and user agents';

    public function handle(): int
    {
        $now = now();

        $deleted = AuthenticationEvent::query()
            ->where('created_at', '<=', $now->copy()->subYearNoOverflow())
            ->delete();

        $anonymized = AuthenticationEvent::query()
            ->where('created_at', '<=', $now->copy()->subDays(180))
            ->where(function ($query): void {
                $query->whereNotNull('ip_address')
                    ->orWhereNotNull('user_agent');
            })
            ->update([
                'ip_address' => null,
                'user_agent' => null,
            ]);

        $this->info("認証履歴を{$deleted}件削除し、{$anonymized}件のIPアドレスとユーザーエージェントを削除しました。");

        return self::SUCCESS;
    }
}
