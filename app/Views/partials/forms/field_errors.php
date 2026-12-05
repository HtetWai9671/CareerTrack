<?php

declare(strict_types=1);

/** @var callable(mixed): string $e */
/** @var list<string> $messages */
?>
<?php if ($messages !== []): ?>
    <div class="invalid-feedback d-block">
        <?php foreach ($messages as $message): ?>
            <div><?= $e($message) ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
