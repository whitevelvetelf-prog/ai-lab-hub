<?php

declare(strict_types=1);

/**
 * AI LAB HUB — журнал аудиту дій адміністратора (таблиця admin_audit_log).
 *
 * Пишемо ЛИШЕ факт: хто (user_id), коли, що (action), який ключ (target) і коротку
 * ознаку (detail: 'filled' | 'changed' | 'cleared' | 'on' | 'off' …). Самі значення
 * (номер картки, посилання, тексти) у журнал НІКОЛИ не потрапляють.
 * Схема — database/migration-2026-12-18-admin-audit-log.sql. Якщо таблиці ще немає,
 * запис мовчки пропускається (error_log без значень), сайт не падає.
 */

function admin_audit(PDO $pdo, ?int $userId, string $action, string $target, string $detail = ''): void
{
    try {
        $pdo->prepare('INSERT INTO admin_audit_log (user_id, action, target, detail, created_at) VALUES (:u, :a, :t, :d, NOW())')
            ->execute([':u' => $userId, ':a' => mb_substr($action, 0, 64), ':t' => mb_substr($target, 0, 64), ':d' => mb_substr($detail, 0, 32)]);
    } catch (Throwable $e) {
        error_log('[admin_audit] не записано: ' . $action . ' ' . $target);
    }
}

/**
 * Останній запис журналу для ключа (або null).
 *
 * @return array{user_id:?int,action:string,detail:string,created_at:string}|null
 */
function admin_audit_last(PDO $pdo, string $target): ?array
{
    try {
        $st = $pdo->prepare('SELECT user_id, action, detail, created_at FROM admin_audit_log WHERE target = :t ORDER BY id DESC LIMIT 1');
        $st->execute([':t' => $target]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return null;
    }

    return is_array($row) ? ['user_id' => $row['user_id'] === null ? null : (int) $row['user_id'], 'action' => (string) $row['action'],
        'detail' => (string) $row['detail'], 'created_at' => (string) $row['created_at']] : null;
}

/**
 * Записати зміни налаштувань: для кожного ключа, що змінився, — ознака без значення.
 *
 * @param array<string,string> $before
 * @param array<string,string> $after
 * @param list<string> $flagKeys ключі-прапорці ('1'/'0' → on/off)
 * @return int скільки записів
 */
function admin_audit_settings(PDO $pdo, ?int $userId, string $action, array $before, array $after, array $flagKeys = []): int
{
    $n = 0;
    foreach ($after as $k => $new) {
        $old = (string) ($before[$k] ?? '');
        if ($old === (string) $new) {
            continue;
        }
        if (in_array($k, $flagKeys, true)) {
            $detail = $new === '1' ? 'on' : 'off';
        } else {
            $detail = $new === '' ? 'cleared' : ($old === '' ? 'filled' : 'changed');
        }
        admin_audit($pdo, $userId, $action, $k, $detail);
        $n++;
    }

    return $n;
}
