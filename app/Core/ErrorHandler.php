<?php

declare(strict_types=1);

namespace App\Core;

use ErrorException;
use Throwable;

/**
 * Centralized error/exception handling and private file logging.
 *
 * Registers early from public/index.php. Client responses stay generic;
 * details go to storage/logs (or a test-forced directory).
 *
 * Non-fatal PHP warnings/notices/deprecations are logged and do not become
 * HTTP 500 responses. Serious catchable errors escalate via ErrorException.
 * True fatals (E_ERROR, E_PARSE, …) are not delivered to set_error_handler;
 * those are observed on shutdown when PHP exposes them via error_get_last().
 */
final class ErrorHandler
{
    private const GENERIC_MESSAGE = 'Something went wrong. Please try again later.';

    private const MAX_STACK_CHARS = 8000;

    private static bool $registered = false;

    private static bool $handling = false;

    private function __construct()
    {
    }

    public static function register(): void
    {
        if (self::$registered) {
            return;
        }

        $display = AppConfig::shouldDisplayErrors();
        ini_set('display_errors', $display ? '1' : '0');
        ini_set('display_startup_errors', $display ? '1' : '0');
        ini_set('log_errors', '1');

        set_error_handler(self::handleError(...));
        set_exception_handler(self::handleException(...));
        register_shutdown_function(self::handleShutdown(...));

        self::$registered = true;
    }

    /**
     * Unregister handlers (unit tests).
     */
    public static function unregister(): void
    {
        if (!self::$registered) {
            return;
        }

        restore_error_handler();
        restore_exception_handler();
        self::$registered = false;
        self::$handling = false;
    }

    public static function isRegistered(): bool
    {
        return self::$registered;
    }

    public static function handleError(
        int $severity,
        string $message,
        string $file = '',
        int $line = 0,
    ): bool {
        if (!(error_reporting() & $severity)) {
            return false;
        }

        if (self::isNonFatalSeverity($severity)) {
            self::logPhpError($severity, $message, $file, $line);

            return true;
        }

        throw new ErrorException($message, 0, $severity, $file, $line);
    }

    public static function handleException(Throwable $exception): void
    {
        if (self::$handling) {
            return;
        }

        self::$handling = true;

        try {
            self::logThrowable($exception);
            self::sendClientError();
        } finally {
            self::$handling = false;
        }
    }

    public static function handleShutdown(): void
    {
        if (!self::$registered) {
            return;
        }

        $error = error_get_last();

        if ($error === null) {
            return;
        }

        // Fatals are not passed to set_error_handler; only shutdown can see them.
        $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR];

        if (!in_array($error['type'], $fatalTypes, true)) {
            return;
        }

        self::handleException(new ErrorException(
            $error['message'],
            0,
            $error['type'],
            $error['file'],
            $error['line'],
        ));
    }

    /**
     * Build the HTTP response body/status for tests without sending.
     *
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    public static function buildClientErrorPayload(?string $requestPath = null): array
    {
        $path = $requestPath ?? self::requestPath();
        $isApi = str_starts_with($path, '/api/');

        if ($isApi) {
            $response = Response::json([
                'error' => [
                    'code' => 'server_error',
                    'message' => self::GENERIC_MESSAGE,
                ],
            ], 500);

            return [
                'status' => $response->status(),
                'headers' => $response->headers(),
                'body' => $response->body(),
            ];
        }

        $html = self::renderHtml500();

        return [
            'status' => 500,
            'headers' => ['Content-Type' => 'text/html; charset=UTF-8'],
            'body' => $html,
        ];
    }

    public static function logThrowable(Throwable $exception): void
    {
        $method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'CLI');
        $path = self::requestPath();
        $class = $exception::class;
        $message = self::scrubSecrets($exception->getMessage());
        $file = $exception->getFile();
        $line = $exception->getLine();
        $stack = self::scrubSecrets($exception->getTraceAsString());

        if (strlen($stack) > self::MAX_STACK_CHARS) {
            $stack = substr($stack, 0, self::MAX_STACK_CHARS) . "\n…[truncated]";
        }

        $entry = sprintf(
            "[%s] %s %s %s: %s in %s:%d\n%s\n",
            gmdate('Y-m-d\TH:i:s\Z'),
            $method,
            $path,
            $class,
            $message,
            $file,
            $line,
            $stack
        );

        self::writeLog($entry);
    }

    /**
     * Scrub common secrets from log text (unit tests).
     */
    public static function scrubSecretsForTests(string $text): string
    {
        return self::scrubSecrets($text);
    }

    /**
     * Whether sendClientError would emit a response (false when headers already sent).
     */
    public static function canSendClientError(): bool
    {
        return !headers_sent();
    }

    private static function sendClientError(): void
    {
        if (!self::canSendClientError()) {
            return;
        }

        $payload = self::buildClientErrorPayload();

        foreach ($payload['headers'] as $name => $value) {
            header($name . ': ' . $value);
        }

        http_response_code($payload['status']);
        echo $payload['body'];
    }

    private static function renderHtml500(): string
    {
        $message = self::GENERIC_MESSAGE;
        $e = static fn (mixed $value): string => htmlspecialchars(
            (string) $value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );

        $viewPath = dirname(__DIR__) . '/Views/errors/500.php';
        $content = '';

        if (is_file($viewPath)) {
            ob_start();
            require $viewPath;
            $content = (string) ob_get_clean();
        } else {
            $content = '<p>' . $e($message) . '</p>';
        }

        $title = 'Error';
        $layout = dirname(__DIR__) . '/Views/layouts/main.php';

        if (!is_file($layout)) {
            return '<!DOCTYPE html><html><body>' . $content . '</body></html>';
        }

        // Minimal layout variables for a fatal path (no session/CSRF required).
        $csrfToken = '';
        $csrfField = '_csrf';
        $errors = [];
        $old = [];
        $success = null;
        $oldValue = static fn (string $key, string $default = ''): string => $default;
        $fieldErrors = static fn (string $key): array => [];
        $currentPath = '/';
        $isAuthenticated = false;
        $authUser = null;

        ob_start();
        require $layout;

        return (string) ob_get_clean();
    }

    private static function writeLog(string $entry): void
    {
        try {
            $dir = AppConfig::logDirectory();
        } catch (Throwable) {
            return;
        }

        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        if (!is_dir($dir) || !is_writable($dir)) {
            return;
        }

        $file = $dir . '/app-' . gmdate('Y-m-d') . '.log';
        @file_put_contents($file, $entry, FILE_APPEND | LOCK_EX);
        @chmod($file, 0640);
    }

    private static function requestPath(): string
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = parse_url($uri, PHP_URL_PATH);

        if (!is_string($path) || $path === '') {
            return '/';
        }

        return $path;
    }

    /**
     * Ordinary warnings/notices/deprecations — log only, do not escalate to 500.
     */
    private static function isNonFatalSeverity(int $severity): bool
    {
        $mask = E_WARNING
            | E_NOTICE
            | E_USER_WARNING
            | E_USER_NOTICE
            | E_DEPRECATED
            | E_USER_DEPRECATED;

        return ($severity & $mask) !== 0;
    }

    private static function logPhpError(
        int $severity,
        string $message,
        string $file,
        int $line,
    ): void {
        $entry = sprintf(
            "[%s] PHP %s: %s in %s:%d\n",
            gmdate('Y-m-d\TH:i:s\Z'),
            self::severityLabel($severity),
            self::scrubSecrets($message),
            $file,
            $line
        );

        self::writeLog($entry);
    }

    private static function severityLabel(int $severity): string
    {
        return match ($severity) {
            E_WARNING => 'Warning',
            E_NOTICE => 'Notice',
            E_USER_WARNING => 'User Warning',
            E_USER_NOTICE => 'User Notice',
            E_DEPRECATED => 'Deprecated',
            E_USER_DEPRECATED => 'User Deprecated',
            E_USER_ERROR => 'User Error',
            E_RECOVERABLE_ERROR => 'Recoverable Error',
            default => 'Error(' . $severity . ')',
        };
    }

    private static function scrubSecrets(string $text): string
    {
        $replacements = [
            // Longer / more specific keys first.
            '/(refresh_token\s*[=:]\s*)([^\s&\"\']+)/i',
            '/(access_token\s*[=:]\s*)([^\s&\"\']+)/i',
            '/(client_secret\s*[=:]\s*)([^\s&\"\']+)/i',
            '/(password\s*[=:]\s*)([^\s&\"\']+)/i',
            '/(pwd\s*[=:]\s*)([^\s&\"\']+)/i',
            '/((?<![a-z_])token\s*[=:]\s*)([^\s&\"\']+)/i',
            '/((?<![a-z_])secret\s*[=:]\s*)([^\s&\"\']+)/i',
            '/(Authorization\s*:\s*Bearer\s+)(\S+)/i',
            '/(\bBearer\s+)([A-Za-z0-9\-._~+\/]+=*)/',
            // mysql://user:password@host
            '#((?:mysql|mariadb)://[^:/?\s]+:)([^@/\s]+)@#i',
            // DSN query-style password=
            '/((?:mysql|mariadb):[^\s]*[?&]password=)([^&\s]+)/i',
        ];

        foreach ($replacements as $pattern) {
            $text = preg_replace($pattern, '$1[redacted]', $text) ?? $text;
        }

        return $text;
    }
}
