<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

$baseUrl = rtrim((string) (getenv('BASE_URL') ?: ''), '/');
$email = (string) (getenv('API_TEST_EMAIL') ?: '');
$password = (string) (getenv('API_TEST_PASSWORD') ?: '');

if ($baseUrl === '' || $email === '' || $password === '') {
    echo "SKIP api_applications (set BASE_URL, API_TEST_EMAIL, API_TEST_PASSWORD)\n";
    exit(0);
}

if (@file_get_contents($baseUrl . '/') === false) {
    echo "SKIP api_applications (server not reachable)\n";
    exit(0);
}

echo "===== HTTP API applications =====\n";

$tokenResp = http_request(
    'POST',
    $baseUrl . '/api/v1/auth/token',
    json_encode(['email' => $email, 'password' => $password], JSON_THROW_ON_ERROR),
    ['Content-Type' => 'application/json'],
);

if ($tokenResp['status'] !== 201) {
    echo "SKIP api_applications (could not issue token; status {$tokenResp['status']})\n";
    exit(0);
}

$payload = json_decode($tokenResp['body'], true);
$token = is_array($payload) ? (string) ($payload['data']['token'] ?? '') : '';
assert_true($token !== '', 'token_issued');

$auth = ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json', 'Content-Type' => 'application/json'];

$list = http_request('GET', $baseUrl . '/api/v1/applications', null, $auth);
assert_true($list['status'] === 200, 'list_applications_200');

$createBody = json_encode([
    'company_name' => 'Step16 Co',
    'job_title' => 'QA Engineer',
    'status' => 'saved',
], JSON_THROW_ON_ERROR);
$create = http_request('POST', $baseUrl . '/api/v1/applications', $createBody, $auth);
assert_true($create['status'] === 201, 'create_application_201');
$created = json_decode($create['body'], true);
$id = is_array($created) ? (int) ($created['data']['id'] ?? 0) : 0;
assert_true($id > 0, 'create_returns_id');

$show = http_request('GET', $baseUrl . '/api/v1/applications/' . $id, null, $auth);
assert_true($show['status'] === 200, 'show_application_200');
$shown = json_decode($show['body'], true);
assert_true(
    is_array($shown) && !array_key_exists('user_id', $shown['data'] ?? []),
    'show_omits_user_id'
);

$patch = http_request(
    'PATCH',
    $baseUrl . '/api/v1/applications/' . $id,
    json_encode(['status' => 'applied'], JSON_THROW_ON_ERROR),
    $auth,
);
assert_true($patch['status'] === 200, 'patch_application_200');

$idor = http_request('GET', $baseUrl . '/api/v1/applications/999999999', null, $auth);
assert_true($idor['status'] === 404, 'missing_application_404');

$delete = http_request('DELETE', $baseUrl . '/api/v1/applications/' . $id, null, $auth);
assert_true(in_array($delete['status'], [200, 204], true), 'delete_application_2xx');

$revoke = http_request('DELETE', $baseUrl . '/api/v1/auth/token', null, $auth);
assert_true(in_array($revoke['status'], [200, 204], true), 'revoke_token_2xx');

$afterRevoke = http_request('GET', $baseUrl . '/api/v1/applications', null, $auth);
assert_true($afterRevoke['status'] === 401, 'revoked_token_401');

$failed = test_failures();
echo $failed === 0 ? "\nALL PASS\n" : "\n{$failed} FAILED\n";
exit($failed === 0 ? 0 : 1);
