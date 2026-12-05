<?php

declare(strict_types=1);

namespace App\Core;

use App\Controllers\ErrorController;
use InvalidArgumentException;
use RuntimeException;

/**
 * Maps HTTP methods and paths to controller actions.
 *
 * Exact paths keep their previous behavior. Patterns may include a single
 * placeholder style, {id}, which matches a positive integer and is anchored
 * to the full path. Matched non-API POST routes are CSRF-checked before the
 * action runs. API routes under /api/ skip CSRF (Bearer token auth).
 */
final class Router
{
    /**
     * @var array<int, array{
     *   method: string,
     *   path: string,
     *   regex: ?string,
     *   handler: array{0: class-string, 1: string}
     * }>
     */
    private array $routes = [];

    /**
     * @param array{0: class-string, 1: string} $handler
     */
    public function get(string $path, array $handler): void
    {
        $this->add('GET', $path, $handler);
    }

    /**
     * @param array{0: class-string, 1: string} $handler
     */
    public function post(string $path, array $handler): void
    {
        $this->add('POST', $path, $handler);
    }

    /**
     * @param array{0: class-string, 1: string} $handler
     */
    public function put(string $path, array $handler): void
    {
        $this->add('PUT', $path, $handler);
    }

    /**
     * @param array{0: class-string, 1: string} $handler
     */
    public function patch(string $path, array $handler): void
    {
        $this->add('PATCH', $path, $handler);
    }

    /**
     * @param array{0: class-string, 1: string} $handler
     */
    public function delete(string $path, array $handler): void
    {
        $this->add('DELETE', $path, $handler);
    }

    public function dispatch(Request $request): Response
    {
        $method = $request->method();
        $path = $request->path();
        $pathHasRoute = false;
        $methodMatched = false;

        foreach ($this->routes as $route) {
            if ($this->match($route, $path) !== null) {
                $pathHasRoute = true;
            }

            if ($route['method'] !== $method) {
                continue;
            }

            $params = $this->match($route, $path);

            if ($params === null) {
                continue;
            }

            $methodMatched = true;

            if (
                $method === 'POST'
                && !$this->isApiPath($route['path'])
                && !$this->csrfIsValid($request)
            ) {
                return $this->run([ErrorController::class, 'showForbidden'], $request);
            }

            return $this->run($route['handler'], $request, $params);
        }

        if ($request->isApi() && $pathHasRoute && !$methodMatched) {
            return Response::json([
                'error' => [
                    'code' => 'method_not_allowed',
                    'message' => 'HTTP method not allowed for this endpoint.',
                ],
            ], 405);
        }

        if ($request->isApi()) {
            return Response::json([
                'error' => [
                    'code' => 'not_found',
                    'message' => 'Resource not found.',
                ],
            ], 404);
        }

        return $this->run([ErrorController::class, 'showNotFound'], $request);
    }

    /**
     * @param array{method: string, path: string, regex: ?string, handler: array{0: class-string, 1: string}} $route
     * @return list<int>|null
     */
    private function match(array $route, string $path): ?array
    {
        if ($route['regex'] === null) {
            return $route['path'] === $path ? [] : null;
        }

        if (!preg_match($route['regex'], $path, $matches)) {
            return null;
        }

        $ids = [];

        for ($i = 1, $count = count($matches); $i < $count; $i++) {
            if (!array_key_exists($i, $matches) || !is_string($matches[$i]) || !ctype_digit($matches[$i])) {
                return null;
            }

            $id = (int) $matches[$i];

            if ($id < 1) {
                return null;
            }

            $ids[] = $id;
        }

        return $ids;
    }

    private function csrfIsValid(Request $request): bool
    {
        $token = $request->input(Csrf::FIELD_NAME);

        return Csrf::validate(is_string($token) ? $token : null);
    }

    private function isApiPath(string $path): bool
    {
        return str_starts_with($path, '/api/');
    }

    /**
     * @param array{0: class-string, 1: string} $handler
     */
    private function add(string $method, string $path, array $handler): void
    {
        if (count($handler) !== 2 || !is_string($handler[0]) || !is_string($handler[1])) {
            throw new InvalidArgumentException('Route handler must be [ControllerClass::class, \'action\'].');
        }

        $normalized = $this->normalizePath($path);

        $this->routes[] = [
            'method' => strtoupper($method),
            'path' => $normalized,
            'regex' => $this->compileRegex($normalized),
            'handler' => [$handler[0], $handler[1]],
        ];
    }

    private function compileRegex(string $path): ?string
    {
        if (!str_contains($path, '{id}')) {
            return null;
        }

        if (preg_match('/\{(?!id\})[^}]+\}/', $path) === 1) {
            throw new InvalidArgumentException('Only the {id} route placeholder is supported.');
        }

        $parts = explode('{id}', $path);
        $regex = '';

        foreach ($parts as $index => $part) {
            $regex .= preg_quote($part, '#');

            if ($index < count($parts) - 1) {
                $regex .= '([1-9][0-9]*)';
            }
        }

        return '#^' . $regex . '$#';
    }

    /**
     * @param array{0: class-string, 1: string} $handler
     * @param list<int> $params
     */
    private function run(array $handler, Request $request, array $params = []): Response
    {
        [$class, $action] = $handler;

        if (!class_exists($class)) {
            throw new RuntimeException('Controller not found: ' . $class);
        }

        $controller = new $class();

        if (!method_exists($controller, $action)) {
            throw new RuntimeException('Controller action not found: ' . $class . '::' . $action);
        }

        $response = $controller->{$action}($request, ...$params);

        if (!$response instanceof Response) {
            throw new RuntimeException($class . '::' . $action . ' must return a Response.');
        }

        return $response;
    }

    private function normalizePath(string $path): string
    {
        if ($path === '/') {
            return '/';
        }

        return rtrim($path, '/') ?: '/';
    }
}
