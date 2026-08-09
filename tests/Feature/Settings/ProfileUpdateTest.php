<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia;

/*
 * プロフィール設定(氏名・メールアドレスの更新、アカウント削除)のバックエンド側の
 * 振る舞いを検証する。
 */

describe('プロフィール設定ページの表示', function () {
    test('認証済みユーザーがアクセスした時、settings/profileコンポーネントが表示されること', function () {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/settings/profile');

        $response->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page->component('settings/profile'));
    });

    test('未認証のままアクセスした時、ログインページへリダイレクトされること', function () {
        $response = $this->get('/settings/profile');

        $response->assertRedirect('/login');
    });
});

describe('プロフィールの更新', function () {
    test('氏名とメールアドレスを更新した時、保存されプロフィール設定ページへリダイレクトされること', function () {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->patch('/settings/profile', [
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $response->assertSessionHasNoErrors()->assertRedirect('/settings/profile');
        $user->refresh();
        expect($user->name)->toBe('Test User');
        expect($user->email)->toBe('test@example.com');
    });

    test('メールアドレスを変更した時、メール確認済みの状態が解除されること', function () {
        $user = User::factory()->create();

        $this->actingAs($user)->patch('/settings/profile', [
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        expect($user->refresh()->email_verified_at)->toBeNull();
    });

    test('メールアドレスを変更しなかった時、メール確認済みの状態が維持されること', function () {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->patch('/settings/profile', [
            'name' => 'Test User',
            'email' => $user->email,
        ]);

        $response->assertSessionHasNoErrors()->assertRedirect('/settings/profile');
        expect($user->refresh()->email_verified_at)->not->toBeNull();
    });

    test('他のユーザーが使用中のメールアドレスに変更しようとした時、エラーになり変更されないこと', function () {
        $user = User::factory()->create();
        $other = User::factory()->create(['email' => 'taken@example.com']);
        $originalEmail = $user->email;

        $response = $this->actingAs($user)->patch('/settings/profile', [
            'name' => 'Test User',
            'email' => $other->email,
        ]);

        $response->assertSessionHasErrors('email');
        expect($user->refresh()->email)->toBe($originalEmail);
    });

    test('必須項目が未入力の時、エラーになり変更されないこと', function () {
        $user = User::factory()->create();
        $originalName = $user->name;

        $response = $this->actingAs($user)->patch('/settings/profile', ['name' => '', 'email' => '']);

        $response->assertSessionHasErrors(['name', 'email']);
        expect($user->refresh()->name)->toBe($originalName);
    });
});

describe('アカウントの削除', function () {
    test('正しいパスワードを入力した時、アカウントが削除されログアウトされること', function () {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->delete('/settings/profile', ['password' => 'password']);

        $response->assertSessionHasNoErrors()->assertRedirect('/');
        $this->assertGuest();
        expect($user->fresh())->toBeNull();
    });

    test('誤ったパスワードを入力した時、エラーになりアカウントが削除されないこと', function () {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->from('/settings/profile')
            ->delete('/settings/profile', ['password' => 'wrong-password']);

        $response->assertSessionHasErrors('password')->assertRedirect('/settings/profile');
        expect($user->fresh())->not->toBeNull();
        $this->assertAuthenticatedAs($user);
    });
});
