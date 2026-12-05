<?php

declare(strict_types=1);

/** @var callable(mixed): string $e */
/** @var array<string, mixed> $application */
/** @var list<array<string, mixed>> $history */
/** @var list<array<string, mixed>> $interviews */
/** @var list<array<string, mixed>> $notes */

$id = (string) $application['id'];
$interviews = $interviews ?? [];
$notes = $notes ?? [];
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
    <div>
        <p class="text-muted mb-1"><a href="/applications">Applications</a></p>
        <h1 class="h3 mb-1"><?= $e((string) $application['company_name']) ?></h1>
        <p class="lead mb-0"><?= $e((string) $application['job_title']) ?></p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-primary" href="/applications/<?= $e($id) ?>/interviews/create">Add interview</a>
        <a class="btn btn-outline-primary" href="/applications/<?= $e($id) ?>/notes/create">Add note</a>
        <a class="btn btn-outline-secondary" href="/applications/<?= $e($id) ?>/edit">Edit</a>
        <a class="btn btn-outline-danger" href="/applications/<?= $e($id) ?>/delete">Delete</a>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card shadow-sm">
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4">Status</dt>
                    <dd class="col-sm-8"><span class="badge text-bg-secondary"><?= $e((string) $application['status']) ?></span></dd>

                    <dt class="col-sm-4">Location</dt>
                    <dd class="col-sm-8"><?= $e((string) ($application['location'] ?: '—')) ?></dd>

                    <dt class="col-sm-4">Job URL</dt>
                    <dd class="col-sm-8">
                        <?php if (!empty($application['job_url'])): ?>
                            <a href="<?= $e((string) $application['job_url']) ?>" rel="noopener noreferrer" target="_blank">
                                <?= $e((string) $application['job_url']) ?>
                            </a>
                        <?php else: ?>
                            —
                        <?php endif; ?>
                    </dd>

                    <dt class="col-sm-4">Salary</dt>
                    <dd class="col-sm-8">
                        <?php
                        $min = $application['salary_min'];
                        $max = $application['salary_max'];
                        $currency = $application['salary_currency'] ?? '';
                        if ($min === null && $max === null) {
                            echo '—';
                        } else {
                            $parts = [];
                            if ($min !== null) {
                                $parts[] = (string) $min;
                            }
                            if ($max !== null) {
                                $parts[] = (string) $max;
                            }
                            echo $e(implode(' – ', $parts) . ($currency ? ' ' . $currency : ''));
                        }
                        ?>
                    </dd>

                    <dt class="col-sm-4">Applied on</dt>
                    <dd class="col-sm-8"><?= $e((string) ($application['applied_on'] ?: '—')) ?></dd>

                    <dt class="col-sm-4">Deadline</dt>
                    <dd class="col-sm-8"><?= $e((string) ($application['deadline_on'] ?: '—')) ?></dd>

                    <dt class="col-sm-4">Description</dt>
                    <dd class="col-sm-8"><?= nl2br($e((string) ($application['description'] ?: '—'))) ?></dd>
                </dl>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card shadow-sm">
            <div class="card-body">
                <h2 class="h5 mb-3">Status history</h2>
                <?php if ($history === []): ?>
                    <p class="text-muted mb-0">No status history yet.</p>
                <?php else: ?>
                    <ol class="status-timeline list-unstyled mb-0">
                        <?php foreach ($history as $entry): ?>
                            <?php
                            $newLabel = ucfirst((string) $entry['new_status']);
                            $oldLabel = $entry['old_status'] !== null ? ucfirst((string) $entry['old_status']) : null;
                            $isInitial = $entry['old_status'] === null;
                            ?>
                            <li class="status-timeline__item">
                                <div class="status-timeline__marker" aria-hidden="true"></div>
                                <div class="status-timeline__content">
                                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                        <?php if ($isInitial): ?>
                                            <span class="text-muted">Started as</span>
                                            <span class="badge text-bg-primary"><?= $e($newLabel) ?></span>
                                        <?php else: ?>
                                            <span class="badge text-bg-secondary"><?= $e((string) $oldLabel) ?></span>
                                            <span class="text-muted" aria-hidden="true">→</span>
                                            <span class="badge text-bg-primary"><?= $e($newLabel) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="small text-muted">
                                        <?= $e((string) $entry['changed_at']) ?>
                                        <?php if (!empty($entry['note'])): ?>
                                            · <?= $e((string) $entry['note']) ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm mt-4">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h2 class="h5 mb-0">Interviews</h2>
            <a href="/applications/<?= $e($id) ?>/interviews/create">Add interview</a>
        </div>
        <?php if ($interviews === []): ?>
            <p class="text-muted mb-0">No interviews scheduled for this application yet.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                    <tr>
                        <th>When</th>
                        <th>Type</th>
                        <th>Outcome</th>
                        <th>Interviewer</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($interviews as $interview): ?>
                        <tr>
                            <td>
                                <a href="/interviews/<?= $e((string) $interview['id']) ?>">
                                    <?= $e((string) $interview['scheduled_at']) ?>
                                </a>
                            </td>
                            <td><?= $e((string) $interview['interview_type']) ?></td>
                            <td><span class="badge text-bg-secondary"><?= $e((string) $interview['outcome']) ?></span></td>
                            <td><?= $e((string) ($interview['interviewer_name'] ?: '—')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="card shadow-sm mt-4">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h2 class="h5 mb-0">Notes</h2>
            <a href="/applications/<?= $e($id) ?>/notes/create">Add note</a>
        </div>
        <?php if ($notes === []): ?>
            <p class="text-muted mb-0">No notes for this application yet.</p>
        <?php else: ?>
            <ul class="list-unstyled mb-0">
                <?php foreach ($notes as $note): ?>
                    <?php
                    $noteId = (string) $note['id'];
                    $createdAt = (string) $note['created_at'];
                    $updatedAt = (string) $note['updated_at'];
                    $wasUpdated = $updatedAt !== $createdAt;
                    ?>
                    <li class="border-bottom py-3">
                        <div class="mb-2"><?= nl2br($e((string) $note['body'])) ?></div>
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <div class="small text-muted">
                                Created <?= $e($createdAt) ?>
                                <?php if ($wasUpdated): ?>
                                    · Updated <?= $e($updatedAt) ?>
                                <?php endif; ?>
                            </div>
                            <div class="d-flex flex-wrap gap-2">
                                <a class="btn btn-sm btn-outline-secondary" href="/notes/<?= $e($noteId) ?>/edit">Edit</a>
                                <a class="btn btn-sm btn-outline-danger" href="/notes/<?= $e($noteId) ?>/delete">Delete</a>
                            </div>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</div>
