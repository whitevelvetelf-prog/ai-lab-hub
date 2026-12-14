<?php

declare(strict_types=1);

/**
 * AI LAB HUB — обробник чату з AI-асистенткою Елею.
 *
 * AJAX POST (form-urlencoded або JSON), поле `message` — вільний опис задачі.
 * Уся логіка — app/eli.php: eli_answer() (ліміт частоти, кеш, відбір
 * кандидатів, AI з повторами й запасною моделлю, запасний режим без AI).
 *
 * Відповідь: {ok, mode: ai|fallback|limited, reply_text, steps:[{step_title, product_ids}],
 * products:[картки], links?:[{title, href}]}. Запасний режим — звичайна
 * відповідь; повідомлення про «технічні труднощі» — лише коли недоступна база.
 * Текст запиту не пишеться в технічний журнал eli_api_log і в кеш eli_cache (там лише хеш);
 * для аналітики пошуку він записується в search_queries (app/search-log.php, source = eli)
 * з маскуванням посилань, пошти й телефонів, до 160 символів, без IP і без користувача.
 */

require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/translations.php';
require_once __DIR__ . '/../app/analytics.php';
require_once __DIR__ . '/../app/eli.php';
require_once __DIR__ . '/../app/search-log.php';
require_once __DIR__ . '/../app/csrf.php';   // csrf_same_origin(): запит лише з нашого сайту

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
@set_time_limit(45);

function eli_respond(array $data, int $httpCode = 200): void
{
    http_response_code($httpCode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function eli_tech_error(): void
{
    eli_respond(['ok' => false, 'mode' => 'error', 'reply_text' => t('eli_tech_error'), 'steps' => [], 'products' => []]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    eli_respond(['ok' => false, 'mode' => 'error', 'reply_text' => '', 'steps' => [], 'products' => []], 405);
}
if (!csrf_same_origin()) {   // POST зі сторінки іншого сайту
    eli_respond(['ok' => false, 'mode' => 'error', 'reply_text' => '', 'steps' => [], 'products' => []], 403);
}

// --- Вхідне повідомлення ---------------------------------------------------
$message = '';
if (isset($_POST['message'])) {
    $message = (string) $_POST['message'];
} else {
    $body = json_decode((string) file_get_contents('php://input'), true);
    if (is_array($body) && isset($body['message'])) {
        $message = (string) $body['message'];
    }
}
// Текст не в UTF-8 (напр. кирилиця в cp1251 від консольного клієнта) — до моделі не надсилаємо: вона отримала б
// «кашу» й попросила б уточнити, а звернення пішло б у денний ліміт. Браузер завжди шле UTF-8.
if (!mb_check_encoding($message, 'UTF-8')) {
    eli_respond(['ok' => true, 'mode' => 'hint', 'reply_text' => t('eli_bad_encoding'), 'steps' => [], 'products' => []]);
}
$message = trim($message);
if ($message === '') {
    eli_respond(['ok' => true, 'mode' => 'hint', 'reply_text' => t('eli_empty_message'), 'steps' => [], 'products' => []]);
}
if (mb_strlen($message) > 2000) {
    $message = mb_substr($message, 0, 2000);
}

$aiConfigPath = __DIR__ . '/../config/ai-assistant.php';
$cfg = eli_settings(is_file($aiConfigPath) ? (array) (require $aiConfigPath) : []);
$lang = current_lang();   // Еля відповідає мовою інтерфейсу (код мови йде в системний промпт)

try {
    /** @var PDO $pdo */
    $pdo = require __DIR__ . '/../config/database.php';
} catch (Throwable $e) {
    error_log('[eli-chat] db connect: ' . $e->getMessage());
    eli_tech_error();
}

$sessionHash = analytics_session_hash();
$userId = (auth_check() && auth_user_id() !== null) ? (int) auth_user_id() : null;

try {
    $session = $_SESSION;
    // Добові ліміти (app/eli.php: eli_quota_check) — перевіряються лише перед справжнім зверненням до моделі.
    $quota = static function () use ($pdo, $cfg, $userId): ?string {
        $role = auth_role();

        return eli_quota_check($pdo, $cfg, [
            'bot' => analytics_device_class() === 'bot',
            'staff' => in_array($role, ['admin', 'employee'], true),
            'user_id' => $userId,
            'ip_key' => static function (): string {
                require_once __DIR__ . '/../app/marketplace-board.php';   // mpb_client_ip / mpb_ip_key (сіль із конфігу)

                return mpb_ip_key(mpb_client_ip());
            },
        ]);
    };
    $result = eli_answer($pdo, $message, $lang, $cfg, $session, $sessionHash, $userId, 'eli_http_post', null, $quota);
    $_SESSION['eli_hits'] = $session['eli_hits'] ?? [];
} catch (Throwable $e) {
    error_log('[eli-chat] db error: ' . $e->getMessage());
    eli_log($pdo, ['provider' => $cfg['provider'], 'model' => $cfg['model'], 'error_type' => 'other', 'source' => 'fail',
                   'latency_ms' => 0, 'lang' => $lang, 'session_hash' => $sessionHash]);
    eli_tech_error();
}

eli_log($pdo, $result['log']);
search_log_query($pdo, $message, 'eli', is_array($result['response']['products'] ?? null) ? count($result['response']['products']) : 0);
eli_respond($result['response']);
