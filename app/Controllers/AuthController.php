<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\LoginPassword;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Exceptions\DuplicateEmailException;
use App\Models\User;
use RuntimeException;
use Throwable;

/**
 * Registration, login, and logout.
 */
final class AuthController extends Controller
{
    private const REGISTER_OLD_FIELDS = ['name', 'email'];

    private const LOGIN_OLD_FIELDS = ['email'];

    private const GENERIC_LOGIN_ERROR = 'These credentials do not match our records.';

    private const RATE_LIMIT_ERROR = 'Too many attempts. Try again later.';

    private const RATE_LIMIT_UNAVAILABLE_ERROR = 'Sign in temporarily unavailable. Try again later.';

    private const REGISTER_RATE_LIMIT_ERROR = 'Too many registration attempts. Try again later.';

    private const REGISTER_RATE_LIMIT_UNAVAILABLE_ERROR = 'Registration temporarily unavailable. Try again later.';

    private const IP_LIMIT = 20;

    private const EMAIL_LIMIT = 10;

    private const WINDOW_SECONDS = 900;

    /** IP-only registration throttle (stricter than login IP budget). */
    private const REGISTER_IP_LIMIT = 10;

    private const REGISTER_WINDOW_SECONDS = 900;

    public function showRegister(Request $request): Response
    {
        if ($response = $this->requireGuest()) {
            return $response;
        }

        return $this->render('auth/register', [
            'title' => 'Create account',
            'currentPath' => '/register',
        ]);
    }

    public function register(Request $request): Response
    {
        if ($response = $this->requireGuest()) {
            return $response;
        }

        $name = trim($request->string('name'));
        $email = strtolower(trim($request->string('email')));

        // Passwords are not trimmed or normalized before hashing or comparison.
        $password = $request->input('password');
        $passwordConfirmation = $request->input('password_confirmation');
        $password = is_string($password) ? $password : '';
        $passwordConfirmation = is_string($passwordConfirmation) ? $passwordConfirmation : '';

        $input = [
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $passwordConfirmation,
        ];

        $validator = new Validator($input);
        $validator
            ->required('name', 'Name')
            ->max('name', 'Name', 100)
            ->required('email', 'Email')
            ->email('email', 'Email')
            ->max('email', 'Email', 255)
            ->required('password', 'Password')
            ->min('password', 'Password', LoginPassword::MIN_LENGTH)
            ->max('password', 'Password', LoginPassword::MAX_LENGTH)
            ->maxBytes('password', 'Password', LoginPassword::MAX_BYTES)
            ->required('password_confirmation', 'Password confirmation')
            ->confirmed('password', 'password_confirmation', 'Password');

        if ($validator->fails()) {
            return $this->redirectWithErrors(
                '/register',
                $validator->errors(),
                ['name' => $name, 'email' => $email],
                self::REGISTER_OLD_FIELDS,
            );
        }

        $ipResult = RateLimiter::attempt(
            'web_register_ip_' . $request->clientIp(),
            self::REGISTER_IP_LIMIT,
            self::REGISTER_WINDOW_SECONDS,
        );

        if ($ipResult['unavailable'] ?? false) {
            return $this->redirectWithErrors(
                '/register',
                ['form' => [self::REGISTER_RATE_LIMIT_UNAVAILABLE_ERROR]],
                ['name' => $name, 'email' => $email],
                self::REGISTER_OLD_FIELDS,
                503,
                ['Retry-After' => '60'],
            );
        }

        if (!$ipResult['allowed']) {
            $retryAfter = max(1, (int) ($ipResult['retry_after'] ?? 1));

            return $this->redirectWithErrors(
                '/register',
                ['form' => [self::REGISTER_RATE_LIMIT_ERROR]],
                ['name' => $name, 'email' => $email],
                self::REGISTER_OLD_FIELDS,
                429,
                ['Retry-After' => (string) $retryAfter],
            );
        }

        $userModel = new User();

        if ($userModel->findByEmail($email) !== null) {
            $validator->add('email', 'This email is already registered.');

            return $this->redirectWithErrors(
                '/register',
                $validator->errors(),
                ['name' => $name, 'email' => $email],
                self::REGISTER_OLD_FIELDS,
            );
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        if ($passwordHash === false) {
            Session::flash('errors', [
                'form' => ['Registration could not be completed. Please try again.'],
            ]);

            return $this->redirect('/register');
        }

        try {
            $userModel->create($name, $email, $passwordHash);
        } catch (DuplicateEmailException) {
            return $this->redirectWithErrors(
                '/register',
                ['email' => ['This email is already registered.']],
                ['name' => $name, 'email' => $email],
                self::REGISTER_OLD_FIELDS,
            );
        } catch (Throwable) {
            Session::flash('errors', [
                'form' => ['Registration could not be completed. Please try again.'],
            ]);

            return $this->redirect('/register');
        }

        return $this->redirectWithSuccess(
            '/login',
            'Account created successfully. Please sign in.',
        );
    }

    public function showLogin(Request $request): Response
    {
        if ($response = $this->requireGuest()) {
            return $response;
        }

        return $this->render('auth/login', [
            'title' => 'Sign in',
            'currentPath' => '/login',
        ]);
    }

    public function login(Request $request): Response
    {
        if ($response = $this->requireGuest()) {
            return $response;
        }

        $email = strtolower(trim($request->string('email')));
        $password = $request->input('password');
        $password = is_string($password) ? $password : '';

        $validator = new Validator([
            'email' => $email,
            'password' => $password,
        ]);
        $validator
            ->required('email', 'Email')
            ->email('email', 'Email')
            ->max('email', 'Email', 255)
            ->required('password', 'Password')
            ->max('password', 'Password', LoginPassword::MAX_LENGTH)
            ->maxBytes('password', 'Password', LoginPassword::MAX_BYTES);

        if ($validator->fails()) {
            return $this->redirectWithErrors(
                '/login',
                $validator->errors(),
                ['email' => $email],
                self::LOGIN_OLD_FIELDS,
            );
        }

        $ipResult = RateLimiter::attempt(
            'web_login_ip_' . $request->clientIp(),
            self::IP_LIMIT,
            self::WINDOW_SECONDS,
        );
        $emailResult = RateLimiter::attempt(
            'web_login_email_' . $email,
            self::EMAIL_LIMIT,
            self::WINDOW_SECONDS,
        );

        if (($ipResult['unavailable'] ?? false) || ($emailResult['unavailable'] ?? false)) {
            return $this->redirectWithErrors(
                '/login',
                ['form' => [self::RATE_LIMIT_UNAVAILABLE_ERROR]],
                ['email' => $email],
                self::LOGIN_OLD_FIELDS,
                503,
                ['Retry-After' => '60'],
            );
        }

        if (!$ipResult['allowed'] || !$emailResult['allowed']) {
            $retryAfter = max(
                (int) ($ipResult['retry_after'] ?? 1),
                (int) ($emailResult['retry_after'] ?? 1),
            );

            return $this->redirectWithErrors(
                '/login',
                ['form' => [self::RATE_LIMIT_ERROR]],
                ['email' => $email],
                self::LOGIN_OLD_FIELDS,
                429,
                ['Retry-After' => (string) max(1, $retryAfter)],
            );
        }

        $userModel = new User();
        $user = $userModel->findForLogin($email);
        $passwordHash = is_array($user) ? (string) ($user['password_hash'] ?? '') : '';

        if (!LoginPassword::isValid($user, $password)) {
            return $this->redirectWithErrors(
                '/login',
                ['form' => [self::GENERIC_LOGIN_ERROR]],
                ['email' => $email],
                self::LOGIN_OLD_FIELDS,
            );
        }

        if (password_needs_rehash($passwordHash, PASSWORD_DEFAULT)) {
            $newHash = password_hash($password, PASSWORD_DEFAULT);

            if (is_string($newHash) && $newHash !== '') {
                try {
                    $userModel->updatePasswordHash((int) $user['id'], $newHash);
                } catch (Throwable) {
                    // Verified login still proceeds if the hash update fails.
                }
            }
        }

        try {
            Auth::login([
                'id' => $user['id'],
                'name' => (string) $user['name'],
                'email' => (string) $user['email'],
            ]);
        } catch (RuntimeException) {
            Session::flash('errors', [
                'form' => ['Sign in could not be completed. Please try again.'],
            ]);

            return $this->redirect('/login');
        }

        return $this->redirectWithSuccess('/dashboard', 'Signed in successfully.');
    }

    public function logout(Request $request): Response
    {
        Auth::logout();

        return $this->redirectWithSuccess('/', 'Signed out successfully.');
    }
}
