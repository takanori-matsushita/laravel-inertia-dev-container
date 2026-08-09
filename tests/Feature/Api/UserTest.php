<?php

use App\Models\User;

/*
 * GET /api/user(Sanctumトークンで認証する、モバイルクライアント向けのJSON API)を検証する。
 */

describe('認証済みユーザーの取得', function () {
    test('トークンなしでアクセスした時、認証エラーになること', function () {
        $this->getJson('/api/user')->assertUnauthorized();
    });

    test('自分のトークンでアクセスした時、自分のユーザー情報だけが返されること', function () {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $tokenA = $userA->createToken('phone')->plainTextToken;

        $response = $this->getJsonAsToken($tokenA, '/api/user');

        $response->assertOk()
            ->assertJsonPath('id', $userA->id)
            ->assertJsonPath('email', $userA->email);
        expect($response->json('id'))->not->toBe($userB->id);
        expect($response->json('email'))->not->toBe($userB->email);
    });

    test('それぞれのトークンが、そのトークンの持ち主だけに解決されること', function () {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $tokenA = $userA->createToken('phone')->plainTextToken;
        $tokenB = $userB->createToken('phone')->plainTextToken;

        $this->getJsonAsToken($tokenA, '/api/user')->assertOk()->assertJsonPath('id', $userA->id);
        $this->getJsonAsToken($tokenB, '/api/user')->assertOk()->assertJsonPath('id', $userB->id);
    });

    test('返されるユーザー情報にパスワードが含まれないこと', function () {
        $user = User::factory()->create();
        $token = $user->createToken('phone')->plainTextToken;

        $response = $this->getJsonAsToken($token, '/api/user');

        $response->assertOk()
            ->assertJsonMissingPath('password')
            ->assertJsonMissingPath('remember_token');
    });
});
