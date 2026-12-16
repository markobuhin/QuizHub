<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Friendship;
use App\Models\Notification;
use App\Models\User;

/** Na jednom mjestu određuje tko dobiva koju osobnu obavijest i s kojim tekstom. */
final class Notifier
{
    public static function friendRequest(array $from, int $toId): void
    {
        Notification::send([$toId], 'friend_request', "{$from['username']} vam je poslao/la zahtjev za prijateljstvo.", '/prijatelji');
    }

    public static function friendAccepted(array $by, int $toId): void
    {
        Notification::send([$toId], 'friend_accepted', "{$by['username']} je prihvatio/la vaš zahtjev za prijateljstvo.", '/prijatelji');
    }

    /** Korisnik je dobio ulogu kreatora: javlja se njemu i svim njegovim prijateljima. */
    public static function becameCreator(int $userId): void
    {
        $user = User::findById($userId);
        if ($user === null) {
            return;
        }
        Notification::send([$userId], 'creator_approved',
            'Postali ste kreator! Sada možete izrađivati vlastite kvizove.', '/upravljanje/kvizovi');
        Notification::send(Friendship::friendIds($userId), 'friend_creator',
            "Vaš prijatelj/ica {$user['username']} postao/la je kreator.", null);
    }

    public static function creatorRejected(int $userId): void
    {
        Notification::send([$userId], 'creator_rejected',
            'Administrator je odbio vaš zahtjev za ulogu kreatora.', '/profil');
    }

    /** Kreator je predložio kviz za kviz dana: javlja se svim aktivnim administratorima. */
    public static function dailyProposed(array $creator, array $quiz): void
    {
        Notification::send(User::activeAdminIds(), 'daily_proposal',
            "{$creator['username']} predlaže kviz „{$quiz['title']}” za kviz dana.", '/admin/kviz-dana');
    }

    public static function dailyAccepted(array $proposal, string $day): void
    {
        Notification::send([(int) $proposal['user_id']], 'daily_accepted',
            "Vaš kviz „{$proposal['quiz_title']}” odabran je za kviz dana " . fmt_date($day, 'd.m.Y.'),'/kvizovi/' . $proposal['quiz_id']);
    }

    public static function dailyRejected(array $proposal): void
    {
        Notification::send([(int) $proposal['user_id']], 'daily_rejected',
            "Administrator nije odabrao vaš kviz „{$proposal['quiz_title']}” za kviz dana.",
            '/upravljanje/kvizovi/' . $proposal['quiz_id'] . '/uredi');
    }

    /** Prvo objavljivanje kviza: javlja se prijateljima autora (ponovna objava nakon povlačenja ne šalje ništa). */
    public static function quizPublished(array $quiz): void
    {
        $author = User::findById((int) $quiz['author_id']);
        if ($author === null) {
            return;
        }
        Notification::send(Friendship::friendIds((int) $author['id']), 'friend_quiz',
            "Vaš prijatelj/ica {$author['username']} objavio/la je novi kviz: {$quiz['title']}", '/kvizovi/' . $quiz['id']);
    }
}
