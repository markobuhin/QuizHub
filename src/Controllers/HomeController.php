<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\View;
use App\Models\Announcement;
use App\Models\Quiz;
use App\Services\DailyAnnouncement;

final class HomeController
{
    public function index(): void
    {
        DailyAnnouncement::sync();
        View::render('home', [
            'title'  => 'Početna',
            'daily'  => Quiz::dailyFor(date('Y-m-d')),
            'latest' => Quiz::latestPublished(3, \App\Core\Auth::user()),
            'news'   => Announcement::published(3),
        ]);
    }

    public function about(): void
    {
        View::render('about', ['title' => 'O projektu']);
    }
}
