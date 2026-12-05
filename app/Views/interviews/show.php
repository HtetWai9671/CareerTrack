<?php

declare(strict_types=1);

/** @var callable(mixed): string $e */
/** @var array<string, mixed> $interview */

$id = (string) $interview['id'];
$applicationId = (string) $interview['application_id'];
$location = (string) ($interview['location_or_link'] ?? '');
$isUrl = $location !== '' && (str_starts_with($location, 'http://') || str_starts_with($location, 'https://'));
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
    <div>
        <p class="text-muted mb-1">
            <a href="/interviews">Interviews</a>
            ·
            <a href="/applications/<?= $e($applicationId) ?>"><?= $e((string) $interview['company_name']) ?></a>
        </p>
        <h1 class="h3 mb-1">Interview details</h1>
        <p class="lead mb-0"><?= $e((string) $interview['job_title']) ?></p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-outline-secondary" href="/interviews/<?= $e($id) ?>/edit">Edit</a>
        <a class="btn btn-outline-danger" href="/interviews/<?= $e($id) ?>/delete">Delete</a>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-body">
        <dl class="row mb-0">
            <dt class="col-sm-4">Type</dt>
            <dd class="col-sm-8"><?= $e((string) $interview['interview_type']) ?></dd>

            <dt class="col-sm-4">Scheduled</dt>
            <dd class="col-sm-8"><?= $e((string) $interview['scheduled_at']) ?></dd>

            <dt class="col-sm-4">Location / link</dt>
            <dd class="col-sm-8">
                <?php if ($location === ''): ?>
                    —
                <?php elseif ($isUrl): ?>
                    <a href="<?= $e($location) ?>" rel="noopener noreferrer" target="_blank"><?= $e($location) ?></a>
                <?php else: ?>
                    <?= $e($location) ?>
                <?php endif; ?>
            </dd>

            <dt class="col-sm-4">Interviewer</dt>
            <dd class="col-sm-8"><?= $e((string) ($interview['interviewer_name'] ?: '—')) ?></dd>

            <dt class="col-sm-4">Outcome</dt>
            <dd class="col-sm-8"><span class="badge text-bg-secondary"><?= $e((string) $interview['outcome']) ?></span></dd>

            <dt class="col-sm-4">Notes</dt>
            <dd class="col-sm-8"><?= nl2br($e((string) ($interview['notes'] ?: '—'))) ?></dd>
        </dl>
    </div>
</div>
