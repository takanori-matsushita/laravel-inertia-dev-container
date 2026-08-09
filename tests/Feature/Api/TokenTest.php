<?php

use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

/*
 * Sanctumトークンの発行・更新(モバイルクライアント向けのJSON API)を検証する。
 */

describe('トークンの発行', function () {
    test('正しい認証情報を送信した時、トークンが発行されること', function () {
        $user = User::factory()->create(['password' => bcrypt('password')]);

        $response = $this->postJson('/api/tokens/create', [
            'email' => $user->email,
            'password' => 'password',
            'device_name' => 'phone',
        ]);

        $response->assertOk();
        expect($response->getContent())->not->toBeEmpty();
        expect(PersonalAccessToken::count())->toBe(1);
    });

    test('誤った認証情報を送信した時、エラーになりトークンが発行されないこと', function () {
        $user = User::factory()->create(['password' => bcrypt('password')]);

        $response = $this->postJson('/api/tokens/create', [
            'email' => $user->email,
            'password' => 'wrong-password',
            'device_name' => 'phone',
        ]);

        $response->assertUnprocessable();
        expect(PersonalAccessToken::count())->toBe(0);
    });
});

describe('トークンの更新', function () {
    test('トークンなしで更新しようとした時、認証エラーになること', function () {
        $this->postJson('/api/tokens/refresh')->assertUnauthorized();
    });

    test('更新した時、古いトークンが破棄され新しいトークンに置き換わること', function () {
        $user = User::factory()->create();
        $plainTextToken = $user->createToken('phone')->plainTextToken;
        $originalTokenId = $user->tokens()->sole()->id;

        $response = $this->postJsonAsToken($plainTextToken, '/api/tokens/refresh');

        $response->assertOk();
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $originalTokenId]);
        $newToken = PersonalAccessToken::sole();
        expect($newToken->name)->toBe('phone');
        expect($newToken->id)->not->toBe($originalTokenId);
    });

    test('更新した時、元のトークンが持っていた権限(abilities)が引き継がれること', function () {
        $user = User::factory()->create();
        $plainTextToken = $user->createToken('phone', ['orders:read'])->plainTextToken;

        $this->postJsonAsToken($plainTextToken, '/api/tokens/refresh')->assertOk();

        expect(PersonalAccessToken::sole()->abilities)->toBe(['orders:read']);
    });

    test('更新後は新しいトークンだけが使え、古いトークンは使えなくなること', function () {
        $user = User::factory()->create();
        $plainTextToken = $user->createToken('phone')->plainTextToken;

        $newPlainTextToken = $this->postJsonAsToken($plainTextToken, '/api/tokens/refresh')->getContent();

        $this->getJsonAsToken($plainTextToken, '/api/user')->assertUnauthorized();
        $this->getJsonAsToken($newPlainTextToken, '/api/user')
            ->assertOk()
            ->assertJsonPath('id', $user->id);
    });
});
