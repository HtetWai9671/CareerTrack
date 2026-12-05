<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Core\AppConfig;
use App\Core\ErrorHandler;

echo "===== ErrorHandler =====\n";

AppConfig::resetTestOverrides();
ErrorHandler::unregister();

$temp = sys_get_temp_dir() . '/careertrack_errhandler_' . bin2hex(random_bytes(4));
mkdir($temp, 0775, true);
$logDir = $temp . '/logs';
mkdir($logDir, 0775, true);

try {
    AppConfig::forceEnv(AppConfig::ENV_PRODUCTION);
    AppConfig::forceLogDirectory($logDir);

    $web = ErrorHandler::buildClientErrorPayload('/dashboard');
    assert_true($web['status'] === 500, 'web_status_500');
    assert_true(
        str_contains($web['headers']['Content-Type'] ?? '', 'text/html'),
        'web_content_type_html'
    );
    assert_true(str_contains($web['body'], 'Something went wrong'), 'web_generic_message');
    assert_true(!str_contains($web['body'], 'password='), 'web_no_password');
    assert_true(!str_contains($web['body'], 'Stack trace'), 'web_no_stack_label');

    $api = ErrorHandler::buildClientErrorPayload('/api/v1/applications');
    assert_true($api['status'] === 500, 'api_status_500');
    assert_true(
        str_contains($api['headers']['Content-Type'] ?? '', 'application/json'),
        'api_content_type_json'
    );
    $decoded = json_decode($api['body'], true);
    assert_true(is_array($decoded), 'api_json_decodes');
    assert_true(($decoded['error']['code'] ?? '') === 'server_error', 'api_error_code');
    assert_true(
        ($decoded['error']['message'] ?? '') === 'Something went wrong. Please try again later.',
        'api_generic_message'
    );
    assert_true(!str_contains($api['body'], 'secret-password'), 'api_no_secret');

    ErrorHandler::logThrowable(new RuntimeException('fail password=secret-password here'));
    $logs = glob($logDir . '/app-*.log') ?: [];
    assert_true($logs !== [], 'log_file_created');
    $logText = (string) file_get_contents($logs[0]);
    assert_true(str_contains($logText, 'RuntimeException'), 'log_has_exception_class');
    assert_true(str_contains($logText, '[redacted]'), 'log_scrubs_password');
    assert_true(!str_contains($logText, 'secret-password'), 'log_no_raw_password');

    $publicDir = str_replace('\\', '/', project_root() . '/public');
    $logNorm = str_replace('\\', '/', $logDir);
    assert_true(!str_starts_with($logNorm, $publicDir), 'test_log_dir_not_under_public');

    AppConfig::forceEnv(AppConfig::ENV_LOCAL);
    $localWeb = ErrorHandler::buildClientErrorPayload('/login');
    assert_true(str_contains($localWeb['body'], 'Something went wrong'), 'local_also_generic_body');

    // --- Secret scrubbing patterns ---
    $scrubCases = [
        'password=hunter2' => 'hunter2',
        'pwd: hunter2' => 'hunter2',
        'token=abc.def.ghi' => 'abc.def.ghi',
        'access_token=at-secret' => 'at-secret',
        'refresh_token=rt-secret' => 'rt-secret',
        'secret=top-secret' => 'top-secret',
        'client_secret=cs-secret' => 'cs-secret',
        'Authorization: Bearer eyJhbGciOi.jwt' => 'eyJhbGciOi.jwt',
        'Bearer eyJhbGciOi.jwt' => 'eyJhbGciOi.jwt',
        'mysql://user:dbpass@127.0.0.1/careertrack' => 'dbpass',
        'mysql:host=127.0.0.1;dbname=x?password=dsn-secret' => 'dsn-secret',
    ];
    foreach ($scrubCases as $input => $secret) {
        $scrubbed = ErrorHandler::scrubSecretsForTests($input);
        assert_true(str_contains($scrubbed, '[redacted]'), 'scrub_redacts_' . md5($input));
        assert_true(!str_contains($scrubbed, $secret), 'scrub_hides_' . md5($secret));
    }

    // --- Non-fatal vs serious error policy ---
    @unlink($logs[0]);
    $warningThrew = false;
    try {
        ErrorHandler::handleError(E_WARNING, 'benign warning password=warn-secret', __FILE__, __LINE__);
    } catch (Throwable) {
        $warningThrew = true;
    }
    assert_true(!$warningThrew, 'warning_does_not_throw');

    $noticeThrew = false;
    try {
        ErrorHandler::handleError(E_NOTICE, 'benign notice', __FILE__, __LINE__);
    } catch (Throwable) {
        $noticeThrew = true;
    }
    assert_true(!$noticeThrew, 'notice_does_not_throw');

    $deprecatedThrew = false;
    try {
        ErrorHandler::handleError(E_DEPRECATED, 'benign deprecated', __FILE__, __LINE__);
    } catch (Throwable) {
        $deprecatedThrew = true;
    }
    assert_true(!$deprecatedThrew, 'deprecated_does_not_throw');

    $userWarningThrew = false;
    try {
        ErrorHandler::handleError(E_USER_WARNING, 'benign user warning', __FILE__, __LINE__);
    } catch (Throwable) {
        $userWarningThrew = true;
    }
    assert_true(!$userWarningThrew, 'user_warning_does_not_throw');

    $afterNonFatal = glob($logDir . '/app-*.log') ?: [];
    assert_true($afterNonFatal !== [], 'non_fatal_errors_are_logged');
    $nonFatalLog = (string) file_get_contents($afterNonFatal[0]);
    assert_true(str_contains($nonFatalLog, 'Warning'), 'log_has_warning_label');
    assert_true(str_contains($nonFatalLog, '[redacted]'), 'non_fatal_log_scrubs_secrets');
    assert_true(!str_contains($nonFatalLog, 'warn-secret'), 'non_fatal_log_no_raw_secret');

    $userErrorThrew = false;
    try {
        ErrorHandler::handleError(E_USER_ERROR, 'serious user error', __FILE__, __LINE__);
    } catch (ErrorException $e) {
        $userErrorThrew = $e->getSeverity() === E_USER_ERROR;
    }
    assert_true($userErrorThrew, 'user_error_throws_error_exception');

    $recoverableThrew = false;
    try {
        ErrorHandler::handleError(E_RECOVERABLE_ERROR, 'recoverable', __FILE__, __LINE__);
    } catch (ErrorException $e) {
        $recoverableThrew = $e->getSeverity() === E_RECOVERABLE_ERROR;
    }
    assert_true($recoverableThrew, 'recoverable_error_throws_error_exception');

    // --- Registration idempotency ---
    ErrorHandler::unregister();
    assert_true(!ErrorHandler::isRegistered(), 'unregistered_clears_flag');
    ErrorHandler::register();
    assert_true(ErrorHandler::isRegistered(), 'registered_after_first');
    ErrorHandler::register();
    assert_true(ErrorHandler::isRegistered(), 'register_idempotent');
    ErrorHandler::unregister();
    assert_true(!ErrorHandler::isRegistered(), 'unregistered_again');

    // --- Unwritable log directory (path is a file, not a dir) ---
    $notADir = $temp . '/not-a-dir';
    file_put_contents($notADir, 'x');
    AppConfig::forceLogDirectory($temp . '/fresh-logs');
    // First ensure writable path works, then point at non-dir via direct writeLog behavior:
    // force a directory that exists but is not writable.
    $locked = $temp . '/locked-logs';
    mkdir($locked, 0775, true);
    chmod($locked, 0555);
    AppConfig::forceLogDirectory($locked);
    $before = glob($locked . '/app-*.log') ?: [];
    ErrorHandler::logThrowable(new RuntimeException('should-not-crash'));
    $after = glob($locked . '/app-*.log') ?: [];
    assert_true(count($after) === count($before), 'unwritable_log_dir_skips_write');
    chmod($locked, 0775);

    // Non-directory path: resolve to a file path that fails is_dir
    AppConfig::forceLogDirectory($notADir);
    // forceLogDirectory normalizes; file path is outside public so accepted.
    // writeLog should no-op without throwing.
    $noThrow = true;
    try {
        ErrorHandler::logThrowable(new RuntimeException('file-as-log-dir'));
    } catch (Throwable) {
        $noThrow = false;
    }
    assert_true($noThrow, 'non_dir_log_path_does_not_throw');

    // --- headers_sent / canSendClientError (CLI: headers_sent is typically false) ---
    assert_true(ErrorHandler::canSendClientError() === !headers_sent(), 'can_send_tracks_headers_sent');
} finally {
    ErrorHandler::unregister();
    AppConfig::resetTestOverrides();
    if (is_dir($temp . '/locked-logs')) {
        @chmod($temp . '/locked-logs', 0775);
    }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($temp, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $file) {
        if ($file->isDir()) {
            @chmod($file->getPathname(), 0775);
            @rmdir($file->getPathname());
        } else {
            @unlink($file->getPathname());
        }
    }
    @rmdir($temp);
}

$failed = test_failures();
echo $failed === 0 ? "\nALL PASS\n" : "\n{$failed} FAILED\n";
exit($failed === 0 ? 0 : 1);
