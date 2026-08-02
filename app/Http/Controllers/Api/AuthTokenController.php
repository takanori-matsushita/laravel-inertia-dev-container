<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthTokenController extends Controller
{
    /**
     * Mobile app authentication: exchange email/password/device_name for a
     * Sanctum token. See: https://laravel.com/docs/sanctum#mobile-application-authentication
     */
    public function store(Request $request): string
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
            'device_name' => 'required|string',
        ]);

        $user = User::where('email', $request->email)->first();

        if (! $user || ! Auth::getProvider()->validateCredentials($user, ['password' => $request->password])) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        return $user->createToken($request->device_name)->plainTextToken;
    }

    /**
     * Rotate the current Sanctum token: issue a new token with the same
     * device name and abilities, then revoke the one used to authenticate
     * this request.
     */
    public function refresh(Request $request): string
    {
        $user = $request->user();
        $currentToken = $user->currentAccessToken();

        $newToken = $user->createToken($currentToken->name, $currentToken->abilities)->plainTextToken;

        $currentToken->delete();

        return $newToken;
    }
}
