<?php

declare(strict_types=1);

namespace App\Core;

use PDO;

/**
 * Shared database access for feature models.
 *
 * Feature models will extend this class and write explicit prepared
 * statements. There is no generic query builder on purpose.
 */
abstract class Model
{
    protected function db(): PDO
    {
        return Database::connection();
    }
}
