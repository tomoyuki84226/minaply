<?php

namespace App\Services;

use App\Enums\AuthenticationEventType;
use App\Enums\OAuthProvider;
use App\Http\Middleware\EnsureBrowserId;
use App\Models\AuthenticationEvent;
use App\Models\User;
use Illuminate\Http\Request;
use LogicException;

class AuthenticationEventRecorder
{
    public function record(
        Request $request,
        AuthenticationEventType $eventType,
        OAuthProvider $loginMethod,
        ?User $user = null,
        ?string $failureReason = null,
        ?string $providerUserId = null,
    ): AuthenticationEvent {
        $requestId = $request->attributes->get('request_id');

        if (! is_string($requestId)) {
            throw new LogicException('A request ID has not been assigned.');
        }

        $browserId = $request->attributes->get(EnsureBrowserId::REQUEST_ATTRIBUTE);

        if (! is_string($browserId)) {
            throw new LogicException('A browser ID has not been assigned.');
        }

        return AuthenticationEvent::query()->create([
            'user_id' => $user?->getKey(),
            'event_type' => $eventType,
            'login_method' => $loginMethod,
            'provider_user_id' => $providerUserId,
            'request_id' => $requestId,
            'session_id_hash' => hash('sha256', $request->session()->getId()),
            'browser_id_hash' => hash('sha256', $browserId),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'failure_reason' => $failureReason,
        ]);
    }
}
