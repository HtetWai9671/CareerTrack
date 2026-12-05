<?php

declare(strict_types=1);

/**
 * Front controller.
 *
 * Every request enters the application through this file.
 * The router, controllers, and views are added in later steps.
 * For now, the page confirms that PHP can serve the public directory.
 */

$appName = 'CareerTrack';
$phpVersion = PHP_VERSION;

header('Content-Type: text/html; charset=UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($appName, ENT_QUOTES, 'UTF-8') ?></title>
</head>
<body>
    <main>
        <h1><?= htmlspecialchars($appName, ENT_QUOTES, 'UTF-8') ?></h1>
        <p>Project skeleton is running.</p>
        <p>PHP <?= htmlspecialchars($phpVersion, ENT_QUOTES, 'UTF-8') ?></p>
    </main>
</body>
</html>
