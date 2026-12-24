<?php

declare(strict_types=1);

/**
 * AI LAB HUB — провайдери машинного перекладу за єдиним інтерфейсом TranslationProvider.
 *
 *   DeepLProvider            — DeepL API Free (https://api-free.deepl.com), основний за замовчуванням.
 *   GoogleTranslateProvider  — Google Cloud Translation v2, запасний.
 *   GeminiTranslateProvider  — лише якщо в config/translation.php задано ОКРЕМИЙ ключ (не ключ Елі).
 *   NoneProvider             — «вимкнено»: нічого не перекладає, сайт показує оригінал із позначкою.
 *
 * Провайдер не знає про ліміти, кеш і черги — це робить app/translate-engine.php (tr_translate()). Провайдер лише
 * відправляє тексти, повертає переклади (null на місці зіпсованого) і кидає TranslationProviderError з видом збою:
 *   auth    — ключ невірний / нема доступу (401, 403);
 *   quota   — вичерпано квоту провайдера (DeepL 456, Google 403 quota / 429 daily);
 *   rate    — тимчасово забагато запитів (429);
 *   network — мережа / 5xx / таймаут;
 *   other   — решта (400 тощо).
 * У повідомленні помилки — лише код і коротка причина, ні ключа, ні тексту.
 *
 * HTTP — tr_http_post(); тести з командного рядка підставляють $GLOBALS['tr_test_http'] (жодних справжніх запитів).
 */

interface TranslationProvider
{
    /** Назва для журналу й лічильника: deepl / google / gemini / none. */
    public function name(): string;

    /** Чи налаштований (є ключ). Неналаштований провайдер ланцюжок пропускає без помилки. */
    public function configured(): bool;

    /**
     * Скільки символів піде провайдеру за ці тексти (разом із захисною розміткою) — для місячного ліміту ДО запиту.
     *
     * @param list<string> $texts
     * @param array{format?: string, keep?: list<list<string>>} $opts
     */
    public function charsFor(array $texts, string $from, string $to, array $opts = []): int;

    /**
     * @param list<string> $texts
     * @param array{format?: string, keep?: list<list<string>>} $opts format: text|html; keep: назви, що не перекладаються
     * @return list<string|null> переклади в тому ж порядку
     * @throws TranslationProviderError
     */
    public function translate(array $texts, string $from, string $to, array $opts = []): array;

    /** Символів, фактично відправлених останнім вдалим запитом. */
    public function lastChars(): int;
}

final class TranslationProviderError extends RuntimeException
{
    public function __construct(public readonly string $kind, string $message, public readonly int $httpCode = 0)
    {
        parent::__construct($message);
    }
}

/**
 * POST-запит. Повертає [код HTTP, тіло або null, помилка curl]. Тести (CLI) підставляють $GLOBALS['tr_test_http'] —
 * callable(string $url, array $headers, string $body): array{0:int,1:?string,2?:string}.
 *
 * @param list<string> $headers
 * @return array{0: int, 1: ?string, 2: string}
 */
function tr_http_post(string $url, array $headers, string $body, int $timeout = 30): array
{
    if (PHP_SAPI === 'cli' && isset($GLOBALS['tr_test_http']) && is_callable($GLOBALS['tr_test_http'])) {
        $r = ($GLOBALS['tr_test_http'])($url, $headers, $body);

        return [(int) ($r[0] ?? 0), isset($r[1]) ? (string) $r[1] : null, (string) ($r[2] ?? '')];
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => max(5, $timeout),
    ]);
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    return [$code, is_string($raw) ? $raw : null, $err];
}

/** Повідомлення про помилку для журналу: без ключа, без тексту запиту, не довше 200 символів. */
function tr_error_text(string $msg, string $key = ''): string
{
    if ($key !== '') {
        $msg = str_replace($key, '***', $msg);
    }
    // Будь-що схоже на ключ (довгі рядки без пробілів) — теж маскуємо.
    $msg = (string) preg_replace('~[A-Za-z0-9_\-\.:]{30,}~', '***', $msg);

    return mb_substr(trim($msg), 0, 200);
}

/**
 * Спільна підготовка для провайдерів, що працюють з HTML (DeepL, Google): текст → HTML (екранування, переноси → <br>),
 * терміни глосарію, назви з keep, URL і e-mail — у <span translate="no"> (tr_google_protect()).
 */
abstract class HtmlTranslationProvider implements TranslationProvider
{
    protected int $lastChars = 0;

    /** @param list<string> $texts @return list<string> */
    protected function prepare(array $texts, string $to, array $opts): array
    {
        $format = ($opts['format'] ?? 'text') === 'html' ? 'html' : 'text';
        $keep = (array) ($opts['keep'] ?? []);
        $out = [];
        foreach (array_values($texts) as $i => $t) {
            $h = $format === 'html' ? $t : str_replace("\n", "<br>\n", htmlspecialchars($t, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $out[] = tr_google_protect($h, $to, array_values(array_filter((array) ($keep[$i] ?? []), 'is_string')));
        }

        return $out;
    }

    protected function finish(string $tr, string $format): string
    {
        $tr = tr_google_unprotect($tr);
        if ($format === 'text') {
            $tr = html_entity_decode((string) preg_replace('~\s*<br\s*/?>\s*\n?~i', "\n", $tr), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $tr = (string) preg_replace('~[ \t]+\n~', "\n", $tr);
        }

        return $tr;
    }

    public function charsFor(array $texts, string $from, string $to, array $opts = []): int
    {
        return array_sum(array_map('mb_strlen', $this->prepare($texts, $to, $opts)));
    }

    public function lastChars(): int
    {
        return $this->lastChars;
    }
}

final class DeepLProvider extends HtmlTranslationProvider
{
    /** @param array<string, mixed> $cfg api_key, endpoint, en_variant (EN-US | EN-GB), timeout */
    public function __construct(private readonly array $cfg)
    {
    }

    public function name(): string
    {
        return 'deepl';
    }

    private function key(): string
    {
        return trim((string) ($this->cfg['api_key'] ?? ''));
    }

    public function configured(): bool
    {
        return tr_key_usable($this->key());
    }

    /** Код мови DeepL: uk → UK, en → EN (джерело) або EN-US/EN-GB (ціль). */
    public function langCode(string $lang, bool $target): string
    {
        $l = strtolower($lang);
        if ($l === 'en') {
            if (!$target) {
                return 'EN';
            }
            $v = strtoupper((string) ($this->cfg['en_variant'] ?? 'EN-US'));

            return in_array($v, ['EN-US', 'EN-GB'], true) ? $v : 'EN-US';
        }

        return strtoupper($l);
    }

    public function translate(array $texts, string $from, string $to, array $opts = []): array
    {
        $this->lastChars = 0;
        $texts = array_values($texts);
        if ($texts === []) {
            return [];
        }
        $key = $this->key();
        if (!tr_key_usable($key)) {
            throw new TranslationProviderError('auth', 'deepl: no key');
        }
        $format = ($opts['format'] ?? 'text') === 'html' ? 'html' : 'text';
        $send = $this->prepare($texts, $to, $opts);
        $payload = json_encode([
            'text' => $send,
            'source_lang' => $this->langCode($from, false),
            'target_lang' => $this->langCode($to, true),
            'tag_handling' => 'html',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($payload === false) {
            throw new TranslationProviderError('other', 'deepl: json encode');
        }
        $endpoint = rtrim((string) ($this->cfg['endpoint'] ?? 'https://api-free.deepl.com'), '/');
        [$code, $raw, $cerr] = tr_http_post($endpoint . '/v2/translate',
            ['Authorization: DeepL-Auth-Key ' . $key, 'Content-Type: application/json'], $payload, (int) ($this->cfg['timeout'] ?? 30));
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if ($code !== 200 || !is_array($data)) {
            $msg = is_array($data) ? (string) ($data['message'] ?? '') : '';
            $kind = match (true) {
                $code === 401 || $code === 403 => 'auth',
                $code === 456 => 'quota',
                $code === 429 => 'rate',
                $code === 0 || $code >= 500 => 'network',
                default => 'other',
            };
            throw new TranslationProviderError($kind, tr_error_text('deepl HTTP ' . $code . ($cerr !== '' ? ' ' . $cerr : '') . ($msg !== '' ? ': ' . $msg : ''), $key), $code);
        }
        $list = $data['translations'] ?? null;
        if (!is_array($list) || count($list) !== count($texts)) {
            throw new TranslationProviderError('other', 'deepl: bad response (' . (is_array($list) ? count($list) : 'none') . ' of ' . count($texts) . ')', $code);
        }
        $this->lastChars = array_sum(array_map('mb_strlen', $send));
        $out = [];
        foreach ($texts as $i => $src) {
            $tr = $list[$i]['text'] ?? null;
            $tr = is_string($tr) ? $this->finish($tr, $format) : null;
            $out[] = is_string($tr) && tr_valid($src, $tr) ? $tr : null;
        }

        return $out;
    }
}

final class GoogleTranslateProvider extends HtmlTranslationProvider
{
    /** @param array<string, mixed> $cfg api_key, timeout */
    public function __construct(private readonly array $cfg)
    {
    }

    public function name(): string
    {
        return 'google';
    }

    private function key(): string
    {
        return trim((string) ($this->cfg['api_key'] ?? ''));
    }

    public function configured(): bool
    {
        return tr_key_usable($this->key());
    }

    public function translate(array $texts, string $from, string $to, array $opts = []): array
    {
        $this->lastChars = 0;
        $texts = array_values($texts);
        if ($texts === []) {
            return [];
        }
        $key = $this->key();
        if (!tr_key_usable($key)) {
            throw new TranslationProviderError('auth', 'google: no key');
        }
        $format = ($opts['format'] ?? 'text') === 'html' ? 'html' : 'text';
        $send = $this->prepare($texts, $to, $opts);
        $payload = json_encode(['q' => $send, 'source' => tr_google_code($from), 'target' => tr_google_code($to), 'format' => 'html'], JSON_UNESCAPED_UNICODE);
        if ($payload === false) {
            throw new TranslationProviderError('other', 'google: json encode');
        }
        [$code, $raw, $cerr] = tr_http_post('https://translation.googleapis.com/language/translate/v2?key=' . rawurlencode($key),
            ['Content-Type: application/json; charset=utf-8'], $payload, (int) ($this->cfg['timeout'] ?? 30));
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if ($code !== 200 || !is_array($data)) {
            $msg = is_array($data) ? (string) ($data['error']['message'] ?? '') : '';
            $reason = is_array($data) ? strtolower((string) json_encode($data['error']['errors'] ?? $data['error']['status'] ?? '')) : '';
            $quota = str_contains($reason, 'limit') || str_contains($reason, 'quota') || stripos($msg, 'quota') !== false || stripos($msg, 'limit') !== false;
            $kind = match (true) {
                ($code === 403 || $code === 429) && $quota => 'quota',
                $code === 401 || $code === 403 || ($code === 400 && stripos($msg, 'API key') !== false) => 'auth',
                $code === 429 => 'rate',
                $code === 0 || $code >= 500 => 'network',
                default => 'other',
            };
            throw new TranslationProviderError($kind, tr_error_text('google HTTP ' . $code . ($cerr !== '' ? ' ' . $cerr : '') . ($msg !== '' ? ': ' . $msg : ''), $key), $code);
        }
        $list = $data['data']['translations'] ?? null;
        if (!is_array($list) || count($list) !== count($texts)) {
            throw new TranslationProviderError('other', 'google: bad response', $code);
        }
        $this->lastChars = array_sum(array_map('mb_strlen', $send));
        $out = [];
        foreach ($texts as $i => $src) {
            $tr = $list[$i]['translatedText'] ?? null;
            $tr = is_string($tr) ? $this->finish($tr, $format) : null;
            $out[] = is_string($tr) && tr_valid($src, $tr) ? $tr : null;
        }

        return $out;
    }
}

/**
 * Gemini як рушій перекладу — лише з окремим ключем із config/translation.php ('gemini' => ['api_key' => …]).
 * Ключ Елі (config/ai-assistant.php) сюди не береться ніколи; якщо в налаштування перекладу вписано той самий ключ —
 * провайдер вважається неналаштованим (квота Елі не витрачається на переклад).
 */
final class GeminiTranslateProvider implements TranslationProvider
{
    private int $lastChars = 0;

    public function name(): string
    {
        return 'gemini';
    }

    public function configured(): bool
    {
        return tr_gemini_key() !== '';
    }

    public function charsFor(array $texts, string $from, string $to, array $opts = []): int
    {
        return array_sum(array_map('mb_strlen', $texts));
    }

    public function translate(array $texts, string $from, string $to, array $opts = []): array
    {
        $this->lastChars = 0;
        $usage = [];
        $res = tr_gemini_batch(array_values($texts), $to, $from, ($opts['format'] ?? 'text') === 'html' ? 'html' : 'text', (array) ($opts['keep'] ?? []), $usage);
        $GLOBALS['tr_last_gemini_usage'] = $usage;
        if ($res === null) {
            $err = (string) ($usage['error'] ?? 'gemini failed');
            $code = preg_match('/^HTTP (\d+)/', $err, $m) === 1 ? (int) $m[1] : 0;
            $kind = match (true) {
                $code === 401 || $code === 403 || $err === 'no gemini key' => 'auth',
                $code === 429 => 'quota',
                $code === 0 || $code >= 500 => 'network',
                default => 'other',
            };
            throw new TranslationProviderError($kind, tr_error_text('gemini ' . $err, tr_gemini_key()), $code);
        }
        $this->lastChars = array_sum(array_map('mb_strlen', $texts));

        return $res;
    }

    public function lastChars(): int
    {
        return $this->lastChars;
    }
}

final class NoneProvider implements TranslationProvider
{
    public function name(): string
    {
        return 'none';
    }

    public function configured(): bool
    {
        return false;
    }

    public function charsFor(array $texts, string $from, string $to, array $opts = []): int
    {
        return 0;
    }

    public function translate(array $texts, string $from, string $to, array $opts = []): array
    {
        return array_fill(0, count($texts), null);
    }

    public function lastChars(): int
    {
        return 0;
    }
}

/** Порожній ключ чи заглушка з прикладу (YOUR_…, «вставте…») — не ключ. */
function tr_key_usable(string $key): bool
{
    $key = trim($key);

    return $key !== '' && !str_starts_with(strtoupper($key), 'YOUR_') && preg_match('/\s/', $key) !== 1 && strlen($key) >= 10;
}

/** Ключ для адмінки: лише останні 4 символи («••••1a2b»), порожній — «нема». */
function tr_mask_key(string $key): string
{
    return tr_key_usable($key) ? '••••' . substr(trim($key), -4) : 'нема';
}

/** Провайдер за назвою (null — невідома назва). */
function tr_provider(string $name): ?TranslationProvider
{
    if (PHP_SAPI === 'cli' && isset($GLOBALS['tr_test_providers'][$name]) && $GLOBALS['tr_test_providers'][$name] instanceof TranslationProvider) {
        return $GLOBALS['tr_test_providers'][$name];
    }
    $cfg = tr_provider_config();

    return match ($name) {
        'deepl' => new DeepLProvider($cfg['deepl']),
        'google' => new GoogleTranslateProvider($cfg['google']),
        'gemini' => new GeminiTranslateProvider(),
        'none' => new NoneProvider(),
        default => null,
    };
}
