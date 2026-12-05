<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\LoginPassword;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Models\ApiToken;
use App\Models\User;

/**
 * Issue and revoke opaque API Bearer tokens.
 */
final class AuthController extends ApiController
{
    private const IP_LIMIT = 20;

    private const EMAIL_LIMIT = 10;

    private const WINDOW_SECONDS = 900;

    public function issueToken(Request $request): Response
    {
        $json = $this->requireJsonObject($request);
        if ($json instanceof Response) {
            return $json;
        }

        $email = strtolower(trim((string) ($json['email'] ?? '')));
        $password = (string) ($json['password'] ?? '');
        $name = isset($json['name']) ? trim((string) $json['name']) : null;

        $validator = new Validator([
            'email' => $email,
            'password' => $password,
        ]);
        $validator
            ->required('email', 'Email')
            ->email('email', 'Email')
            ->required('password', 'Password')
            ->max('password', 'Password', LoginPassword::MAX_LENGTH)
            ->maxBytes('password', 'Password', LoginPassword::MAX_BYTES);

        if ($validator->fails()) {
            return $this->jsonError(
                'validation_error',
                'Validation failed.',
                422,
                $validator->errors(),
            );
        }

        $ipResult = RateLimiter::attempt(
            'api_login_ip_' . $request->clientIp(),
            self::IP_LIMIT,
            self::WINDOW_SECONDS,
        );
        $emailResult = RateLimiter::attempt(
            'api_login_email_' . $email,
            self::EMAIL_LIMIT,
            self::WINDOW_SECONDS,
        );

        if (($ipResult['unavailable'] ?? false) || ($emailResult['unavailable'] ?? false)) {
            return $this->jsonError(
                'service_unavailable',
                'Authentication temporarily unavailable. Try again later.',
                503,
                null,
                ['Retry-After' => '60'],
            );
        }

        if (!$ipResult['allowed'] || !$emailResult['allowed']) {
            $retryAfter = max($ipResult['retry_after'], $emailResult['retry_after']);

            return $this->jsonError(
                'rate_limited',
                'Too many token requests. Try again later.',
                429,
                null,
                ['Retry-After' => (string) $retryAfter],
            );
        }

        $user = (new User())->findForLogin($email);

        if (!LoginPassword::isValid($user, $password)) {
            return $this->jsonError(
                'invalid_credentials',
                'Invalid email or password.',
                401,
            );
        }

        if ($name !== null && mb_strlen($name) > 100) {
            return $this->jsonError(
                'validation_error',
                'Validation failed.',
                422,
                ['name' => ['Name must be at most 100 characters.']],
            );
        }

        $created = (new ApiToken())->createForUser(
            (int) $user['id'],
            $name !== '' ? $name : null,
        );

        return $this->jsonData([
            'token' => $created['plain_token'],
            'token_type' => 'Bearer',
            'expires_at' => $created['expires_at'],
        ], 201);
    }

    public function revokeToken(Request $request): Response
    {
        $plain = $request->bearerToken();

        if ($plain === null) {
            return $this->jsonError(
                'unauthenticated',
                'Valid Bearer token required.',
                401,
            );
        }

        $revoked = (new ApiToken())->revokeByPlainToken($plain);

        if (!$revoked) {
            return $this->jsonError(
                'unauthenticated',
                'Valid Bearer token required.',
                401,
            );
        }

        return Response::empty(204);
    }
}
