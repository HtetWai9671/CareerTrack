<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;

/**
 * Public homepage.
 */
final class HomeController extends Controller
{
    public function index(Request $request): Response
    {
        return $this->render('home/index', [
            'title' => 'Home',
            'currentPath' => '/',
            'appName' => 'CareerTrack',
            'phpVersion' => PHP_VERSION,
        ]);
    }
}
