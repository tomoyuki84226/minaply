<?php

namespace App\Services;

use App\Http\Middleware\EnsureBrowserId;
use App\Models\PostRequestContext;
use Illuminate\Http\Request;
use LogicException;

class PostRequestContextRecorder
{
    public function record(string $connection, Request $request): PostRequestContext
    {
        $requestId = $request->attributes->get('request_id');
        $browserId = $request->attributes->get(EnsureBrowserId::REQUEST_ATTRIBUTE);

        if (! is_string($requestId) || ! is_string($browserId)) {
            throw new LogicException('投稿の識別情報が設定されていません。');
        }

        return PostRequestContext::on($connection)->create([
            'request_id' => $requestId,
            'ip_address' => $request->ip(),
            'browser_id_hash' => hash('sha256', $browserId),
            'user_agent' => $request->userAgent(),
        ]);
    }
}
