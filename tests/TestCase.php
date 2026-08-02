<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    /**
     * Send a JSON request authenticated with the given Sanctum plain-text token.
     *
     * Resets the cached auth guards first: guard instances persist for the
     * whole test method, so without this, a request made with a different
     * (or revoked) token later in the same test would still resolve to
     * whichever user was cached by the first request.
     */
    protected function getJsonAsToken(string $token, string $uri): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', "Bearer {$token}")->getJson($uri);
    }

    protected function postJsonAsToken(string $token, string $uri, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', "Bearer {$token}")->postJson($uri, $data);
    }
}
