<?php

declare(strict_types=1);

namespace App\Core;

/**
 * HTTP response that will be sent to the browser or API client.
 *
 * Controllers build a Response and return it. The front controller calls
 * send() once at the end of the request. Security headers are applied when
 * headers are read or sent (see SecurityHeaders).
 */
final class Response
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        private string $body = '',
        private int $status = 200,
        private array $headers = [],
    ) {
    }

    public static function html(string $body, int $status = 200): self
    {
        return new self($body, $status, [
            'Content-Type' => 'text/html; charset=UTF-8',
        ]);
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, string> $headers
     */
    public static function json(array $payload, int $status = 200, array $headers = []): self
    {
        $body = json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );

        return new self($body, $status, array_merge([
            'Content-Type' => 'application/json; charset=UTF-8',
        ], $headers));
    }

    public static function empty(int $status = 204): self
    {
        return new self('', $status);
    }

    /**
     * @param array<string, string> $headers Extra headers (e.g. Retry-After)
     */
    public static function redirect(string $location, int $status = 302, array $headers = []): self
    {
        return new self('', $status, array_merge([
            'Location' => $location,
        ], $headers));
    }

    public function status(): int
    {
        return $this->status;
    }

    public function body(): string
    {
        return $this->body;
    }

    /**
     * Headers including SecurityHeaders (managed security keys always win).
     *
     * @return array<string, string>
     */
    public function headers(): array
    {
        return SecurityHeaders::apply($this->headers);
    }

    public function send(): void
    {
        foreach ($this->headers() as $name => $value) {
            // Passing status with Location prevents PHP from forcing 302 when
            // the response intentionally uses 429/503 (or other non-3xx codes).
            if (strcasecmp($name, 'Location') === 0) {
                header($name . ': ' . $value, true, $this->status);
            } else {
                header($name . ': ' . $value);
            }
        }

        // Re-assert after headers: PHP may still adjust status on Location.
        http_response_code($this->status);

        echo $this->body;
    }
}
