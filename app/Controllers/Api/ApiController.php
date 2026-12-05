<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\ApiAuth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;

/**
 * Shared JSON helpers for API controllers.
 */
abstract class ApiController extends Controller
{
    protected function jsonData(mixed $data, int $status = 200, ?array $meta = null): Response
    {
        $payload = ['data' => $data];

        if ($meta !== null) {
            $payload['meta'] = $meta;
        }

        return Response::json($payload, $status);
    }

    /**
     * @param array<string, list<string>>|null $details
     * @param array<string, string> $headers
     */
    protected function jsonError(
        string $code,
        string $message,
        int $status,
        ?array $details = null,
        array $headers = [],
    ): Response {
        $error = [
            'code' => $code,
            'message' => $message,
        ];

        if ($details !== null) {
            $error['details'] = $details;
        }

        return Response::json(['error' => $error], $status, $headers);
    }

    protected function requireApiUser(Request $request): Response|int
    {
        $userId = ApiAuth::userId($request);

        if ($userId === null) {
            return $this->jsonError(
                'unauthenticated',
                'Valid Bearer token required.',
                401,
            );
        }

        return $userId;
    }

    protected function requireJsonObject(Request $request): Response|array
    {
        if (!$request->isJsonContentType()) {
            return $this->jsonError(
                'invalid_content_type',
                'Content-Type must be application/json.',
                400,
            );
        }

        if ($request->jsonParseFailed()) {
            return $this->jsonError(
                'invalid_json',
                'Request body must be valid JSON.',
                400,
            );
        }

        $json = $request->json();

        if ($json === null) {
            return $this->jsonError(
                'invalid_json',
                'Request body must be a JSON object.',
                400,
            );
        }

        return $json;
    }
}
