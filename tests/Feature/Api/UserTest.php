<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_view_the_authenticated_user()
    {
        $this->getJson('/api/user')->assertUnauthorized();
    }

    public function test_users_can_only_see_their_own_user_information()
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $tokenA = $userA->createToken('phone')->plainTextToken;

        $response = $this->getJsonAsToken($tokenA, '/api/user');

        $response->assertOk()
            ->assertJsonPath('id', $userA->id)
            ->assertJsonPath('email', $userA->email);

        $this->assertNotSame($userB->id, $response->json('id'));
        $this->assertNotSame($userB->email, $response->json('email'));
    }

    public function test_each_users_token_resolves_to_that_user_only()
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $tokenA = $userA->createToken('phone')->plainTextToken;
        $tokenB = $userB->createToken('phone')->plainTextToken;

        $this->getJsonAsToken($tokenA, '/api/user')
            ->assertOk()
            ->assertJsonPath('id', $userA->id);

        $this->getJsonAsToken($tokenB, '/api/user')
            ->assertOk()
            ->assertJsonPath('id', $userB->id);
    }
}
