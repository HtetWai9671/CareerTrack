<?php

declare(strict_types=1);

/** @var callable(mixed): string $e */

$year = date('Y');
?>
<footer class="border-top py-4 mt-auto bg-light">
    <div class="container d-flex flex-column flex-sm-row justify-content-between gap-2">
        <span class="text-muted">CareerTrack</span>
        <span class="text-muted">&copy; <?= $e($year) ?> Job application tracker</span>
    </div>
</footer>
