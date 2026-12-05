<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Models\Application as ApplicationModel;
use App\Models\Note as NoteModel;
use Throwable;

/**
 * Application note CRUD scoped to the authenticated user.
 */
final class NoteController extends Controller
{
    private const OLD_FIELDS = ['body'];

    private const MAX_BODY = 10000;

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

        return $this->render('notes/create', [
            'title' => 'Add note',
            'currentPath' => '/applications',
            'application' => $application,
            'formAction' => '/applications/' . $id . '/notes',
            'submitLabel' => 'Save note',
            'note' => null,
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
                '/applications/' . $id . '/notes/create',
                $validator->errors(),
                $raw,
                self::OLD_FIELDS,
            );
        }

        try {
            (new NoteModel())->create($userId, $id, $data);
        } catch (Throwable) {
            return $this->redirectWithErrors(
                '/applications/' . $id . '/notes/create',
                ['form' => ['The note could not be saved. Please try again.']],
                $raw,
                self::OLD_FIELDS,
            );
        }

        return $this->redirectWithSuccess(
            '/applications/' . $id,
            'Note created successfully.',
        );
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

        $note = (new NoteModel())->findForUser($id, $userId);

        if ($note === null) {
            return $this->notFound('Note not found.');
        }

        return $this->render('notes/edit', [
            'title' => 'Edit note',
            'currentPath' => '/applications',
            'application' => [
                'id' => $note['application_id'],
                'company_name' => $note['company_name'],
                'job_title' => $note['job_title'],
            ],
            'note' => $note,
            'formAction' => '/notes/' . $id,
            'submitLabel' => 'Update note',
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

        $model = new NoteModel();
        $existing = $model->findForUser($id, $userId);

        if ($existing === null) {
            return $this->notFound('Note not found.');
        }

        $applicationId = (int) $existing['application_id'];
        [$raw, $data, $validator] = $this->validatedPayload($request);

        if ($validator->fails()) {
            return $this->redirectWithErrors(
                '/notes/' . $id . '/edit',
                $validator->errors(),
                $raw,
                self::OLD_FIELDS,
            );
        }

        try {
            if (!$model->updateForUser($id, $userId, $data)) {
                return $this->notFound('Note not found.');
            }
        } catch (Throwable) {
            return $this->redirectWithErrors(
                '/notes/' . $id . '/edit',
                ['form' => ['The note could not be updated. Please try again.']],
                $raw,
                self::OLD_FIELDS,
            );
        }

        return $this->redirectWithSuccess(
            '/applications/' . $applicationId,
            'Note updated successfully.',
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

        $note = (new NoteModel())->findForUser($id, $userId);

        if ($note === null) {
            return $this->notFound('Note not found.');
        }

        return $this->render('notes/delete', [
            'title' => 'Delete note',
            'currentPath' => '/applications',
            'note' => $note,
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

        $model = new NoteModel();
        $existing = $model->findForUser($id, $userId);

        if ($existing === null) {
            return $this->notFound('Note not found.');
        }

        $applicationId = (int) $existing['application_id'];

        if (!$model->deleteForUser($id, $userId)) {
            return $this->notFound('Note not found.');
        }

        return $this->redirectWithSuccess(
            '/applications/' . $applicationId,
            'Note deleted successfully.',
        );
    }

    /**
     * @return array{0: array<string, string>, 1: array{body: string}, 2: Validator}
     */
    private function validatedPayload(Request $request): array
    {
        $raw = [
            'body' => $request->string('body'),
        ];

        $validator = new Validator($raw);
        $validator
            ->required('body', 'Note')
            ->max('body', 'Note', self::MAX_BODY);

        $data = [
            'body' => $raw['body'],
        ];

        return [$raw, $data, $validator];
    }
}
