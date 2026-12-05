<?php

declare(strict_types=1);

/**
 * Run enabled CareerTrack test suites.
 *
 *   php tests/run_all.php
 *   BASE_URL=http://localhost:8000 php tests/run_all.php
 *   RUN_DB_TESTS=1 php tests/run_all.php
 */

$root = dirname(__DIR__);
$php = PHP_BINARY;
$failed = 0;

/**
 * @param list<string> $scripts
 */
function run_scripts(string $php, array $scripts): int
{
    $failed = 0;
    foreach ($scripts as $script) {
        if (!is_file($script)) {
            echo "FAIL missing {$script}\n";
            $failed++;
            continue;
        }
        echo "\n>>> {$script}\n";
        $cmd = escapeshellarg($php) . ' ' . escapeshellarg($script);
        passthru($cmd, $code);
        if ($code !== 0) {
            $failed++;
        }
    }

    return $failed;
}

echo "===== Unit =====\n";
$failed += run_scripts($php, [
    $root . '/tests/unit/login_password.php',
    $root . '/tests/unit/rate_limiter.php',
    $root . '/tests/unit/validator.php',
    $root . '/tests/unit/request.php',
    $root . '/tests/unit/csrf.php',
    $root . '/tests/unit/app_config.php',
    $root . '/tests/unit/error_handler.php',
    $root . '/tests/unit/security_headers.php',
    $root . '/tests/unit/trusted_proxy.php',
]);

$baseUrl = getenv('BASE_URL');
if (is_string($baseUrl) && $baseUrl !== '') {
    echo "\n===== HTTP =====\n";
    $failed += run_scripts($php, [
        $root . '/tests/http/api_auth.php',
        $root . '/tests/http/api_applications.php',
        $root . '/tests/http/web_csrf_auth.php',
        $root . '/tests/http/web_register_rate_limit.php',
    ]);
} else {
    echo "\nSKIP HTTP suites (set BASE_URL to enable)\n";
}

if (getenv('RUN_DB_TESTS') === '1') {
    echo "\n===== Database =====\n";
    $failed += run_scripts($php, [
        $root . '/tests/db/safeguards.php',
        $root . '/tests/db/ownership_and_tokens.php',
    ]);
} else {
    echo "\nSKIP database suites (set RUN_DB_TESTS=1 to enable)\n";
    // Safeguards still run without connecting when invoked alone; include
    // non-gated checks here so default suite covers refusal logic.
    echo "\n===== DB safeguards (no RUN_DB_TESTS connect) =====\n";
    $failed += run_scripts($php, [
        $root . '/tests/db/safeguards.php',
    ]);
}

echo $failed === 0 ? "\nALL SUITES PASS\n" : "\n{$failed} SUITE(S) FAILED\n";
exit($failed === 0 ? 0 : 1);
