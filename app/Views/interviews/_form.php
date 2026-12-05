<?php

declare(strict_types=1);

/** @var callable(mixed): string $e */
/** @var callable(string): list<string> $fieldErrors */
/** @var callable(string, string=): string $oldValue */
/** @var string $csrfToken */
/** @var string $csrfField */
/** @var string $formAction */
/** @var string $submitLabel */
/** @var array<string, string> $types */
/** @var array<string, string> $outcomes */
/** @var array<string, mixed>|null $interview */

$interview = $interview ?? null;

$scheduledDefault = '';
if (is_array($interview) && !empty($interview['scheduled_at'])) {
    $rawScheduled = (string) $interview['scheduled_at'];
    $scheduledDefault = str_replace(' ', 'T', substr($rawScheduled, 0, 16));
}

$defaults = [
    'interview_type' => is_array($interview) ? (string) ($interview['interview_type'] ?? 'phone') : 'phone',
    'scheduled_at' => $scheduledDefault,
    'location_or_link' => is_array($interview) ? (string) ($interview['location_or_link'] ?? '') : '',
    'interviewer_name' => is_array($interview) ? (string) ($interview['interviewer_name'] ?? '') : '',
    'outcome' => is_array($interview) ? (string) ($interview['outcome'] ?? 'scheduled') : 'scheduled',
    'notes' => is_array($interview) ? (string) ($interview['notes'] ?? '') : '',
];
?>
<form method="post" action="<?= $e($formAction) ?>" class="card card-body shadow-sm" novalidate>
    <?php require __DIR__ . '/../partials/forms/csrf.php'; ?>

    <?php
    $name = 'interview_type';
    $label = 'Interview type';
    $options = $types;
    $required = true;
    $value = $defaults['interview_type'];
    require __DIR__ . '/../partials/forms/select.php';
    ?>

    <?php
    $name = 'scheduled_at';
    $label = 'Scheduled date and time';
    $type = 'datetime-local';
    $required = true;
    $value = $defaults['scheduled_at'];
    $autocomplete = 'off';
    require __DIR__ . '/../partials/forms/input.php';
    ?>

    <?php
    $name = 'location_or_link';
    $label = 'Location or meeting link';
    $type = 'text';
    $required = false;
    $value = $defaults['location_or_link'];
    $autocomplete = 'on';
    require __DIR__ . '/../partials/forms/input.php';
    ?>

    <?php
    $name = 'interviewer_name';
    $label = 'Interviewer';
    $type = 'text';
    $required = false;
    $value = $defaults['interviewer_name'];
    $autocomplete = 'name';
    require __DIR__ . '/../partials/forms/input.php';
    ?>

    <?php
    $name = 'outcome';
    $label = 'Outcome';
    $options = $outcomes;
    $required = true;
    $value = $defaults['outcome'];
    require __DIR__ . '/../partials/forms/select.php';
    ?>

    <?php
    $name = 'notes';
    $label = 'Notes';
    $required = false;
    $value = $defaults['notes'];
    $rows = 5;
    require __DIR__ . '/../partials/forms/textarea.php';
    ?>

    <?php
    $label = $submitLabel;
    require __DIR__ . '/../partials/forms/submit.php';
    ?>
</form>
