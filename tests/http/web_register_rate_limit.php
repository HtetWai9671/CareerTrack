<?php

declare(strict_types=1);

/**
 * HTTP registration rate-limit suite (IP-only, fail-closed).
 *
 * Requires a reachable server and an isolated rate-limit directory shared with
 * the server process (same pattern as web_csrf_auth.php):
 *
 *   DIR="$PWD/storage/rate_limits_http_test"
 *   mkdir -p "$DIR"
 *   CAREERTRACK_ALLOW_RATE_LIMIT_DIR=1 CAREERTRACK_RATE_LIMIT_DIR="$DIR" \
 *     php -S localhost:8000 -t public public/router.php
 *   CAREERTRACK_RATE_LIMIT_DIR="$DIR" BASE_URL=http://localhost:8000 \
 *     php tests/http/web_register_rate_limit.php
 *
 * Client IP / trusted-proxy behaviour is covered by unit tests
 * (trusted_proxy.php, request.php); this suite does not spoof REMOTE_ADDR.
 */

require dirname(__DIR__) . '/bootstrap.php';

$baseUrl = rtrim((string) (getenv('BASE_URL') ?: ''), '/');
if ($baseUrl === '') {
    echo "SKIP web_register_rate_limit (set BASE_URL)\n";
    exit(0);
}

if (@file_get_contents($baseUrl . '/') === false) {
    echo "SKIP web_register_rate_limit (server not reachable at {$baseUrl})\n";
    exit(0);
}

$rateLimitDir = getenv('CAREERTRACK_RATE_LIMIT_DIR');
if (!is_string($rateLimitDir) || $rateLimitDir === '') {
    echo "SKIP web_register_rate_limit (set CAREERTRACK_RATE_LIMIT_DIR to the same "
        . "isolated dir the server was started with via CAREERTRACK_ALLOW_RATE_LIMIT_DIR=1)\n";
    exit(0);
}

echo "===== HTTP web registration rate limit =====\n";

/**
 * @return array{status: int, headers: string, body: string, header_lines: list<string>, cookie: string}
 */
function register_web_get(string $url, string $cookie = ''): array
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
 * @param array<string, string> $fields
 * @return array{status: int, headers: string, body: string, header_lines: list<string>, cookie: string}
 */
function register_web_post(string $url, array $fields, string $cookie): array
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

function register_extract_csrf(string $html): ?string
{
    if (preg_match('/name="_csrf"\s+value="([^"]+)"/', $html, $m)) {
        return $m[1];
    }
    if (preg_match('/value="([^"]+)"\s+name="_csrf"/', $html, $m)) {
        return $m[1];
    }

    return null;
}

/**
 * @return array{name: string, email: string, password: string, password_confirmation: string}
 */
function register_valid_fields(string $suffix): array
{
    $password = 'RegPass1!' . $suffix;

    return [
        'name' => 'Register RL ' . $suffix,
        'email' => 'reg-rl-' . $suffix . '@example.com',
        'password' => $password,
        'password_confirmation' => $password,
    ];
}

if (!is_dir($rateLimitDir)) {
    mkdir($rateLimitDir, 0775, true);
}

foreach (glob($rateLimitDir . '/*.json') ?: [] as $f) {
    @unlink($f);
}
foreach (glob($rateLimitDir . '/*.json.tmp') ?: [] as $f) {
    @unlink($f);
}

$cookie = '';

// Missing CSRF must not consume the register IP budget.
$page = register_web_get($baseUrl . '/register', $cookie);
$cookie = $page['cookie'];
assert_true($page['status'] === 200, 'register_page_200');
$noCsrf = register_web_post($baseUrl . '/register', [
    'name' => 'No Csrf',
    'email' => 'nocsrf-' . bin2hex(random_bytes(4)) . '@example.com',
    'password' => 'ValidPass1!',
    'password_confirmation' => 'ValidPass1!',
], $cookie);
$cookie = $noCsrf['cookie'];
assert_true($noCsrf['status'] === 403, 'register_missing_csrf_403');

// Invalid payloads (validation fail) must not consume the IP budget.
for ($i = 0; $i < 5; $i++) {
    $page = register_web_get($baseUrl . '/register', $cookie);
    $cookie = $page['cookie'];
    $csrf = register_extract_csrf($page['body']);
    assert_true(is_string($csrf) && $csrf !== '', "invalid_csrf_present_{$i}");
    $invalid = register_web_post($baseUrl . '/register', [
        '_csrf' => (string) $csrf,
        'name' => 'Invalid',
        'email' => 'invalid-' . bin2hex(random_bytes(3)) . '@example.com',
        'password' => '',
        'password_confirmation' => '',
    ], $cookie);
    $cookie = $invalid['cookie'];
    assert_true($invalid['status'] !== 429, "invalid_attempt_{$i}_not_429");
    assert_true($invalid['status'] !== 503, "invalid_attempt_{$i}_not_503");
    assert_true(
        in_array($invalid['status'], [302, 303], true),
        "invalid_attempt_{$i}_redirect"
    );
}

// Ten validated attempts from this IP should stay under the register limit.
for ($i = 0; $i < 10; $i++) {
    $suffix = bin2hex(random_bytes(4));
    $page = register_web_get($baseUrl . '/register', $cookie);
    $cookie = $page['cookie'];
    $csrf = register_extract_csrf($page['body']);
    assert_true(is_string($csrf) && $csrf !== '', "valid_csrf_present_{$i}");
    $fields = register_valid_fields($suffix);
    $fields['_csrf'] = (string) $csrf;
    $attempt = register_web_post($baseUrl . '/register', $fields, $cookie);
    $cookie = $attempt['cookie'];
    assert_true($attempt['status'] !== 429, "register_attempt_{$i}_not_429");
    assert_true($attempt['status'] !== 503, "register_attempt_{$i}_not_503");
    assert_true(
        in_array($attempt['status'], [302, 303], true),
        "register_attempt_{$i}_redirect"
    );
}

// Eleventh validated attempt should be rate-limited.
$page = register_web_get($baseUrl . '/register', $cookie);
$cookie = $page['cookie'];
$csrf = register_extract_csrf($page['body']);
assert_true(is_string($csrf) && $csrf !== '', 'limited_csrf_present');
$fields = register_valid_fields(bin2hex(random_bytes(4)));
$fields['_csrf'] = (string) $csrf;
$limited = register_web_post($baseUrl . '/register', $fields, $cookie);
$cookie = $limited['cookie'];

assert_true($limited['status'] === 429, 'register_attempt_11_is_429');
assert_true(
    (bool) preg_match('/^Retry-After:\s*\d+/mi', $limited['headers']),
    'register_attempt_11_retry_after'
);
assert_true(
    (bool) preg_match('/^Location:\s*.*\/register/mi', $limited['headers']),
    'register_attempt_11_location_register'
);

// Exhausting register IP budget must not preempt web login email/IP budgets.
$loginPage = register_web_get($baseUrl . '/login', $cookie);
$cookie = $loginPage['cookie'];
$loginCsrf = register_extract_csrf($loginPage['body']);
assert_true(is_string($loginCsrf) && $loginCsrf !== '', 'login_csrf_after_register_limit');
$loginAttempt = register_web_post($baseUrl . '/login', [
    '_csrf' => (string) $loginCsrf,
    'email' => 'login-after-reg-' . bin2hex(random_bytes(4)) . '@example.com',
    'password' => 'wrong-password-reg-rl',
], $cookie);
assert_true($loginAttempt['status'] !== 429, 'login_not_blocked_by_register_ip_bucket');
assert_true(
    in_array($loginAttempt['status'], [302, 303], true),
    'login_still_redirects_after_register_limit'
);

$failed = test_failures();
echo $failed === 0 ? "\nALL PASS\n" : "\n{$failed} FAILED\n";
exit($failed === 0 ? 0 : 1);
