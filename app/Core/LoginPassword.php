<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Shared password verification for web and API login.
 *
 * Always runs password_verify() (using a fixed dummy hash when the stored
 * hash is missing) so failure paths do similar work. Empty hashes never
 * authenticate even if the dummy hash would match the submitted password.
 */
final class LoginPassword
{
    /**
     * Fixed bcrypt hash used only so missing/empty-hash paths still call
     * password_verify(). Generated once offline; do not regenerate per request.
     */
    public const DUMMY_HASH = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

    private function __construct()
    {
    }

    /**
     * @param array{password_hash?: mixed}|null $user
     */
    public static function isValid(?array $user, string $password, string $dummyHash = self::DUMMY_HASH): bool
    {
        $passwordHash = is_array($user) ? (string) ($user['password_hash'] ?? '') : '';
        $hashForVerify = $passwordHash !== '' ? $passwordHash : $dummyHash;
        $passwordOk = password_verify($password, $hashForVerify);

        return !($user === null || $passwordHash === '' || !$passwordOk);
    }
}
