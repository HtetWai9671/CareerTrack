<?php

declare(strict_types=1);

/** @var callable(mixed): string $e */
/** @var array<string, mixed> $application */
/** @var array<string, mixed> $note */
/** @var string $formAction */
/** @var string $submitLabel */

$noteId = (string) $note['id'];
$applicationId = (string) $application['id'];
?>
<div class="mb-4">
    <p class="text-muted mb-1">
        <a href="/applications/<?= $e($applicationId) ?>"><?= $e((string) $application['company_name']) ?></a>
    </p>
    <h1 class="h3 mb-1">Edit note</h1>
    <p class="text-muted mb-0"><?= $e((string) $application['job_title']) ?></p>
</div>

<div class="row justify-content-center">
    <div class="col-lg-8">
        <?php require __DIR__ . '/_form.php'; ?>
        <p class="mt-3 mb-0">
            <a href="/applications/<?= $e($applicationId) ?>">Cancel</a>
        </p>
    </div>
</div>
