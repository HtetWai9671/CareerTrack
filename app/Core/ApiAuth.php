<?php

declare(strict_types=1);

namespace App\Core;

use App\Models\ApiToken;

/**
 * Resolve Bearer tokens to authenticated API user ids.
 *
 * Does not use cookie sessions. Never logs or returns the raw token.
 */
final class ApiAuth
{
    private function __construct()
    {
    }

    /**
     * @return array{user_id: int, token_id: int}|null
     */
    public static function attempt(Request $request): ?array
    {
        $plain = $request->bearerToken();

        if ($plain === null) {
            return null;
        }

        $row = (new ApiToken())->findValidByPlainToken($plain);

        if ($row === null) {
            return null;
        }

        (new ApiToken())->touchLastUsed($row['id']);

        return [
            'user_id' => $row['user_id'],
            'token_id' => $row['id'],
        ];
    }

    public static function userId(Request $request): ?int
    {
        $auth = self::attempt($request);

        return $auth['user_id'] ?? null;
    }
}
