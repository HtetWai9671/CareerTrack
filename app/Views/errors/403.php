<?php

declare(strict_types=1);

/** @var callable(mixed): string $e */
/** @var string $message */
?>
<div class="text-center py-5">
    <h1 class="display-6">403</h1>
    <p class="lead"><?= $e($message) ?></p>
    <p class="text-muted">Your session token was missing or did not match. Go back and try the form again.</p>
    <a class="btn btn-outline-primary" href="/demo/form">Back to form demo</a>
</div>
