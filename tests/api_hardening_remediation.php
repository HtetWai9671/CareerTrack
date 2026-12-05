<?php

declare(strict_types=1);

/**
 * Step 15 rate-limiter / auth hardening checks.
 *
 * Run: php tests/api_hardening_remediation.php
 * Optional: BASE_URL=http://localhost:8000 php tests/api_hardening_remediation.php
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Core\LoginPassword;
use App\Core\RateLimiter;

$failed = 0;
$baseUrl = rtrim((string) (getenv('BASE_URL') ?: 'http://localhost:8000'), '/');

function assert_true(bool $condition, string $label): void
{
    global $failed;
    if ($condition) {
        echo "PASS {$label}\n";
    } else {
        echo "FAIL {$label}\n";
        $failed++;
    }
}

function cleanup_temp_dir(string $tempDir): void
{
    RateLimiter::useDirectory(null);
    RateLimiter::useMaxJsonFiles(null);
    RateLimiter::useShardCount(null);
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

echo "===== Empty / NULL password hash (LoginPassword) =====\n";
assert_true(
    !LoginPassword::isValid(['id' => 1, 'password_hash' => ''], 'password'),
    'empty_hash_denied_even_when_dummy_matches'
);
assert_true(
    !LoginPassword::isValid(['id' => 1, 'password_hash' => null], 'password'),
    'null_hash_denied_even_when_dummy_matches'
);
assert_true(
    !LoginPassword::isValid(null, 'password'),
    'missing_user_denied_when_dummy_matches'
);
$realHash = password_hash('SecretPass1!', PASSWORD_DEFAULT);
assert_true(
    LoginPassword::isValid(['id' => 1, 'password_hash' => $realHash], 'SecretPass1!'),
    'valid_hash_accepted'
);
assert_true(
    !LoginPassword::isValid(['id' => 1, 'password_hash' => $realHash], 'wrong'),
    'wrong_password_denied'
);

$tempDir = dirname(__DIR__) . '/storage/rate_limits_test_' . bin2hex(random_bytes(8));
if (!mkdir($tempDir, 0775) && !is_dir($tempDir)) {
    fwrite(STDERR, "Could not create temp dir\n");
    exit(1);
}

try {
    RateLimiter::useDirectory($tempDir);

    echo "===== Unwritable storage fail-closed =====\n";
    chmod($tempDir, 0555);
    $result = RateLimiter::attempt('unwritable_key', 5, 60);
    assert_true(($result['unavailable'] ?? false) === true, 'unwritable_unavailable');
    assert_true(($result['allowed'] ?? true) === false, 'unwritable_not_allowed');
    chmod($tempDir, 0775);

    echo "===== Write failure preserves counter =====\n";
    $preserveKey = 'preserve_key_' . bin2hex(random_bytes(4));
    $safe = hash('sha256', $preserveKey);
    $jsonPath = $tempDir . '/' . $safe . '.json';
    file_put_contents($jsonPath, json_encode(['count' => 9, 'reset_at' => time() + 600]));
    // Ensure shard lock exists so flock can succeed while new tmp cannot be created.
    $shardPath = RateLimiter::shardLockPath($preserveKey);
    file_put_contents($shardPath, '');
    chmod($tempDir, 0555);
    $blocked = RateLimiter::attempt($preserveKey, 20, 600);
    assert_true(($blocked['unavailable'] ?? false) === true, 'write_fail_unavailable');
    clearstatcache(true, $jsonPath);
    $storedAfterFail = json_decode((string) file_get_contents($jsonPath), true);
    assert_true(
        is_array($storedAfterFail) && (int) ($storedAfterFail['count'] ?? 0) === 9,
        'write_fail_counter_preserved'
    );
    chmod($tempDir, 0775);
    $recovered = RateLimiter::attempt($preserveKey, 20, 600);
    assert_true(($recovered['allowed'] ?? false) === true, 'write_recover_allowed');
    $storedAfterOk = json_decode((string) file_get_contents($jsonPath), true);
    assert_true(
        is_array($storedAfterOk) && (int) ($storedAfterOk['count'] ?? 0) === 10,
        'write_recover_count_is_10_not_1'
    );

    echo "===== Expired cleanup + stale tmp =====\n";
    $expiredKey = 'expired_key';
    $activeKey = 'active_key';
    $expiredPath = $tempDir . '/' . hash('sha256', $expiredKey) . '.json';
    $activePath = $tempDir . '/' . hash('sha256', $activeKey) . '.json';
    $staleTmp = $tempDir . '/' . hash('sha256', $expiredKey) . '.json.tmp';
    file_put_contents($expiredPath, json_encode(['count' => 3, 'reset_at' => time() - 10]));
    file_put_contents($activePath, json_encode(['count' => 1, 'reset_at' => time() + 600]));
    file_put_contents($staleTmp, 'partial');
    $shardBeforeCleanup = RateLimiter::shardLockPath($activeKey);
    // Touch shard so inode exists before cleanup.
    RateLimiter::attempt($activeKey, 20, 600);
    clearstatcache(true, $shardBeforeCleanup);
    $inodeBefore = file_exists($shardBeforeCleanup) ? fileinode($shardBeforeCleanup) : null;
    $removed = RateLimiter::cleanupExpired($tempDir);
    assert_true($removed >= 1, 'cleanup_removed_at_least_one');
    assert_true(!is_file($expiredPath), 'expired_file_gone');
    assert_true(is_file($activePath), 'active_file_kept');
    assert_true(!is_file($staleTmp), 'stale_tmp_removed');
    clearstatcache(true, $shardBeforeCleanup);
    $inodeAfter = file_exists($shardBeforeCleanup) ? fileinode($shardBeforeCleanup) : null;
    assert_true(
        $inodeBefore !== null && $inodeBefore === $inodeAfter,
        'shard_inode_stable_across_cleanup'
    );
    assert_true(is_file($shardBeforeCleanup), 'shard_lock_path_stable');

    echo "===== Same-key concurrent attempts =====\n";
    $key = 'concurrent_key_' . bin2hex(random_bytes(4));
    $max = 5;
    $workers = 20;
    $php = PHP_BINARY;
    $autoloadExport = var_export(dirname(__DIR__) . '/vendor/autoload.php', true);
    $dirExport = var_export($tempDir, true);
    $keyExport = var_export($key, true);
    $script = <<<PHP
<?php
require {$autoloadExport};
use App\Core\RateLimiter;
RateLimiter::useDirectory({$dirExport});
\$r = RateLimiter::attempt({$keyExport}, {$max}, 300);
\$path = RateLimiter::shardLockPath({$keyExport});
echo json_encode([
  'result' => \$r,
  'inode' => file_exists(\$path) ? fileinode(\$path) : null,
  'path' => \$path,
]);
PHP;
    $scriptFile = $tempDir . '/worker.php';
    file_put_contents($scriptFile, $script);

    $processes = [];
    $pipes = [];
    for ($i = 0; $i < $workers; $i++) {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $proc = proc_open([$php, $scriptFile], $descriptors, $pipeSet);
        if (!is_resource($proc)) {
            continue;
        }
        fclose($pipeSet[0]);
        $processes[] = $proc;
        $pipes[] = $pipeSet;
    }

    $allowed = 0;
    $limited = 0;
    $unavailable = 0;
    $inodes = [];
    foreach ($processes as $index => $proc) {
        $out = stream_get_contents($pipes[$index][1]);
        fclose($pipes[$index][1]);
        fclose($pipes[$index][2]);
        proc_close($proc);
        $decoded = json_decode((string) $out, true);
        if (!is_array($decoded) || !isset($decoded['result']) || !is_array($decoded['result'])) {
            $unavailable++;
            continue;
        }
        $r = $decoded['result'];
        if (!empty($decoded['inode'])) {
            $inodes[(string) $decoded['inode']] = true;
        }
        if (!empty($r['unavailable'])) {
            $unavailable++;
        } elseif (!empty($r['allowed'])) {
            $allowed++;
        } else {
            $limited++;
        }
    }

    $storedPath = $tempDir . '/' . hash('sha256', $key) . '.json';
    $storedCount = 0;
    if (is_file($storedPath)) {
        $stored = json_decode((string) file_get_contents($storedPath), true);
        $storedCount = is_array($stored) ? (int) ($stored['count'] ?? 0) : 0;
    }

    assert_true($allowed <= $max, "concurrent_allowed_le_max ({$allowed}<={$max})");
    assert_true($storedCount <= $max, "concurrent_stored_le_max ({$storedCount}<={$max})");
    assert_true($unavailable === 0, "concurrent_no_unavailable ({$unavailable})");
    assert_true(($allowed + $limited) === $workers, 'concurrent_all_accounted');
    assert_true(count($inodes) === 1, 'same_key_single_shard_inode');

    echo "===== Different keys same shard =====\n";
    RateLimiter::useShardCount(1);
    $k1 = 'same_shard_a';
    $k2 = 'same_shard_b';
    assert_true(
        RateLimiter::shardLockPath($k1) === RateLimiter::shardLockPath($k2),
        'keys_share_single_shard_path'
    );
    $r1 = RateLimiter::attempt($k1, 10, 300);
    $r2 = RateLimiter::attempt($k2, 10, 300);
    assert_true(($r1['allowed'] ?? false) && ($r2['allowed'] ?? false), 'same_shard_both_allowed');
    assert_true(
        is_file($tempDir . '/' . hash('sha256', $k1) . '.json')
        && is_file($tempDir . '/' . hash('sha256', $k2) . '.json'),
        'same_shard_separate_json_files'
    );
    RateLimiter::useShardCount(null);

    echo "===== Capacity enforcement =====\n";
    RateLimiter::useMaxJsonFiles(2);
    // Clear JSON counters but leave shard locks.
    foreach (glob($tempDir . '/*.json') ?: [] as $f) {
        @unlink($f);
    }
    foreach (glob($tempDir . '/*.json.tmp') ?: [] as $f) {
        @unlink($f);
    }
    $c1 = RateLimiter::attempt('cap_key_1', 5, 300);
    $c2 = RateLimiter::attempt('cap_key_2', 5, 300);
    $c3 = RateLimiter::attempt('cap_key_3', 5, 300);
    assert_true(($c1['allowed'] ?? false) === true, 'cap_first_allowed');
    assert_true(($c2['allowed'] ?? false) === true, 'cap_second_allowed');
    assert_true(($c3['unavailable'] ?? false) === true, 'cap_third_unavailable');
    $existing = RateLimiter::attempt('cap_key_1', 5, 300);
    assert_true(($existing['allowed'] ?? false) === true, 'existing_key_works_at_capacity');
    $cap1 = json_decode((string) file_get_contents($tempDir . '/' . hash('sha256', 'cap_key_1') . '.json'), true);
    assert_true(is_array($cap1) && (int) ($cap1['count'] ?? 0) === 2, 'existing_key_count_incremented');
    RateLimiter::useMaxJsonFiles(null);

    echo "===== Normal attempt under writable dir =====\n";
    $ok = RateLimiter::attempt('ok_key_' . bin2hex(random_bytes(4)), 3, 60);
    assert_true(($ok['allowed'] ?? false) === true && empty($ok['unavailable']), 'writable_allowed');
} finally {
    cleanup_temp_dir($tempDir);
}

echo "===== HTTP 503 when rate-limit storage unwritable =====\n";
$rateDir = dirname(__DIR__) . '/storage/rate_limits';
$origMode = null;
$serverReachable = @file_get_contents($baseUrl . '/') !== false;

if (!$serverReachable) {
    echo "SKIP http_503_service_unavailable (server not reachable at {$baseUrl})\n";
} else {
    try {
        $origMode = substr(sprintf('%o', fileperms($rateDir)), -4);
        if (!chmod($rateDir, 0555)) {
            throw new RuntimeException('chmod 0555 failed');
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json\r\n",
                'content' => json_encode([
                    'email' => '503-test@example.com',
                    'password' => 'x',
                ], JSON_THROW_ON_ERROR),
                'ignore_errors' => true,
                'timeout' => 5,
            ],
        ]);
        $body = file_get_contents($baseUrl . '/api/v1/auth/token', false, $context);
        $statusLine = $http_response_header[0] ?? '';
        $headers = implode("\n", $http_response_header ?? []);
        $decoded = json_decode((string) $body, true);

        assert_true(str_contains($statusLine, '503'), 'http_503_status');
        assert_true(
            is_array($decoded) && ($decoded['error']['code'] ?? '') === 'service_unavailable',
            'http_503_code'
        );
        assert_true(
            (bool) preg_match('/^Retry-After:\s*60\b/mi', $headers),
            'http_503_retry_after'
        );
    } catch (Throwable $e) {
        echo 'FAIL http_503_exception: ' . $e->getMessage() . "\n";
        $failed++;
    } finally {
        if ($origMode !== null) {
            chmod($rateDir, (int) octdec($origMode));
        } else {
            chmod($rateDir, 0755);
        }
        clearstatcache(true, $rateDir);
        assert_true(is_writable($rateDir), 'http_503_perms_restored');
    }
}

echo $failed === 0 ? "\nALL PASS\n" : "\n{$failed} FAILED\n";
exit($failed === 0 ? 0 : 1);
