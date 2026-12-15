<?php
/**
 * Prozorčić sa zvoncem u zaglavlju: osobne obavijesti ("Za mene") i zadnje javne obavijesti ("Novosti").
 * Bez JavaScripta <details> se i dalje otvara, a obje kartice su prikazane jedna ispod druge.
 * @var array $currentUser
 */
use App\Models\Announcement;
use App\Models\Notification;

\App\Services\DailyAnnouncement::sync();   // novost "Kviz dana" za danas (stara se briše)
$userId    = (int) $currentUser['id'];
$unread    = Notification::unreadCount($userId);
$personal  = Notification::forUser($userId, 20, 0);
$total     = Notification::countForUser($userId);
$news      = Announcement::unseenFor($userId, 10);   // samo još neviđene; pročitane ostaju na /obavijesti
$newsCount = Announcement::countUnseen($userId);
$back      = current_path();
?>
<details class="nav-menu notif-menu" data-unread="<?= $unread ?>" data-read-url="<?= e(url('/moje-obavijesti/procitano')) ?>">
    <summary class="nav-bell" title="Obavijesti" aria-label="Obavijesti<?= $unread > 0 ? ", $unread nepročitanih" : '' ?>">
        <span aria-hidden="true">🔔</span><?php if ($unread > 0): ?><span class="count-badge" aria-hidden="true"><?= $unread ?></span><?php endif; ?>
    </summary>

    <div class="notif-panel" role="dialog" aria-label="Obavijesti">
        <div class="notif-head">
            <strong>Obavijesti</strong>
            <div class="notif-tabs" role="tablist">
                <button type="button" role="tab" class="notif-tab" aria-selected="true" aria-controls="notif-tab-me" id="notif-tab-me-btn">
                    Za mene<?php if ($unread > 0): ?> <span class="notif-tab-count"><?= $unread ?></span><?php endif; ?>
                </button>
                <button type="button" role="tab" class="notif-tab" aria-selected="false" aria-controls="notif-tab-news" id="notif-tab-news-btn">
                    Novosti<?php if ($newsCount > 0): ?> <span class="notif-tab-count"><?= $newsCount ?></span><?php endif; ?>
                </button>
            </div>
        </div>

        <section class="notif-body" id="notif-tab-me" role="tabpanel" aria-labelledby="notif-tab-me-btn">
            <?php if ($personal === []): ?>
                <p class="notif-empty">Nemate obavijesti.</p>
            <?php else: ?>
                <ul class="notif-list" data-empty-text="Nemate obavijesti.">
                    <?php foreach ($personal as $n): ?>
                        <li class="notif-item notification<?= $n['is_read'] ? '' : ' is-unread' ?>"<?= $n['is_read'] ? '' : ' data-counted' ?>>
                            <span class="notif-dot" aria-hidden="true"></span>
                            <div class="notif-text">
                                <?php if ($n['link']): ?>
                                    <a href="<?= e(url($n['link'])) ?>"><?= e($n['message']) ?></a>
                                <?php else: ?>
                                    <span><?= e($n['message']) ?></span>
                                <?php endif; ?>
                                <time datetime="<?= e((string) iso_date($n['created_at'])) ?>" title="<?= e(fmt_date($n['created_at'], 'd.m.Y. H:i')) ?>"><?= e(time_ago($n['created_at'])) ?></time>
                            </div>
                            <form method="post" action="<?= e(url('/moje-obavijesti/' . $n['id'] . '/ukloni')) ?>" class="notification-dismiss">
                                <?= csrf_field() ?>
                                <input type="hidden" name="back" value="<?= e($back) ?>">
                                <button type="submit" class="dismiss-btn" title="Ukloni" aria-label="Ukloni obavijest: <?= e($n['message']) ?>">&times;</button>
                            </form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <div class="notif-foot">
                <a href="<?= e(url('/moje-obavijesti')) ?>">Sve obavijesti<?= $total > count($personal) ? " ($total)" : '' ?></a>
                <?php if ($personal !== []): ?>
                    <form method="post" action="<?= e(url('/moje-obavijesti/obrisi')) ?>" class="notification-clear" data-confirm="Obrisati sve svoje obavijesti?">
                        <?= csrf_field() ?><button type="submit" class="link-button danger">Obriši sve</button>
                    </form>
                <?php endif; ?>
            </div>
        </section>

        <section class="notif-body" id="notif-tab-news" role="tabpanel" aria-labelledby="notif-tab-news-btn">
            <?php if ($news === []): ?>
                <p class="notif-empty">Pročitali ste sve novosti.</p>
            <?php else: ?>
                <ul class="notif-list" data-empty-text="Pročitali ste sve novosti.">
                    <?php foreach ($news as $a): ?>
                        <li class="notif-item notification" data-counted>
                            <span class="notif-dot notif-dot-news" aria-hidden="true"></span>
                            <div class="notif-text">
                                <a href="<?= e(url('/obavijesti/' . $a['id'])) ?>"><?= e($a['title']) ?></a>
                                <time datetime="<?= e((string) iso_date($a['published_at'])) ?>"><?= e(time_ago($a['published_at'])) ?><?= !empty($a['category']) ? ' · ' . e($a['category']) : '' ?></time>
                            </div>
                            <form method="post" action="<?= e(url('/obavijesti/' . $a['id'] . '/sakrij')) ?>" class="notification-dismiss">
                                <?= csrf_field() ?>
                                <input type="hidden" name="back" value="<?= e($back) ?>">
                                <button type="submit" class="dismiss-btn" title="Makni iz prozorčića" aria-label="Makni novost iz prozorčića: <?= e($a['title']) ?>">&times;</button>
                            </form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <div class="notif-foot">
                <a href="<?= e(url('/obavijesti')) ?>">Sve novosti<?= $newsCount > count($news) ? ' (još ' . ($newsCount - count($news)) . ' nepročitanih)' : '' ?></a>
            </div>
        </section>
    </div>
</details>
