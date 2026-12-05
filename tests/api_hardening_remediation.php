<?php

declare(strict_types=1);

/**
 * Backward-compatible entrypoint for Step 15 hardening checks.
 * Prefer: php tests/run_all.php
 *
 * Run: php tests/api_hardening_remediation.php
 * Optional: BASE_URL=http://localhost:8000 RUN_FS_HARDENING=1 php tests/api_hardening_remediation.php
 */

$php = PHP_BINARY;
$root = dirname(__DIR__);
$failed = 0;

$scripts = [
    $root . '/tests/unit/login_password.php',
    $root . '/tests/unit/rate_limiter.php',
];

if (getenv('BASE_URL')) {
    $scripts[] = $root . '/tests/http/api_auth.php';
}

foreach ($scripts as $script) {
    echo "\n>>> {$script}\n";
    passthru(escapeshellarg($php) . ' ' . escapeshellarg($script), $code);
    if ($code !== 0) {
        $failed++;
    }
}

echo $failed === 0 ? "\nALL PASS\n" : "\n{$failed} FAILED\n";
exit($failed === 0 ? 0 : 1);
