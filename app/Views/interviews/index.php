<?php

declare(strict_types=1);

/** @var callable(mixed): string $e */
/** @var string $view */
/** @var list<array<string, mixed>> $interviews */

$isPast = $view === 'past';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h3 mb-1"><?= $isPast ? 'Past interviews' : 'Upcoming interviews' ?></h1>
        <p class="text-muted mb-0">
            <?= $isPast
                ? 'Completed, cancelled, or previously scheduled interviews.'
                : 'Scheduled interviews that are still ahead.' ?>
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($isPast): ?>
            <a class="btn btn-outline-primary" href="/interviews">Upcoming</a>
        <?php else: ?>
            <a class="btn btn-outline-secondary" href="/interviews?view=past">Past</a>
        <?php endif; ?>
        <a class="btn btn-outline-primary" href="/applications">Applications</a>
    </div>
</div>

<?php if ($interviews === []): ?>
    <div class="alert alert-light border">
        <?php if ($isPast): ?>
            <p class="mb-0">No past interviews yet.</p>
        <?php else: ?>
            <p class="mb-2">You have no upcoming interviews.</p>
            <a class="btn btn-primary btn-sm" href="/applications">Open an application to schedule one</a>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="card shadow-sm">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                    <tr>
                        <th>When</th>
                        <th>Company</th>
                        <th>Title</th>
                        <th>Type</th>
                        <th>Outcome</th>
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
                            <td>
                                <a href="/applications/<?= $e((string) $interview['application_id']) ?>">
                                    <?= $e((string) $interview['company_name']) ?>
                                </a>
                            </td>
                            <td><?= $e((string) $interview['job_title']) ?></td>
                            <td><?= $e((string) $interview['interview_type']) ?></td>
                            <td><span class="badge text-bg-secondary"><?= $e((string) $interview['outcome']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>
