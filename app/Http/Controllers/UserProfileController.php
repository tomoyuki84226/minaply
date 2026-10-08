<?php

namespace App\Http\Controllers;

use App\Enums\UserStatus;
use App\Http\Requests\UpdateUserStatusRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserProfileController extends Controller
{
    public function show(Request $request, string $userId): JsonResponse
    {
        $user = User::query()
            ->select(['id', 'user_id', 'display_name', 'avatar_url', 'bio', 'status'])
            ->where('user_id', $userId)
            ->where('status', '!=', UserStatus::Deleted)
            ->firstOrFail();
        $isCurrentUser = $request->user()?->getAuthIdentifier() === $user->getAuthIdentifier();
        $canViewOAuthAccounts = $isCurrentUser || $request->user()?->can('moderate') === true;

        $accounts = $canViewOAuthAccounts
            ? $user->oauthAccounts()
                ->select(['provider', 'provider_user_id'])
                ->orderBy('provider')
                ->get()
                ->map(function ($account) use ($isCurrentUser): array {
                    $profile = ['provider' => $account->provider->value];

                    if ($isCurrentUser) {
                        $profile['provider_user_id'] = $account->provider_user_id;
                    }

                    return $profile;
                })
            : [];

        return response()->json([
            'user_id' => $user->user_id,
            'display_name' => $user->display_name,
            'avatar_url' => $user->avatar_url,
            'bio' => $user->bio,
            'status' => $user->status->value,
            'is_current_user' => $isCurrentUser,
            'oauth_accounts' => $accounts,
        ]);
    }

    public function updateStatus(UpdateUserStatusRequest $request, string $userId): JsonResponse
    {
        $user = User::query()
            ->select(['id', 'status'])
            ->where('user_id', $userId)
            ->where('status', '!=', UserStatus::Deleted)
            ->firstOrFail();

        $user->status = UserStatus::from($request->validated('status'));
        $user->save();

        return response()->json([
            'status' => $user->status->value,
        ]);
    }
}
