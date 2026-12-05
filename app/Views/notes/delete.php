<?php

declare(strict_types=1);

/** @var callable(mixed): string $e */
/** @var array<string, mixed> $note */
/** @var string $csrfToken */
/** @var string $csrfField */

$id = (string) $note['id'];
$applicationId = (string) $note['application_id'];
$preview = (string) $note['body'];
if (mb_strlen($preview) > 120) {
    $preview = mb_substr($preview, 0, 117) . '...';
}
?>
<div class="row justify-content-center">
    <div class="col-lg-6">
        <h1 class="h3 mb-3">Delete note</h1>
        <div class="alert alert-warning">
            This will permanently delete the note for
            <strong><?= $e((string) $note['job_title']) ?></strong>
            at
            <strong><?= $e((string) $note['company_name']) ?></strong>:
            <div class="mt-2 fst-italic"><?= $e($preview) ?></div>
            Nothing is deleted until you submit the form below.
        </div>

        <form method="post" action="/notes/<?= $e($id) ?>/delete" class="d-flex flex-wrap gap-2">
            <?php require __DIR__ . '/../partials/forms/csrf.php'; ?>
            <button type="submit" class="btn btn-danger">Yes, delete note</button>
            <a class="btn btn-outline-secondary" href="/applications/<?= $e($applicationId) ?>">Cancel</a>
        </form>
    </div>
</div>
