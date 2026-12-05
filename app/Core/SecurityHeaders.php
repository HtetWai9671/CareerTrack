<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * HTTP security response headers for CareerTrack.
 *
 * Baseline headers apply to every application response. CSP is added for HTML
 * only (not JSON APIs). HSTS is added only in production when HTTPS is detected
 * (direct TLS or trusted-proxy overwritten X-Forwarded-Proto).
 */
final class SecurityHeaders
{
    public const CSP = "default-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'; object-src 'none'; script-src 'self' https://cdn.jsdelivr.net; style-src 'self' https://cdn.jsdelivr.net; font-src 'self' https://cdn.jsdelivr.net; img-src 'self' data:; connect-src 'self'";

    public const HSTS = 'max-age=31536000';

    /**
     * Managed header names (lowercase) — always overwritten by this class.
     *
     * @var list<string>
     */
    private const MANAGED = [
        'x-content-type-options',
        'x-frame-options',
        'referrer-policy',
        'permissions-policy',
        'content-security-policy',
        'strict-transport-security',
    ];

    private static ?bool $forcedHttps = null;

    private function __construct()
    {
    }

    /**
     * Force HTTPS detection for CLI tests. Pass null to clear.
     */
    public static function forceHttpsForTests(?bool $https): void
    {
        if ($https !== null && PHP_SAPI !== 'cli') {
            throw new RuntimeException(
                'SecurityHeaders HTTPS override is only allowed during CLI test execution.'
            );
        }

        self::$forcedHttps = $https;
    }

    public static function resetTestOverrides(): void
    {
        self::$forcedHttps = null;
    }

    /**
     * Merge security headers onto a response header map.
     * Managed security headers always win over caller-supplied values.
     * Unrelated headers (Content-Type, Location, Retry-After, …) are preserved.
     *
     * @param array<string, string> $headers
     * @return array<string, string>
     */
    public static function apply(array $headers): array
    {
        $contentType = self::findHeader($headers, 'Content-Type') ?? '';
        $isHtml = str_contains(strtolower($contentType), 'text/html');

        $managed = self::baseline();

        if ($isHtml) {
            $managed['Content-Security-Policy'] = self::CSP;
        }

        if (AppConfig::isProduction() && self::isHttps()) {
            $managed['Strict-Transport-Security'] = self::HSTS;
        }

        $result = [];
        foreach ($headers as $name => $value) {
            if (in_array(strtolower($name), self::MANAGED, true)) {
                continue;
            }
            $result[$name] = $value;
        }

        foreach ($managed as $name => $value) {
            $result[$name] = $value;
        }

        return $result;
    }

    /**
     * @return array<string, string>
     */
    public static function baseline(): array
    {
        return [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
        ];
    }

    /**
     * Shared HTTPS decision (direct TLS or trusted forwarded proto).
     */
    public static function isHttps(): bool
    {
        if (self::$forcedHttps !== null) {
            return self::$forcedHttps;
        }

        return TrustedProxy::isHttps();
    }

    /**
     * @param array<string, string> $headers
     */
    private static function findHeader(array $headers, string $name): ?string
    {
        foreach ($headers as $key => $value) {
            if (strcasecmp($key, $name) === 0) {
                return $value;
            }
        }

        return null;
    }
}
