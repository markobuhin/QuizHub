<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\View;
use App\Models\Stats;

/** Administratorska statistika: brojke i grafovi iz postojećih podataka. */
final class StatsController extends Controller
{
    public function index(): void
    {
        Auth::requireRole('admin');
        View::render('admin/stats', [
            'title'      => 'Statistika',
            'totals'     => Stats::totals(),
            'perDay'     => Stats::attemptsPerDay(14),
            'byCategory' => Stats::accuracyByCategory(),
            'byRole'     => Stats::usersByRole(),
            'ratings'    => Stats::ratingDistribution(),
            'top'        => Stats::topQuizzes(5),
        ]);
    }
}
