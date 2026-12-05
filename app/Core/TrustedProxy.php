<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Trusted reverse-proxy helpers for HTTPS and client IP.
 *
 * Forwarded headers are honored only when REMOTE_ADDR exactly matches an
 * entry in app.trusted_proxies. Proxies MUST overwrite (not append) client
 * X-Forwarded-For and X-Forwarded-Proto. Multi-value / chain headers are
 * rejected and the code falls back to REMOTE_ADDR / direct HTTPS.
 */
final class TrustedProxy
{
    private function __construct()
    {
    }

    /**
     * Whether the direct peer is an explicitly configured trusted proxy.
     *
     * @param array<string, mixed> $server
     */
    public static function isTrustedPeer(array $server): bool
    {
        $remote = self::remoteAddr($server);
        if ($remote === null) {
            return false;
        }

        $trusted = AppConfig::trustedProxies();
        if ($trusted === []) {
            return false;
        }

        $remoteKey = self::ipMatchKey($remote);
        if ($remoteKey === null) {
            return false;
        }

        foreach ($trusted as $proxy) {
            if (self::ipMatchKey($proxy) === $remoteKey) {
                return true;
            }
        }

        return false;
    }

    /**
     * HTTPS if direct TLS is detected, or a trusted peer sent a single https proto.
     *
     * @param array<string, mixed>|null $server Defaults to $_SERVER
     */
    public static function isHttps(?array $server = null): bool
    {
        $server ??= $_SERVER;

        if (self::isDirectHttps($server)) {
            return true;
        }

        if (!self::isTrustedPeer($server)) {
            return false;
        }

        return self::forwardedProtoIsHttps($server);
    }

    /**
     * Client IP: single overwritten X-Forwarded-For when peer is trusted; else REMOTE_ADDR.
     *
     * @param array<string, mixed> $server
     */
    public static function clientIp(array $server): string
    {
        $remote = self::remoteAddr($server) ?? '0.0.0.0';

        if (!self::isTrustedPeer($server)) {
            return $remote;
        }

        $forwarded = self::singleForwardedClientIp($server);
        if ($forwarded === null) {
            return $remote;
        }

        return $forwarded;
    }

    /**
     * @param array<string, mixed> $server
     */
    public static function isDirectHttps(array $server): bool
    {
        $https = $server['HTTPS'] ?? '';

        if (is_string($https) && $https !== '' && strtolower($https) !== 'off') {
            return true;
        }

        return (string) ($server['SERVER_PORT'] ?? '') === '443';
    }

    /**
     * Normalize a configured proxy IP; null if invalid (CIDR/wildcard rejected).
     */
    public static function normalizeConfiguredIp(string $value): ?string
    {
        $value = trim($value);

        if ($value === '' || str_contains($value, '/') || $value === '*' || str_contains($value, ',')) {
            return null;
        }

        if (filter_var($value, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        $packed = inet_pton($value);
        if ($packed === false) {
            return null;
        }

        $canonical = inet_ntop($packed);
        if (!is_string($canonical) || $canonical === '') {
            return null;
        }

        return $canonical;
    }

    /**
     * @param array<string, mixed> $server
     */
    private static function remoteAddr(array $server): ?string
    {
        $ip = $server['REMOTE_ADDR'] ?? null;
        if (!is_string($ip) || $ip === '') {
            return null;
        }

        return self::normalizeConfiguredIp($ip) ?? (filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : null);
    }

    /**
     * Binary-comparable key for IPv4/IPv6 exact match.
     */
    private static function ipMatchKey(string $ip): ?string
    {
        $normalized = self::normalizeConfiguredIp($ip);
        if ($normalized === null) {
            return null;
        }

        $packed = inet_pton($normalized);

        return $packed === false ? null : $packed;
    }

    /**
     * Require a single https token (proxy must overwrite, not append).
     *
     * @param array<string, mixed> $server
     */
    private static function forwardedProtoIsHttps(array $server): bool
    {
        $raw = $server['HTTP_X_FORWARDED_PROTO'] ?? '';
        if (!is_string($raw)) {
            return false;
        }

        $raw = trim($raw);
        if ($raw === '' || str_contains($raw, ',')) {
            return false;
        }

        return strtolower($raw) === 'https';
    }

    /**
     * Accept only a single overwritten client IP (no comma-separated chains).
     *
     * @param array<string, mixed> $server
     */
    private static function singleForwardedClientIp(array $server): ?string
    {
        $raw = $server['HTTP_X_FORWARDED_FOR'] ?? '';
        if (!is_string($raw)) {
            return null;
        }

        $raw = trim($raw);
        if ($raw === '' || str_contains($raw, ',')) {
            // Multiple values imply append/chain — unsafe without sanitizing proxy.
            return null;
        }

        return self::normalizeConfiguredIp($raw);
    }
}
