<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Core\AppConfig;
use App\Core\ErrorHandler;
use App\Core\Response;
use App\Core\SecurityHeaders;

echo "===== SecurityHeaders =====\n";

AppConfig::resetTestOverrides();
SecurityHeaders::resetTestOverrides();
ErrorHandler::unregister();

try {
    AppConfig::forceEnv(AppConfig::ENV_LOCAL);
    SecurityHeaders::forceHttpsForTests(false);

    $baseline = SecurityHeaders::baseline();
    assert_true(
        ($baseline['X-Content-Type-Options'] ?? '') === 'nosniff',
        'baseline_nosniff'
    );
    assert_true(
        ($baseline['X-Frame-Options'] ?? '') === 'DENY',
        'baseline_frame_deny'
    );
    assert_true(
        ($baseline['Referrer-Policy'] ?? '') === 'strict-origin-when-cross-origin',
        'baseline_referrer_policy'
    );
    assert_true(
        ($baseline['Permissions-Policy'] ?? '')
            === 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
        'baseline_permissions_policy'
    );

    $html = Response::html('<p>ok</p>', 200)->headers();
    foreach ($baseline as $name => $value) {
        assert_true(($html[$name] ?? null) === $value, 'html_has_' . strtolower($name));
    }
    $csp = $html['Content-Security-Policy'] ?? '';
    assert_true($csp === SecurityHeaders::CSP, 'html_csp_exact');
    assert_true(str_contains($csp, 'https://cdn.jsdelivr.net'), 'html_csp_jsdelivr');
    assert_true(str_contains($csp, "script-src 'self' https://cdn.jsdelivr.net"), 'html_csp_script_src');
    assert_true(str_contains($csp, "style-src 'self' https://cdn.jsdelivr.net"), 'html_csp_style_src');
    assert_true(str_contains($csp, "font-src 'self' https://cdn.jsdelivr.net"), 'html_csp_font_src');
    assert_true(!str_contains($csp, 'unsafe-inline'), 'html_csp_no_unsafe_inline');
    assert_true(!str_contains($csp, 'unsafe-eval'), 'html_csp_no_unsafe_eval');
    assert_true(!isset($html['Strict-Transport-Security']), 'html_local_http_no_hsts');
    assert_true(
        str_contains($html['Content-Type'] ?? '', 'text/html'),
        'html_preserves_content_type'
    );

    $json = Response::json(['ok' => true], 200)->headers();
    foreach ($baseline as $name => $value) {
        assert_true(($json[$name] ?? null) === $value, 'json_has_' . strtolower($name));
    }
    assert_true(!isset($json['Content-Security-Policy']), 'json_no_csp');
    assert_true(!isset($json['Strict-Transport-Security']), 'json_local_http_no_hsts');
    assert_true(
        str_contains($json['Content-Type'] ?? '', 'application/json'),
        'json_preserves_content_type'
    );

    $redirect = Response::redirect('/login', 302, ['Retry-After' => '60'])->headers();
    assert_true(($redirect['Location'] ?? '') === '/login', 'redirect_preserves_location');
    assert_true(($redirect['Retry-After'] ?? '') === '60', 'redirect_preserves_retry_after');
    assert_true(($redirect['X-Frame-Options'] ?? '') === 'DENY', 'redirect_has_baseline');
    assert_true(!isset($redirect['Content-Security-Policy']), 'redirect_no_csp_without_html');

    $weakened = SecurityHeaders::apply([
        'Content-Type' => 'text/html; charset=UTF-8',
        'X-Frame-Options' => 'SAMEORIGIN',
        'X-Content-Type-Options' => 'sniff',
        'Content-Security-Policy' => "default-src * 'unsafe-inline'",
        'Retry-After' => '10',
    ]);
    assert_true(($weakened['X-Frame-Options'] ?? '') === 'DENY', 'conflict_frame_overridden');
    assert_true(($weakened['X-Content-Type-Options'] ?? '') === 'nosniff', 'conflict_nosniff_overridden');
    assert_true(
        ($weakened['Content-Security-Policy'] ?? '') === SecurityHeaders::CSP,
        'conflict_csp_overridden'
    );
    assert_true(!str_contains($weakened['Content-Security-Policy'] ?? '', 'unsafe-inline'), 'conflict_no_unsafe');
    assert_true(($weakened['Retry-After'] ?? '') === '10', 'conflict_preserves_retry_after');

    AppConfig::forceEnv(AppConfig::ENV_TESTING);
    SecurityHeaders::forceHttpsForTests(true);
    $testingHttps = Response::html('x')->headers();
    assert_true(!isset($testingHttps['Strict-Transport-Security']), 'testing_https_no_hsts');

    AppConfig::forceEnv(AppConfig::ENV_PRODUCTION);
    SecurityHeaders::forceHttpsForTests(false);
    $prodHttp = Response::html('x')->headers();
    assert_true(!isset($prodHttp['Strict-Transport-Security']), 'production_http_no_hsts');

    SecurityHeaders::forceHttpsForTests(true);
    $prodHttps = Response::html('x')->headers();
    assert_true(
        ($prodHttps['Strict-Transport-Security'] ?? '') === SecurityHeaders::HSTS,
        'production_https_has_hsts'
    );
    assert_true(
        !str_contains($prodHttps['Strict-Transport-Security'] ?? '', 'includeSubDomains'),
        'hsts_no_include_subdomains'
    );
    assert_true(
        !str_contains($prodHttps['Strict-Transport-Security'] ?? '', 'preload'),
        'hsts_no_preload'
    );

    $prodJsonHttps = Response::json(['a' => 1])->headers();
    assert_true(
        ($prodJsonHttps['Strict-Transport-Security'] ?? '') === SecurityHeaders::HSTS,
        'production_https_json_has_hsts'
    );
    assert_true(!isset($prodJsonHttps['Content-Security-Policy']), 'production_json_still_no_csp');

    // X-Forwarded-Proto from an untrusted peer must not enable HSTS.
    SecurityHeaders::forceHttpsForTests(null);
    AppConfig::forceTrustedProxies([]);
    $_SERVER['REMOTE_ADDR'] = '203.0.113.10';
    $_SERVER['HTTPS'] = 'off';
    $_SERVER['SERVER_PORT'] = '80';
    $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
    AppConfig::forceEnv(AppConfig::ENV_PRODUCTION);
    assert_true(!SecurityHeaders::isHttps(), 'forwarded_proto_untrusted_peer');
    $fwd = Response::html('x')->headers();
    assert_true(!isset($fwd['Strict-Transport-Security']), 'forwarded_proto_no_hsts');
    unset(
        $_SERVER['HTTPS'],
        $_SERVER['SERVER_PORT'],
        $_SERVER['HTTP_X_FORWARDED_PROTO'],
        $_SERVER['REMOTE_ADDR']
    );

    AppConfig::forceEnv(AppConfig::ENV_LOCAL);
    SecurityHeaders::forceHttpsForTests(false);

    $errHtml = ErrorHandler::buildClientErrorPayload('/dashboard');
    assert_true($errHtml['status'] === 500, 'error_html_status_500');
    assert_true(
        ($errHtml['headers']['X-Content-Type-Options'] ?? '') === 'nosniff',
        'error_html_baseline'
    );
    assert_true(
        ($errHtml['headers']['Content-Security-Policy'] ?? '') === SecurityHeaders::CSP,
        'error_html_csp'
    );
    assert_true(
        str_contains($errHtml['headers']['Content-Type'] ?? '', 'text/html'),
        'error_html_content_type'
    );
    assert_true(str_contains($errHtml['body'], 'Something went wrong'), 'error_html_generic_body');

    $errApi = ErrorHandler::buildClientErrorPayload('/api/v1/applications');
    assert_true($errApi['status'] === 500, 'error_api_status_500');
    assert_true(
        ($errApi['headers']['X-Frame-Options'] ?? '') === 'DENY',
        'error_api_baseline'
    );
    assert_true(!isset($errApi['headers']['Content-Security-Policy']), 'error_api_no_csp');
    assert_true(
        str_contains($errApi['headers']['Content-Type'] ?? '', 'application/json'),
        'error_api_content_type'
    );
    $decoded = json_decode($errApi['body'], true);
    assert_true(($decoded['error']['code'] ?? '') === 'server_error', 'error_api_body_unchanged');
} finally {
    SecurityHeaders::resetTestOverrides();
    AppConfig::resetTestOverrides();
    ErrorHandler::unregister();
    unset(
        $_SERVER['HTTPS'],
        $_SERVER['SERVER_PORT'],
        $_SERVER['HTTP_X_FORWARDED_PROTO'],
        $_SERVER['REMOTE_ADDR']
    );
}

$failed = test_failures();
echo $failed === 0 ? "\nALL PASS\n" : "\n{$failed} FAILED\n";
exit($failed === 0 ? 0 : 1);
