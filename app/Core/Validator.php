<?php

declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;

/**
 * Small server-side validator for form input.
 *
 * Rules are explicit and easy to read. Feature controllers choose which
 * fields to validate and which old values to flash back to the form.
 */
final class Validator
{
    /** @var array<string, list<string>> */
    private array $errors = [];

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(private readonly array $data)
    {
    }

    public function required(string $field, string $label): self
    {
        $value = $this->data[$field] ?? null;

        if ($value === null || trim((string) $value) === '') {
            $this->addError($field, $label . ' is required.');
        }

        return $this;
    }

    public function email(string $field, string $label): self
    {
        $value = trim((string) ($this->data[$field] ?? ''));

        if ($value === '') {
            return $this;
        }

        if (filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            $this->addError($field, $label . ' must be a valid email address.');
        }

        return $this;
    }

    public function min(string $field, string $label, int $min): self
    {
        $value = (string) ($this->data[$field] ?? '');

        if ($value !== '' && mb_strlen($value) < $min) {
            $this->addError($field, $label . ' must be at least ' . $min . ' characters.');
        }

        return $this;
    }

    public function max(string $field, string $label, int $max): self
    {
        $value = (string) ($this->data[$field] ?? '');

        if ($value !== '' && mb_strlen($value) > $max) {
            $this->addError($field, $label . ' must be at most ' . $max . ' characters.');
        }

        return $this;
    }

    /**
     * Maximum length in bytes (strlen). Does not trim.
     * Used for bcrypt-oriented password limits where characters ≠ bytes.
     */
    public function maxBytes(string $field, string $label, int $maxBytes): self
    {
        $value = (string) ($this->data[$field] ?? '');

        if ($value !== '' && strlen($value) > $maxBytes) {
            $this->addError($field, $label . ' must be at most ' . $maxBytes . ' bytes.');
        }

        return $this;
    }

    /**
     * @param list<string> $allowed
     */
    public function in(string $field, string $label, array $allowed): self
    {
        $value = (string) ($this->data[$field] ?? '');

        if ($value === '') {
            return $this;
        }

        if (!in_array($value, $allowed, true)) {
            $this->addError($field, $label . ' is invalid.');
        }

        return $this;
    }

    public function url(string $field, string $label): self
    {
        $value = trim((string) ($this->data[$field] ?? ''));

        if ($value === '') {
            return $this;
        }

        if (filter_var($value, FILTER_VALIDATE_URL) === false) {
            $this->addError($field, $label . ' must be a valid URL.');

            return $this;
        }

        $scheme = strtolower((string) (parse_url($value, PHP_URL_SCHEME) ?? ''));

        if ($scheme !== 'http' && $scheme !== 'https') {
            $this->addError($field, $label . ' must start with http:// or https://.');
        }

        return $this;
    }

    public function dateYmd(string $field, string $label): self
    {
        $value = trim((string) ($this->data[$field] ?? ''));

        if ($value === '') {
            return $this;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = DateTimeImmutable::getLastErrors();

        if (
            $date === false
            || ($errors !== false && (($errors['warning_count'] ?? 0) > 0 || ($errors['error_count'] ?? 0) > 0))
            || $date->format('Y-m-d') !== $value
        ) {
            $this->addError($field, $label . ' must be a valid date (YYYY-MM-DD).');
        }

        return $this;
    }

    /**
     * Accept HTML datetime-local values: Y-m-d\TH:i or Y-m-d\TH:i:s.
     */
    public function dateTimeLocal(string $field, string $label): self
    {
        $value = trim((string) ($this->data[$field] ?? ''));

        if ($value === '') {
            return $this;
        }

        $formats = ['Y-m-d\TH:i', 'Y-m-d\TH:i:s'];
        $matched = false;

        foreach ($formats as $format) {
            $date = DateTimeImmutable::createFromFormat('!' . $format, $value);
            $errors = DateTimeImmutable::getLastErrors();

            if (
                $date !== false
                && ($errors === false || (($errors['warning_count'] ?? 0) === 0 && ($errors['error_count'] ?? 0) === 0))
                && $date->format($format) === $value
            ) {
                $matched = true;
                break;
            }
        }

        if (!$matched) {
            $this->addError($field, $label . ' must be a valid date and time.');
        }

        return $this;
    }

    /**
     * Ensure $field matches $confirmationField using the raw stored values.
     * Passwords are not trimmed or normalized before this comparison.
     */
    public function confirmed(string $field, string $confirmationField, string $label): self
    {
        $value = (string) ($this->data[$field] ?? '');
        $confirmation = (string) ($this->data[$confirmationField] ?? '');

        if ($value !== $confirmation) {
            $this->addError($confirmationField, $label . ' confirmation does not match.');
        }

        return $this;
    }

    public function add(string $field, string $message): self
    {
        $this->addError($field, $message);

        return $this;
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    public function passes(): bool
    {
        return $this->errors === [];
    }

    /**
     * @return array<string, list<string>>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    private function addError(string $field, string $message): void
    {
        $this->errors[$field][] = $message;
    }
}
