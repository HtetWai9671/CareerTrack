<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;

/**
 * Temporary form used to verify CSRF, validation, flash messages, and old input.
 *
 * Authentication forms will reuse the same partials and helpers later.
 */
final class DemoFormController extends Controller
{
    private const ALLOWED_OLD_FIELDS = ['name', 'email', 'topic', 'message'];

    public function show(Request $request): Response
    {
        return $this->render('demo/form', [
            'title' => 'Form demo',
            'currentPath' => '/demo/form',
        ]);
    }

    public function store(Request $request): Response
    {
        $input = $request->only(self::ALLOWED_OLD_FIELDS);

        $validator = new Validator($input);
        $validator
            ->required('name', 'Name')
            ->max('name', 'Name', 100)
            ->email('email', 'Email')
            ->max('email', 'Email', 255)
            ->required('topic', 'Topic')
            ->max('message', 'Message', 1000);

        if ($validator->fails()) {
            return $this->redirectWithErrors(
                '/demo/form',
                $validator->errors(),
                $input,
                self::ALLOWED_OLD_FIELDS,
            );
        }

        return $this->redirectWithSuccess(
            '/demo/form',
            'Demo form submitted successfully. CSRF and validation are working.',
        );
    }
}
