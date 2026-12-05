<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Core\RateLimiter;

$tempDir = project_root() . '/storage/rate_limits_test_' . bin2hex(random_bytes(8));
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

    echo "===== Same-key concurrent attempts =====\n";
    $key = 'concurrent_key_' . bin2hex(random_bytes(4));
    $max = 5;
    $workers = 20;
    $php = PHP_BINARY;
    $autoloadExport = var_export(project_root() . '/vendor/autoload.php', true);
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
    RateLimiter::useShardCount(null);

    echo "===== Capacity enforcement =====\n";
    RateLimiter::useMaxJsonFiles(2);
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
    RateLimiter::useMaxJsonFiles(null);

    echo "===== Soft-cap recreate race =====\n";
    // Fill to cap, then concurrently delete one JSON while many workers recreate/new keys.
    $cap = 3;
    RateLimiter::useMaxJsonFiles($cap);
    foreach (glob($tempDir . '/*.json') ?: [] as $f) {
        @unlink($f);
    }
    foreach (glob($tempDir . '/*.json.tmp') ?: [] as $f) {
        @unlink($f);
    }
    RateLimiter::attempt('soft_a', 50, 600);
    RateLimiter::attempt('soft_b', 50, 600);
    RateLimiter::attempt('soft_c', 50, 600);
    $victimPath = $tempDir . '/' . hash('sha256', 'soft_a') . '.json';
    assert_true(is_file($victimPath), 'soft_cap_victim_exists');

    $capExport = var_export($cap, true);
    $raceScript = <<<PHP
<?php
require {$autoloadExport};
use App\Core\RateLimiter;
RateLimiter::useDirectory({$dirExport});
RateLimiter::useMaxJsonFiles({$capExport});
\$victim = {$dirExport} . '/' . hash('sha256', 'soft_a') . '.json';
@unlink(\$victim);
\$key = 'race_key_' . bin2hex(random_bytes(4)) . '_' . getmypid();
\$r = RateLimiter::attempt(\$key, 50, 600);
echo json_encode(\$r);
PHP;
    $raceFile = $tempDir . '/race_worker.php';
    file_put_contents($raceFile, $raceScript);

    $raceWorkers = 16;
    $raceProcs = [];
    $racePipes = [];
    for ($i = 0; $i < $raceWorkers; $i++) {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $proc = proc_open([$php, $raceFile], $descriptors, $pipeSet);
        if (!is_resource($proc)) {
            continue;
        }
        fclose($pipeSet[0]);
        $raceProcs[] = $proc;
        $racePipes[] = $pipeSet;
    }
    foreach ($raceProcs as $index => $proc) {
        stream_get_contents($racePipes[$index][1]);
        fclose($racePipes[$index][1]);
        fclose($racePipes[$index][2]);
        proc_close($proc);
    }

    clearstatcache();
    $jsonCount = 0;
    foreach (glob($tempDir . '/*.json') ?: [] as $f) {
        if (!str_ends_with($f, '.json.tmp')) {
            $jsonCount++;
        }
    }
    assert_true(
        $jsonCount <= $cap,
        "soft_cap_recreate_json_le_cap ({$jsonCount}<={$cap})"
    );
    RateLimiter::useMaxJsonFiles(null);

    echo "===== Normal attempt under writable dir =====\n";
    $ok = RateLimiter::attempt('ok_key_' . bin2hex(random_bytes(4)), 3, 60);
    assert_true(($ok['allowed'] ?? false) === true && empty($ok['unavailable']), 'writable_allowed');

    echo "===== Env rate-limit directory gating =====\n";
    RateLimiter::useDirectory(null);
    $envDir = project_root() . '/storage/rate_limits_test_env_' . bin2hex(random_bytes(4));
    $prevAllow = getenv('CAREERTRACK_ALLOW_RATE_LIMIT_DIR');
    $prevDir = getenv('CAREERTRACK_RATE_LIMIT_DIR');

    putenv('CAREERTRACK_ALLOW_RATE_LIMIT_DIR');
    putenv('CAREERTRACK_RATE_LIMIT_DIR=' . $envDir);
    $ignored = RateLimiter::attempt('env_ignored_key', 3, 60);
    assert_true(($ignored['allowed'] ?? false) === true, 'env_dir_ignored_without_allow');
    assert_true(!is_dir($envDir), 'env_dir_not_created_without_allow');

    putenv('CAREERTRACK_ALLOW_RATE_LIMIT_DIR=1');
    putenv('CAREERTRACK_RATE_LIMIT_DIR=' . $envDir);
    $envOk = RateLimiter::attempt('env_allowed_key', 3, 60);
    assert_true(($envOk['allowed'] ?? false) === true, 'env_dir_used_with_allow');
    assert_true(
        is_file($envDir . '/' . hash('sha256', 'env_allowed_key') . '.json'),
        'env_dir_contains_counter_json'
    );

    if ($prevAllow === false || $prevAllow === '') {
        putenv('CAREERTRACK_ALLOW_RATE_LIMIT_DIR');
    } else {
        putenv('CAREERTRACK_ALLOW_RATE_LIMIT_DIR=' . $prevAllow);
    }
    if ($prevDir === false || $prevDir === '') {
        putenv('CAREERTRACK_RATE_LIMIT_DIR');
    } else {
        putenv('CAREERTRACK_RATE_LIMIT_DIR=' . $prevDir);
    }
    cleanup_temp_dir($envDir);
} finally {
    putenv('CAREERTRACK_ALLOW_RATE_LIMIT_DIR');
    putenv('CAREERTRACK_RATE_LIMIT_DIR');
    cleanup_temp_dir($tempDir);
}

$failed = test_failures();
echo $failed === 0 ? "\nALL PASS\n" : "\n{$failed} FAILED\n";
exit($failed === 0 ? 0 : 1);
