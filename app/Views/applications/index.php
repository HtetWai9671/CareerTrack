<?php

declare(strict_types=1);

/** @var callable(mixed): string $e */
/** @var list<array<string, mixed>> $applications */
/** @var array{q: string, status: string, applied_from: ?string, applied_to: ?string, sort: string, page: int} $filters */
/** @var array<string, string> $statuses */
/** @var array<string, string> $sortOptions */
/** @var int $total */
/** @var int $page */
/** @var int $perPage */
/** @var int $totalPages */
/** @var bool $hasFilters */
/** @var callable(int): string $buildPageUrl */
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h3 mb-1">Applications</h1>
        <p class="text-muted mb-0">Track roles you have saved or applied to.</p>
    </div>
    <a class="btn btn-primary" href="/applications/create">Add application</a>
</div>

<form method="get" action="/applications" class="card card-body shadow-sm mb-4">
    <div class="row g-3 align-items-end">
        <div class="col-lg-4">
            <label class="form-label" for="filter-q">Search</label>
            <input
                type="search"
                class="form-control"
                id="filter-q"
                name="q"
                value="<?= $e($filters['q']) ?>"
                maxlength="100"
                placeholder="Company or job title"
            >
        </div>
        <div class="col-md-6 col-lg-2">
            <label class="form-label" for="filter-status">Status</label>
            <select class="form-select" id="filter-status" name="status">
                <option value="">All statuses</option>
                <?php foreach ($statuses as $value => $label): ?>
                    <option value="<?= $e($value) ?>"<?= $filters['status'] === $value ? ' selected' : '' ?>>
                        <?= $e($label) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-6 col-lg-2">
            <label class="form-label" for="filter-applied-from">Applied from</label>
            <input
                type="date"
                class="form-control"
                id="filter-applied-from"
                name="applied_from"
                value="<?= $e((string) ($filters['applied_from'] ?? '')) ?>"
            >
        </div>
        <div class="col-md-6 col-lg-2">
            <label class="form-label" for="filter-applied-to">Applied to</label>
            <input
                type="date"
                class="form-control"
                id="filter-applied-to"
                name="applied_to"
                value="<?= $e((string) ($filters['applied_to'] ?? '')) ?>"
            >
        </div>
        <div class="col-md-6 col-lg-2">
            <label class="form-label" for="filter-sort">Sort</label>
            <select class="form-select" id="filter-sort" name="sort">
                <?php foreach ($sortOptions as $value => $label): ?>
                    <option value="<?= $e($value) ?>"<?= $filters['sort'] === $value ? ' selected' : '' ?>>
                        <?= $e($label) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2 mt-3">
        <button type="submit" class="btn btn-primary">Apply filters</button>
        <a class="btn btn-outline-secondary" href="/applications">Clear filters</a>
    </div>
</form>

<?php if ($total === 0 && !$hasFilters): ?>
    <div class="alert alert-light border">
        No applications yet.
        <a href="/applications/create">Create your first one</a>.
    </div>
<?php elseif ($total === 0): ?>
    <div class="alert alert-light border">
        No applications match your filters.
        <a href="/applications">Clear filters</a>.
    </div>
<?php else: ?>
    <p class="text-muted">Showing <?= $e((string) (($page - 1) * $perPage + 1)) ?>–<?= $e((string) min($page * $perPage, $total)) ?> of <?= $e((string) $total) ?> application<?= $total === 1 ? '' : 's' ?>.</p>

    <div class="table-responsive card shadow-sm">
        <table class="table table-hover mb-0 align-middle">
            <thead>
            <tr>
                <th>Company</th>
                <th>Title</th>
                <th>Status</th>
                <th>Applied</th>
                <th>Deadline</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($applications as $application): ?>
                <tr>
                    <td><?= $e((string) $application['company_name']) ?></td>
                    <td><?= $e((string) $application['job_title']) ?></td>
                    <td><span class="badge text-bg-secondary"><?= $e((string) $application['status']) ?></span></td>
                    <td><?= $e((string) ($application['applied_on'] ?? '—')) ?></td>
                    <td><?= $e((string) ($application['deadline_on'] ?? '—')) ?></td>
                    <td class="text-end text-nowrap">
                        <a class="btn btn-sm btn-outline-primary" href="/applications/<?= $e((string) $application['id']) ?>">View</a>
                        <a class="btn btn-sm btn-outline-secondary" href="/applications/<?= $e((string) $application['id']) ?>/edit">Edit</a>
                        <a class="btn btn-sm btn-outline-danger" href="/applications/<?= $e((string) $application['id']) ?>/delete">Delete</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
        <nav class="mt-4" aria-label="Applications pagination">
            <ul class="pagination justify-content-center flex-wrap mb-0">
                <li class="page-item<?= $page <= 1 ? ' disabled' : '' ?>">
                    <a class="page-link" href="<?= $e($page <= 1 ? '#' : $buildPageUrl($page - 1)) ?>"<?= $page <= 1 ? ' tabindex="-1" aria-disabled="true"' : '' ?>>Previous</a>
                </li>
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <li class="page-item<?= $i === $page ? ' active' : '' ?>">
                        <a class="page-link" href="<?= $e($buildPageUrl($i)) ?>"><?= $e((string) $i) ?></a>
                    </li>
                <?php endfor; ?>
                <li class="page-item<?= $page >= $totalPages ? ' disabled' : '' ?>">
                    <a class="page-link" href="<?= $e($page >= $totalPages ? '#' : $buildPageUrl($page + 1)) ?>"<?= $page >= $totalPages ? ' tabindex="-1" aria-disabled="true"' : '' ?>>Next</a>
                </li>
            </ul>
        </nav>
    <?php endif; ?>
<?php endif; ?>
