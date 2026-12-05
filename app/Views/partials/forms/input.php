<?php

declare(strict_types=1);

/** @var callable(mixed): string $e */
/** @var callable(string): list<string> $fieldErrors */
/** @var callable(string, string=): string $oldValue */
/** @var string $name */
/** @var string $label */
/** @var string $type */
/** @var bool $required */

$type = $type ?? 'text';
$required = $required ?? false;
$messages = $fieldErrors($name);
$hasError = $messages !== [];
// Never restore password field values into HTML.
$value = $type === 'password' ? '' : $oldValue($name, $value ?? '');
$autocomplete = $autocomplete ?? match ($type) {
    'email' => 'email',
    'password' => 'new-password',
    default => 'on',
};
$inputId = 'field-' . $name;
?>
<div class="mb-3">
    <label class="form-label" for="<?= $e($inputId) ?>"><?= $e($label) ?></label>
    <input
        type="<?= $e($type) ?>"
        class="form-control<?= $hasError ? ' is-invalid' : '' ?>"
        id="<?= $e($inputId) ?>"
        name="<?= $e($name) ?>"
        value="<?= $e($value) ?>"
        <?= $required ? 'required' : '' ?>
        autocomplete="<?= $e($autocomplete) ?>"
    >
    <?php require __DIR__ . '/field_errors.php'; ?>
</div>
