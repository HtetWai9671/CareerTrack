<?php

declare(strict_types=1);

/** @var callable(mixed): string $e */
/** @var string $appName */
/** @var string $phpVersion */
/** @var bool $isAuthenticated */
?>
<div class="row justify-content-center">
    <div class="col-lg-8">
        <h1 class="display-6 mb-3"><?= $e($appName) ?></h1>
        <p class="lead">Track job applications, interviews, notes, and progress in one place.</p>
        <p class="text-muted mb-4">
            <?php if ($isAuthenticated): ?>
                You are signed in. Open your dashboard to continue.
            <?php else: ?>
                Create an account or sign in to get started.
            <?php endif; ?>
            Running on PHP <?= $e($phpVersion) ?>.
        </p>
        <div class="d-flex flex-wrap gap-2">
            <?php if ($isAuthenticated): ?>
                <a class="btn btn-primary" href="/dashboard">Go to dashboard</a>
            <?php else: ?>
                <a class="btn btn-primary" href="/register">Create account</a>
                <a class="btn btn-outline-primary" href="/login">Sign in</a>
            <?php endif; ?>
            <a class="btn btn-outline-secondary" href="/demo/form">Open the form demo</a>
        </div>
    </div>
</div>
