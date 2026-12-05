<?php

declare(strict_types=1);

/** @var callable(mixed): string $e */
/** @var array<string, mixed> $interview */
/** @var string $csrfToken */
/** @var string $csrfField */

$id = (string) $interview['id'];
?>
<div class="row justify-content-center">
    <div class="col-lg-6">
        <h1 class="h3 mb-3">Delete interview</h1>
        <div class="alert alert-warning">
            This will permanently delete the
            <strong><?= $e((string) $interview['interview_type']) ?></strong>
            interview for
            <strong><?= $e((string) $interview['job_title']) ?></strong>
            at
            <strong><?= $e((string) $interview['company_name']) ?></strong>
            scheduled on
            <strong><?= $e((string) $interview['scheduled_at']) ?></strong>.
            Nothing is deleted until you submit the form below.
        </div>

        <form method="post" action="/interviews/<?= $e($id) ?>/delete" class="d-flex flex-wrap gap-2">
            <?php require __DIR__ . '/../partials/forms/csrf.php'; ?>
            <button type="submit" class="btn btn-danger">Yes, delete interview</button>
            <a class="btn btn-outline-secondary" href="/interviews/<?= $e($id) ?>">Cancel</a>
        </form>
    </div>
</div>
