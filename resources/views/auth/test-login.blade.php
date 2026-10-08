<!DOCTYPE html>
<html lang="ja">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>テストログイン - {{ config('app.name') }}</title>
        @vite(['resources/scss/app.scss', 'resources/js/auth/login.ts'])
    </head>
    <body class="auth-page" data-alert="{{ session('test_login_error') }}">
        <main class="main">
            <section class="auth-card test-login-card">
                <header class="header">
                    <p class="context">開発・テスト用</p>
                    <h1>テストログイン</h1>
                    <p>ログインするテストユーザーを選択してください。</p>
                </header>

                <form method="POST" action="{{ route('test-login.login') }}" class="test-login-form">
                    @csrf

                    <div class="field">
                        <label for="user">アカウント</label>
                        <select id="user" name="user" required>
                            @foreach ($testUsers as $key => $testUser)
                                <option value="{{ $key }}">
                                    {{ $testUser['display_name'] }} ({{ $testUser['user_id'] }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <button type="submit" class="submit">
                        選択したアカウントでログイン
                    </button>
                </form>

                <p class="back-link">
                    <a href="{{ route('home') }}">トップへ戻る</a>
                </p>
            </section>
        </main>
    </body>
</html>
