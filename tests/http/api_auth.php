<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

$baseUrl = rtrim((string) (getenv('BASE_URL') ?: ''), '/');
if ($baseUrl === '') {
    echo "SKIP api_auth (set BASE_URL)\n";
    exit(0);
}

if (@file_get_contents($baseUrl . '/') === false) {
    echo "SKIP api_auth (server not reachable at {$baseUrl})\n";
    exit(0);
}

echo "===== HTTP API auth =====\n";

$missing = http_request('POST', $baseUrl . '/api/v1/auth/token', '{}', [
    'Content-Type' => 'application/json',
]);
assert_true($missing['status'] === 422, 'token_missing_fields_422');

$badJson = http_request('POST', $baseUrl . '/api/v1/auth/token', '{', [
    'Content-Type' => 'application/json',
]);
assert_true(in_array($badJson['status'], [400, 422], true), 'token_bad_json_4xx');

$invalid = http_request(
    'POST',
    $baseUrl . '/api/v1/auth/token',
    json_encode(['email' => 'nobody-step16@example.com', 'password' => 'wrong-password'], JSON_THROW_ON_ERROR),
    ['Content-Type' => 'application/json'],
);
assert_true($invalid['status'] === 401, 'token_invalid_credentials_401');
$decoded = json_decode($invalid['body'], true);
assert_true(
    is_array($decoded) && ($decoded['error']['code'] ?? '') === 'invalid_credentials',
    'token_invalid_credentials_code'
);

$unauth = http_request('GET', $baseUrl . '/api/v1/applications', null, [
    'Accept' => 'application/json',
]);
assert_true($unauth['status'] === 401, 'applications_without_token_401');

$setCookie = false;
foreach ($unauth['header_lines'] as $line) {
    if (stripos($line, 'Set-Cookie:') === 0 && stripos($line, 'careertrack_session') !== false) {
        $setCookie = true;
        break;
    }
}
assert_true(!$setCookie, 'api_does_not_set_session_cookie');

if (getenv('RUN_FS_HARDENING') === '1') {
    echo "===== HTTP 503 rate-limit storage =====\n";
    $rateDir = project_root() . '/storage/rate_limits';
    $origMode = null;
    try {
        $origMode = substr(sprintf('%o', fileperms($rateDir)), -4);
        if (!chmod($rateDir, 0555)) {
            throw new RuntimeException('chmod 0555 failed');
        }
        $resp = http_request(
            'POST',
            $baseUrl . '/api/v1/auth/token',
            json_encode(['email' => '503-test@example.com', 'password' => 'x'], JSON_THROW_ON_ERROR),
            ['Content-Type' => 'application/json'],
        );
        assert_true($resp['status'] === 503, 'http_503_status');
        assert_true(
            (bool) preg_match('/^Retry-After:\s*60\b/mi', $resp['headers']),
            'http_503_retry_after'
        );
        $body = json_decode($resp['body'], true);
        assert_true(
            is_array($body) && ($body['error']['code'] ?? '') === 'service_unavailable',
            'http_503_code'
        );
    } catch (Throwable $e) {
        echo 'FAIL http_503_exception: ' . $e->getMessage() . "\n";
        $GLOBALS['careertrack_test_failed']++;
    } finally {
        if ($origMode !== null) {
            chmod($rateDir, (int) octdec($origMode));
        } else {
            chmod($rateDir, 0755);
        }
        clearstatcache(true, $rateDir);
        assert_true(is_writable($rateDir), 'http_503_perms_restored');
    }
} else {
    echo "SKIP http_503 (set RUN_FS_HARDENING=1)\n";
}

$failed = test_failures();
echo $failed === 0 ? "\nALL PASS\n" : "\n{$failed} FAILED\n";
exit($failed === 0 ? 0 : 1);
