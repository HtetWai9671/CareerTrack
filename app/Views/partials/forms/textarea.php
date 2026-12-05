<?php

declare(strict_types=1);

/** @var callable(mixed): string $e */
/** @var callable(string): list<string> $fieldErrors */
/** @var callable(string, string=): string $oldValue */
/** @var string $name */
/** @var string $label */
/** @var bool $required */
/** @var int $rows */

$required = $required ?? false;
$rows = $rows ?? 4;
$messages = $fieldErrors($name);
$hasError = $messages !== [];
$value = $oldValue($name, $value ?? '');
$inputId = 'field-' . $name;
?>
<div class="mb-3">
    <label class="form-label" for="<?= $e($inputId) ?>"><?= $e($label) ?></label>
    <textarea
        class="form-control<?= $hasError ? ' is-invalid' : '' ?>"
        id="<?= $e($inputId) ?>"
        name="<?= $e($name) ?>"
        rows="<?= $e((string) $rows) ?>"
        <?= $required ? 'required' : '' ?>
    ><?= $e($value) ?></textarea>
    <?php require __DIR__ . '/field_errors.php'; ?>
</div>
