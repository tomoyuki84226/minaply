<?php

namespace App\Http\Controllers;

use App\Enums\OAuthProvider;
use App\Models\OAuthAccount;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class OAuthAccountController extends Controller
{
    public function destroy(Request $request, OAuthProvider $provider): JsonResponse|Response
    {
        /** @var User $authenticatedUser */
        $authenticatedUser = $request->user();

        $result = db_transaction(function (string $connection) use ($authenticatedUser, $provider): string {
            $user = User::on($connection)
                ->select(['id'])
                ->whereKey($authenticatedUser->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $oauthAccount = OAuthAccount::on($connection)
                ->where('user_id', $user->id)
                ->where('provider', $provider)
                ->first();

            if ($oauthAccount === null) {
                return 'not_found';
            }

            if (OAuthAccount::on($connection)->where('user_id', $user->id)->count() <= 1) {
                return 'last_account';
            }

            $oauthAccount->delete();

            return 'deleted';
        });

        if ($result === 'not_found') {
            return response()->json([
                'message' => 'このサービスは連携されていません。',
            ], 404);
        }

        if ($result === 'last_account') {
            return response()->json([
                'message' => '最後のサービス連携は解除できません。',
            ], 409);
        }

        return response()->noContent();
    }
}
