<?php

declare(strict_types=1);

/** @var callable(mixed): string $e */
/** @var string $userName */
/** @var string $userEmail */
/** @var array{total: int, saved: int, applied: int, interview: int, offer: int, rejected: int} $stats */
/** @var list<array<string, mixed>> $recentApplications */
/** @var list<array<string, mixed>> $upcomingInterviews */

$upcomingInterviews = $upcomingInterviews ?? [];
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h3 mb-1">Dashboard</h1>
        <p class="text-muted mb-0">Welcome back, <?= $e($userName) ?>. Signed in as <?= $e($userEmail) ?>.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-primary" href="/applications/create">Add application</a>
        <a class="btn btn-outline-primary" href="/applications">View applications</a>
        <a class="btn btn-outline-secondary" href="/interviews">Upcoming interviews</a>
    </div>
</div>

<?php if ($stats['total'] === 0): ?>
    <div class="alert alert-light border">
        <p class="mb-2">You have not added any applications yet.</p>
        <a class="btn btn-primary btn-sm" href="/applications/create">Create your first application</a>
    </div>
<?php else: ?>
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Total</div>
                    <div class="fs-3 fw-semibold"><?= $e((string) $stats['total']) ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Saved</div>
                    <div class="fs-3 fw-semibold"><?= $e((string) $stats['saved']) ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Applied</div>
                    <div class="fs-3 fw-semibold"><?= $e((string) $stats['applied']) ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Interviews</div>
                    <div class="fs-3 fw-semibold"><?= $e((string) $stats['interview']) ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Offers</div>
                    <div class="fs-3 fw-semibold"><?= $e((string) $stats['offer']) ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Rejected</div>
                    <div class="fs-3 fw-semibold"><?= $e((string) $stats['rejected']) ?></div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h2 class="h5 mb-0">Recent applications</h2>
                <a href="/applications">See all</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                    <tr>
                        <th>Company</th>
                        <th>Title</th>
                        <th>Status</th>
                        <th>Applied</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($recentApplications as $application): ?>
                        <tr>
                            <td>
                                <a href="/applications/<?= $e((string) $application['id']) ?>">
                                    <?= $e((string) $application['company_name']) ?>
                                </a>
                            </td>
                            <td><?= $e((string) $application['job_title']) ?></td>
                            <td><span class="badge text-bg-secondary"><?= $e((string) $application['status']) ?></span></td>
                            <td><?= $e((string) ($application['applied_on'] ?? '—')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card shadow-sm mt-4">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h2 class="h5 mb-0">Upcoming interviews</h2>
                <a href="/interviews">See all</a>
            </div>
            <?php if ($upcomingInterviews === []): ?>
                <p class="text-muted mb-0">No upcoming interviews scheduled.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                        <tr>
                            <th>When</th>
                            <th>Company</th>
                            <th>Type</th>
                            <th>Outcome</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($upcomingInterviews as $interview): ?>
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
                                <td><?= $e((string) $interview['interview_type']) ?></td>
                                <td><span class="badge text-bg-secondary"><?= $e((string) $interview['outcome']) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>
