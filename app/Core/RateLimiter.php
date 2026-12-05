<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Fixed-window rate limiter backed by locked files under storage/.
 *
 * Fail-closed: storage/lock/write failures report unavailable.
 *
 * Mutual exclusion uses a fixed set of permanent shard lock files
 * (shard-000.lock … shard-255.lock). Keys map deterministically to a shard.
 * Shard locks and .storage.lock are never unlinked.
 *
 * New JSON counter files are admitted under .storage.lock with lock order
 * global → shard, holding both until the new JSON is written. Existing keys
 * update under their shard lock only and keep working at JSON capacity.
 *
 * Counter updates write a full payload to *.json.tmp then rename over *.json.
 * Soft cap: MAX_JSON_FILES (10_000) JSON counter files. A new JSON file is
 * never created without holding both .storage.lock and the shard lock.
 */
final class RateLimiter
{
    private const MAX_JSON_FILES = 10000;

    private const SHARD_COUNT = 256;

    private const STORAGE_LOCK = '.storage.lock';

    private const CLEANUP_STAMP = '.cleanup_stamp';

    private const CLEANUP_INTERVAL_SECONDS = 60;

    private static ?string $directoryOverride = null;

    private static ?int $maxJsonFilesOverride = null;

    private static ?int $shardCountOverride = null;

    private function __construct()
    {
    }

    /**
     * Override storage directory (tests). Pass null to restore the default.
     */
    public static function useDirectory(?string $dir): void
    {
        self::$directoryOverride = $dir;
    }

    /**
     * Override JSON file cap (tests). Pass null to restore the default.
     */
    public static function useMaxJsonFiles(?int $max): void
    {
        self::$maxJsonFilesOverride = $max;
    }

    /**
     * Override shard count (tests). Pass null to restore the default.
     */
    public static function useShardCount(?int $count): void
    {
        self::$shardCountOverride = $count;
    }

    /**
     * Absolute path of the permanent shard lock for $key (tests / diagnostics).
     */
    public static function shardLockPath(string $key): string
    {
        return self::directory() . '/' . self::shardFileName(self::shardIndex($key));
    }

    /**
     * Record one attempt.
     *
     * @return array{allowed: bool, retry_after: int, unavailable: bool}
     */
    public static function attempt(string $key, int $maxAttempts, int $windowSeconds): array
    {
        $maxAttempts = max(1, $maxAttempts);
        $windowSeconds = max(1, $windowSeconds);

        try {
            $dir = self::directory();
        } catch (\Throwable) {
            return self::unavailable();
        }

        self::maybeCleanup($dir);

        $safeKey = hash('sha256', $key);
        $jsonPath = $dir . '/' . $safeKey . '.json';
        $tmpPath = $dir . '/' . $safeKey . '.json.tmp';
        $shardIndex = self::shardIndex($key);

        $globalHandle = null;
        $globalLocked = false;
        $shardHandle = null;
        $shardLocked = false;

        try {
            // Existing keys: shard lock only. Missing keys: global → shard.
            // After shard lock, re-check: if JSON vanished without global held,
            // release shard and re-admit under global + shard (soft-cap race fix).
            for ($admitAttempt = 0; $admitAttempt < 2; $admitAttempt++) {
                $needsAdmission = !is_file($jsonPath);

                if ($needsAdmission && !$globalLocked) {
                    $globalHandle = self::openLock($dir . '/' . self::STORAGE_LOCK);
                    if ($globalHandle === null) {
                        return self::unavailable();
                    }
                    if (!flock($globalHandle, LOCK_EX)) {
                        return self::unavailable();
                    }
                    $globalLocked = true;

                    self::cleanupExpired($dir, true);

                    // Another request may have created the JSON during cleanup wait.
                    if (!is_file($jsonPath) && self::jsonFileCount($dir) >= self::maxJsonFiles()) {
                        return self::unavailable();
                    }
                }

                if (!$shardLocked) {
                    $shardHandle = self::openLock($dir . '/' . self::shardFileName($shardIndex));
                    if ($shardHandle === null) {
                        return self::unavailable();
                    }
                    if (!flock($shardHandle, LOCK_EX)) {
                        return self::unavailable();
                    }
                    $shardLocked = true;
                }

                // Soft-cap race: unlocked peek saw a file that was deleted before
                // we took the shard lock. Never create JSON without global.
                if (!is_file($jsonPath) && !$globalLocked) {
                    flock($shardHandle, LOCK_UN);
                    fclose($shardHandle);
                    $shardHandle = null;
                    $shardLocked = false;
                    continue;
                }

                break;
            }

            if (!$shardLocked) {
                return self::unavailable();
            }

            if (is_file($tmpPath) || is_dir($tmpPath) || is_link($tmpPath)) {
                self::removePath($tmpPath);
            }

            $now = time();
            $count = 0;
            $resetAt = $now + $windowSeconds;
            self::applyStoredState($jsonPath, $now, $count, $resetAt);

            $creating = !is_file($jsonPath);

            // Brand-new counter must hold global admission and stay under cap.
            if ($creating) {
                if (!$globalLocked) {
                    return self::unavailable();
                }
                if (self::jsonFileCount($dir) >= self::maxJsonFiles()) {
                    return self::unavailable();
                }
            }

            if ($count >= $maxAttempts) {
                return [
                    'allowed' => false,
                    'retry_after' => max(1, $resetAt - $now),
                    'unavailable' => false,
                ];
            }

            $count++;
            $payload = json_encode(
                ['count' => $count, 'reset_at' => $resetAt],
                JSON_THROW_ON_ERROR
            );

            if (!self::writeAtomicJson($tmpPath, $jsonPath, $payload)) {
                return self::unavailable();
            }

            return [
                'allowed' => true,
                'retry_after' => 0,
                'unavailable' => false,
            ];
        } catch (\Throwable) {
            return self::unavailable();
        } finally {
            // Release shard before global (reverse of acquisition order).
            if ($shardLocked && $shardHandle !== null) {
                flock($shardHandle, LOCK_UN);
            }
            if (is_resource($shardHandle)) {
                fclose($shardHandle);
            }
            if ($globalLocked && $globalHandle !== null) {
                flock($globalHandle, LOCK_UN);
            }
            if (is_resource($globalHandle)) {
                fclose($globalHandle);
            }
        }
    }

    /**
     * Delete expired or corrupt rate-limit JSON files and stale .tmp files.
     *
     * Acquires .storage.lock first unless the caller already holds it, then
     * each needed shard lock (global → shard). Lock files are never unlinked.
     *
     * @return int Number of JSON files removed
     */
    public static function cleanupExpired(?string $dir = null, bool $holdingGlobal = false): int
    {
        try {
            $dir ??= self::directory();
        } catch (\Throwable) {
            return 0;
        }

        if (!is_dir($dir)) {
            return 0;
        }

        $globalHandle = null;
        $globalLocked = false;

        try {
            if (!$holdingGlobal) {
                $globalHandle = self::openLock($dir . '/' . self::STORAGE_LOCK);
                if ($globalHandle === null) {
                    return 0;
                }
                if (!flock($globalHandle, LOCK_EX)) {
                    return 0;
                }
                $globalLocked = true;
            }

            return self::cleanupExpiredUnderGlobal($dir);
        } catch (\Throwable) {
            return 0;
        } finally {
            if ($globalLocked && $globalHandle !== null) {
                flock($globalHandle, LOCK_UN);
            }
            if (is_resource($globalHandle)) {
                fclose($globalHandle);
            }
        }
    }

    private static function cleanupExpiredUnderGlobal(string $dir): int
    {
        $removed = 0;
        $now = time();
        $entries = @scandir($dir);

        if (!is_array($entries)) {
            return 0;
        }

        /** @var array<string, true> $safeKeys */
        $safeKeys = [];

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            if (str_ends_with($entry, '.json.tmp')) {
                $base = substr($entry, 0, -strlen('.json.tmp'));
                if (preg_match('/^[a-f0-9]{64}$/', $base) === 1) {
                    $safeKeys[$base] = true;
                }
                continue;
            }

            if (str_ends_with($entry, '.json')) {
                $base = substr($entry, 0, -strlen('.json'));
                if (preg_match('/^[a-f0-9]{64}$/', $base) === 1) {
                    $safeKeys[$base] = true;
                }
            }
        }

        /** @var array<int, list<string>> $byShard */
        $byShard = [];
        foreach (array_keys($safeKeys) as $safeKey) {
            $byShard[self::shardIndexFromSafeKey($safeKey)][] = $safeKey;
        }

        foreach ($byShard as $shardIndex => $keys) {
            $shardHandle = self::openLock($dir . '/' . self::shardFileName($shardIndex));
            if ($shardHandle === null) {
                continue;
            }

            $shardLocked = false;

            try {
                if (!flock($shardHandle, LOCK_EX | LOCK_NB)) {
                    continue;
                }
                $shardLocked = true;

                foreach ($keys as $safeKey) {
                    $jsonPath = $dir . '/' . $safeKey . '.json';
                    $tmpPath = $dir . '/' . $safeKey . '.json.tmp';

                    if (is_file($tmpPath) || is_dir($tmpPath) || is_link($tmpPath)) {
                        self::removePath($tmpPath);
                    }

                    if (!is_file($jsonPath)) {
                        continue;
                    }

                    $raw = @file_get_contents($jsonPath);
                    $expired = true;

                    if (is_string($raw) && $raw !== '') {
                        $decoded = json_decode($raw, true);
                        if (is_array($decoded) && isset($decoded['reset_at'])) {
                            $expired = (int) $decoded['reset_at'] <= $now;
                        }
                    }

                    if ($expired && @unlink($jsonPath)) {
                        $removed++;
                    }
                }
            } catch (\Throwable) {
                // Skip this shard.
            } finally {
                if ($shardLocked) {
                    flock($shardHandle, LOCK_UN);
                }
                fclose($shardHandle);
            }
        }

        return $removed;
    }

    private static function writeAtomicJson(string $tmpPath, string $jsonPath, string $payload): bool
    {
        $tmp = @fopen($tmpPath, 'wb');
        if ($tmp === false) {
            return false;
        }

        $ok = false;

        try {
            @chmod($tmpPath, 0600);

            $length = strlen($payload);
            $offset = 0;

            while ($offset < $length) {
                $written = fwrite($tmp, substr($payload, $offset));
                if ($written === false || $written === 0) {
                    return false;
                }
                $offset += $written;
            }

            if (fflush($tmp) === false) {
                return false;
            }

            if (!fclose($tmp)) {
                $tmp = null;

                return false;
            }
            $tmp = null;

            if (!@rename($tmpPath, $jsonPath)) {
                return false;
            }

            @chmod($jsonPath, 0600);
            $ok = true;

            return true;
        } catch (\Throwable) {
            return false;
        } finally {
            if (is_resource($tmp)) {
                fclose($tmp);
            }
            if (!$ok) {
                self::removePath($tmpPath);
            }
        }
    }

    /**
     * @param-out int $count
     * @param-out int $resetAt
     */
    private static function applyStoredState(
        string $jsonPath,
        int $now,
        int &$count,
        int &$resetAt,
    ): void {
        if (!is_file($jsonPath)) {
            return;
        }

        $raw = @file_get_contents($jsonPath);
        if (!is_string($raw) || $raw === '') {
            return;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return;
        }

        $storedReset = isset($decoded['reset_at']) ? (int) $decoded['reset_at'] : 0;
        $storedCount = isset($decoded['count']) ? (int) $decoded['count'] : 0;
        if ($storedReset > $now) {
            $resetAt = $storedReset;
            $count = max(0, $storedCount);
        }
    }

    private static function removePath(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            @unlink($path);

            return;
        }

        if (is_dir($path)) {
            @rmdir($path);
        }
    }

    /**
     * @return resource|null
     */
    private static function openLock(string $path)
    {
        $handle = @fopen($path, 'c+');
        if ($handle === false) {
            return null;
        }

        @chmod($path, 0600);

        return $handle;
    }

    private static function shardIndex(string $key): int
    {
        $hash = hash('sha256', $key, true);
        $unsigned = unpack('N', substr($hash, 0, 4));
        $value = is_array($unsigned) ? (int) $unsigned[1] : 0;

        return $value % self::shardCount();
    }

    private static function shardIndexFromSafeKey(string $safeKey): int
    {
        $bin = @hex2bin($safeKey);
        if (!is_string($bin) || strlen($bin) < 4) {
            return 0;
        }

        $unsigned = unpack('N', substr($bin, 0, 4));
        $value = is_array($unsigned) ? (int) $unsigned[1] : 0;

        return $value % self::shardCount();
    }

    private static function shardFileName(int $index): string
    {
        return sprintf('shard-%03d.lock', $index);
    }

    private static function shardCount(): int
    {
        return max(1, self::$shardCountOverride ?? self::SHARD_COUNT);
    }

    private static function maxJsonFiles(): int
    {
        return max(1, self::$maxJsonFilesOverride ?? self::MAX_JSON_FILES);
    }

    /**
     * @return array{allowed: bool, retry_after: int, unavailable: bool}
     */
    private static function unavailable(): array
    {
        return [
            'allowed' => false,
            'retry_after' => 0,
            'unavailable' => true,
        ];
    }

    private static function maybeCleanup(string $dir): void
    {
        $stampPath = $dir . '/' . self::CLEANUP_STAMP;
        $dueByTime = true;

        if (is_file($stampPath)) {
            $mtime = @filemtime($stampPath);
            if (is_int($mtime) && (time() - $mtime) < self::CLEANUP_INTERVAL_SECONDS) {
                $dueByTime = false;
            }
        }

        $dueByChance = random_int(1, 100) === 1;

        if (!$dueByTime && !$dueByChance) {
            return;
        }

        @touch($stampPath);
        self::cleanupExpired($dir, false);
    }

    private static function jsonFileCount(string $dir): int
    {
        $entries = @scandir($dir);
        if (!is_array($entries)) {
            return self::maxJsonFiles();
        }

        $count = 0;
        foreach ($entries as $entry) {
            if (
                str_ends_with($entry, '.json')
                && !str_ends_with($entry, '.json.tmp')
                && is_file($dir . '/' . $entry)
            ) {
                $count++;
            }
        }

        return $count;
    }

    private static function directory(): string
    {
        $dir = self::$directoryOverride;

        if ($dir === null) {
            $allowEnvDir = getenv('CAREERTRACK_ALLOW_RATE_LIMIT_DIR') === '1';
            $envDir = getenv('CAREERTRACK_RATE_LIMIT_DIR');
            if (
                $allowEnvDir
                && is_string($envDir)
                && $envDir !== ''
            ) {
                $dir = $envDir;
            } else {
                $dir = dirname(__DIR__, 2) . '/storage/rate_limits';
            }
        }

        if (!is_dir($dir)) {
            if (!@mkdir($dir, 0775, true) && !is_dir($dir)) {
                throw new \RuntimeException('Rate limit storage is unavailable.');
            }
        }

        if (!is_writable($dir)) {
            throw new \RuntimeException('Rate limit storage is not writable.');
        }

        return $dir;
    }
}
