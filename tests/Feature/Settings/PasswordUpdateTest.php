<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;

/*
 * パスワード設定(ログイン中のユーザー自身によるパスワード変更)のバックエンド側の
 * 振る舞いを検証する。
 */

describe('パスワード設定ページの表示', function () {
    test('認証済みユーザーがアクセスした時、settings/passwordコンポーネントが表示されること', function () {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/settings/password');

        $response->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page->component('settings/password'));
    });

    test('未認証のままアクセスした時、ログインページへリダイレクトされること', function () {
        $response = $this->get('/settings/password');

        $response->assertRedirect('/login');
    });
});

describe('パスワードの更新', function () {
    test('現在のパスワードと新しいパスワードを正しく入力した時、更新されリダイレクトされること', function () {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->from('/settings/password')
            ->put('/settings/password', [
                'current_password' => 'password',
                'password' => 'new-password123',
                'password_confirmation' => 'new-password123',
            ]);

        $response->assertSessionHasNoErrors()->assertRedirect('/settings/password');
        expect(Hash::check('new-password123', $user->refresh()->password))->toBeTrue();
    });

    test('更新に成功した時、新しいパスワードでログインできるようになること', function () {
        $user = User::factory()->create();

        $this->actingAs($user)->put('/settings/password', [
            'current_password' => 'password',
            'password' => 'new-password123',
            'password_confirmation' => 'new-password123',
        ]);

        auth()->logout();
        $this->post('/login', ['email' => $user->email, 'password' => 'new-password123']);
        $this->assertAuthenticatedAs($user->fresh());
    });

    test('現在のパスワードが誤っている時、エラーになりパスワードが変わらないこと', function () {
        $user = User::factory()->create();
        $originalPassword = $user->password;

        $response = $this->actingAs($user)
            ->from('/settings/password')
            ->put('/settings/password', [
                'current_password' => 'wrong-password',
                'password' => 'new-password123',
                'password_confirmation' => 'new-password123',
            ]);

        $response->assertSessionHasErrors('current_password')->assertRedirect('/settings/password');
        expect($user->refresh()->password)->toBe($originalPassword);
    });

    test('確認用パスワードが一致しない時、エラーになりパスワードが変わらないこと', function () {
        $user = User::factory()->create();
        $originalPassword = $user->password;

        $response = $this->actingAs($user)->put('/settings/password', [
            'current_password' => 'password',
            'password' => 'new-password123',
            'password_confirmation' => 'different-password123',
        ]);

        $response->assertSessionHasErrors('password');
        expect($user->refresh()->password)->toBe($originalPassword);
    });

    test('新しいパスワードが8文字未満の時、エラーになりパスワードが変わらないこと', function () {
        $user = User::factory()->create();
        $originalPassword = $user->password;

        $response = $this->actingAs($user)->put('/settings/password', [
            'current_password' => 'password',
            'password' => 'short',
            'password_confirmation' => 'short',
        ]);

        $response->assertSessionHasErrors('password');
        expect($user->refresh()->password)->toBe($originalPassword);
    });
});
