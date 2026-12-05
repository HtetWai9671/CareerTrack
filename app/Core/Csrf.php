<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Session-bound CSRF tokens.
 *
 * The token is created once per session with random_bytes(32) and stays
 * stable until authentication or another security context change rotates it.
 */
final class Csrf
{
    public const FIELD_NAME = '_csrf';

    private const SESSION_KEY = '_csrf_token';

    private function __construct()
    {
    }

    public static function token(): string
    {
        $token = Session::get(self::SESSION_KEY);

        if (is_string($token) && $token !== '') {
            return $token;
        }

        $token = bin2hex(random_bytes(32));
        Session::set(self::SESSION_KEY, $token);

        return $token;
    }

    public static function validate(?string $token): bool
    {
        $sessionToken = Session::get(self::SESSION_KEY);

        if (!is_string($sessionToken) || $sessionToken === '' || !is_string($token) || $token === '') {
            return false;
        }

        return hash_equals($sessionToken, $token);
    }

    /**
     * Rotate when login, logout, or another security context change happens.
     */
    public static function rotate(): void
    {
        Session::set(self::SESSION_KEY, bin2hex(random_bytes(32)));
    }
}
