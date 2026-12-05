<?php

declare(strict_types=1);

/** @var callable(mixed): string $e */
/** @var ?string $success */
/** @var array<string, list<string>> $errors */

$formErrors = [];
foreach ($errors as $messages) {
    foreach ($messages as $message) {
        $formErrors[] = $message;
    }
}
?>
<?php if (is_string($success) && $success !== ''): ?>
    <div class="alert alert-success" role="alert"><?= $e($success) ?></div>
<?php endif; ?>

<?php if ($formErrors !== []): ?>
    <div class="alert alert-danger" role="alert">
        <p class="mb-2 fw-semibold">Please fix the following:</p>
        <ul class="mb-0">
            <?php foreach ($formErrors as $message): ?>
                <li><?= $e($message) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>
