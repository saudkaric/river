<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use River\Core\Auth\ApiTokenManager;
use River\Core\Auth\Auth;
use River\Core\Cache\RateLimiter;
use River\Core\Database\Model;
use River\Core\Exceptions\HttpException;
use River\Core\Http\Request;
use River\Core\Http\Response;
use River\Core\Validation\ValidationException;

class AuthController
{
    public function login(Request $request, RateLimiter $limiter, ApiTokenManager $tokens): Response
    {
        $data = $request->validate([
            'email'       => 'required|email',
            'password'    => 'required|string',
            'device_name' => 'nullable|string|max:100',
        ]);

        // isti ključ kao web login: 5 pogrešnih pokušaja => 5 minuta pauze
        $key = 'login:' . sha1(strtolower($data['email']) . '|' . $request->ip());

        if ($limiter->tooManyAttempts($key, 5)) {
            throw new HttpException(429, 'Too many login attempts.', [
                'Retry-After' => (string) $limiter->availableIn($key),
            ]);
        }

        $user = Auth::validate(['email' => $data['email'], 'password' => $data['password']]);

        if ($user === null) {
            $limiter->hit($key, 300);

            throw new ValidationException(['email' => ['These credentials do not match our records.']]);
        }

        $limiter->clear($key);

        [$plain, $expires] = $tokens->create($user, $data['device_name'] ?? 'api');

        return Response::json([
            'token'      => $plain,
            'token_type' => 'Bearer',
            'expires_at' => $expires,
            'user'       => $user,
        ]);
    }

    public function me(): Model
    {
        return auth()->user();
    }

    /** POST /api/logout skida ovaj token, a ?all=1 skida sve tokene korisnika. */
    public function logout(Request $request, ApiTokenManager $tokens): Response
    {
        if ($request->query('all')) {
            $tokens->revokeAll(auth()->id());
        } else {
            $tokens->revoke((string) $request->bearerToken());
        }

        return Response::json(['message' => 'Logged out.']);
    }
}
