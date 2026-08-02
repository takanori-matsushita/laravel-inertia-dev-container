<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class TokenTest extends TestCase
{
    use RefreshDatabase;

    public function test_users_can_create_a_token_with_valid_credentials()
    {
        $user = User::factory()->create([
            'password' => bcrypt('password'),
        ]);

        $response = $this->postJson('/api/tokens/create', [
            'email' => $user->email,
            'password' => 'password',
            'device_name' => 'phone',
        ]);

        $response->assertOk();
        $this->assertNotEmpty($response->getContent());
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_users_cannot_create_a_token_with_invalid_credentials()
    {
        $user = User::factory()->create([
            'password' => bcrypt('password'),
        ]);

        $response = $this->postJson('/api/tokens/create', [
            'email' => $user->email,
            'password' => 'wrong-password',
            'device_name' => 'phone',
        ]);

        $response->assertUnprocessable();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_guests_cannot_refresh_a_token()
    {
        $this->postJson('/api/tokens/refresh')->assertUnauthorized();
    }

    public function test_authenticated_users_can_refresh_their_token()
    {
        $user = User::factory()->create();
        $plainTextToken = $user->createToken('phone')->plainTextToken;
        $originalTokenId = $user->tokens()->sole()->id;

        $response = $this->postJsonAsToken($plainTextToken, '/api/tokens/refresh');

        $response->assertOk();

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $originalTokenId]);
        $this->assertDatabaseCount('personal_access_tokens', 1);

        $newToken = PersonalAccessToken::sole();
        $this->assertSame('phone', $newToken->name);
        $this->assertNotSame($originalTokenId, $newToken->id);
    }

    public function test_refreshing_a_token_preserves_its_abilities()
    {
        $user = User::factory()->create();
        $plainTextToken = $user->createToken('phone', ['orders:read'])->plainTextToken;

        $this->postJsonAsToken($plainTextToken, '/api/tokens/refresh')->assertOk();

        $this->assertSame(['orders:read'], PersonalAccessToken::sole()->abilities);
    }

    public function test_refreshed_token_can_be_used_but_the_old_one_cannot()
    {
        $user = User::factory()->create();
        $plainTextToken = $user->createToken('phone')->plainTextToken;

        $newPlainTextToken = $this->postJsonAsToken($plainTextToken, '/api/tokens/refresh')->getContent();

        $this->getJsonAsToken($plainTextToken, '/api/user')->assertUnauthorized();

        $this->getJsonAsToken($newPlainTextToken, '/api/user')
            ->assertOk()
            ->assertJsonPath('id', $user->id);
    }
}
