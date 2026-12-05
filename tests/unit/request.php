<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Core\Request;

echo "===== Request =====\n";

$req = new Request(
    'POST',
    '/api/v1/auth/token',
    [],
    [],
    [
        'REMOTE_ADDR' => '203.0.113.10',
        'HTTP_AUTHORIZATION' => 'Bearer abc.def.ghi',
        'CONTENT_TYPE' => 'application/json',
    ],
    ['email' => 'a@b.com', 'password' => 'x'],
    false,
);

assert_true($req->isApi(), 'path_is_api');
assert_true($req->isPost(), 'method_is_post');
assert_true($req->clientIp() === '203.0.113.10', 'client_ip_remote_addr');
assert_true($req->bearerToken() === 'abc.def.ghi', 'bearer_token_parsed');
assert_true($req->string('email') === 'a@b.com', 'json_email_string');
assert_true($req->isJsonContentType(), 'json_content_type');

$web = new Request('GET', '/login', ['q' => '1'], [], ['REMOTE_ADDR' => ''], null, false);
assert_true(!$web->isApi(), 'login_not_api');
assert_true($web->clientIp() === '0.0.0.0', 'empty_ip_fallback');
assert_true($web->bearerToken() === null, 'no_bearer');

$failed = test_failures();
echo $failed === 0 ? "\nALL PASS\n" : "\n{$failed} FAILED\n";
exit($failed === 0 ? 0 : 1);
