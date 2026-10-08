<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

class EnsureBrowserId
{
    public const COOKIE_NAME = 'browser_id';

    public const REQUEST_ATTRIBUTE = 'browser_id';

    private const LIFETIME_DAYS = 365;

    public function handle(Request $request, Closure $next): Response
    {
        $browserId = $request->cookie(self::COOKIE_NAME);
        $shouldSetCookie = ! $this->isValid($browserId);

        if ($shouldSetCookie) {
            $browserId = bin2hex(random_bytes(32));
        }

        $request->attributes->set(self::REQUEST_ATTRIBUTE, $browserId);

        $response = $next($request);

        if ($shouldSetCookie) {
            $response->headers->setCookie(Cookie::create(
                name: self::COOKIE_NAME,
                value: $browserId,
                expire: now()->addDays(self::LIFETIME_DAYS),
                path: config('session.path', '/'),
                domain: config('session.domain'),
                secure: config('session.secure'),
                httpOnly: true,
                sameSite: config('session.same_site', 'lax'),
            ));
        }

        return $response;
    }

    private function isValid(mixed $browserId): bool
    {
        return is_string($browserId)
            && preg_match('/\A[0-9a-f]{64}\z/D', $browserId) === 1;
    }
}
