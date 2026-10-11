<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class LinkCardFailureLogger
{
    /** @param array<string, mixed> $details */
    public function log(string $url, string $stage, Throwable $exception, array $details = []): void
    {
        $context = [
            'url' => $url,
            'stage' => $stage,
            'reason' => $this->reason($exception),
            'exception' => $exception::class,
        ];

        Log::channel('link_card')->warning(
            'URLカードを取得できませんでした。',
            array_merge($context, $this->transportDetails($exception), $details),
        );
    }

    private function reason(Throwable $exception): string
    {
        if ($exception instanceof ValidationException) {
            $message = $exception->errors()['url'][0] ?? null;

            if (is_string($message)) {
                return $message;
            }
        }

        return $exception->getMessage();
    }

    /** @return array<string, mixed> */
    private function transportDetails(Throwable $exception): array
    {
        for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
            if (! method_exists($current, 'getHandlerContext')) {
                if (preg_match('/cURL error (\d+): (.*?)(?: \(see | for https?:\/\/|$)/i', $current->getMessage(), $matches)) {
                    return [
                        'curl_errno' => (int) $matches[1],
                        'curl_error' => $matches[2],
                    ];
                }

                continue;
            }

            $handlerContext = $current->getHandlerContext();

            return array_filter([
                'curl_errno' => $handlerContext['errno'] ?? null,
                'curl_error' => $handlerContext['error'] ?? null,
            ], fn (mixed $value): bool => $value !== null && $value !== '');
        }

        return [];
    }
}
