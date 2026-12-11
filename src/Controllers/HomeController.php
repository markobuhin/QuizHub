<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\View;
use App\Models\Announcement;
use App\Models\Quiz;

final class HomeController
{
    public function index(): void
    {
        View::render('home', [
            'title'  => 'Početna',
            'daily'  => Quiz::dailyFor(date('Y-m-d')),
            'latest' => Quiz::latestPublished(3),
            'news'   => Announcement::published(3),
        ]);
    }

    public function about(): void
    {
        View::render('about', ['title' => 'O projektu']);
    }
}
