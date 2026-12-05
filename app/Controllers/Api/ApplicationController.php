<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Models\Application as ApplicationModel;
use Throwable;

/**
 * JSON CRUD for the authenticated user's applications.
 */
final class ApplicationController extends ApiController
{
    private const UINT_MAX = 4294967295;

    private const PER_PAGE_DEFAULT = 20;

    private const PER_PAGE_MAX = 100;

    private const ALLOWED_FIELDS = [
        'company_name',
        'job_title',
        'location',
        'job_url',
        'salary_min',
        'salary_max',
        'salary_currency',
        'status',
        'applied_on',
        'deadline_on',
        'description',
    ];

    public function index(Request $request): Response
    {
        $userId = $this->requireApiUser($request);
        if ($userId instanceof Response) {
            return $userId;
        }

        $page = max(1, (int) $request->queryString('page', '1'));
        $perPage = (int) $request->queryString('per_page', (string) self::PER_PAGE_DEFAULT);
        $perPage = max(1, min($perPage, self::PER_PAGE_MAX));

        $filters = [
            'q' => '',
            'status' => '',
            'applied_from' => null,
            'applied_to' => null,
            'sort' => 'newest',
        ];

        $model = new ApplicationModel();
        $total = $model->countForUserFiltered($userId, $filters);
        $totalPages = $total > 0 ? (int) ceil($total / $perPage) : 1;
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $rows = $total > 0
            ? $model->searchForUser($userId, $filters, $perPage, $offset)
            : [];

        $data = array_map(fn (array $row): array => $this->present($row, false), $rows);

        return $this->jsonData($data, 200, [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
        ]);
    }

    public function show(Request $request, int $id): Response
    {
        $userId = $this->requireApiUser($request);
        if ($userId instanceof Response) {
            return $userId;
        }

        $application = (new ApplicationModel())->findForUser($id, $userId);

        if ($application === null) {
            return $this->notFoundJson();
        }

        return $this->jsonData($this->present($application, true));
    }

    public function store(Request $request): Response
    {
        $userId = $this->requireApiUser($request);
        if ($userId instanceof Response) {
            return $userId;
        }

        $json = $this->requireJsonObject($request);
        if ($json instanceof Response) {
            return $json;
        }

        [$data, $validator] = $this->validatePayload($json, true);

        if ($validator->fails()) {
            return $this->jsonError(
                'validation_error',
                'Validation failed.',
                422,
                $validator->errors(),
            );
        }

        try {
            $id = (new ApplicationModel())->create($userId, $data);
        } catch (Throwable) {
            return $this->jsonError(
                'server_error',
                'The application could not be saved.',
                500,
            );
        }

        $application = (new ApplicationModel())->findForUser($id, $userId);

        return $this->jsonData($this->present($application ?? ['id' => $id] + $data, true), 201);
    }

    public function update(Request $request, int $id): Response
    {
        return $this->writeUpdate($request, $id, true);
    }

    public function patch(Request $request, int $id): Response
    {
        return $this->writeUpdate($request, $id, false);
    }

    public function destroy(Request $request, int $id): Response
    {
        $userId = $this->requireApiUser($request);
        if ($userId instanceof Response) {
            return $userId;
        }

        $model = new ApplicationModel();

        if ($model->findForUser($id, $userId) === null) {
            return $this->notFoundJson();
        }

        if (!$model->deleteForUser($id, $userId)) {
            return $this->notFoundJson();
        }

        return Response::empty(204);
    }

    private function writeUpdate(Request $request, int $id, bool $fullReplace): Response
    {
        $userId = $this->requireApiUser($request);
        if ($userId instanceof Response) {
            return $userId;
        }

        $json = $this->requireJsonObject($request);
        if ($json instanceof Response) {
            return $json;
        }

        $model = new ApplicationModel();
        $existing = $model->findForUser($id, $userId);

        if ($existing === null) {
            return $this->notFoundJson();
        }

        if ($fullReplace) {
            $payload = $json;
        } else {
            $payload = $this->mergeExisting($existing, $json);
        }

        [$data, $validator] = $this->validatePayload($payload, true);

        if ($validator->fails()) {
            return $this->jsonError(
                'validation_error',
                'Validation failed.',
                422,
                $validator->errors(),
            );
        }

        try {
            if (!$model->updateForUser($id, $userId, $data)) {
                return $this->notFoundJson();
            }
        } catch (Throwable) {
            return $this->jsonError(
                'server_error',
                'The application could not be updated.',
                500,
            );
        }

        $updated = $model->findForUser($id, $userId);

        return $this->jsonData($this->present($updated ?? $data, true));
    }

    /**
     * @param array<string, mixed> $json
     * @return array{0: array<string, mixed>, 1: Validator}
     */
    private function validatePayload(array $json, bool $requireAll): array
    {
        $raw = [];
        foreach (self::ALLOWED_FIELDS as $field) {
            if (!array_key_exists($field, $json)) {
                $raw[$field] = $requireAll ? '' : '';
                continue;
            }

            $value = $json[$field];
            if ($value === null) {
                $raw[$field] = '';
            } elseif (is_bool($value) || is_array($value)) {
                $raw[$field] = '';
            } else {
                $raw[$field] = trim((string) $value);
            }
        }

        if (isset($raw['salary_currency'])) {
            $raw['salary_currency'] = strtoupper($raw['salary_currency']);
        }

        $validator = new Validator($raw);
        $validator
            ->required('company_name', 'Company name')
            ->max('company_name', 'Company name', 150)
            ->required('job_title', 'Job title')
            ->max('job_title', 'Job title', 150)
            ->max('location', 'Location', 150)
            ->max('job_url', 'Job URL', 2048)
            ->url('job_url', 'Job URL')
            ->required('status', 'Status')
            ->in('status', 'Status', ApplicationModel::STATUSES)
            ->dateYmd('applied_on', 'Applied on')
            ->dateYmd('deadline_on', 'Deadline')
            ->max('description', 'Description', 5000);

        $salaryMin = $this->parseOptionalUnsignedInt($raw['salary_min'], 'salary_min', 'Minimum salary', $validator);
        $salaryMax = $this->parseOptionalUnsignedInt($raw['salary_max'], 'salary_max', 'Maximum salary', $validator);

        if ($salaryMin !== null && $salaryMax !== null && $salaryMin > $salaryMax) {
            $validator->add('salary_min', 'Minimum salary must not exceed maximum salary.');
        }

        $currency = $raw['salary_currency'];

        if ($currency !== '') {
            if (!preg_match('/^[A-Z]{3}$/', $currency)) {
                $validator->add('salary_currency', 'Currency must be a 3-letter code such as USD.');
            }
        } elseif ($salaryMin !== null || $salaryMax !== null) {
            $validator->add('salary_currency', 'Currency is required when a salary is provided.');
        }

        $data = [
            'company_name' => $raw['company_name'],
            'job_title' => $raw['job_title'],
            'location' => $raw['location'] !== '' ? $raw['location'] : null,
            'job_url' => $raw['job_url'] !== '' ? $raw['job_url'] : null,
            'salary_min' => $salaryMin,
            'salary_max' => $salaryMax,
            'salary_currency' => $currency !== '' ? $currency : null,
            'status' => $raw['status'],
            'applied_on' => $raw['applied_on'] !== '' ? $raw['applied_on'] : null,
            'deadline_on' => $raw['deadline_on'] !== '' ? $raw['deadline_on'] : null,
            'description' => $raw['description'] !== '' ? $raw['description'] : null,
        ];

        return [$data, $validator];
    }

    /**
     * @param array<string, mixed> $existing
     * @param array<string, mixed> $json
     * @return array<string, mixed>
     */
    private function mergeExisting(array $existing, array $json): array
    {
        $merged = [];

        foreach (self::ALLOWED_FIELDS as $field) {
            if (array_key_exists($field, $json)) {
                $merged[$field] = $json[$field];
            } else {
                $merged[$field] = $existing[$field] ?? null;
            }
        }

        return $merged;
    }

    private function parseOptionalUnsignedInt(
        string $value,
        string $field,
        string $label,
        Validator $validator,
    ): ?int {
        if ($value === '') {
            return null;
        }

        if (!preg_match('/^\d+$/', $value)) {
            $validator->add($field, $label . ' must be a whole number.');

            return null;
        }

        if (strlen($value) > 10 || (float) $value > self::UINT_MAX) {
            $validator->add($field, $label . ' is too large.');

            return null;
        }

        $int = (int) $value;

        if ($int < 0 || $int > self::UINT_MAX) {
            $validator->add($field, $label . ' is out of range.');

            return null;
        }

        return $int;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function present(array $row, bool $detailed): array
    {
        $data = [
            'id' => (int) ($row['id'] ?? 0),
            'company_name' => (string) ($row['company_name'] ?? ''),
            'job_title' => (string) ($row['job_title'] ?? ''),
            'location' => $row['location'] ?? null,
            'status' => (string) ($row['status'] ?? ''),
            'applied_on' => $row['applied_on'] ?? null,
            'deadline_on' => $row['deadline_on'] ?? null,
            'salary_min' => isset($row['salary_min']) && $row['salary_min'] !== null ? (int) $row['salary_min'] : null,
            'salary_max' => isset($row['salary_max']) && $row['salary_max'] !== null ? (int) $row['salary_max'] : null,
            'salary_currency' => $row['salary_currency'] ?? null,
            'created_at' => $row['created_at'] ?? null,
            'updated_at' => $row['updated_at'] ?? null,
        ];

        if ($detailed) {
            $data['job_url'] = $row['job_url'] ?? null;
            $data['description'] = $row['description'] ?? null;
        }

        return $data;
    }

    private function notFoundJson(): Response
    {
        return $this->jsonError(
            'not_found',
            'Application not found.',
            404,
        );
    }
}
