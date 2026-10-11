<?php

namespace App\Services;

use DOMDocument;
use DOMXPath;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;
use ValueError;

class LinkCardFetcher
{
    private const MAX_REDIRECTS = 5;

    private const MAX_HTML_BYTES = 2 * 1024 * 1024;

    private const MAX_IMAGE_BYTES = 10 * 1024 * 1024;

    public function __construct(private LinkCardFailureLogger $failureLogger) {}

    public function hashInputUrl(string $url): string
    {
        return hash('sha256', $this->normalizeUrl($url));
    }

    /** @return array{url_hash: string, url: string, domain: string, title: ?string, description: ?string, image_url: ?string} */
    public function fetch(string $inputUrl): array
    {
        $inputUrl = $this->attempt(
            $inputUrl,
            'input_url_validation',
            fn (): string => $this->normalizeUrl($inputUrl),
        );
        [$fetchedUrl, $response] = $this->fetchHtml($inputUrl, 'page');
        [$metadata, $canonicalReference] = $this->metadata(
            $fetchedUrl,
            $inputUrl,
            $response,
            'page_metadata',
        );

        if ($canonicalReference === null) {
            return $this->attempt(
                $metadata['url'],
                'card_metadata_validation',
                fn (): array => $this->requireCardMetadata($metadata),
            );
        }

        $canonicalUrl = $this->attempt(
            $fetchedUrl,
            'canonical_url_validation',
            function () use ($fetchedUrl, $canonicalReference): string {
                $canonicalUrl = $this->normalizeUrl($this->resolveUrl($fetchedUrl, $canonicalReference));
                $this->assertCardUrl($canonicalUrl);

                return $canonicalUrl;
            },
        );

        if ($canonicalUrl === $fetchedUrl) {
            return $this->attempt(
                $canonicalUrl,
                'card_metadata_validation',
                fn (): array => $this->requireCardMetadata($this->withUrl($metadata, $canonicalUrl)),
            );
        }

        [$canonicalFetchedUrl, $canonicalResponse] = $this->fetchHtml($canonicalUrl, 'canonical_page');
        [$canonicalMetadata] = $this->metadata(
            $canonicalFetchedUrl,
            $canonicalUrl,
            $canonicalResponse,
            'canonical_page_metadata',
        );

        if ($this->hasCardMetadata($canonicalMetadata)) {
            return $canonicalMetadata;
        }

        return $this->attempt(
            $canonicalUrl,
            'card_metadata_validation',
            fn (): array => $this->requireCardMetadata($this->withUrl($metadata, $canonicalUrl)),
        );
    }

    /** @return array{string, Response} */
    private function fetchHtml(string $initialUrl, string $stage): array
    {
        $url = $initialUrl;

        for ($redirects = 0; $redirects <= self::MAX_REDIRECTS; $redirects++) {
            try {
                $response = $this->attempt(
                    $url,
                    $stage.'_request',
                    fn (): Response => $this->request($url, 'text/html,application/xhtml+xml', 10),
                );
            } catch (ConnectionException) {
                throw ValidationException::withMessages(['url' => 'URLを取得できませんでした。']);
            }

            if (! $response->redirect()) {
                return [$url, $response];
            }

            if ($redirects === self::MAX_REDIRECTS) {
                $exception = ValidationException::withMessages(['url' => 'リダイレクト回数が多すぎるURLです。']);
                $this->failureLogger->log($url, $stage.'_redirect', $exception);

                throw $exception;
            }

            $location = $response->header('Location');
            $url = $this->attempt(
                $url,
                $stage.'_redirect',
                fn (): string => $this->normalizeUrl($this->resolveUrl($url, is_string($location) ? $location : '')),
            );
        }

        throw ValidationException::withMessages(['url' => 'URLを取得できませんでした。']);
    }

    private function request(string $url, string $accept, int $timeout): Response
    {
        $address = $this->assertPublicUrl($url);
        $host = (string) parse_url($url, PHP_URL_HOST);
        $port = (int) (parse_url($url, PHP_URL_PORT) ?: (parse_url($url, PHP_URL_SCHEME) === 'https' ? 443 : 80));
        $resolvedAddress = str_contains($address, ':') ? "[$address]" : $address;

        return Http::withHeaders([
            'Accept' => $accept,
            'User-Agent' => 'minaply-link-card/1.0',
        ])->withOptions([
            'allow_redirects' => false,
            'version' => 2.0,
            'curl' => [CURLOPT_RESOLVE => ["$host:$port:$resolvedAddress"]],
        ])->connectTimeout(5)
            ->timeout($timeout)
            ->get($url);
    }

    public function fetchImage(string $imageUrl): string
    {
        $url = $this->attempt(
            $imageUrl,
            'image_url_validation',
            fn (): string => $this->normalizeUrl($imageUrl),
        );

        for ($redirects = 0; $redirects <= self::MAX_REDIRECTS; $redirects++) {
            try {
                $response = $this->attempt(
                    $url,
                    'image_request',
                    fn (): Response => $this->request($url, 'image/webp,image/png,image/jpeg', 15),
                );
            } catch (ConnectionException) {
                throw ValidationException::withMessages(['url' => 'カード画像を取得できませんでした。']);
            }

            if ($response->redirect()) {
                if ($redirects === self::MAX_REDIRECTS) {
                    $exception = ValidationException::withMessages(['url' => 'カード画像のリダイレクト回数が多すぎます。']);
                    $this->failureLogger->log($url, 'image_redirect', $exception);

                    throw $exception;
                }

                $location = $response->header('Location');
                $url = $this->attempt(
                    $url,
                    'image_redirect',
                    fn (): string => $this->normalizeUrl($this->resolveUrl($url, is_string($location) ? $location : '')),
                );

                continue;
            }

            if (! $response->successful() || strlen($response->body()) > self::MAX_IMAGE_BYTES) {
                $exception = ValidationException::withMessages(['url' => 'カード画像を取得できませんでした。']);
                $this->failureLogger->log($url, 'image_response_validation', $exception, $this->responseDetails($response));

                throw $exception;
            }

            $contentType = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));

            if ($contentType !== '' && ! in_array($contentType, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                $exception = ValidationException::withMessages(['url' => '対応していない形式のカード画像です。']);
                $this->failureLogger->log($url, 'image_response_validation', $exception, $this->responseDetails($response));

                throw $exception;
            }

            return $response->body();
        }

        throw ValidationException::withMessages(['url' => 'カード画像を取得できませんでした。']);
    }

    /** @template T */
    /** @param callable(): T $callback */
    /** @return T */
    private function attempt(string $url, string $stage, callable $callback): mixed
    {
        try {
            return $callback();
        } catch (Throwable $exception) {
            $this->failureLogger->log($url, $stage, $exception);

            throw $exception;
        }
    }

    /**
     * @return array{
     *     array{url_hash: string, url: string, domain: string, title: ?string, description: ?string, image_url: ?string},
     *     ?string
     * }
     */
    private function metadata(string $fetchedUrl, string $inputUrl, Response $response, string $stage): array
    {
        try {
            return $this->parseMetadata($fetchedUrl, $inputUrl, $response);
        } catch (Throwable $exception) {
            $this->failureLogger->log($fetchedUrl, $stage, $exception, $this->responseDetails($response));

            throw $exception;
        }
    }

    /**
     * @return array{
     *     array{url_hash: string, url: string, domain: string, title: ?string, description: ?string, image_url: ?string},
     *     ?string
     * }
     */
    private function parseMetadata(string $fetchedUrl, string $inputUrl, Response $response): array
    {
        if (! $response->successful()) {
            throw ValidationException::withMessages(['url' => 'URLを取得できませんでした。']);
        }

        if (strlen($response->body()) > self::MAX_HTML_BYTES) {
            throw ValidationException::withMessages(['url' => 'ページのサイズが大きすぎるためカード情報を取得できません。']);
        }

        $contentType = strtolower((string) $response->header('Content-Type'));

        if ($contentType !== '' && ! str_contains($contentType, 'text/html') && ! str_contains($contentType, 'application/xhtml+xml')) {
            throw ValidationException::withMessages(['url' => 'HTMLページのURLを入力してください。']);
        }

        $html = $this->htmlAsUtf8($response);
        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument;
        $loaded = $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded) {
            throw ValidationException::withMessages(['url' => 'カード情報を読み取れませんでした。']);
        }

        $xpath = new DOMXPath($document);
        $canonicalReference = $this->canonical($xpath);
        $ogUrl = $this->meta($xpath, 'property', 'og:url');
        $canonicalUrl = $ogUrl === null
            ? $inputUrl
            : $this->normalizeUrl($this->resolveUrl($fetchedUrl, $ogUrl));
        $this->assertCardUrl($canonicalUrl);

        $title = $this->meta($xpath, 'property', 'og:title')
            ?? $this->meta($xpath, 'name', 'twitter:title')
            ?? $this->title($xpath);
        $description = $this->meta($xpath, 'property', 'og:description')
            ?? $this->meta($xpath, 'name', 'twitter:description');
        $imageUrl = $this->meta($xpath, 'property', 'og:image')
            ?? $this->meta($xpath, 'name', 'twitter:image');
        if ($imageUrl !== null) {
            $imageUrl = $this->normalizeUrl($this->resolveUrl($fetchedUrl, $imageUrl));
            $this->assertPublicUrl($imageUrl);

            if (strlen($imageUrl) > 2048) {
                throw ValidationException::withMessages(['url' => 'カード画像のURLが長すぎます。']);
            }
        }

        return [[
            'url_hash' => hash('sha256', $canonicalUrl),
            'url' => $canonicalUrl,
            'domain' => strtolower((string) parse_url($canonicalUrl, PHP_URL_HOST)),
            'title' => $title,
            'description' => $description,
            'image_url' => $imageUrl,
        ], $canonicalReference];
    }

    /** @return array{http_status: int, content_type: string, response_bytes: int} */
    private function responseDetails(Response $response): array
    {
        return [
            'http_status' => $response->status(),
            'content_type' => (string) $response->header('Content-Type'),
            'response_bytes' => strlen($response->body()),
        ];
    }

    private function canonical(DOMXPath $xpath): ?string
    {
        $nodes = $xpath->query('//link[@rel and @href]');

        foreach ($nodes ?: [] as $node) {
            $relations = preg_split('/\s+/', strtolower(trim($node->getAttribute('rel')))) ?: [];

            if (in_array('canonical', $relations, true)) {
                $href = trim($node->getAttribute('href'));

                return $href === '' ? null : $href;
            }
        }

        return null;
    }

    /** @param array{url_hash: string, url: string, domain: string, title: ?string, description: ?string, image_url: ?string} $metadata */
    private function hasCardMetadata(array $metadata): bool
    {
        return $metadata['description'] !== null || $metadata['image_url'] !== null;
    }

    /**
     * @param  array{url_hash: string, url: string, domain: string, title: ?string, description: ?string, image_url: ?string}  $metadata
     * @return array{url_hash: string, url: string, domain: string, title: ?string, description: ?string, image_url: ?string}
     */
    private function requireCardMetadata(array $metadata): array
    {
        if (! $this->hasCardMetadata($metadata)) {
            throw ValidationException::withMessages(['url' => '説明または画像のカード情報がないURLは登録できません。']);
        }

        return $metadata;
    }

    /**
     * @param  array{url_hash: string, url: string, domain: string, title: ?string, description: ?string, image_url: ?string}  $metadata
     * @return array{url_hash: string, url: string, domain: string, title: ?string, description: ?string, image_url: ?string}
     */
    private function withUrl(array $metadata, string $url): array
    {
        $metadata['url_hash'] = hash('sha256', $url);
        $metadata['url'] = $url;
        $metadata['domain'] = strtolower((string) parse_url($url, PHP_URL_HOST));

        return $metadata;
    }

    private function assertCardUrl(string $url): void
    {
        $this->assertPublicUrl($url);

        if (strlen($url) > 2048) {
            throw ValidationException::withMessages(['url' => 'カードのURLが長すぎます。']);
        }
    }

    private function meta(DOMXPath $xpath, string $attribute, string $value): ?string
    {
        $nodes = $xpath->query(sprintf('//meta[translate(@%s, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz")="%s"]/@content', $attribute, strtolower($value)));
        $content = trim((string) $nodes?->item(0)?->nodeValue);

        return $content === '' ? null : $content;
    }

    private function title(DOMXPath $xpath): ?string
    {
        $content = trim((string) $xpath->query('//title')?->item(0)?->textContent);

        return $content === '' ? null : $content;
    }

    private function htmlAsUtf8(Response $response): string
    {
        $html = $response->body();
        $charset = $this->charsetFromContentType((string) $response->header('Content-Type'))
            ?? $this->charsetFromHtml($html)
            ?? 'UTF-8';

        try {
            $html = mb_convert_encoding($html, 'UTF-8', $charset);
        } catch (ValueError) {
            $html = mb_convert_encoding($html, 'UTF-8', 'UTF-8');
        }

        return preg_replace_callback(
            '/<meta\b[^>]*>/i',
            fn (array $matches): string => preg_replace(
                '/(charset\s*=\s*)(["\']?)[^;\s"\'\/>]+/i',
                '$1$2UTF-8',
                $matches[0],
            ) ?? $matches[0],
            $html,
        ) ?? $html;
    }

    private function charsetFromContentType(string $contentType): ?string
    {
        if (! preg_match('/charset\s*=\s*["\']?([^;\s"\']+)/i', $contentType, $matches)) {
            return null;
        }

        return $matches[1];
    }

    private function charsetFromHtml(string $html): ?string
    {
        preg_match_all('/<meta\b[^>]*>/i', substr($html, 0, 8192), $matches);

        foreach ($matches[0] as $meta) {
            if (preg_match('/\bcharset\s*=\s*["\']?([^\s"\'\/>]+)/i', $meta, $charset)) {
                return $charset[1];
            }

            if (preg_match('/\bcontent\s*=\s*(["\'])(.*?)\1/i', $meta, $content)
                && preg_match('/charset\s*=\s*([^;\s"\']+)/i', $content[2], $charset)) {
                return $charset[1];
            }
        }

        return null;
    }

    private function normalizeUrl(string $url): string
    {
        $url = trim($url);
        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['scheme'], $parts['host']) || ! in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            throw ValidationException::withMessages(['url' => 'httpまたはhttpsのURLを入力してください。']);
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw ValidationException::withMessages(['url' => '認証情報を含むURLは使用できません。']);
        }

        $parts['scheme'] = strtolower($parts['scheme']);
        $parts['host'] = strtolower($parts['host']);
        unset($parts['fragment']);

        return $this->buildUrl($parts);
    }

    private function assertPublicUrl(string $url): string
    {
        $host = (string) parse_url($url, PHP_URL_HOST);
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $records = [$host];
        } else {
            $aaaaRecords = dns_get_record($host, DNS_AAAA);
            $records = array_values(array_unique(array_merge(
                gethostbynamel($host) ?: [],
                is_array($aaaaRecords) ? array_column($aaaaRecords, 'ipv6') : [],
            )));
        }

        if ($records === []) {
            throw ValidationException::withMessages(['url' => 'URLのホストを確認できませんでした。']);
        }

        foreach ($records as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw ValidationException::withMessages(['url' => 'ローカルネットワークのURLは使用できません。']);
            }
        }

        return $records[0];
    }

    private function resolveUrl(string $baseUrl, string $reference): string
    {
        $reference = trim($reference);

        if ($reference === '') {
            throw ValidationException::withMessages(['url' => '移動先が不正なURLです。']);
        }

        if (parse_url($reference, PHP_URL_SCHEME) !== null) {
            return $reference;
        }

        $base = parse_url($baseUrl);
        $scheme = $base['scheme'] ?? '';
        $host = $base['host'] ?? '';
        $port = isset($base['port']) ? ':'.$base['port'] : '';

        if (str_starts_with($reference, '//')) {
            return $scheme.':'.$reference;
        }

        $referenceParts = parse_url($reference);

        if ($referenceParts === false) {
            throw ValidationException::withMessages(['url' => '移動先が不正なURLです。']);
        }

        $referencePath = $referenceParts['path'] ?? '';

        if ($referencePath === '') {
            $path = $base['path'] ?? '/';
        } elseif (str_starts_with($referencePath, '/')) {
            $path = $referencePath;
        } else {
            $directory = preg_replace('~/[^/]*$~', '/', $base['path'] ?? '/') ?: '/';
            $path = $directory.$referencePath;
        }

        $segments = [];

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                array_pop($segments);

                continue;
            }

            $segments[] = $segment;
        }

        $resolved = $scheme.'://'.$host.$port.'/'.implode('/', $segments);
        $query = $referenceParts['query'] ?? ($referencePath === '' ? ($base['query'] ?? null) : null);

        return $query === null ? $resolved : $resolved.'?'.$query;
    }

    /** @param array<string, mixed> $parts */
    private function buildUrl(array $parts): string
    {
        $url = $parts['scheme'].'://'.$parts['host'];
        $url .= isset($parts['port']) ? ':'.$parts['port'] : '';
        $url .= $parts['path'] ?? '/';
        $url .= isset($parts['query']) ? '?'.$parts['query'] : '';

        return $url;
    }
}
