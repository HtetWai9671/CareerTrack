<?php

declare(strict_types=1);

/** @var callable(mixed): string $e */
/** @var callable(string): list<string> $fieldErrors */
/** @var callable(string, string=): string $oldValue */
/** @var string $csrfToken */
/** @var string $csrfField */
/** @var string $formAction */
/** @var string $submitLabel */
/** @var array<string, string> $statuses */
/** @var array<string, mixed>|null $application */

$application = $application ?? null;
$defaults = [
    'company_name' => is_array($application) ? (string) ($application['company_name'] ?? '') : '',
    'job_title' => is_array($application) ? (string) ($application['job_title'] ?? '') : '',
    'location' => is_array($application) ? (string) ($application['location'] ?? '') : '',
    'job_url' => is_array($application) ? (string) ($application['job_url'] ?? '') : '',
    'salary_min' => is_array($application) && $application['salary_min'] !== null ? (string) $application['salary_min'] : '',
    'salary_max' => is_array($application) && $application['salary_max'] !== null ? (string) $application['salary_max'] : '',
    'salary_currency' => is_array($application) ? (string) ($application['salary_currency'] ?? '') : '',
    'status' => is_array($application) ? (string) ($application['status'] ?? 'saved') : 'saved',
    'applied_on' => is_array($application) ? (string) ($application['applied_on'] ?? '') : '',
    'deadline_on' => is_array($application) ? (string) ($application['deadline_on'] ?? '') : '',
    'description' => is_array($application) ? (string) ($application['description'] ?? '') : '',
];
?>
<form method="post" action="<?= $e($formAction) ?>" class="card card-body shadow-sm" novalidate>
    <?php require __DIR__ . '/../partials/forms/csrf.php'; ?>

    <?php
    $name = 'company_name';
    $label = 'Company name';
    $type = 'text';
    $required = true;
    $value = $defaults['company_name'];
    $autocomplete = 'organization';
    require __DIR__ . '/../partials/forms/input.php';
    ?>

    <?php
    $name = 'job_title';
    $label = 'Job title';
    $type = 'text';
    $required = true;
    $value = $defaults['job_title'];
    $autocomplete = 'on';
    require __DIR__ . '/../partials/forms/input.php';
    ?>

    <?php
    $name = 'location';
    $label = 'Location';
    $type = 'text';
    $required = false;
    $value = $defaults['location'];
    $autocomplete = 'on';
    require __DIR__ . '/../partials/forms/input.php';
    ?>

    <?php
    $name = 'job_url';
    $label = 'Job URL';
    $type = 'url';
    $required = false;
    $value = $defaults['job_url'];
    $autocomplete = 'url';
    require __DIR__ . '/../partials/forms/input.php';
    ?>

    <div class="row">
        <div class="col-md-4">
            <?php
            $name = 'salary_min';
            $label = 'Minimum salary';
            $type = 'text';
            $required = false;
            $value = $defaults['salary_min'];
            $autocomplete = 'off';
            require __DIR__ . '/../partials/forms/input.php';
            ?>
        </div>
        <div class="col-md-4">
            <?php
            $name = 'salary_max';
            $label = 'Maximum salary';
            $type = 'text';
            $required = false;
            $value = $defaults['salary_max'];
            $autocomplete = 'off';
            require __DIR__ . '/../partials/forms/input.php';
            ?>
        </div>
        <div class="col-md-4">
            <?php
            $name = 'salary_currency';
            $label = 'Currency';
            $type = 'text';
            $required = false;
            $value = $defaults['salary_currency'];
            $autocomplete = 'off';
            require __DIR__ . '/../partials/forms/input.php';
            ?>
        </div>
    </div>

    <?php
    $name = 'status';
    $label = 'Status';
    $required = true;
    $value = $defaults['status'];
    $options = $statuses;
    require __DIR__ . '/../partials/forms/select.php';
    ?>

    <div class="row">
        <div class="col-md-6">
            <?php
            $name = 'applied_on';
            $label = 'Applied on';
            $type = 'date';
            $required = false;
            $value = $defaults['applied_on'];
            $autocomplete = 'off';
            require __DIR__ . '/../partials/forms/input.php';
            ?>
        </div>
        <div class="col-md-6">
            <?php
            $name = 'deadline_on';
            $label = 'Deadline';
            $type = 'date';
            $required = false;
            $value = $defaults['deadline_on'];
            $autocomplete = 'off';
            require __DIR__ . '/../partials/forms/input.php';
            ?>
        </div>
    </div>

    <?php
    $name = 'description';
    $label = 'Description';
    $required = false;
    $rows = 5;
    $value = $defaults['description'];
    require __DIR__ . '/../partials/forms/textarea.php';
    ?>

    <?php
    $label = $submitLabel;
    require __DIR__ . '/../partials/forms/submit.php';
    ?>
</form>
