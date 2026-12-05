<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

$baseUrl = rtrim((string) (getenv('BASE_URL') ?: ''), '/');
if ($baseUrl === '') {
    echo "SKIP web_csrf_auth (set BASE_URL)\n";
    exit(0);
}

if (@file_get_contents($baseUrl . '/') === false) {
    echo "SKIP web_csrf_auth (server not reachable at {$baseUrl})\n";
    exit(0);
}

echo "===== HTTP web CSRF / login rate limit =====\n";

/**
 * @return array{status: int, headers: string, body: string, header_lines: list<string>, cookie: string}
 */
function web_get(string $url, string $cookie = ''): array
{
    $headers = [];
    if ($cookie !== '') {
        $headers['Cookie'] = $cookie;
    }
    $resp = http_request('GET', $url, null, $headers);
    $newCookie = extract_set_cookies($resp['header_lines']);
    if ($newCookie !== '') {
        $merged = $cookie;
        foreach (explode('; ', $newCookie) as $pair) {
            if ($pair === '') {
                continue;
            }
            $name = explode('=', $pair, 2)[0];
            if ($merged === '') {
                $merged = $pair;
            } elseif (!str_contains($merged, $name . '=')) {
                $merged .= '; ' . $pair;
            } else {
                $merged = preg_replace('/' . preg_quote($name, '/') . '=[^;]*/', $pair, $merged) ?? $merged;
            }
        }
        $resp['cookie'] = $merged;
    } else {
        $resp['cookie'] = $cookie;
    }

    return $resp;
}

/**
 * @return array{status: int, headers: string, body: string, header_lines: list<string>, cookie: string}
 */
function web_post(string $url, array $fields, string $cookie): array
{
    $body = http_build_query($fields);
    $resp = http_request('POST', $url, $body, [
        'Content-Type' => 'application/x-www-form-urlencoded',
        'Cookie' => $cookie,
    ]);
    $newCookie = extract_set_cookies($resp['header_lines']);
    if ($newCookie !== '') {
        $merged = $cookie;
        foreach (explode('; ', $newCookie) as $pair) {
            if ($pair === '') {
                continue;
            }
            $name = explode('=', $pair, 2)[0];
            if ($merged === '') {
                $merged = $pair;
            } elseif (!str_contains($merged, $name . '=')) {
                $merged .= '; ' . $pair;
            } else {
                $merged = preg_replace('/' . preg_quote($name, '/') . '=[^;]*/', $pair, $merged) ?? $merged;
            }
        }
        $resp['cookie'] = $merged;
    } else {
        $resp['cookie'] = $cookie;
    }

    return $resp;
}

function extract_csrf(string $html): ?string
{
    if (preg_match('/name="_csrf"\s+value="([^"]+)"/', $html, $m)) {
        return $m[1];
    }
    if (preg_match('/value="([^"]+)"\s+name="_csrf"/', $html, $m)) {
        return $m[1];
    }

    return null;
}

$loginPage = web_get($baseUrl . '/login');
assert_true($loginPage['status'] === 200, 'login_page_200');
$cookie = $loginPage['cookie'];
$csrf = extract_csrf($loginPage['body']);
assert_true(is_string($csrf) && $csrf !== '', 'csrf_token_present');

$noCsrf = web_post($baseUrl . '/login', [
    'email' => 'csrf-miss@example.com',
    'password' => 'irrelevant',
], $cookie);
assert_true($noCsrf['status'] === 403, 'login_missing_csrf_403');

$rateLimitDir = getenv('CAREERTRACK_RATE_LIMIT_DIR');
if (!is_string($rateLimitDir) || $rateLimitDir === '') {
    echo "SKIP web_email_bucket (set CAREERTRACK_RATE_LIMIT_DIR to the same isolated dir "
        . "the server was started with via CAREERTRACK_ALLOW_RATE_LIMIT_DIR=1)\n";
} else {
    echo "===== Web email rate-limit bucket (isolated storage) =====\n";

    if (!is_dir($rateLimitDir)) {
        mkdir($rateLimitDir, 0775, true);
    }

    foreach (glob($rateLimitDir . '/*.json') ?: [] as $f) {
        @unlink($f);
    }
    foreach (glob($rateLimitDir . '/*.json.tmp') ?: [] as $f) {
        @unlink($f);
    }

    $throttleEmail = 'web-rl-' . bin2hex(random_bytes(6)) . '@example.com';
    $cookie = '';

    for ($i = 0; $i < 10; $i++) {
        $loginPage = web_get($baseUrl . '/login', $cookie);
        $cookie = $loginPage['cookie'];
        $csrf = extract_csrf($loginPage['body']);
        $attempt = web_post($baseUrl . '/login', [
            '_csrf' => (string) $csrf,
            'email' => $throttleEmail,
            'password' => 'wrong-password-step16',
        ], $cookie);
        $cookie = $attempt['cookie'];

        assert_true(
            !str_contains($attempt['headers'], 'Location: /dashboard'),
            "email_attempt_{$i}_no_dashboard"
        );
        assert_true(
            $attempt['status'] !== 429,
            "email_attempt_{$i}_not_rate_limited_yet"
        );
        assert_true(
            in_array($attempt['status'], [302, 303], true),
            "email_attempt_{$i}_failed_login_redirect"
        );
    }

    $loginPage = web_get($baseUrl . '/login', $cookie);
    $cookie = $loginPage['cookie'];
    $csrf = extract_csrf($loginPage['body']);
    $limited = web_post($baseUrl . '/login', [
        '_csrf' => (string) $csrf,
        'email' => $throttleEmail,
        'password' => 'wrong-password-step16',
    ], $cookie);

    assert_true($limited['status'] === 429, 'email_attempt_11_is_429');
    assert_true(
        (bool) preg_match('/^Retry-After:\s*\d+/mi', $limited['headers']),
        'email_attempt_11_retry_after'
    );
    assert_true(
        (bool) preg_match('/^Location:\s*.*\/login/mi', $limited['headers']),
        'email_attempt_11_location_login'
    );
    assert_true(
        !str_contains($limited['headers'], 'Location: /dashboard'),
        'email_attempt_11_no_dashboard'
    );

    $apiProbe = http_request(
        'POST',
        $baseUrl . '/api/v1/auth/token',
        json_encode([
            'email' => 'api-separate-' . bin2hex(random_bytes(4)) . '@example.com',
            'password' => 'x',
        ], JSON_THROW_ON_ERROR),
        ['Content-Type' => 'application/json'],
    );
    assert_true(
        in_array($apiProbe['status'], [401, 422], true),
        'api_bucket_unaffected_by_web_email_limit'
    );
}

$failed = test_failures();
echo $failed === 0 ? "\nALL PASS\n" : "\n{$failed} FAILED\n";
exit($failed === 0 ? 0 : 1);
