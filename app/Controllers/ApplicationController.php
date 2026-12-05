<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Models\Application as ApplicationModel;
use App\Models\Interview as InterviewModel;
use App\Models\Note as NoteModel;
use DateTimeImmutable;
use Throwable;

/**
 * Job application CRUD for the authenticated user only.
 */
final class ApplicationController extends Controller
{
    private const UINT_MAX = 4294967295;

    private const PER_PAGE = 10;

    private const MAX_SEARCH_LENGTH = 100;

    private const OLD_FIELDS = [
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
        if ($response = $this->requireAuth()) {
            return $response;
        }

        $userId = Auth::id();
        if ($userId === null) {
            return $this->requireAuth() ?? $this->redirect('/login');
        }

        $filters = $this->listFilters($request);
        $model = new ApplicationModel();
        $total = $model->countForUserFiltered($userId, $filters);
        $totalPages = $total > 0 ? (int) ceil($total / self::PER_PAGE) : 1;
        $page = min(max(1, $filters['page']), $totalPages);
        $offset = ($page - 1) * self::PER_PAGE;

        $applications = $total > 0
            ? $model->searchForUser($userId, $filters, self::PER_PAGE, $offset)
            : [];

        $queryParams = [
            'q' => $filters['q'],
            'status' => $filters['status'],
            'applied_from' => $filters['applied_from'] ?? '',
            'applied_to' => $filters['applied_to'] ?? '',
            'sort' => $filters['sort'],
        ];

        return $this->render('applications/index', [
            'title' => 'Applications',
            'currentPath' => '/applications',
            'applications' => $applications,
            'filters' => $filters,
            'queryParams' => $queryParams,
            'statuses' => $this->statusOptions(),
            'sortOptions' => $this->sortOptions(),
            'total' => $total,
            'page' => $page,
            'perPage' => self::PER_PAGE,
            'totalPages' => $totalPages,
            'hasFilters' => $this->hasActiveFilters($filters),
            'buildPageUrl' => static function (int $targetPage) use ($queryParams): string {
                $params = array_filter(
                    [...$queryParams, 'page' => (string) $targetPage],
                    static fn (string $value): bool => $value !== ''
                );

                if ($params === []) {
                    return '/applications';
                }

                return '/applications?' . http_build_query($params);
            },
        ]);
    }

    public function create(Request $request): Response
    {
        if ($response = $this->requireAuth()) {
            return $response;
        }

        return $this->render('applications/create', [
            'title' => 'Add application',
            'currentPath' => '/applications/create',
            'statuses' => $this->statusOptions(),
            'formAction' => '/applications',
            'submitLabel' => 'Save application',
        ]);
    }

    public function store(Request $request): Response
    {
        if ($response = $this->requireAuth()) {
            return $response;
        }

        $userId = Auth::id();
        if ($userId === null) {
            return $this->redirect('/login');
        }

        [$raw, $data, $validator] = $this->validatedPayload($request);

        if ($validator->fails()) {
            return $this->redirectWithErrors(
                '/applications/create',
                $validator->errors(),
                $raw,
                self::OLD_FIELDS,
            );
        }

        try {
            $id = (new ApplicationModel())->create($userId, $data);
        } catch (Throwable) {
            return $this->redirectWithErrors(
                '/applications/create',
                ['form' => ['The application could not be saved. Please try again.']],
                $raw,
                self::OLD_FIELDS,
            );
        }

        return $this->redirectWithSuccess(
            '/applications/' . $id,
            'Application created successfully.',
        );
    }

    public function show(Request $request, int $id): Response
    {
        if ($response = $this->requireAuth()) {
            return $response;
        }

        $userId = Auth::id();
        if ($userId === null) {
            return $this->redirect('/login');
        }

        $model = new ApplicationModel();
        $application = $model->findForUser($id, $userId);

        if ($application === null) {
            return $this->notFound('Application not found.');
        }

        return $this->render('applications/show', [
            'title' => (string) $application['company_name'],
            'currentPath' => '/applications',
            'application' => $application,
            'history' => $model->statusHistoryForUser($id, $userId),
            'interviews' => (new InterviewModel())->forApplication($id, $userId),
            'notes' => (new NoteModel())->forApplication($id, $userId),
        ]);
    }

    public function edit(Request $request, int $id): Response
    {
        if ($response = $this->requireAuth()) {
            return $response;
        }

        $userId = Auth::id();
        if ($userId === null) {
            return $this->redirect('/login');
        }

        $application = (new ApplicationModel())->findForUser($id, $userId);

        if ($application === null) {
            return $this->notFound('Application not found.');
        }

        return $this->render('applications/edit', [
            'title' => 'Edit application',
            'currentPath' => '/applications',
            'application' => $application,
            'statuses' => $this->statusOptions(),
            'formAction' => '/applications/' . $id,
            'submitLabel' => 'Update application',
        ]);
    }

    public function update(Request $request, int $id): Response
    {
        if ($response = $this->requireAuth()) {
            return $response;
        }

        $userId = Auth::id();
        if ($userId === null) {
            return $this->redirect('/login');
        }

        $model = new ApplicationModel();
        $existing = $model->findForUser($id, $userId);

        if ($existing === null) {
            return $this->notFound('Application not found.');
        }

        [$raw, $data, $validator] = $this->validatedPayload($request);

        if ($validator->fails()) {
            return $this->redirectWithErrors(
                '/applications/' . $id . '/edit',
                $validator->errors(),
                $raw,
                self::OLD_FIELDS,
            );
        }

        try {
            $updated = $model->updateForUser($id, $userId, $data);
        } catch (Throwable) {
            return $this->redirectWithErrors(
                '/applications/' . $id . '/edit',
                ['form' => ['The application could not be updated. Please try again.']],
                $raw,
                self::OLD_FIELDS,
            );
        }

        if (!$updated) {
            return $this->notFound('Application not found.');
        }

        return $this->redirectWithSuccess(
            '/applications/' . $id,
            'Application updated successfully.',
        );
    }

    public function confirmDelete(Request $request, int $id): Response
    {
        if ($response = $this->requireAuth()) {
            return $response;
        }

        $userId = Auth::id();
        if ($userId === null) {
            return $this->redirect('/login');
        }

        $application = (new ApplicationModel())->findForUser($id, $userId);

        if ($application === null) {
            return $this->notFound('Application not found.');
        }

        return $this->render('applications/delete', [
            'title' => 'Delete application',
            'currentPath' => '/applications',
            'application' => $application,
        ]);
    }

    public function destroy(Request $request, int $id): Response
    {
        if ($response = $this->requireAuth()) {
            return $response;
        }

        $userId = Auth::id();
        if ($userId === null) {
            return $this->redirect('/login');
        }

        $model = new ApplicationModel();

        // Recheck ownership at delete time.
        if ($model->findForUser($id, $userId) === null) {
            return $this->notFound('Application not found.');
        }

        if (!$model->deleteForUser($id, $userId)) {
            return $this->notFound('Application not found.');
        }

        return $this->redirectWithSuccess(
            '/applications',
            'Application deleted successfully.',
        );
    }

    /**
     * @return array{0: array<string, string>, 1: array<string, mixed>, 2: Validator}
     */
    private function validatedPayload(Request $request): array
    {
        $raw = [
            'company_name' => $request->string('company_name'),
            'job_title' => $request->string('job_title'),
            'location' => $request->string('location'),
            'job_url' => $request->string('job_url'),
            'salary_min' => $request->string('salary_min'),
            'salary_max' => $request->string('salary_max'),
            'salary_currency' => strtoupper($request->string('salary_currency')),
            'status' => $request->string('status'),
            'applied_on' => $request->string('applied_on'),
            'deadline_on' => $request->string('deadline_on'),
            'description' => $request->string('description'),
        ];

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

        return [$raw, $data, $validator];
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
     * @return array{
     *   q: string,
     *   status: string,
     *   applied_from: ?string,
     *   applied_to: ?string,
     *   sort: string,
     *   page: int
     * }
     */
    private function listFilters(Request $request): array
    {
        $q = $request->queryString('q');

        if (mb_strlen($q) > self::MAX_SEARCH_LENGTH) {
            $q = mb_substr($q, 0, self::MAX_SEARCH_LENGTH);
        }

        $status = $request->queryString('status');

        if ($status !== '' && !in_array($status, ApplicationModel::STATUSES, true)) {
            $status = '';
        }

        $appliedFrom = $this->optionalDate($request->queryString('applied_from'));
        $appliedTo = $this->optionalDate($request->queryString('applied_to'));

        if ($appliedFrom !== null && $appliedTo !== null && $appliedFrom > $appliedTo) {
            $appliedFrom = null;
            $appliedTo = null;
        }

        $sort = $request->queryString('sort');

        if (!array_key_exists($sort, ApplicationModel::SORT_ORDERS)) {
            $sort = 'newest';
        }

        $pageRaw = $request->queryString('page');
        $page = 1;

        if ($pageRaw !== '' && ctype_digit($pageRaw)) {
            $page = (int) $pageRaw;
        }

        if ($page < 1) {
            $page = 1;
        }

        if ($page > 100000) {
            $page = 100000;
        }

        return [
            'q' => $q,
            'status' => $status,
            'applied_from' => $appliedFrom,
            'applied_to' => $appliedTo,
            'sort' => $sort,
            'page' => $page,
        ];
    }

    private function optionalDate(string $value): ?string
    {
        if ($value === '') {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = DateTimeImmutable::getLastErrors();

        if (
            $date === false
            || ($errors !== false && (($errors['warning_count'] ?? 0) > 0 || ($errors['error_count'] ?? 0) > 0))
            || $date->format('Y-m-d') !== $value
        ) {
            return null;
        }

        return $value;
    }

    /**
     * @param array{
     *   q: string,
     *   status: string,
     *   applied_from: ?string,
     *   applied_to: ?string,
     *   sort: string,
     *   page: int
     * } $filters
     */
    private function hasActiveFilters(array $filters): bool
    {
        return $filters['q'] !== ''
            || $filters['status'] !== ''
            || $filters['applied_from'] !== null
            || $filters['applied_to'] !== null
            || $filters['sort'] !== 'newest';
    }

    /**
     * @return array<string, string>
     */
    private function statusOptions(): array
    {
        $options = [];

        foreach (ApplicationModel::STATUSES as $status) {
            $options[$status] = ucfirst($status);
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    private function sortOptions(): array
    {
        return [
            'newest' => 'Newest first',
            'oldest' => 'Oldest first',
            'company_asc' => 'Company A–Z',
            'company_desc' => 'Company Z–A',
            'deadline_asc' => 'Deadline (earliest first)',
        ];
    }
}
