<?php

declare(strict_types=1);

/**
 * Safe configuration template.
 *
 * Copy this file to config/config.php and enter the local database
 * username and password there. config/config.php is listed in .gitignore.
 * Do not put a real password in this example file.
 *
 * Target database: MySQL 8.0.16 or newer. That version is required because
 * database/schema.sql uses enforced CHECK constraints.
 */

return [
    'database' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'careertrack',
        'username' => 'careertrack',
        'password' => '',
        'charset' => 'utf8mb4',
    ],
];
