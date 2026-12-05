<?php

declare(strict_types=1);

/**
 * Shared helpers for native PHP CLI tests.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

$GLOBALS['careertrack_test_failed'] = 0;

function assert_true(bool $condition, string $label): void
{
    if ($condition) {
        echo "PASS {$label}\n";
    } else {
        echo "FAIL {$label}\n";
        $GLOBALS['careertrack_test_failed']++;
    }
}

function test_failures(): int
{
    return (int) $GLOBALS['careertrack_test_failed'];
}

function reset_test_failures(): void
{
    $GLOBALS['careertrack_test_failed'] = 0;
}

function project_root(): string
{
    return dirname(__DIR__);
}

function cleanup_temp_dir(string $tempDir): void
{
    \App\Core\RateLimiter::useDirectory(null);
    \App\Core\RateLimiter::useMaxJsonFiles(null);
    \App\Core\RateLimiter::useShardCount(null);

    if (!is_dir($tempDir)) {
        return;
    }

    @chmod($tempDir, 0775);
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($tempDir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $file) {
        if ($file->isDir()) {
            @rmdir($file->getPathname());
        } else {
            @unlink($file->getPathname());
        }
    }
    @rmdir($tempDir);
}

/**
 * Prepare Database for careertrack_test-only suites.
 *
 * @return never|void Exits with code 2 on refusal.
 */
function require_db_test_config(): void
{
    if (PHP_SAPI !== 'cli') {
        fwrite(STDERR, "REFUSE: database tests require CLI execution.\n");
        exit(2);
    }

    if (getenv('RUN_DB_TESTS') !== '1') {
        fwrite(STDERR, "REFUSE: set RUN_DB_TESTS=1 to run database tests.\n");
        exit(2);
    }

    $path = project_root() . '/config/config.test.php';
    if (!is_file($path)) {
        fwrite(
            STDERR,
            "REFUSE: missing config/config.test.php. Copy config/config.test.example.php "
            . "(name must be careertrack_test). Never falls back to config/config.php.\n"
        );
        exit(2);
    }

    try {
        \App\Core\Database::useConfigPath($path);
        $name = \App\Core\Database::configuredName();
    } catch (Throwable $e) {
        fwrite(STDERR, 'REFUSE: ' . $e->getMessage() . "\n");
        exit(2);
    }

    // Database::useConfigPath already enforces careertrack_test; keep an explicit check.
    if ($name !== 'careertrack_test') {
        fwrite(
            STDERR,
            "REFUSE: configured database name must be exactly careertrack_test "
            . "(got " . json_encode($name) . ").\n"
        );
        exit(2);
    }
}

/**
 * @return array{status: int, headers: string, body: string, header_lines: list<string>}
 */
function http_request(
    string $method,
    string $url,
    ?string $body = null,
    array $headers = [],
    ?string $cookieFile = null,
): array {
    $headerLines = [];
    foreach ($headers as $name => $value) {
        $headerLines[] = $name . ': ' . $value;
    }

    $opts = [
        'http' => [
            'method' => strtoupper($method),
            'header' => implode("\r\n", $headerLines),
            'ignore_errors' => true,
            'timeout' => 10,
            'follow_location' => 0,
        ],
    ];

    if ($body !== null) {
        $opts['http']['content'] = $body;
    }

    if ($cookieFile !== null) {
        // PHP stream wrappers do not manage cookies; callers pass Cookie headers.
    }

    $context = stream_context_create($opts);
    $responseBody = @file_get_contents($url, false, $context);
    $rawHeaders = $http_response_header ?? [];
    $statusLine = $rawHeaders[0] ?? 'HTTP/1.0 0';
    $status = 0;
    if (preg_match('/\s(\d{3})\s/', $statusLine, $m)) {
        $status = (int) $m[1];
    }

    return [
        'status' => $status,
        'headers' => implode("\n", $rawHeaders),
        'body' => is_string($responseBody) ? $responseBody : '',
        'header_lines' => $rawHeaders,
    ];
}

function extract_set_cookies(array $headerLines): string
{
    $pairs = [];
    foreach ($headerLines as $line) {
        if (preg_match('/^Set-Cookie:\s*([^=]+)=([^;]*)/i', $line, $m)) {
            $pairs[$m[1]] = $m[1] . '=' . $m[2];
        }
    }

    return implode('; ', array_values($pairs));
}
