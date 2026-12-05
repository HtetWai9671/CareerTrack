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
        <h1 class="h3 mb-3">Sign in</h1>
        <p class="text-muted">
            Enter your email and password.
            <a href="/register">Create an account</a> if you do not have one yet.
        </p>

        <form method="post" action="/login" class="card card-body shadow-sm" novalidate>
            <?php require __DIR__ . '/../partials/forms/csrf.php'; ?>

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
            $autocomplete = 'current-password';
            require __DIR__ . '/../partials/forms/input.php';
            ?>

            <?php
            $label = 'Sign in';
            require __DIR__ . '/../partials/forms/submit.php';
            ?>
        </form>
    </div>
</div>
