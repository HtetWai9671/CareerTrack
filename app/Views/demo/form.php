<?php

declare(strict_types=1);

/** @var callable(mixed): string $e */
/** @var callable(string): list<string> $fieldErrors */
/** @var callable(string, string=): string $oldValue */
/** @var string $csrfToken */
/** @var string $csrfField */
?>
<div class="row justify-content-center">
    <div class="col-lg-7">
        <h1 class="h3 mb-3">Form demo</h1>
        <p class="text-muted">
            Temporary page to exercise CSRF protection, validation messages, and reusable form fields
            before authentication is built.
        </p>

        <form method="post" action="/demo/form" class="card card-body shadow-sm" novalidate>
            <?php require __DIR__ . '/../partials/forms/csrf.php'; ?>

            <?php
            $name = 'name';
            $label = 'Name';
            $type = 'text';
            $required = true;
            $value = '';
            require __DIR__ . '/../partials/forms/input.php';
            ?>

            <?php
            $name = 'email';
            $label = 'Email';
            $type = 'email';
            $required = false;
            $value = '';
            require __DIR__ . '/../partials/forms/input.php';
            ?>

            <?php
            $name = 'topic';
            $label = 'Topic';
            $required = true;
            $value = '';
            $options = [
                '' => 'Choose a topic',
                'applications' => 'Applications',
                'interviews' => 'Interviews',
                'notes' => 'Notes',
            ];
            require __DIR__ . '/../partials/forms/select.php';
            ?>

            <?php
            $name = 'message';
            $label = 'Message';
            $required = false;
            $rows = 4;
            $value = '';
            require __DIR__ . '/../partials/forms/textarea.php';
            ?>

            <?php
            $label = 'Submit demo form';
            require __DIR__ . '/../partials/forms/submit.php';
            ?>
        </form>
    </div>
</div>
