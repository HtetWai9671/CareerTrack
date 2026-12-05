<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Shared PDO connection to MySQL.
 *
 * The password is passed to PDO separately from the DSN and is removed from
 * any connection error that this class throws.
 *
 * Test config overrides require CLI + RUN_DB_TESTS=1 and database name
 * exactly careertrack_test. Env alone never switches configuration.
 */
final class Database
{
    private const TEST_DATABASE_NAME = 'careertrack_test';

    private static ?PDO $connection = null;

    private static ?string $configPathOverride = null;

    private function __construct()
    {
    }

    /**
     * Override config file path (tests only). Pass null to restore the default.
     * Does not fall back silently when a path is set but missing or disallowed.
     */
    public static function useConfigPath(?string $path): void
    {
        if ($path === null) {
            self::$configPathOverride = null;
            self::$connection = null;

            return;
        }

        self::assertTestOverrideAllowed();

        if ($path === '' || !is_file($path)) {
            throw new RuntimeException(
                'Database config path is missing or unreadable.'
            );
        }

        $database = self::loadDatabaseArray($path);
        $name = (string) ($database['name'] ?? '');

        if ($name !== self::TEST_DATABASE_NAME) {
            throw new RuntimeException(
                'Database config override only allows the careertrack_test database '
                . '(got ' . json_encode($name) . ').'
            );
        }

        self::$configPathOverride = $path;
        self::$connection = null;
    }

    /**
     * Configured database name from the active config path (no connection).
     */
    public static function configuredName(): string
    {
        return self::databaseConfig()['name'];
    }

    public static function connection(): PDO
    {
        if (self::$connection instanceof PDO) {
            return self::$connection;
        }

        $database = self::databaseConfig();
        $password = (string) $database['password'];

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $database['host'],
            $database['port'],
            $database['name'],
            $database['charset']
        );

        try {
            self::$connection = new PDO(
                $dsn,
                (string) $database['username'],
                $password,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );
        } catch (PDOException $exception) {
            throw new RuntimeException(
                'Database connection failed. ' . self::safeMessage($exception, $password),
                0,
                $exception
            );
        }

        return self::$connection;
    }

    /**
     * @return array{host: string, port: int, name: string, username: string, password: string, charset: string}
     */
    private static function databaseConfig(): array
    {
        if (self::$configPathOverride !== null) {
            try {
                self::assertTestOverrideAllowed();
            } catch (RuntimeException $exception) {
                self::$configPathOverride = null;
                self::$connection = null;

                throw $exception;
            }

            $path = self::$configPathOverride;
            if (!is_file($path)) {
                self::$configPathOverride = null;
                self::$connection = null;

                throw new RuntimeException(
                    'Database config path is missing or unreadable.'
                );
            }

            $parsed = self::parseDatabaseConfig($path);

            if ($parsed['name'] !== self::TEST_DATABASE_NAME) {
                self::$configPathOverride = null;
                self::$connection = null;

                throw new RuntimeException(
                    'Database config override only allows the careertrack_test database '
                    . '(got ' . json_encode($parsed['name']) . ').'
                );
            }

            return $parsed;
        }

        $path = dirname(__DIR__, 2) . '/config/config.php';

        if (!is_file($path)) {
            throw new RuntimeException(
                'Missing config/config.php. Copy config/config.example.php and set the local database credentials.'
            );
        }

        return self::parseDatabaseConfig($path);
    }

    /**
     * @return array<string, mixed>
     */
    private static function loadDatabaseArray(string $path): array
    {
        $config = require $path;

        if (!is_array($config) || !is_array($config['database'] ?? null)) {
            throw new RuntimeException(
                'Database configuration file must return a database configuration array.'
            );
        }

        return $config['database'];
    }

    /**
     * @return array{host: string, port: int, name: string, username: string, password: string, charset: string}
     */
    private static function parseDatabaseConfig(string $path): array
    {
        $database = self::loadDatabaseArray($path);
        $host = (string) ($database['host'] ?? '');
        $name = (string) ($database['name'] ?? '');
        $username = (string) ($database['username'] ?? '');
        $charset = (string) ($database['charset'] ?? 'utf8mb4');
        $port = (int) ($database['port'] ?? 3306);

        if ($host === '' || $name === '' || $username === '' || $charset === '' || $port < 1) {
            throw new RuntimeException('Database host, port, name, username, and charset are required.');
        }

        return [
            'host' => $host,
            'port' => $port,
            'name' => $name,
            'username' => $username,
            'password' => (string) ($database['password'] ?? ''),
            'charset' => $charset,
        ];
    }

    private static function assertTestOverrideAllowed(): void
    {
        if (PHP_SAPI !== 'cli') {
            throw new RuntimeException(
                'Database config override is only allowed during CLI test execution.'
            );
        }

        if (getenv('RUN_DB_TESTS') !== '1') {
            throw new RuntimeException(
                'Database config override requires RUN_DB_TESTS=1.'
            );
        }
    }

    private static function safeMessage(PDOException $exception, string $password): string
    {
        $message = $exception->getMessage();

        if ($password !== '') {
            $message = str_replace($password, '[redacted]', $message);
        }

        return $message;
    }
}
