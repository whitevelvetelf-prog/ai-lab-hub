<?php

declare(strict_types=1);

/**
 * AI LAB HUB — власна аналітика (перегляди сторінок, кліки на посилання).
 *
 * Видима лише для admin (public/admin-stats.php). Жодних персональних
 * даних не зберігається — лише session_hash: sha256(session_id . IP),
 * сам IP у явному вигляді ніде не пишеться, використовується тільки як
 * сіль для лічильника унікальних відвідувачів.
 *
 * Підключати після app/auth.php (потрібна активна сесія для session_id()):
 *   require_once __DIR__ . '/../app/auth.php';
 *   require_once __DIR__ . '/../app/analytics.php';
 *
 * Перегляди адмінів і працівників не пишуться, поки в admin-stats.php увімкнено
 * «Не рахувати перегляди адмінів» (site_settings.stats_exclude_staff, типово 1).
 */

require_once __DIR__ . '/site-stats.php';
require_once __DIR__ . '/session-policy.php';

/** Анонімний хеш поточної сесії — не персональні дані, IP у явному вигляді не зберігається. */
function analytics_session_hash(): string
{
    $sid = session_id() ?: '';
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';

    return hash('sha256', $sid . '|' . $ip);
}

/**
 * Клас пристрою за User-Agent (без збереження самого UA): mobile / tablet /
 * desktop, або bot для відомих ботів і сканерів. Лише для агрегованої
 * статистики аудиторії (медіакіт public/advertise.php).
 */
function analytics_device_class(): string
{
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    if (session_is_bot_ua($ua)) {   // той самий шаблон, за яким ботам не заводиться сесія (app/session-policy.php)
        return 'bot';
    }
    if (preg_match('~iPad|Tablet|PlayBook|Silk|Android(?!.*Mobile)~i', $ua)) {
        return 'tablet';
    }

    return preg_match('~Mobi|iPhone|iPod|Android~i', $ua) ? 'mobile' : 'desktop';
}

/*
 * Приховані боти (видають себе за звичайний браузер). Перегляд пишеться з device_class = 'hidden'; підвал додає
 * скрипт, який у видимій вкладці надсилає підписаний номер рядка на public/seen.php, і той ставить справжній клас
 * пристрою. Хто не виконує JavaScript або керується автоматично (navigator.webdriver), лишається 'hidden' і в
 * людській статистиці не рахується. Нікого не блокуємо. Без config-секрету реклами — запис як раніше.
 */
const ANALYTICS_SEEN_MAX_AGE = 86400;

function analytics_seen_secret(): string
{
    static $secret = null;
    if ($secret === null) {
        require_once __DIR__ . '/promo.php';
        $s = (string) (promo_config()['secret'] ?? '');
        $secret = strlen($s) >= 32 ? $s : '';
    }

    return $secret;
}

/** Номер непідтвердженого рядка цієї сторінки: із $id — запам'ятати, без — прочитати (0 — нема). */
function analytics_pending_view(?int $id = null): int
{
    static $pending = 0;
    if ($id !== null) {
        $pending = $id;
    }

    return $pending;
}

/**
 * Лічильники переглядів оголошення Marketplace: b — mp_listings.views_count, l — mp_listing_stats_daily,
 * d — mp_listing_views_daily (статистика автора).
 */
const ANALYTICS_LISTING_COUNTERS = [
    'b' => 'UPDATE mp_listings SET views_count = views_count + 1 WHERE id = :id',
    'l' => 'INSERT INTO mp_listing_stats_daily (listing_id, day, views) VALUES (:id, CURDATE(), 1) ON DUPLICATE KEY UPDATE views = views + 1',
    'd' => 'INSERT INTO mp_listing_views_daily (listing_id, stat_date, views) VALUES (:id, CURDATE(), 1) ON DUPLICATE KEY UPDATE views = views + 1',
];

/** Лічильники, які чекають підтвердження цієї сторінки (літери ANALYTICS_LISTING_COUNTERS). */
function analytics_pending_counters(string $add = ''): string
{
    static $flags = '';
    if ($add !== '' && !str_contains($flags, $add)) {
        $flags .= $add;
    }

    return $flags;
}

/**
 * +1 перегляд оголошення. Якщо перегляд сторінки чекає підтвердження браузера (analytics_log_view() викликано
 * раніше) — додасться разом із ним у seen.php; інакше (співробітник, нема секрету) — одразу.
 */
function analytics_count_listing(PDO $pdo, string $counter, int $listingId): void
{
    if (analytics_pending_view() > 0) {
        analytics_pending_counters($counter);

        return;
    }
    try {
        $pdo->prepare(ANALYTICS_LISTING_COUNTERS[$counter])->execute([':id' => $listingId]);
    } catch (Throwable $e) {
        error_log('[analytics] listing ' . $counter . ': ' . $e->getMessage());
    }
}

function analytics_seen_sig(int $id, int $time, string $counters = ''): string
{
    return substr(hash_hmac('sha256', "seen|$id|$time|$counters", analytics_seen_secret()), 0, 32);
}

/** Скрипт підтвердження для підвалу; порожньо, якщо підтверджувати нема чого. */
function analytics_seen_html(): string
{
    $id = analytics_pending_view();
    if ($id <= 0) {
        return '';
    }
    $now = time();
    $counters = analytics_pending_counters();
    $token = "$id.$now.$counters." . analytics_seen_sig($id, $now, $counters);

    return '<script>(function(){if(navigator.webdriver)return;var d=document,done=false;function go(){'
        . 'if(done||d.visibilityState!=="visible")return;done=true;var b=new URLSearchParams({v:"' . $token . '"});'
        . 'if(!(navigator.sendBeacon&&navigator.sendBeacon("/seen.php",b)))fetch("/seen.php",{method:"POST",body:b,keepalive:true}).catch(function(){});}'
        . 'd.addEventListener("visibilitychange",go);go();})();</script>' . "\n";
}

/** Підтвердити перегляд за токеном: 'hidden' → справжній клас пристрою. Повторний виклик нічого не змінює. */
function analytics_confirm_view(PDO $pdo, string $token): bool
{
    if (analytics_seen_secret() === '' || !preg_match('/^([1-9]\d{0,9})\.(\d{10})\.([bld]{0,3})\.([0-9a-f]{32})$/D', $token, $m)) {
        return false;
    }
    [$id, $time] = [(int) $m[1], (int) $m[2]];
    $device = analytics_device_class();
    if ($device === 'bot' || abs(time() - $time) > ANALYTICS_SEEN_MAX_AGE || !hash_equals(analytics_seen_sig($id, $time, $m[3]), $m[4])) {
        return false;
    }
    $st = $pdo->prepare("UPDATE page_views SET device_class = :d, viewed_at = viewed_at WHERE id = :id AND device_class = 'hidden'");
    $st->execute([':d' => $device, ':id' => $id]);
    if ($st->rowCount() !== 1) {
        return false;   // уже підтверджено — лічильники вдруге не додаються
    }
    if ($m[3] !== '') {
        $row = $pdo->prepare("SELECT page_id FROM page_views WHERE id = :id AND page_type = 'marketplace_listing'");
        $row->execute([':id' => $id]);
        $listingId = (int) $row->fetchColumn();
        foreach ($listingId > 0 ? str_split($m[3]) : [] as $counter) {
            analytics_count_listing($pdo, $counter, $listingId);
        }
    }

    return true;
}

/**
 * Записати перегляд сторінки. Помилки запису (напр. таблиці ще нема,
 * якщо міграцію не застосовано) не повинні ламати рендер сторінки —
 * лише лог.
 *
 * $pageSlug — для сторінок без запису в БД (статті блогу), замість $pageId.
 * Колонка page_slug — з міграції 2026-09-27; device_class і lang — з міграції
 * 2026-10-12 (анонімні: клас пристрою й мова інтерфейсу, без UA й IP). Без
 * нових колонок пишеться попередній варіант рядка, щоб лічильник не зупинився.
 */
function analytics_log_view(PDO $pdo, string $pageType, ?int $pageId = null, ?string $pageSlug = null): void
{
    if (site_stats_skip_view($pdo)) {
        return;
    }
    // Боти — погодинним лічильником (міграція № 51), а не рядком на кожен перегляд; без таблиці — рядком, як раніше.
    if (analytics_device_class() === 'bot') {
        try {
            $pdo->prepare('INSERT INTO page_views_bots (hour_utc, page_type, views) VALUES (?, ?, 1)
                           ON DUPLICATE KEY UPDATE views = views + 1')
                ->execute([gmdate('Y-m-d H:00:00'), $pageType]);

            return;
        } catch (PDOException $e) {
            // таблиці ще нема — нижче звичайний запис
        }
    }
    $lang = function_exists('current_lang') ? substr(current_lang(), 0, 5) : null;
    $device = analytics_device_class();
    if ($device !== 'bot' && analytics_seen_secret() !== '') {
        $device = 'hidden';   // справжній клас запише public/seen.php, коли браузер виконає скрипт із підвалу
    }
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO page_views (page_type, page_id, page_slug, session_hash, device_class, lang)
             VALUES (:type, :id, :slug, :hash, :dev, :lang)'
        );
        $stmt->execute([
            ':type' => $pageType,
            ':id' => $pageId,
            ':slug' => $pageSlug,
            ':hash' => analytics_session_hash(),
            ':dev' => $device,
            ':lang' => $lang,
        ]);
        if ($device === 'hidden') {
            analytics_pending_view((int) $pdo->lastInsertId());
        }

        return;
    } catch (PDOException $e) {
        // Міграцію 2026-10-12 ще не застосовано — нижче попередній формат.
    }

    try {
        if ($pageSlug !== null) {
            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO page_views (page_type, page_id, page_slug, session_hash)
                     VALUES (:type, :id, :slug, :hash)'
                );
                $stmt->execute([
                    ':type' => $pageType,
                    ':id' => $pageId,
                    ':slug' => $pageSlug,
                    ':hash' => analytics_session_hash(),
                ]);

                return;
            } catch (PDOException $e) {
                error_log('[analytics] page_slug: ' . $e->getMessage());
            }
        }

        $stmt = $pdo->prepare(
            'INSERT INTO page_views (page_type, page_id, session_hash) VALUES (:type, :id, :hash)'
        );
        $stmt->execute([
            ':type' => $pageType,
            ':id' => $pageId,
            ':hash' => analytics_session_hash(),
        ]);
    } catch (Throwable $e) {
        error_log('[analytics] ' . $e->getMessage());
    }
}

/** Повторний клік того самого сеансу по тому самому продукту в межах стільки секунд не рахується. */
const ANALYTICS_CLICK_DEDUP_SEC = 1800;

/**
 * Записати клік по кнопці «Перейти на сайт» (public/go.php).
 *
 * Не пишуться: боти (analytics_device_class), перегляди співробітників (як для page_views,
 * site_settings.stats_exclude_staff) і повторний клік того самого сеансу по тому самому
 * продукту протягом ANALYTICS_CLICK_DEDUP_SEC. Колонка lang — з міграції 2026-10-16
 * (без неї пишеться попередній формат рядка).
 */
function analytics_log_click(PDO $pdo, int $productId, string $linkType): void
{
    if (analytics_device_class() === 'bot' || site_stats_skip_view($pdo)) {
        return;
    }
    $hash = analytics_session_hash();
    try {
        $dup = $pdo->prepare(
            'SELECT 1 FROM link_clicks WHERE product_id = :pid AND session_hash = :hash
               AND clicked_at >= NOW() - INTERVAL ' . ANALYTICS_CLICK_DEDUP_SEC . ' SECOND LIMIT 1'
        );
        $dup->execute([':pid' => $productId, ':hash' => $hash]);
        if ($dup->fetchColumn() !== false) {
            return;
        }
        // go.php не підключає translations.php: мова — із сесії, без неї — мова оригіналу (uk).
        $lang = function_exists('current_lang') ? current_lang() : (is_string($_SESSION['lang'] ?? null) ? $_SESSION['lang'] : 'uk');
        $lang = substr(preg_replace('/[^a-z-]/', '', strtolower($lang)) ?: 'uk', 0, 5);
        try {
            $pdo->prepare('INSERT INTO link_clicks (product_id, link_type, session_hash, lang) VALUES (:pid, :type, :hash, :lang)')
                ->execute([':pid' => $productId, ':type' => $linkType, ':hash' => $hash, ':lang' => $lang]);

            return;
        } catch (PDOException $e) {
            // Міграцію 2026-10-16 (колонка lang) ще не застосовано — попередній формат.
        }
        $pdo->prepare('INSERT INTO link_clicks (product_id, link_type, session_hash) VALUES (:pid, :type, :hash)')
            ->execute([':pid' => $productId, ':type' => $linkType, ':hash' => $hash]);
    } catch (Throwable $e) {
        error_log('[analytics] ' . $e->getMessage());
    }
}
