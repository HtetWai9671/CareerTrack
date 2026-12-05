<?php

declare(strict_types=1);

/** @var callable(mixed): string $e */
/** @var string $formAction */
/** @var string $submitLabel */
/** @var array<string, string> $statuses */
/** @var array<string, mixed> $application */
?>
<div class="row justify-content-center">
    <div class="col-lg-8">
        <h1 class="h3 mb-3">Edit application</h1>
        <p class="text-muted">
            <a href="/applications/<?= $e((string) $application['id']) ?>">Back to details</a>
        </p>
        <?php require __DIR__ . '/_form.php'; ?>
    </div>
</div>
