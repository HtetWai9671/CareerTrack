<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Snapshot of the current HTTP request.
 *
 * Controllers read from this object instead of touching $_GET and $_POST
 * directly. That keeps input handling in one place.
 */
final class Request
{
    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $request
     * @param array<string, mixed> $server
     * @param array<string, mixed>|null $json
     */
    public function __construct(
        private readonly string $method,
        private readonly string $path,
        private readonly array $query,
        private readonly array $request,
        private readonly array $server,
        private readonly ?array $json = null,
        private readonly bool $jsonParseFailed = false,
    ) {
    }

    public static function capture(): self
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = parse_url($uri, PHP_URL_PATH);

        if (!is_string($path) || $path === '') {
            $path = '/';
        }

        $json = null;
        $jsonParseFailed = false;
        $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? ''));

        if (str_contains($contentType, 'application/json')) {
            $raw = file_get_contents('php://input');
            if ($raw === false) {
                $raw = '';
            }

            $raw = trim($raw);

            if ($raw === '') {
                $json = [];
            } else {
                try {
                    $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
                    if (is_array($decoded)) {
                        $json = $decoded;
                    } else {
                        $jsonParseFailed = true;
                    }
                } catch (\JsonException) {
                    $jsonParseFailed = true;
                }
            }
        }

        return new self(
            $method,
            self::normalizePath($path),
            $_GET,
            $_POST,
            $_SERVER,
            $json,
            $jsonParseFailed,
        );
    }

    public function method(): string
    {
        return $this->method;
    }

    public function isMethod(string $method): bool
    {
        return $this->method === strtoupper($method);
    }

    public function isPost(): bool
    {
        return $this->isMethod('POST');
    }

    public function path(): string
    {
        return $this->path;
    }

    public function isApi(): bool
    {
        return str_starts_with($this->path, '/api/');
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    public function queryString(string $key, string $default = ''): string
    {
        $value = $this->query[$key] ?? $default;

        return is_string($value) ? trim($value) : $default;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        if ($this->json !== null && array_key_exists($key, $this->json)) {
            return $this->json[$key];
        }

        return $this->request[$key] ?? $default;
    }

    public function string(string $key, string $default = ''): string
    {
        $value = $this->input($key, $default);

        if ($value === null) {
            return $default;
        }

        if (is_bool($value) || is_array($value)) {
            return $default;
        }

        return trim((string) $value);
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        if ($this->json !== null) {
            return array_merge($this->query, $this->json);
        }

        return array_merge($this->query, $this->request);
    }

    /**
     * Decoded JSON object body, or null when Content-Type was not JSON.
     *
     * @return array<string, mixed>|null
     */
    public function json(): ?array
    {
        return $this->json;
    }

    public function jsonParseFailed(): bool
    {
        return $this->jsonParseFailed;
    }

    public function wantsJson(): bool
    {
        if ($this->isApi()) {
            return true;
        }

        $accept = strtolower((string) $this->server('HTTP_ACCEPT', ''));

        return str_contains($accept, 'application/json');
    }

    public function isJsonContentType(): bool
    {
        $contentType = strtolower((string) (
            $this->server('CONTENT_TYPE')
            ?? $this->server('HTTP_CONTENT_TYPE')
            ?? ''
        ));

        return str_contains($contentType, 'application/json');
    }

    /**
     * Direct peer address only. Do not trust X-Forwarded-For without a proxy config.
     */
    public function clientIp(): string
    {
        $ip = $this->server('REMOTE_ADDR', '0.0.0.0');

        return is_string($ip) && $ip !== '' ? $ip : '0.0.0.0';
    }

    public function bearerToken(): ?string
    {
        $header = (string) (
            $this->server('HTTP_AUTHORIZATION')
            ?? $this->server('REDIRECT_HTTP_AUTHORIZATION')
            ?? ''
        );

        if ($header === '' && function_exists('apache_request_headers')) {
            $headers = apache_request_headers();
            foreach ($headers as $name => $value) {
                if (strcasecmp((string) $name, 'Authorization') === 0) {
                    $header = (string) $value;
                    break;
                }
            }
        }

        if (!preg_match('/^\s*Bearer\s+(\S+)\s*$/i', $header, $matches)) {
            return null;
        }

        return $matches[1];
    }

    /**
     * Return only the listed fields as trimmed strings (JSON or form).
     *
     * @param list<string> $keys
     * @return array<string, string>
     */
    public function only(array $keys): array
    {
        $selected = [];

        foreach ($keys as $key) {
            $selected[$key] = $this->string($key);
        }

        return $selected;
    }

    public function server(string $key, mixed $default = null): mixed
    {
        return $this->server[$key] ?? $default;
    }

    private static function normalizePath(string $path): string
    {
        if ($path === '/') {
            return '/';
        }

        return rtrim($path, '/') ?: '/';
    }
}
