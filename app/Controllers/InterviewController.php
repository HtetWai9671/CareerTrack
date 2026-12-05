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
use DateTimeImmutable;
use Throwable;

/**
 * Interview CRUD scoped to the authenticated user's applications.
 */
final class InterviewController extends Controller
{
    private const OLD_FIELDS = [
        'interview_type',
        'scheduled_at',
        'location_or_link',
        'interviewer_name',
        'outcome',
        'notes',
    ];

    private const MAX_NOTES = 10000;

    public function index(Request $request): Response
    {
        if ($response = $this->requireAuth()) {
            return $response;
        }

        $userId = Auth::id();
        if ($userId === null) {
            return $this->redirect('/login');
        }

        $view = $request->queryString('view') === 'past' ? 'past' : 'upcoming';
        $model = new InterviewModel();
        $interviews = $view === 'past'
            ? $model->pastForUser($userId, 50)
            : $model->upcomingForUser($userId, 50);

        return $this->render('interviews/index', [
            'title' => $view === 'past' ? 'Past interviews' : 'Upcoming interviews',
            'currentPath' => '/interviews',
            'view' => $view,
            'interviews' => $interviews,
        ]);
    }

    public function create(Request $request, int $id): Response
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

        return $this->render('interviews/create', [
            'title' => 'Add interview',
            'currentPath' => '/interviews',
            'application' => $application,
            'types' => $this->typeOptions(),
            'outcomes' => $this->outcomeOptions(),
            'formAction' => '/applications/' . $id . '/interviews',
            'submitLabel' => 'Save interview',
            'interview' => null,
        ]);
    }

    public function store(Request $request, int $id): Response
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

        [$raw, $data, $validator] = $this->validatedPayload($request);

        if ($validator->fails()) {
            return $this->redirectWithErrors(
                '/applications/' . $id . '/interviews/create',
                $validator->errors(),
                $raw,
                self::OLD_FIELDS,
            );
        }

        try {
            $interviewId = (new InterviewModel())->create($userId, $id, $data);
        } catch (Throwable) {
            return $this->redirectWithErrors(
                '/applications/' . $id . '/interviews/create',
                ['form' => ['The interview could not be saved. Please try again.']],
                $raw,
                self::OLD_FIELDS,
            );
        }

        return $this->redirectWithSuccess(
            '/interviews/' . $interviewId,
            'Interview created successfully.',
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

        $interview = (new InterviewModel())->findForUser($id, $userId);

        if ($interview === null) {
            return $this->notFound('Interview not found.');
        }

        return $this->render('interviews/show', [
            'title' => 'Interview details',
            'currentPath' => '/interviews',
            'interview' => $interview,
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

        $interview = (new InterviewModel())->findForUser($id, $userId);

        if ($interview === null) {
            return $this->notFound('Interview not found.');
        }

        return $this->render('interviews/edit', [
            'title' => 'Edit interview',
            'currentPath' => '/interviews',
            'application' => [
                'id' => $interview['application_id'],
                'company_name' => $interview['company_name'],
                'job_title' => $interview['job_title'],
            ],
            'interview' => $interview,
            'types' => $this->typeOptions(),
            'outcomes' => $this->outcomeOptions(),
            'formAction' => '/interviews/' . $id,
            'submitLabel' => 'Update interview',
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

        $model = new InterviewModel();
        $existing = $model->findForUser($id, $userId);

        if ($existing === null) {
            return $this->notFound('Interview not found.');
        }

        [$raw, $data, $validator] = $this->validatedPayload($request);

        if ($validator->fails()) {
            return $this->redirectWithErrors(
                '/interviews/' . $id . '/edit',
                $validator->errors(),
                $raw,
                self::OLD_FIELDS,
            );
        }

        try {
            if (!$model->updateForUser($id, $userId, $data)) {
                return $this->notFound('Interview not found.');
            }
        } catch (Throwable) {
            return $this->redirectWithErrors(
                '/interviews/' . $id . '/edit',
                ['form' => ['The interview could not be updated. Please try again.']],
                $raw,
                self::OLD_FIELDS,
            );
        }

        return $this->redirectWithSuccess(
            '/interviews/' . $id,
            'Interview updated successfully.',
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

        $interview = (new InterviewModel())->findForUser($id, $userId);

        if ($interview === null) {
            return $this->notFound('Interview not found.');
        }

        return $this->render('interviews/delete', [
            'title' => 'Delete interview',
            'currentPath' => '/interviews',
            'interview' => $interview,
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

        $model = new InterviewModel();
        $existing = $model->findForUser($id, $userId);

        if ($existing === null) {
            return $this->notFound('Interview not found.');
        }

        $applicationId = (int) $existing['application_id'];

        if (!$model->deleteForUser($id, $userId)) {
            return $this->notFound('Interview not found.');
        }

        return $this->redirectWithSuccess(
            '/applications/' . $applicationId,
            'Interview deleted successfully.',
        );
    }

    /**
     * @return array{0: array<string, string>, 1: array<string, mixed>, 2: Validator}
     */
    private function validatedPayload(Request $request): array
    {
        $raw = [
            'interview_type' => $request->string('interview_type'),
            'scheduled_at' => $request->string('scheduled_at'),
            'location_or_link' => $request->string('location_or_link'),
            'interviewer_name' => $request->string('interviewer_name'),
            'outcome' => $request->string('outcome'),
            'notes' => $request->string('notes'),
        ];

        $validator = new Validator($raw);
        $validator
            ->required('interview_type', 'Interview type')
            ->in('interview_type', 'Interview type', InterviewModel::TYPES)
            ->required('scheduled_at', 'Scheduled date and time')
            ->dateTimeLocal('scheduled_at', 'Scheduled date and time')
            ->max('location_or_link', 'Location or meeting link', 2048)
            ->max('interviewer_name', 'Interviewer', 150)
            ->required('outcome', 'Outcome')
            ->in('outcome', 'Outcome', InterviewModel::OUTCOMES)
            ->max('notes', 'Notes', self::MAX_NOTES);

        $location = $raw['location_or_link'];
        if ($location !== '' && (str_starts_with($location, 'http://') || str_starts_with($location, 'https://'))) {
            $validator->url('location_or_link', 'Location or meeting link');
        }

        $scheduledAtMysql = '';
        if ($raw['scheduled_at'] !== '') {
            $normalized = $this->normalizeDateTimeLocal($raw['scheduled_at']);
            if ($normalized === null) {
                if (($validator->errors()['scheduled_at'] ?? []) === []) {
                    $validator->add('scheduled_at', 'Scheduled date and time must be a valid date and time.');
                }
            } else {
                $scheduledAtMysql = $normalized;
            }
        }

        $data = [
            'interview_type' => $raw['interview_type'],
            'scheduled_at' => $scheduledAtMysql,
            'location_or_link' => $location !== '' ? $location : null,
            'interviewer_name' => $raw['interviewer_name'] !== '' ? $raw['interviewer_name'] : null,
            'outcome' => $raw['outcome'] !== '' ? $raw['outcome'] : 'scheduled',
            'notes' => $raw['notes'] !== '' ? $raw['notes'] : null,
        ];

        return [$raw, $data, $validator];
    }

    private function normalizeDateTimeLocal(string $value): ?string
    {
        $value = trim($value);
        $formats = ['Y-m-d\TH:i', 'Y-m-d\TH:i:s'];

        foreach ($formats as $format) {
            $date = DateTimeImmutable::createFromFormat('!' . $format, $value);
            $errors = DateTimeImmutable::getLastErrors();

            if (
                $date !== false
                && ($errors === false || (($errors['warning_count'] ?? 0) === 0 && ($errors['error_count'] ?? 0) === 0))
                && $date->format($format) === $value
            ) {
                return $date->format('Y-m-d H:i:s');
            }
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    private function typeOptions(): array
    {
        $options = [];
        foreach (InterviewModel::TYPES as $type) {
            $options[$type] = ucfirst($type);
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    private function outcomeOptions(): array
    {
        $options = [];
        foreach (InterviewModel::OUTCOMES as $outcome) {
            $options[$outcome] = ucfirst($outcome);
        }

        return $options;
    }
}
