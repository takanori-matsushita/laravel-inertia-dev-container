<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia;

/*
 * ダッシュボード(ログイン後のトップ)のバックエンド側の振る舞いを検証する。
 */

describe('ダッシュボードの表示', function () {
    test('認証済みユーザーがアクセスした時、dashboardコンポーネントが表示されること', function () {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page->component('dashboard'));
    });

    test('未認証のままアクセスした時、ログインページへリダイレクトされること', function () {
        $response = $this->get('/dashboard');

        $response->assertRedirect('/login');
    });

    test('ログイン中のユーザー情報が共有propsとして渡されること', function () {
        // HandleInertiaRequests がすべてのInertiaレスポンスで共有している auth.user。
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.user.id', $user->id)
            ->where('auth.user.email', $user->email));
    });

    test('共有propsのユーザー情報にパスワードが含まれないこと', function () {
        // User モデルの $hidden により、パスワードやトークンが漏れないこと。
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->missing('auth.user.password')
            ->missing('auth.user.remember_token'));
    });
});
