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
 */
final class Database
{
    private static ?PDO $connection = null;

    private function __construct()
    {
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
        $path = dirname(__DIR__, 2) . '/config/config.php';

        if (!is_file($path)) {
            throw new RuntimeException(
                'Missing config/config.php. Copy config/config.example.php and set the local database credentials.'
            );
        }

        $config = require $path;

        if (!is_array($config) || !is_array($config['database'] ?? null)) {
            throw new RuntimeException('config/config.php must return a database configuration array.');
        }

        $database = $config['database'];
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

    private static function safeMessage(PDOException $exception, string $password): string
    {
        $message = $exception->getMessage();

        if ($password !== '') {
            $message = str_replace($password, '[redacted]', $message);
        }

        return $message;
    }
}
