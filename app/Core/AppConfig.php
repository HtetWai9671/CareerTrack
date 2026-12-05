<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Application (non-database) configuration from config/config.php.
 *
 * Missing app.env defaults to local so existing Mac configs keep working.
 * Invalid env values also fall back to local.
 * Tests may force env / log directory without touching real config files.
 * Test overrides require CLI (null clears are always allowed).
 */
final class AppConfig
{
    public const ENV_LOCAL = 'local';

    public const ENV_TESTING = 'testing';

    public const ENV_PRODUCTION = 'production';

    private static ?string $forcedEnv = null;

    private static ?string $forcedLogDirectory = null;

    private static ?string $forcedConfigPath = null;

    /** @var list<string>|null */
    private static ?array $forcedTrustedProxies = null;

    private static ?array $cachedApp = null;

    /**
     * When true, override attempts are refused (CLI tests simulating non-CLI).
     */
    private static bool $simulateNonCli = false;

    private function __construct()
    {
    }

    /**
     * Force environment for tests. Pass null to clear.
     */
    public static function forceEnv(?string $env): void
    {
        if ($env === null) {
            self::$forcedEnv = null;

            return;
        }

        self::assertTestOverrideAllowed();
        self::$forcedEnv = self::normalizeEnv($env);
    }

    /**
     * Force log directory for tests. Pass null to clear.
     */
    public static function forceLogDirectory(?string $directory): void
    {
        if ($directory === null) {
            self::$forcedLogDirectory = null;

            return;
        }

        self::assertTestOverrideAllowed();
        self::$forcedLogDirectory = self::assertSafeLogDirectory($directory);
    }

    /**
     * Load app section from a fixture config file (tests only). Pass null to clear.
     */
    public static function forceConfigPath(?string $path): void
    {
        if ($path === null) {
            self::$forcedConfigPath = null;
            self::$cachedApp = null;

            return;
        }

        self::assertTestOverrideAllowed();
        self::$forcedConfigPath = $path;
        self::$cachedApp = null;
    }

    /**
     * CLI tests only: simulate a non-CLI context so override guards can be asserted.
     */
    public static function simulateNonCliForTests(bool $simulate): void
    {
        if (PHP_SAPI !== 'cli') {
            throw new RuntimeException(
                'AppConfig test overrides are only allowed during CLI test execution.'
            );
        }

        self::$simulateNonCli = $simulate;
    }

    /**
     * Drop cached config (e.g. after changing fixtures in tests).
     */
    public static function clearCache(): void
    {
        self::$cachedApp = null;
    }

    /**
     * Force trusted proxy IP list for tests. Pass null to clear.
     * Invalid entries are dropped (never broaden trust).
     *
     * @param list<string>|null $proxies
     */
    public static function forceTrustedProxies(?array $proxies): void
    {
        if ($proxies === null) {
            self::$forcedTrustedProxies = null;

            return;
        }

        self::assertTestOverrideAllowed();
        self::$forcedTrustedProxies = self::normalizeTrustedProxies($proxies);
    }

    public static function resetTestOverrides(): void
    {
        self::$forcedEnv = null;
        self::$forcedLogDirectory = null;
        self::$forcedConfigPath = null;
        self::$forcedTrustedProxies = null;
        self::$cachedApp = null;
        self::$simulateNonCli = false;
    }

    public static function env(): string
    {
        if (self::$forcedEnv !== null) {
            return self::$forcedEnv;
        }

        return self::appSection()['env'];
    }

    public static function isProduction(): bool
    {
        return self::env() === self::ENV_PRODUCTION;
    }

    public static function shouldDisplayErrors(): bool
    {
        $override = self::appSection()['display_errors'];

        if ($override !== null) {
            return $override;
        }

        return !self::isProduction();
    }

    public static function logDirectory(): string
    {
        if (self::$forcedLogDirectory !== null) {
            return self::$forcedLogDirectory;
        }

        $configured = self::appSection()['log_path'];

        if ($configured !== null && $configured !== '') {
            return $configured;
        }

        return self::assertSafeLogDirectory(dirname(__DIR__, 2) . '/storage/logs');
    }

    /**
     * Exact peer IPs allowed to supply X-Forwarded-* headers (empty = never trust).
     *
     * @return list<string>
     */
    public static function trustedProxies(): array
    {
        if (self::$forcedTrustedProxies !== null) {
            return self::$forcedTrustedProxies;
        }

        return self::appSection()['trusted_proxies'];
    }

    /**
     * @return array{
     *   env: string,
     *   display_errors: ?bool,
     *   log_path: ?string,
     *   trusted_proxies: list<string>
     * }
     */
    private static function appSection(): array
    {
        if (self::$cachedApp !== null) {
            return self::$cachedApp;
        }

        $path = self::$forcedConfigPath
            ?? (dirname(__DIR__, 2) . '/config/config.php');
        $defaults = [
            'env' => self::ENV_LOCAL,
            'display_errors' => null,
            'log_path' => null,
            'trusted_proxies' => [],
        ];

        if (!is_file($path)) {
            self::$cachedApp = $defaults;

            return self::$cachedApp;
        }

        $config = require $path;

        if (!is_array($config)) {
            throw new RuntimeException('Configuration file must return an array.');
        }

        $app = is_array($config['app'] ?? null) ? $config['app'] : [];

        $envRaw = $app['env'] ?? self::ENV_LOCAL;
        $env = is_string($envRaw) ? self::normalizeEnv($envRaw) : self::ENV_LOCAL;

        $display = $app['display_errors'] ?? null;
        if ($display !== null && !is_bool($display)) {
            $display = null;
        }

        $logPath = $app['log_path'] ?? null;
        if ($logPath !== null && !is_string($logPath)) {
            $logPath = null;
        }
        if (is_string($logPath) && $logPath === '') {
            $logPath = null;
        }
        if (is_string($logPath)) {
            $logPath = self::assertSafeLogDirectory($logPath);
        }

        $trustedRaw = $app['trusted_proxies'] ?? [];
        $trusted = is_array($trustedRaw) ? self::normalizeTrustedProxies($trustedRaw) : [];

        self::$cachedApp = [
            'env' => $env,
            'display_errors' => $display,
            'log_path' => $logPath,
            'trusted_proxies' => $trusted,
        ];

        return self::$cachedApp;
    }

    /**
     * @param array<mixed> $proxies
     * @return list<string>
     */
    private static function normalizeTrustedProxies(array $proxies): array
    {
        $normalized = [];

        foreach ($proxies as $entry) {
            if (!is_string($entry)) {
                continue;
            }

            $ip = TrustedProxy::normalizeConfiguredIp($entry);
            if ($ip === null) {
                continue;
            }

            $normalized[$ip] = $ip;
        }

        return array_values($normalized);
    }

    private static function normalizeEnv(string $env): string
    {
        $env = strtolower(trim($env));

        return match ($env) {
            self::ENV_LOCAL, self::ENV_TESTING, self::ENV_PRODUCTION => $env,
            default => self::ENV_LOCAL,
        };
    }

    /**
     * Reject log directories inside public/ (after normalizing . and ..).
     */
    private static function assertSafeLogDirectory(string $directory): string
    {
        $normalized = self::normalizeFilesystemPath($directory);
        $publicDir = self::normalizeFilesystemPath(dirname(__DIR__, 2) . '/public');

        if ($normalized === $publicDir || str_starts_with($normalized, $publicDir . '/')) {
            throw new RuntimeException(
                'Log directory must not be inside the public web root.'
            );
        }

        return $normalized;
    }

    /**
     * Normalize a filesystem path without requiring it to exist.
     */
    private static function normalizeFilesystemPath(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));

        if ($path === '') {
            throw new RuntimeException('Log directory path must not be empty.');
        }

        $real = realpath($path);
        if ($real !== false) {
            return str_replace('\\', '/', $real);
        }

        $isAbsolute = str_starts_with($path, '/');
        if (!$isAbsolute) {
            $path = str_replace('\\', '/', dirname(__DIR__, 2)) . '/' . $path;
            $isAbsolute = true;
        }

        $parts = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                array_pop($parts);
                continue;
            }
            $parts[] = $segment;
        }

        return '/' . implode('/', $parts);
    }

    private static function assertTestOverrideAllowed(): void
    {
        if (PHP_SAPI !== 'cli' || self::$simulateNonCli) {
            throw new RuntimeException(
                'AppConfig test overrides are only allowed during CLI test execution.'
            );
        }
    }
}
