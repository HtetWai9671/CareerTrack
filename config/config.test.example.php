<?php

declare(strict_types=1);

/**
 * Test database configuration template.
 *
 * Copy to config/config.test.php and set local credentials.
 * The database name MUST be exactly careertrack_test.
 * config/config.test.php is gitignored. Do not put real secrets here.
 *
 * Create the careertrack_test database manually only after explicit approval.
 * Test scripts never CREATE or DROP databases.
 */

return [
    'app' => [
        'env' => 'testing',
        'display_errors' => null,
        'log_path' => null,
        'trusted_proxies' => [],
    ],
    'database' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'careertrack_test',
        'username' => 'careertrack',
        'password' => '',
        'charset' => 'utf8mb4',
    ],
];
