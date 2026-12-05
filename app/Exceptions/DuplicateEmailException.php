<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when inserting a user hits MySQL duplicate-key error 1062 on email.
 */
final class DuplicateEmailException extends RuntimeException
{
}
