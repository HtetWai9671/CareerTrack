<?php

declare(strict_types=1);

/** @var callable(mixed): string $e */
/** @var callable(string): list<string> $fieldErrors */
/** @var callable(string, string=): string $oldValue */
/** @var string $csrfToken */
/** @var string $csrfField */
?>
<div class="row justify-content-center">
    <div class="col-lg-6">
        <h1 class="h3 mb-3">Create your account</h1>
        <p class="text-muted">
            Register to track applications, interviews, and notes.
            Already have an account? <a href="/login">Sign in</a>.
        </p>

        <form method="post" action="/register" class="card card-body shadow-sm" novalidate>
            <?php require __DIR__ . '/../partials/forms/csrf.php'; ?>

            <?php
            $name = 'name';
            $label = 'Name';
            $type = 'text';
            $required = true;
            $value = '';
            $autocomplete = 'name';
            require __DIR__ . '/../partials/forms/input.php';
            ?>

            <?php
            $name = 'email';
            $label = 'Email';
            $type = 'email';
            $required = true;
            $value = '';
            $autocomplete = 'email';
            require __DIR__ . '/../partials/forms/input.php';
            ?>

            <?php
            $name = 'password';
            $label = 'Password';
            $type = 'password';
            $required = true;
            $value = '';
            $autocomplete = 'new-password';
            require __DIR__ . '/../partials/forms/input.php';
            ?>

            <?php
            $name = 'password_confirmation';
            $label = 'Confirm password';
            $type = 'password';
            $required = true;
            $value = '';
            $autocomplete = 'new-password';
            require __DIR__ . '/../partials/forms/input.php';
            ?>

            <?php
            $label = 'Create account';
            require __DIR__ . '/../partials/forms/submit.php';
            ?>
        </form>
    </div>
</div>
