<?php

declare(strict_types=1);

/** @var callable(mixed): string $e */
/** @var string $csrfToken */
/** @var string $csrfField */
?>
<input type="hidden" name="<?= $e($csrfField) ?>" value="<?= $e($csrfToken) ?>">
