<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Shared helpers for feature controllers.
 *
 * Controllers prepare data, ask this base class to render a view inside the
 * shared layout, and return a Response. They do not echo HTML themselves.
 */
abstract class Controller
{
    /**
     * @param array<string, mixed> $data
     */
    protected function render(
        string $view,
        array $data = [],
        int $status = 200,
        string $layout = 'layouts/main',
    ): Response {
        $shared = $this->sharedViewData($data);
        $content = $this->renderView($view, array_merge($data, $shared));

        if ($layout === '') {
            return Response::html($content, $status);
        }

        $html = $this->renderView($layout, array_merge($shared, [
            'content' => $content,
            'title' => (string) ($data['title'] ?? 'CareerTrack'),
            'currentPath' => (string) ($data['currentPath'] ?? '/'),
        ]));

        return Response::html($html, $status);
    }

    protected function notFound(string $message = 'Page not found.'): Response
    {
        return $this->render('errors/404', [
            'title' => 'Page not found',
            'message' => $message,
            'currentPath' => '',
        ], 404);
    }

    protected function forbidden(string $message = 'This request could not be verified.'): Response
    {
        return $this->render('errors/403', [
            'title' => 'Request blocked',
            'message' => $message,
            'currentPath' => '',
        ], 403);
    }

    /**
     * Redirect only to a trusted local path. Rejects scheme-relative and
     * absolute URLs so user input cannot create an open redirect.
     */
    /**
     * @param array<string, string> $headers Extra headers (e.g. Retry-After)
     */
    protected function redirect(string $path, int $status = 302, array $headers = []): Response
    {
        return Response::redirect($this->safeLocalPath($path), $status, $headers);
    }

    /**
     * @param array<string, list<string>> $errors
     * @param array<string, string> $old
     * @param list<string> $allowedOldFields
     * @param array<string, string> $headers Extra headers (e.g. Retry-After)
     */
    protected function redirectWithErrors(
        string $path,
        array $errors,
        array $old = [],
        array $allowedOldFields = [],
        int $status = 302,
        array $headers = [],
    ): Response {
        Session::flash('errors', $errors);
        Session::flash('old', $this->filterOldInput($old, $allowedOldFields));

        return $this->redirect($path, $status, $headers);
    }

    protected function redirectWithSuccess(string $path, string $message): Response
    {
        Session::flash('success', $message);

        return $this->redirect($path);
    }

    /**
     * Redirect guests to the login page.
     */
    protected function requireAuth(): ?Response
    {
        if (Auth::check()) {
            return null;
        }

        Session::flash('errors', [
            'form' => ['Please sign in to continue.'],
        ]);

        return $this->redirect('/login');
    }

    /**
     * Redirect authenticated users away from guest-only pages.
     */
    protected function requireGuest(): ?Response
    {
        if (!Auth::check()) {
            return null;
        }

        return $this->redirect('/dashboard');
    }

    /**
     * Escape text before it is placed in HTML.
     */
    protected function e(mixed $value): string
    {
        return htmlspecialchars(
            (string) $value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function sharedViewData(array $data): array
    {
        $flash = Session::pullAllFlash();
        $errors = is_array($flash['errors'] ?? null) ? $flash['errors'] : [];
        $old = is_array($flash['old'] ?? null) ? $flash['old'] : [];
        $success = is_string($flash['success'] ?? null) ? $flash['success'] : null;

        /** @var array<string, list<string>> $normalizedErrors */
        $normalizedErrors = [];
        foreach ($errors as $field => $messages) {
            if (is_string($field) && is_array($messages)) {
                $normalizedErrors[$field] = array_values(array_map('strval', $messages));
            }
        }

        /** @var array<string, string> $normalizedOld */
        $normalizedOld = [];
        foreach ($old as $field => $value) {
            if (is_string($field) && is_string($value)) {
                $normalizedOld[$field] = $value;
            }
        }

        $e = fn (mixed $value): string => $this->e($value);
        $authUser = Auth::user();

        return [
            'e' => $e,
            'csrfToken' => Csrf::token(),
            'csrfField' => Csrf::FIELD_NAME,
            'errors' => $normalizedErrors,
            'old' => $normalizedOld,
            'success' => $success,
            'oldValue' => static function (string $key, string $default = '') use ($normalizedOld): string {
                return $normalizedOld[$key] ?? $default;
            },
            'fieldErrors' => static function (string $key) use ($normalizedErrors): array {
                return $normalizedErrors[$key] ?? [];
            },
            'currentPath' => (string) ($data['currentPath'] ?? '/'),
            'title' => (string) ($data['title'] ?? 'CareerTrack'),
            'isAuthenticated' => $authUser !== null,
            'authUser' => $authUser,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderView(string $view, array $data): string
    {
        $path = dirname(__DIR__) . '/Views/' . $view . '.php';

        if (!is_file($path)) {
            throw new RuntimeException('View not found: ' . $view);
        }

        extract($data, EXTR_SKIP);

        ob_start();
        require $path;

        return (string) ob_get_clean();
    }

    /**
     * @param array<string, string> $old
     * @param list<string> $allowedFields
     * @return array<string, string>
     */
    private function filterOldInput(array $old, array $allowedFields): array
    {
        $filtered = [];
        $blocked = [Csrf::FIELD_NAME, 'password', 'password_confirmation', 'current_password'];

        foreach ($allowedFields as $field) {
            if (in_array($field, $blocked, true)) {
                continue;
            }

            if (!array_key_exists($field, $old)) {
                continue;
            }

            $value = $old[$field];
            $filtered[$field] = is_string($value) ? $value : '';
        }

        return $filtered;
    }

    private function safeLocalPath(string $path): string
    {
        $path = trim($path);

        if ($path === '' || !str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return '/';
        }

        if (str_contains($path, '://') || str_contains($path, '\\')) {
            return '/';
        }

        return $path;
    }
}
