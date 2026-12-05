<?php

declare(strict_types=1);

/** @var callable(mixed): string $e */
/** @var array<string, mixed> $application */
/** @var string $csrfToken */
/** @var string $csrfField */

$id = (string) $application['id'];
?>
<div class="row justify-content-center">
    <div class="col-lg-6">
        <h1 class="h3 mb-3">Delete application</h1>
        <div class="alert alert-warning">
            This will permanently delete
            <strong><?= $e((string) $application['job_title']) ?></strong>
            at
            <strong><?= $e((string) $application['company_name']) ?></strong>
            and its related history. This page only asks for confirmation.
            Nothing is deleted until you submit the form below.
        </div>

        <form method="post" action="/applications/<?= $e($id) ?>/delete" class="d-flex flex-wrap gap-2">
            <?php require __DIR__ . '/../partials/forms/csrf.php'; ?>
            <button type="submit" class="btn btn-danger">Yes, delete application</button>
            <a class="btn btn-outline-secondary" href="/applications/<?= $e($id) ?>">Cancel</a>
        </form>
    </div>
</div>
