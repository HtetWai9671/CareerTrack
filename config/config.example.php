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
 *
 * app.env: local | testing | production
 * Missing app section defaults to local. Set production only on a real host.
 */

return [
    'app' => [
        'env' => 'local',
        // null = derive from env (off in production, on otherwise)
        'display_errors' => null,
        // null = project storage/logs
        'log_path' => null,
        // Exact peer IPs allowed to supply X-Forwarded-* (empty = never trust).
        // No CIDR or wildcards. Proxies must OVERWRITE X-Forwarded-For and
        // X-Forwarded-Proto (not append). Example: ['127.0.0.1', '::1']
        'trusted_proxies' => [],
    ],
    'database' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'careertrack',
        'username' => 'careertrack',
        'password' => '',
        'charset' => 'utf8mb4',
    ],
];
