<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Authenticated session helpers.
 *
 * Stores only id, name, and email. Passwords and hashes never enter the session.
 */
final class Auth
{
    private const SESSION_KEY = 'auth_user';

    private function __construct()
    {
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    /**
     * @return array{id: int, name: string, email: string}|null
     */
    public static function user(): ?array
    {
        $user = Session::get(self::SESSION_KEY);

        if (!is_array($user)) {
            return null;
        }

        $id = $user['id'] ?? null;
        $name = $user['name'] ?? null;
        $email = $user['email'] ?? null;

        if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
            return null;
        }

        $id = (int) $id;

        if ($id < 1 || !is_string($name) || $name === '' || !is_string($email) || $email === '') {
            return null;
        }

        return [
            'id' => $id,
            'name' => $name,
            'email' => $email,
        ];
    }

    public static function id(): ?int
    {
        $user = self::user();

        return $user['id'] ?? null;
    }

    /**
     * Establish an authenticated session after credentials are verified.
     *
     * @param array{id: int|string, name: string, email: string} $user
     *
     * @throws RuntimeException When the session ID cannot be regenerated.
     */
    public static function login(array $user): void
    {
        $id = $user['id'] ?? null;
        $name = $user['name'] ?? null;
        $email = $user['email'] ?? null;

        if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
            throw new RuntimeException('Authenticated user id is invalid.');
        }

        $id = (int) $id;

        if ($id < 1 || !is_string($name) || $name === '' || !is_string($email) || $email === '') {
            throw new RuntimeException('Authenticated user data is invalid.');
        }

        if (!Session::regenerateId()) {
            throw new RuntimeException('Session could not be regenerated.');
        }

        Session::set(self::SESSION_KEY, [
            'id' => $id,
            'name' => $name,
            'email' => $email,
        ]);

        Csrf::rotate();
    }

    /**
     * Clear authentication and invalidate the previous session id.
     */
    public static function logout(): void
    {
        Session::remove(self::SESSION_KEY);
        Session::regenerateId();
        Csrf::rotate();
    }
}
