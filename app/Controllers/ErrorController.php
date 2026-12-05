<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;

/**
 * Shared error pages.
 */
final class ErrorController extends Controller
{
    public function showNotFound(Request $request): Response
    {
        return $this->notFound();
    }

    public function showForbidden(Request $request): Response
    {
        return $this->forbidden(
            'This request could not be verified. The security token was missing or invalid.'
        );
    }
}
