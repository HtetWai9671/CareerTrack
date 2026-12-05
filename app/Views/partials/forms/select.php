<?php

declare(strict_types=1);

/** @var callable(mixed): string $e */
/** @var callable(string): list<string> $fieldErrors */
/** @var callable(string, string=): string $oldValue */
/** @var string $name */
/** @var string $label */
/** @var array<string, string> $options */
/** @var bool $required */

$required = $required ?? false;
$messages = $fieldErrors($name);
$hasError = $messages !== [];
$selected = $oldValue($name, $value ?? '');
$inputId = 'field-' . $name;
?>
<div class="mb-3">
    <label class="form-label" for="<?= $e($inputId) ?>"><?= $e($label) ?></label>
    <select
        class="form-select<?= $hasError ? ' is-invalid' : '' ?>"
        id="<?= $e($inputId) ?>"
        name="<?= $e($name) ?>"
        <?= $required ? 'required' : '' ?>
    >
        <?php foreach ($options as $optionValue => $optionLabel): ?>
            <option value="<?= $e((string) $optionValue) ?>"<?= (string) $optionValue === $selected ? ' selected' : '' ?>>
                <?= $e($optionLabel) ?>
            </option>
        <?php endforeach; ?>
    </select>
    <?php require __DIR__ . '/field_errors.php'; ?>
</div>
