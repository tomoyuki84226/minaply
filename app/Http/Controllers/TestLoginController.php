<?php

namespace App\Http\Controllers;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class TestLoginController extends Controller
{
    public function index(): View
    {
        return view('auth.test-login', [
            'testUsers' => config('test_login.users', []),
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        $testUserKey = $request->string('user')->toString();
        $testUser = config("test_login.users.{$testUserKey}");

        abort_unless(is_array($testUser), 404);

        $user = User::query()
            ->select(['id', 'status'])
            ->where('user_id', $testUser['user_id'])
            ->first();

        if ($user === null || $user->status === UserStatus::Deleted) {
            return redirect()
                ->route('test-login.index')
                ->with('test_login_error', $user === null
                    ? 'テストユーザーが見つかりません。Seederを実行してください。'
                    : 'このアカウントではログインできません。');
        }

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put(
            OAuthLoginController::AUTHENTICATION_PROVIDER_SESSION_KEY,
            $testUser['provider'],
        );

        return redirect()->route('home');
    }
}
