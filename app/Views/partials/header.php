<?php

declare(strict_types=1);

/** @var callable(mixed): string $e */
/** @var string $currentPath */
/** @var bool $isAuthenticated */
/** @var array{id: int, name: string, email: string}|null $authUser */
/** @var string $csrfToken */
/** @var string $csrfField */

$isActive = static function (string $path) use ($currentPath): string {
    return $currentPath === $path ? ' active' : '';
};
$isApplicationsSection = str_starts_with($currentPath, '/applications');
$isInterviewsSection = str_starts_with($currentPath, '/interviews');
?>
<header class="border-bottom bg-white">
    <nav class="navbar navbar-expand-lg navbar-light">
        <div class="container">
            <a class="navbar-brand fw-semibold" href="/">CareerTrack</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse"
                    data-bs-target="#mainNavbar" aria-controls="mainNavbar"
                    aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="mainNavbar">
                <ul class="navbar-nav ms-auto mb-2 mb-lg-0 align-items-lg-center gap-lg-1">
                    <li class="nav-item">
                        <a class="nav-link<?= $e($isActive('/')) ?>" href="/">Home</a>
                    </li>
                    <?php if ($isAuthenticated && is_array($authUser)): ?>
                        <li class="nav-item">
                            <a class="nav-link<?= $e($isActive('/dashboard')) ?>" href="/dashboard">Dashboard</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link<?= $isApplicationsSection ? ' active' : '' ?>" href="/applications">Applications</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link<?= $isInterviewsSection ? ' active' : '' ?>" href="/interviews">Interviews</a>
                        </li>
                        <li class="nav-item">
                            <span class="navbar-text px-lg-2"><?= $e($authUser['name']) ?></span>
                        </li>
                        <li class="nav-item">
                            <form method="post" action="/logout" class="d-inline">
                                <input type="hidden" name="<?= $e($csrfField) ?>" value="<?= $e($csrfToken) ?>">
                                <button type="submit" class="btn btn-link nav-link border-0 px-2">Logout</button>
                            </form>
                        </li>
                    <?php else: ?>
                        <li class="nav-item">
                            <a class="nav-link<?= $e($isActive('/register')) ?>" href="/register">Register</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link<?= $e($isActive('/login')) ?>" href="/login">Login</a>
                        </li>
                    <?php endif; ?>
                    <li class="nav-item">
                        <a class="nav-link<?= $e($isActive('/demo/form')) ?>" href="/demo/form">Form demo</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>
</header>
