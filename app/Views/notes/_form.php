<?php

declare(strict_types=1);

/** @var callable(mixed): string $e */
/** @var callable(string): list<string> $fieldErrors */
/** @var callable(string, string=): string $oldValue */
/** @var string $csrfToken */
/** @var string $csrfField */
/** @var string $formAction */
/** @var string $submitLabel */
/** @var array<string, mixed>|null $note */

$note = $note ?? null;
$defaults = [
    'body' => is_array($note) ? (string) ($note['body'] ?? '') : '',
];
?>
<form method="post" action="<?= $e($formAction) ?>" class="card card-body shadow-sm" novalidate>
    <?php require __DIR__ . '/../partials/forms/csrf.php'; ?>

    <?php
    $name = 'body';
    $label = 'Note';
    $required = true;
    $value = $defaults['body'];
    $rows = 8;
    require __DIR__ . '/../partials/forms/textarea.php';
    ?>

    <?php
    $label = $submitLabel;
    require __DIR__ . '/../partials/forms/submit.php';
    ?>
</form>
