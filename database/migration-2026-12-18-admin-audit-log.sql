-- AI LAB HUB — журнал аудиту дій адміністратора (app/admin-audit.php).
-- Перший споживач: Кабінет → Донати (зміни номера картки, посилання на банку, прапорців).
-- У журнал пишеться ЛИШЕ факт зміни (хто, коли, ключ, ознака filled/changed/cleared/on/off),
-- значення — ніколи. Лише структура; site_settings і реквізити цей файл не чіпає. Ідемпотентно.

CREATE TABLE IF NOT EXISTS admin_audit_log (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id    INT UNSIGNED NULL,
    action     VARCHAR(64) NOT NULL,
    target     VARCHAR(64) NOT NULL,
    detail     VARCHAR(32) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_target (target, id),
    KEY idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Підпис блоку картки на /donate.php (UA — у app/translations.php).
INSERT INTO ui_translations (key_name, lang, translated_text, source) VALUES
('donate_card_title', 'en', 'monobank card', 'manual')
ON DUPLICATE KEY UPDATE translated_text = VALUES(translated_text), source = 'manual';
