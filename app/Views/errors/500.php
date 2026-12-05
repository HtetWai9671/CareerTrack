<?php

declare(strict_types=1);

/** @var callable(mixed): string $e */
/** @var string $message */
?>
<div class="text-center py-5">
    <h1 class="display-6">500</h1>
    <p class="lead"><?= $e($message) ?></p>
    <a class="btn btn-outline-primary" href="/">Back to homepage</a>
</div>
