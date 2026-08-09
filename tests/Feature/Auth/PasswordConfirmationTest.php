<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia;

/*
 * パスワード再確認のバックエンド側の振る舞いを検証する。
 *
 * 注意: 現状 `password.confirm` ミドルウェアを使うルートが1つも無いため、実運用ではこの画面に
 * 到達しない。ルート自体は routes/auth.php に定義されており動作するので、重要な操作の前に
 * 再確認を挟むようになった時に備えて検証だけは維持している。
 */

describe('パスワード再確認ページの表示', function () {
    test('認証済みユーザーがアクセスした時、auth/confirm-passwordコンポーネントが表示されること', function () {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/confirm-password');

        $response->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page->component('auth/confirm-password'));
    });

    test('未認証のままアクセスした時、ログインページへリダイレクトされること', function () {
        $response = $this->get('/confirm-password');

        $response->assertRedirect('/login');
    });
});

describe('パスワードの再確認', function () {
    test('正しいパスワードを送信した時、エラーなくリダイレクトされること', function () {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/confirm-password', ['password' => 'password']);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect();
    });

    test('正しいパスワードを送信した時、確認済みの時刻がセッションに記録されること', function () {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/confirm-password', ['password' => 'password']);

        expect(session('auth.password_confirmed_at'))->not->toBeNull();
    });

    test('誤ったパスワードを送信した時、エラーになり確認済みにならないこと', function () {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/confirm-password', ['password' => 'wrong-password']);

        $response->assertSessionHasErrors('password');
        expect(session('auth.password_confirmed_at'))->toBeNull();
    });

    test('誤ったパスワードを送信した時、エラーメッセージが日本語で返されること', function () {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/confirm-password', ['password' => 'wrong-password']);

        $response->assertSessionHasErrors(['password' => '入力されたパスワードが正しくありません。']);
    });
});
