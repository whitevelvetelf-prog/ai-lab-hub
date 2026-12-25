-- AI LAB HUB — перегляди ботів погодинним лічильником замість рядка на кожен перегляд, 2026-12-25 (№ 51).
-- Лише CREATE TABLE IF NOT EXISTS. Наявні рядки page_views не змінюються. Повторний запуск безпечний.
-- Запускати у phpMyAdmin у базі сайту ДО завантаження коду (без таблиці код пише перегляди ботів по-старому).
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS page_views_bots (
    hour_utc   DATETIME NOT NULL,
    page_type  VARCHAR(30) NOT NULL,
    views      INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (hour_utc, page_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SELECT 'Лічильник переглядів ботів створено' AS result;
