<?php

declare(strict_types=1);

/** @var callable(mixed): string $e */
/** @var string $formAction */
/** @var string $submitLabel */
/** @var array<string, string> $statuses */
?>
<div class="row justify-content-center">
    <div class="col-lg-8">
        <h1 class="h3 mb-3">Add application</h1>
        <p class="text-muted"><a href="/applications">Back to applications</a></p>
        <?php
        $application = null;
        require __DIR__ . '/_form.php';
        ?>
    </div>
</div>
