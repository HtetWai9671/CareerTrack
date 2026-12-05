<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Core\AppConfig;
use App\Core\Request;
use App\Core\Response;
use App\Core\SecurityHeaders;
use App\Core\Session;
use App\Core\TrustedProxy;

echo "===== TrustedProxy =====\n";

AppConfig::resetTestOverrides();
SecurityHeaders::resetTestOverrides();

try {
    AppConfig::forceEnv(AppConfig::ENV_LOCAL);
    AppConfig::forceTrustedProxies([]);

    $emptyTrust = [
        'REMOTE_ADDR' => '203.0.113.10',
        'HTTPS' => 'off',
        'SERVER_PORT' => '80',
        'HTTP_X_FORWARDED_PROTO' => 'https',
        'HTTP_X_FORWARDED_FOR' => '198.51.100.7',
    ];
    assert_true(!TrustedProxy::isTrustedPeer($emptyTrust), 'empty_trust_not_trusted_peer');
    assert_true(!TrustedProxy::isHttps($emptyTrust), 'empty_trust_ignores_forwarded_https');
    assert_true(
        TrustedProxy::clientIp($emptyTrust) === '203.0.113.10',
        'empty_trust_keeps_remote_addr'
    );

    AppConfig::forceTrustedProxies(['127.0.0.1']);

    $untrustedV4 = [
        'REMOTE_ADDR' => '203.0.113.50',
        'HTTPS' => 'off',
        'SERVER_PORT' => '80',
        'HTTP_X_FORWARDED_PROTO' => 'https',
        'HTTP_X_FORWARDED_FOR' => '198.51.100.7',
    ];
    assert_true(!TrustedProxy::isTrustedPeer($untrustedV4), 'untrusted_v4_peer');
    assert_true(!TrustedProxy::isHttps($untrustedV4), 'untrusted_v4_spoofed_proto_ignored');
    assert_true(
        TrustedProxy::clientIp($untrustedV4) === '203.0.113.50',
        'untrusted_v4_spoofed_xff_ignored'
    );

    $trustedV4 = [
        'REMOTE_ADDR' => '127.0.0.1',
        'HTTPS' => 'off',
        'SERVER_PORT' => '80',
        'HTTP_X_FORWARDED_PROTO' => 'https',
        'HTTP_X_FORWARDED_FOR' => '198.51.100.7',
    ];
    assert_true(TrustedProxy::isTrustedPeer($trustedV4), 'trusted_v4_peer');
    assert_true(TrustedProxy::isHttps($trustedV4), 'trusted_v4_single_https_proto');
    assert_true(
        TrustedProxy::clientIp($trustedV4) === '198.51.100.7',
        'trusted_v4_single_xff_client'
    );

    $multiProto = $trustedV4;
    $multiProto['HTTP_X_FORWARDED_PROTO'] = 'https, http';
    assert_true(!TrustedProxy::isHttps($multiProto), 'multi_proto_rejected');

    $httpProto = $trustedV4;
    $httpProto['HTTP_X_FORWARDED_PROTO'] = 'http';
    assert_true(!TrustedProxy::isHttps($httpProto), 'http_proto_not_https');

    $missingProto = $trustedV4;
    unset($missingProto['HTTP_X_FORWARDED_PROTO']);
    assert_true(!TrustedProxy::isHttps($missingProto), 'missing_proto_not_https');

    $garbageProto = $trustedV4;
    $garbageProto['HTTP_X_FORWARDED_PROTO'] = 'httpscript';
    assert_true(!TrustedProxy::isHttps($garbageProto), 'malformed_proto_rejected');

    $chainXff = $trustedV4;
    $chainXff['HTTP_X_FORWARDED_FOR'] = '198.51.100.7, 203.0.113.1';
    assert_true(
        TrustedProxy::clientIp($chainXff) === '127.0.0.1',
        'multi_xff_falls_back_to_remote_addr'
    );

    $badXff = $trustedV4;
    $badXff['HTTP_X_FORWARDED_FOR'] = 'not-an-ip';
    assert_true(
        TrustedProxy::clientIp($badXff) === '127.0.0.1',
        'invalid_xff_falls_back_to_remote_addr'
    );

    $missingXff = $trustedV4;
    unset($missingXff['HTTP_X_FORWARDED_FOR']);
    assert_true(
        TrustedProxy::clientIp($missingXff) === '127.0.0.1',
        'missing_xff_falls_back_to_remote_addr'
    );

    AppConfig::forceTrustedProxies(['::1']);
    $untrustedV6 = [
        'REMOTE_ADDR' => '2001:db8::1',
        'HTTP_X_FORWARDED_PROTO' => 'https',
        'HTTP_X_FORWARDED_FOR' => '2001:db8::2',
        'HTTPS' => 'off',
        'SERVER_PORT' => '80',
    ];
    assert_true(!TrustedProxy::isTrustedPeer($untrustedV6), 'untrusted_v6_peer');
    assert_true(
        TrustedProxy::clientIp($untrustedV6) === '2001:db8::1',
        'untrusted_v6_keeps_remote'
    );

    $trustedV6 = [
        'REMOTE_ADDR' => '::1',
        'HTTP_X_FORWARDED_PROTO' => 'https',
        'HTTP_X_FORWARDED_FOR' => '2001:db8::2',
        'HTTPS' => 'off',
        'SERVER_PORT' => '80',
    ];
    assert_true(TrustedProxy::isTrustedPeer($trustedV6), 'trusted_v6_peer');
    assert_true(TrustedProxy::isHttps($trustedV6), 'trusted_v6_https');
    assert_true(
        TrustedProxy::clientIp($trustedV6) === '2001:db8::2',
        'trusted_v6_xff_client'
    );

    // IPv6 form equivalence (::1 vs expanded) via inet_pton matching.
    AppConfig::forceTrustedProxies(['0:0:0:0:0:0:0:1']);
    assert_true(TrustedProxy::isTrustedPeer($trustedV6), 'trusted_v6_canonical_match');

    $directHttps = [
        'REMOTE_ADDR' => '203.0.113.10',
        'HTTPS' => 'on',
        'SERVER_PORT' => '443',
    ];
    AppConfig::forceTrustedProxies([]);
    assert_true(TrustedProxy::isHttps($directHttps), 'direct_https_without_trust');
    assert_true(
        TrustedProxy::clientIp($directHttps) === '203.0.113.10',
        'direct_https_client_is_remote'
    );

    AppConfig::forceTrustedProxies(['*', '0.0.0.0/0', 'not-an-ip', '127.0.0.1']);
    assert_true(
        AppConfig::trustedProxies() === ['127.0.0.1'],
        'invalid_proxy_entries_dropped'
    );

    AppConfig::forceTrustedProxies(['127.0.0.1']);
    $req = new Request('GET', '/', [], [], $trustedV4, null, false);
    assert_true($req->clientIp() === '198.51.100.7', 'request_client_ip_trusted');

    $spoofReq = new Request('GET', '/', [], [], $untrustedV4, null, false);
    assert_true($spoofReq->clientIp() === '203.0.113.50', 'request_client_ip_untrusted');

    // Session Secure uses shared HTTPS detection.
    $_SERVER = $trustedV4;
    AppConfig::forceTrustedProxies(['127.0.0.1']);
    assert_true(Session::secureCookieEnabled(), 'session_secure_when_trusted_https');

    $_SERVER = $untrustedV4;
    assert_true(!Session::secureCookieEnabled(), 'session_insecure_when_spoofed_untrusted');

    $_SERVER = $directHttps;
    AppConfig::forceTrustedProxies([]);
    assert_true(Session::secureCookieEnabled(), 'session_secure_direct_https');

    $_SERVER = [
        'REMOTE_ADDR' => '127.0.0.1',
        'HTTPS' => 'off',
        'SERVER_PORT' => '80',
    ];
    assert_true(!Session::secureCookieEnabled(), 'session_insecure_local_http');

    // HSTS: production + shared HTTPS (trusted forward).
    SecurityHeaders::forceHttpsForTests(null);
    AppConfig::forceEnv(AppConfig::ENV_PRODUCTION);
    AppConfig::forceTrustedProxies(['127.0.0.1']);
    $_SERVER = $trustedV4;
    $hstsHeaders = Response::html('x')->headers();
    assert_true(
        ($hstsHeaders['Strict-Transport-Security'] ?? '') === SecurityHeaders::HSTS,
        'hsts_production_trusted_https'
    );

    AppConfig::forceEnv(AppConfig::ENV_LOCAL);
    $localHeaders = Response::html('x')->headers();
    assert_true(!isset($localHeaders['Strict-Transport-Security']), 'hsts_local_no_even_if_https');

    AppConfig::forceEnv(AppConfig::ENV_PRODUCTION);
    $_SERVER = $untrustedV4;
    $noHsts = Response::html('x')->headers();
    assert_true(!isset($noHsts['Strict-Transport-Security']), 'hsts_untrusted_forward_no');

    assert_true(
        TrustedProxy::normalizeConfiguredIp('10.0.0.0/8') === null,
        'cidr_rejected'
    );
    assert_true(TrustedProxy::normalizeConfiguredIp('*') === null, 'wildcard_rejected');
} finally {
    SecurityHeaders::resetTestOverrides();
    AppConfig::resetTestOverrides();
    unset($_SERVER['HTTPS'], $_SERVER['SERVER_PORT'], $_SERVER['REMOTE_ADDR']);
    unset($_SERVER['HTTP_X_FORWARDED_PROTO'], $_SERVER['HTTP_X_FORWARDED_FOR']);
}

$failed = test_failures();
echo $failed === 0 ? "\nALL PASS\n" : "\n{$failed} FAILED\n";
exit($failed === 0 ? 0 : 1);
