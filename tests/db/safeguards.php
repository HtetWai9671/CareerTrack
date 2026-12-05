<?php

declare(strict_types=1);

/**
 * Database allowlist / gate checks. Does not connect to MySQL for wrong-name cases.
 *
 * Run: php tests/db/safeguards.php
 * Full allowlist path: RUN_DB_TESTS=1 php tests/db/safeguards.php
 */

require dirname(__DIR__) . '/bootstrap.php';

use App\Core\Database;

echo "===== DB safeguards =====\n";

assert_true(PHP_SAPI === 'cli', 'running_under_cli');

$tmpDir = sys_get_temp_dir() . '/careertrack_db_safeguard_' . bin2hex(random_bytes(4));
mkdir($tmpDir, 0700);

$badConfig = $tmpDir . '/bad.php';
file_put_contents($badConfig, "<?php\nreturn ['database' => ["
    . "'host'=>'127.0.0.1','port'=>3306,'name'=>'careertrack',"
    . "'username'=>'x','password'=>'','charset'=>'utf8mb4']];\n");

$okConfig = $tmpDir . '/ok.php';
file_put_contents($okConfig, "<?php\nreturn ['database' => ["
    . "'host'=>'127.0.0.1','port'=>3306,'name'=>'careertrack_test',"
    . "'username'=>'x','password'=>'','charset'=>'utf8mb4']];\n");

$previousRunDbTests = getenv('RUN_DB_TESTS');

// Clear any leftover override / env from a prior suite in this process.
putenv('RUN_DB_TESTS');
Database::useConfigPath(null);

$threwWithoutEnv = false;
try {
    Database::useConfigPath($okConfig);
} catch (Throwable $e) {
    $threwWithoutEnv = true;
    assert_true(
        str_contains($e->getMessage(), 'RUN_DB_TESTS=1'),
        'override_without_env_mentions_run_db_tests'
    );
}
assert_true($threwWithoutEnv, 'override_without_env_throws');

Database::useConfigPath(null);
assert_true(true, 'clear_override_null_allowed_without_env');

putenv('RUN_DB_TESTS=1');

$threwCareertrack = false;
try {
    Database::useConfigPath($badConfig);
} catch (Throwable $e) {
    $threwCareertrack = true;
    assert_true(
        str_contains($e->getMessage(), 'careertrack_test'),
        'careertrack_rejection_mentions_allowlist'
    );
}
assert_true($threwCareertrack, 'careertrack_name_rejected_by_database');

try {
    Database::useConfigPath($okConfig);
    assert_true(Database::configuredName() === 'careertrack_test', 'allowlisted_name_ok');
} catch (Throwable $e) {
    echo 'FAIL ok_config_load: ' . $e->getMessage() . "\n";
    $GLOBALS['careertrack_test_failed']++;
}

$missingThrown = false;
try {
    Database::useConfigPath($tmpDir . '/does-not-exist.php');
} catch (Throwable) {
    $missingThrown = true;
}
assert_true($missingThrown, 'missing_config_path_throws');

Database::useConfigPath(null);

// Refuse probe must run without RUN_DB_TESTS even if the parent suite was
// started with RUN_DB_TESTS=1 (exec inherits the parent environment).
putenv('RUN_DB_TESTS');

// Without RUN_DB_TESTS, require_db_test_config must refuse (subprocess).
$php = PHP_BINARY;
$bootstrap = var_export(dirname(__DIR__) . '/bootstrap.php', true);
$probe = $tmpDir . '/refuse_probe.php';
file_put_contents($probe, "<?php\nrequire {$bootstrap};\nrequire_db_test_config();\necho \"REACHED\\n\";\n");
$cmd = escapeshellarg($php) . ' ' . escapeshellarg($probe);
exec($cmd . ' 2>&1', $out, $code);
assert_true($code === 2, 'require_db_test_config_refuses_without_env');
assert_true(!in_array('REACHED', $out, true), 'require_db_test_config_does_not_continue');

// Restore parent env so project_test_config_allowlisted can run when requested.
if ($previousRunDbTests === false || $previousRunDbTests === '') {
    putenv('RUN_DB_TESTS');
} else {
    putenv('RUN_DB_TESTS=' . $previousRunDbTests);
}

if (getenv('RUN_DB_TESTS') === '1') {
    echo "===== RUN_DB_TESTS allowlist path =====\n";
    $projectTest = project_root() . '/config/config.test.php';
    if (!is_file($projectTest)) {
        echo "SKIP project_config_test (config/config.test.php not present)\n";
    } else {
        try {
            require_db_test_config();
            assert_true(Database::configuredName() === 'careertrack_test', 'project_test_config_allowlisted');
            Database::useConfigPath(null);
        } catch (Throwable $e) {
            echo 'FAIL project_require: ' . $e->getMessage() . "\n";
            $GLOBALS['careertrack_test_failed']++;
        }
    }
} else {
    echo "SKIP project_config_test (set RUN_DB_TESTS=1 with config.test.php)\n";
}

foreach ([$badConfig, $okConfig, $probe] as $f) {
    @unlink($f);
}
@rmdir($tmpDir);

$failed = test_failures();
echo $failed === 0 ? "\nALL PASS\n" : "\n{$failed} FAILED\n";
exit($failed === 0 ? 0 : 1);
