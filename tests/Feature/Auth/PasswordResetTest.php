<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;

/*
 * パスワード再設定(再設定リンクの要求 → トークン付きURLでの再設定)のバックエンド側の
 * 振る舞いを検証する。
 */

describe('パスワード再設定リンクの要求', function () {
    test('パスワードをお忘れの場合ページにアクセスした時、auth/forgot-passwordコンポーネントが表示されること', function () {
        $response = $this->get('/forgot-password');

        $response->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page->component('auth/forgot-password'));
    });

    test('登録済みのメールアドレスを送信した時、再設定リンクの通知が送られること', function () {
        Notification::fake();
        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class);
    });

    test('登録されていないメールアドレスを送信した時、通知は送られないこと', function () {
        Notification::fake();

        $this->post('/forgot-password', ['email' => 'no-such-user@example.com']);

        Notification::assertNothingSent();
    });

    test('登録の有無にかかわらず同じ案内が返されること', function () {
        // アカウントの存在有無を外部から推測できないようにするため(PasswordResetLinkController)。
        Notification::fake();
        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);
        $registeredStatus = session('status');
        $this->post('/forgot-password', ['email' => 'no-such-user@example.com']);
        $unregisteredStatus = session('status');

        expect($unregisteredStatus)->toBe($registeredStatus);
        expect($registeredStatus)->toBe('アカウントが存在する場合、パスワード再設定用のリンクを送信します。');
    });

    test('メールアドレスの形式が不正な時、エラーになり通知が送られないこと', function () {
        Notification::fake();

        $response = $this->post('/forgot-password', ['email' => 'not-an-email']);

        $response->assertSessionHasErrors('email');
        Notification::assertNothingSent();
    });
});

describe('パスワードの再設定', function () {
    /** 実際に通知されたトークンを取り出す(手組みのトークンではなく本物を使う)。 */
    function issueResetToken(User $user): string
    {
        Notification::fake();
        test()->post('/forgot-password', ['email' => $user->email]);

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use (&$token) {
            $token = $notification->token;

            return true;
        });

        return $token;
    }

    test('有効なトークンでアクセスした時、auth/reset-passwordコンポーネントが表示されること', function () {
        $user = User::factory()->create();
        $token = issueResetToken($user);

        $response = $this->get('/reset-password/'.$token);

        $response->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page->component('auth/reset-password'));
    });

    test('有効なトークンで再設定した時、ログインページへリダイレクトされること', function () {
        $user = User::factory()->create();
        $token = issueResetToken($user);

        $response = $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-password123',
            'password_confirmation' => 'new-password123',
        ]);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect(route('login'));
    });

    test('再設定に成功した時、新しいパスワードでログインできるようになること', function () {
        $user = User::factory()->create();
        $token = issueResetToken($user);

        $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-password123',
            'password_confirmation' => 'new-password123',
        ]);

        $this->post('/login', ['email' => $user->email, 'password' => 'new-password123']);
        $this->assertAuthenticatedAs($user->fresh());
    });

    test('再設定に成功した時、以前のパスワードではログインできなくなること', function () {
        $user = User::factory()->create();
        $token = issueResetToken($user);

        $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-password123',
            'password_confirmation' => 'new-password123',
        ]);

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertGuest();
    });

    test('無効なトークンで再設定しようとした時、エラーになりパスワードが変わらないこと', function () {
        $user = User::factory()->create();
        $originalPassword = $user->password;

        $response = $this->post('/reset-password', [
            'token' => 'invalid-token',
            'email' => $user->email,
            'password' => 'new-password123',
            'password_confirmation' => 'new-password123',
        ]);

        $response->assertSessionHasErrors('email');
        expect($user->fresh()->password)->toBe($originalPassword);
    });

    test('確認用パスワードが一致しない時、エラーになりパスワードが変わらないこと', function () {
        $user = User::factory()->create();
        $token = issueResetToken($user);
        $originalPassword = $user->password;

        $response = $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-password123',
            'password_confirmation' => 'different-password123',
        ]);

        $response->assertSessionHasErrors('password');
        expect($user->fresh()->password)->toBe($originalPassword);
    });

    test('パスワードが8文字未満の時、エラーになりパスワードが変わらないこと', function () {
        $user = User::factory()->create();
        $token = issueResetToken($user);
        $originalPassword = $user->password;

        $response = $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'short',
            'password_confirmation' => 'short',
        ]);

        $response->assertSessionHasErrors('password');
        expect($user->fresh()->password)->toBe($originalPassword);
    });
});
