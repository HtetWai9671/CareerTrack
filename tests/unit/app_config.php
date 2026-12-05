<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Core\AppConfig;

echo "===== AppConfig =====\n";

AppConfig::resetTestOverrides();

assert_true(PHP_SAPI === 'cli', 'running_under_cli');

$temp = sys_get_temp_dir() . '/careertrack_appconfig_' . bin2hex(random_bytes(4));
mkdir($temp, 0775, true);

$dbOnly = $temp . '/db_only.php';
file_put_contents($dbOnly, <<<'PHP'
<?php
return [
    'database' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'careertrack',
        'username' => 'u',
        'password' => '',
        'charset' => 'utf8mb4',
    ],
];
PHP);

$missingEnv = $temp . '/missing_env.php';
file_put_contents($missingEnv, <<<'PHP'
<?php
return [
    'app' => [
        'display_errors' => null,
        'log_path' => null,
    ],
    'database' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'careertrack',
        'username' => 'u',
        'password' => '',
        'charset' => 'utf8mb4',
    ],
];
PHP);

$invalidEnv = $temp . '/invalid_env.php';
file_put_contents($invalidEnv, <<<'PHP'
<?php
return [
    'app' => [
        'env' => 'prodution',
        'display_errors' => null,
        'log_path' => null,
    ],
    'database' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'careertrack',
        'username' => 'u',
        'password' => '',
        'charset' => 'utf8mb4',
    ],
];
PHP);

$testingEnv = $temp . '/testing_env.php';
file_put_contents($testingEnv, <<<'PHP'
<?php
return [
    'app' => [
        'env' => 'testing',
        'display_errors' => null,
        'log_path' => null,
    ],
    'database' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'careertrack',
        'username' => 'u',
        'password' => '',
        'charset' => 'utf8mb4',
    ],
];
PHP);

$prod = $temp . '/prod.php';
file_put_contents($prod, <<<'PHP'
<?php
return [
    'app' => [
        'env' => 'production',
        'display_errors' => null,
        'log_path' => null,
    ],
    'database' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'careertrack',
        'username' => 'u',
        'password' => '',
        'charset' => 'utf8mb4',
    ],
];
PHP);

$customLog = $temp . '/custom_log.php';
$customLogDir = $temp . '/mylogs';
file_put_contents($customLog, <<<PHP
<?php
return [
    'app' => [
        'env' => 'local',
        'display_errors' => false,
        'log_path' => '{$customLogDir}',
    ],
    'database' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'careertrack',
        'username' => 'u',
        'password' => '',
        'charset' => 'utf8mb4',
    ],
];
PHP);

$publicRoot = str_replace('\\', '/', project_root() . '/public');
$unsafePublicLog = $temp . '/unsafe_public_log.php';
$unsafeLogPath = $publicRoot . '/evil-logs';
file_put_contents($unsafePublicLog, <<<PHP
<?php
return [
    'app' => [
        'env' => 'local',
        'display_errors' => null,
        'log_path' => '{$unsafeLogPath}',
    ],
    'database' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'careertrack',
        'username' => 'u',
        'password' => '',
        'charset' => 'utf8mb4',
    ],
];
PHP);

$unsafeDotDot = $temp . '/unsafe_dotdot.php';
$dotDotPath = project_root() . '/storage/../public/sneaky-logs';
file_put_contents($unsafeDotDot, <<<PHP
<?php
return [
    'app' => [
        'env' => 'local',
        'display_errors' => null,
        'log_path' => '{$dotDotPath}',
    ],
    'database' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'careertrack',
        'username' => 'u',
        'password' => '',
        'charset' => 'utf8mb4',
    ],
];
PHP);

try {
    AppConfig::forceConfigPath($dbOnly);
    assert_true(AppConfig::env() === AppConfig::ENV_LOCAL, 'missing_app_defaults_to_local');
    assert_true(!AppConfig::isProduction(), 'missing_app_not_production');
    assert_true(AppConfig::shouldDisplayErrors(), 'missing_app_display_errors_on');

    AppConfig::forceConfigPath($missingEnv);
    AppConfig::clearCache();
    assert_true(AppConfig::env() === AppConfig::ENV_LOCAL, 'missing_env_key_defaults_to_local');

    AppConfig::forceConfigPath($invalidEnv);
    AppConfig::clearCache();
    assert_true(AppConfig::env() === AppConfig::ENV_LOCAL, 'invalid_env_falls_back_to_local');
    assert_true(AppConfig::shouldDisplayErrors(), 'invalid_env_display_errors_on');

    AppConfig::forceConfigPath($testingEnv);
    AppConfig::clearCache();
    assert_true(AppConfig::env() === AppConfig::ENV_TESTING, 'testing_env');
    assert_true(!AppConfig::isProduction(), 'testing_not_production');
    assert_true(AppConfig::shouldDisplayErrors(), 'testing_display_errors_on');

    $defaultLog = AppConfig::logDirectory();
    assert_true(
        str_ends_with(str_replace('\\', '/', $defaultLog), '/storage/logs'),
        'default_log_under_storage_logs'
    );
    $logNorm = str_replace('\\', '/', $defaultLog);
    assert_true(!str_starts_with($logNorm, $publicRoot), 'default_log_not_under_public');

    AppConfig::forceConfigPath($prod);
    AppConfig::clearCache();
    assert_true(AppConfig::env() === AppConfig::ENV_PRODUCTION, 'explicit_production_env');
    assert_true(AppConfig::isProduction(), 'is_production_true');
    assert_true(!AppConfig::shouldDisplayErrors(), 'production_display_errors_off');

    AppConfig::forceEnv(AppConfig::ENV_LOCAL);
    assert_true(AppConfig::env() === AppConfig::ENV_LOCAL, 'force_env_overrides_file');
    assert_true(AppConfig::shouldDisplayErrors(), 'force_local_display_on');

    AppConfig::forceEnv(null);
    AppConfig::forceConfigPath($customLog);
    AppConfig::clearCache();
    $resolvedCustom = AppConfig::logDirectory();
    assert_true(
        str_replace('\\', '/', $resolvedCustom) === str_replace('\\', '/', $customLogDir)
        || str_ends_with(str_replace('\\', '/', $resolvedCustom), '/mylogs'),
        'custom_log_path'
    );
    assert_true(!AppConfig::shouldDisplayErrors(), 'display_errors_false_override');

    AppConfig::forceLogDirectory($temp . '/forced_logs');
    $forced = AppConfig::logDirectory();
    assert_true(
        str_contains(str_replace('\\', '/', $forced), '/forced_logs'),
        'force_log_directory'
    );

    AppConfig::forceLogDirectory(null);
    AppConfig::forceConfigPath($unsafePublicLog);
    AppConfig::clearCache();
    $unsafeThrew = false;
    try {
        AppConfig::logDirectory();
    } catch (RuntimeException $e) {
        $unsafeThrew = str_contains($e->getMessage(), 'public web root');
    }
    assert_true($unsafeThrew, 'log_path_under_public_rejected');

    AppConfig::forceConfigPath($unsafeDotDot);
    AppConfig::clearCache();
    $dotDotThrew = false;
    try {
        AppConfig::logDirectory();
    } catch (RuntimeException $e) {
        $dotDotThrew = str_contains($e->getMessage(), 'public web root');
    }
    assert_true($dotDotThrew, 'log_path_dotdot_into_public_rejected');

    $forcePublicThrew = false;
    try {
        AppConfig::forceLogDirectory($publicRoot . '/hack-logs');
    } catch (RuntimeException $e) {
        $forcePublicThrew = str_contains($e->getMessage(), 'public web root');
    }
    assert_true($forcePublicThrew, 'force_log_directory_under_public_rejected');

    AppConfig::simulateNonCliForTests(true);
    $denied = false;
    try {
        AppConfig::forceEnv(AppConfig::ENV_LOCAL);
    } catch (RuntimeException $e) {
        $denied = str_contains($e->getMessage(), 'CLI test execution');
    }
    assert_true($denied, 'force_env_rejected_when_non_cli_simulated');

    $deniedPath = false;
    try {
        AppConfig::forceConfigPath($dbOnly);
    } catch (RuntimeException $e) {
        $deniedPath = str_contains($e->getMessage(), 'CLI test execution');
    }
    assert_true($deniedPath, 'force_config_path_rejected_when_non_cli_simulated');

    $deniedLog = false;
    try {
        AppConfig::forceLogDirectory($temp . '/again');
    } catch (RuntimeException $e) {
        $deniedLog = str_contains($e->getMessage(), 'CLI test execution');
    }
    assert_true($deniedLog, 'force_log_directory_rejected_when_non_cli_simulated');

    AppConfig::simulateNonCliForTests(false);
    AppConfig::forceEnv(null);
    assert_true(true, 'force_null_clear_allowed');
} finally {
    AppConfig::resetTestOverrides();
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($temp, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $file) {
        $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
    }
    @rmdir($temp);
}

$failed = test_failures();
echo $failed === 0 ? "\nALL PASS\n" : "\n{$failed} FAILED\n";
exit($failed === 0 ? 0 : 1);
