<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateCurrentUserRequest;
use App\Models\User;
use App\Services\AvatarImageStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class CurrentUserController extends Controller
{
    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $accounts = $user->oauthAccounts()
            ->select(['provider', 'provider_user_id'])
            ->orderBy('provider')
            ->get()
            ->map(fn ($account): array => [
                'provider' => $account->provider->value,
                'provider_user_id' => $account->provider_user_id,
            ]);

        return response()->json([
            'user_id' => $user->user_id,
            'display_name' => $user->display_name,
            'avatar_url' => $user->avatar_url,
            'bio' => $user->bio,
            'status' => $user->status->value,
            'is_moderator' => $user->can('moderate'),
            'oauth_accounts' => $accounts,
        ]);
    }

    public function update(UpdateCurrentUserRequest $request, AvatarImageStorage $avatarImageStorage): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $previousAvatarUrl = $user->avatar_url;

        $user->display_name = $validated['display_name'];
        $user->bio = $validated['bio'] ?? null;

        if ($request->hasFile('avatar')) {
            $path = $avatarImageStorage->store($request->file('avatar'), $user->user_id);
            $user->avatar_url = Storage::disk('public')->url($path);
        }

        $user->save();

        if ($request->hasFile('avatar') && is_string($previousAvatarUrl)) {
            $publicBaseUrl = rtrim(Storage::disk('public')->url(''), '/').'/';

            if (str_starts_with($previousAvatarUrl, $publicBaseUrl)) {
                Storage::disk('public')->delete(substr($previousAvatarUrl, strlen($publicBaseUrl)));
            }
        }

        return response()->json([
            'display_name' => $user->display_name,
            'avatar_url' => $user->avatar_url,
            'bio' => $user->bio,
        ]);
    }
}
