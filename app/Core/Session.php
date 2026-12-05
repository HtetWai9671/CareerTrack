<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Secure PHP session helpers.
 *
 * Cookie parameters are set before session_start(). Flash values are stored
 * under a dedicated key and removed when read.
 */
final class Session
{
    private const FLASH_KEY = '_flash';

    private static bool $started = false;

    private function __construct()
    {
    }

    public static function start(): void
    {
        if (self::$started || session_status() === PHP_SESSION_ACTIVE) {
            self::$started = true;

            return;
        }

        session_name('careertrack_session');

        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => self::secureCookieEnabled(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_start();
        self::$started = true;
    }

    /**
     * Issue a new session ID and remove the old session storage.
     *
     * @return bool False when PHP could not regenerate the ID.
     */
    public static function regenerateId(): bool
    {
        self::ensureStarted();

        return session_regenerate_id(true);
    }

    public static function id(): string
    {
        self::ensureStarted();

        return session_id();
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        self::ensureStarted();

        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        self::ensureStarted();
        $_SESSION[$key] = $value;
    }

    public static function remove(string $key): void
    {
        self::ensureStarted();
        unset($_SESSION[$key]);
    }

    public static function has(string $key): bool
    {
        self::ensureStarted();

        return array_key_exists($key, $_SESSION);
    }

    public static function flash(string $key, mixed $value): void
    {
        self::ensureStarted();
        $_SESSION[self::FLASH_KEY][$key] = $value;
    }

    public static function pullFlash(string $key, mixed $default = null): mixed
    {
        self::ensureStarted();

        if (!isset($_SESSION[self::FLASH_KEY]) || !is_array($_SESSION[self::FLASH_KEY])) {
            return $default;
        }

        if (!array_key_exists($key, $_SESSION[self::FLASH_KEY])) {
            return $default;
        }

        $value = $_SESSION[self::FLASH_KEY][$key];
        unset($_SESSION[self::FLASH_KEY][$key]);

        if ($_SESSION[self::FLASH_KEY] === []) {
            unset($_SESSION[self::FLASH_KEY]);
        }

        return $value;
    }

    /**
     * @return array<string, mixed>
     */
    public static function pullAllFlash(): array
    {
        self::ensureStarted();

        $flash = $_SESSION[self::FLASH_KEY] ?? [];
        unset($_SESSION[self::FLASH_KEY]);

        return is_array($flash) ? $flash : [];
    }

    private static function ensureStarted(): void
    {
        if (!self::$started) {
            self::start();
        }
    }

    /**
     * Whether the session cookie should use the Secure attribute.
     * Shared HTTPS detection (direct TLS or trusted overwritten X-Forwarded-Proto).
     */
    public static function secureCookieEnabled(): bool
    {
        return TrustedProxy::isHttps();
    }
}
