<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Models\Application;
use App\Models\Interview;

/**
 * Authenticated dashboard with application statistics and recent activity.
 */
final class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        if ($response = $this->requireAuth()) {
            return $response;
        }

        $user = Auth::user();
        $userId = Auth::id();

        if ($userId === null) {
            return $this->redirect('/login');
        }

        $applicationModel = new Application();
        $stats = $applicationModel->statsForUser($userId);
        $recentApplications = $stats['total'] > 0
            ? $applicationModel->recentForUser($userId, 5)
            : [];
        $upcomingInterviews = (new Interview())->upcomingForUser($userId, 5);

        return $this->render('dashboard/index', [
            'title' => 'Dashboard',
            'currentPath' => '/dashboard',
            'userName' => $user['name'] ?? '',
            'userEmail' => $user['email'] ?? '',
            'stats' => $stats,
            'recentApplications' => $recentApplications,
            'upcomingInterviews' => $upcomingInterviews,
        ]);
    }
}
