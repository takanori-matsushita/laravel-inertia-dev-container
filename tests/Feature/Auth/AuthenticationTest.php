<?php

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

/*
 * ログイン・ログアウトのバックエンド側の振る舞い(HTTP・DB・認証状態・Inertiaのprops)を検証する。
 *
 * ブラウザ固有の挙動(ネイティブの必須入力チェック、送信中のdisabled表示、送信失敗後の
 * 入力欄の状態など)は resources/js/pages/auth/login.e2e.test.tsx を参照。
 */

/** 同一メールアドレス+IPに紐づくログイン試行回数の記録を消す(LoginRequest::throttleKey と同じ組み立て)。 */
function clearLoginRateLimit(string $email): void
{
    RateLimiter::clear(Str::transliterate(Str::lower($email).'|127.0.0.1'));
}

describe('ログインページの表示', function () {
    test('ログインページにアクセスした時、auth/loginコンポーネントが表示されること', function () {
        $response = $this->get('/login');

        $response->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page->component('auth/login'));
    });

    test('パスワード再設定リンクの表示可否を示すcanResetPasswordが渡されること', function () {
        $response = $this->get('/login');

        $response->assertInertia(fn (AssertableInertia $page) => $page->where('canResetPassword', true));
    });

    test('初期値の自動入力可否を示すisLocalが渡されること', function () {
        // 本番以外(テスト環境含む)では開発用の初期値を埋めるため true になる。
        $response = $this->get('/login');

        $response->assertInertia(fn (AssertableInertia $page) => $page->where('isLocal', true));
    });
});

describe('ログイン', function () {
    test('正しいメールアドレスとパスワードでログインした時、認証されダッシュボードへリダイレクトされること', function () {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('dashboard', absolute: false));
    });

    test('誤ったパスワードでログインしようとした時、認証されずエラーになること', function () {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
        $response->assertSessionHasErrors('email');
    });

    test('存在しないメールアドレスでログインしようとした時、認証されずエラーになること', function () {
        $response = $this->post('/login', [
            'email' => 'no-such-user@example.com',
            'password' => 'password',
        ]);

        $this->assertGuest();
        $response->assertSessionHasErrors('email');
    });

    test('認証に失敗した時、エラーメッセージが日本語で返されること', function () {
        // メールアドレスとパスワードのどちらが誤りかを明かさない共通メッセージであること。
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $response->assertSessionHasErrors(['email' => 'メールアドレスまたはパスワードが正しくありません。']);
    });

    test('必須項目が未入力の時、それぞれの項目にエラーが出て認証されないこと', function () {
        $response = $this->post('/login', []);

        $response->assertSessionHasErrors(['email', 'password']);
        $this->assertGuest();
    });
});

describe('ログイン状態の保持(remember)', function () {
    test('チェックを入れてログインした時、remember_tokenが発行されること', function () {
        // 実際の登録フローでは remember_token は未設定から始まるため、その状態を再現する。
        $user = User::factory()->create(['remember_token' => null]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
            'remember' => 'on',
        ]);

        expect($user->fresh()->remember_token)->not->toBeNull();
    });

    test('チェックを入れずにログインした時、remember_tokenが発行されないこと', function () {
        $user = User::factory()->create(['remember_token' => null]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        expect($user->fresh()->remember_token)->toBeNull();
    });
});

describe('ログイン試行回数の制限(レートリミット)', function () {
    // LoginRequest::ensureIsNotRateLimited は同一メールアドレス+IPで5回失敗すると制限をかける。
    beforeEach(function () {
        $this->rateLimitedUser = User::factory()->create();
        $this->beforeApplicationDestroyed(fn () => clearLoginRateLimit($this->rateLimitedUser->email));

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('/login', ['email' => $this->rateLimitedUser->email, 'password' => 'wrong-password']);
        }
    });

    test('規定回数以上ログインに失敗した時、試行回数制限のエラーになること', function () {
        $response = $this->post('/login', ['email' => $this->rateLimitedUser->email, 'password' => 'wrong-password']);

        $response->assertSessionHasErrors('email');
        expect(session('errors')->first('email'))->toContain('ログイン試行回数が多すぎます');
        $this->assertGuest();
    });

    test('制限がかかっている間は、正しいパスワードでもログインできないこと', function () {
        $this->post('/login', ['email' => $this->rateLimitedUser->email, 'password' => 'password']);

        $this->assertGuest();
    });
});

describe('ログアウト', function () {
    test('ログアウトした時、認証が解除されトップページへリダイレクトされること', function () {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    });

    test('未認証のままログアウトしようとした時、ログインページへリダイレクトされること', function () {
        $response = $this->post('/logout');

        $response->assertRedirect('/login');
    });
});
