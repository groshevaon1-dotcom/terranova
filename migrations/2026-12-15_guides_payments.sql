-- =====================================================================
-- Terra Nova: продажа платных гайдов (ЮKassa) и подготовка согласий.
-- Дата: 2026-12-15. Ветка feature/guides-payments.
--
-- КАК ПРИМЕНЯТЬ (делает владелец или по его команде, НЕ автоматически):
--   1. Сделать дамп базы: mysqldump ... > backup-before-guides.sql
--   2. mysql <имя_базы> < migrations/2026-12-15_guides_payments.sql
--   3. Проверить: SHOW CREATE TABLE guide_orders; SHOW COLUMNS FROM consents;
-- Скрипт можно запускать повторно: таблицы создаются через IF NOT EXISTS,
-- колонки добавляются через ADD COLUMN IF NOT EXISTS (MariaDB 10.0.2+).
--
-- ДОПУЩЕНИЯ:
--   * Боевая схема таблицы payments в репозитории не описана, поэтому ее не трогаем.
--     Для гайдов заводим отдельную таблицу guide_orders (заказ = один платеж).
--     Старая payments остается под будущую оплату проверки участка.
--   * Таблицы people, consents, access_log уже есть (их пишет api/submit.php).
--     В people.name допускается пустая строка: при покупке имя необязательно.
--   * Каталог гайдов живет в public/data/guides.json, отдельная таблица не нужна.
-- =====================================================================

-- Заказы гайдов. Персональные данные: email.
CREATE TABLE IF NOT EXISTS guide_orders (
  id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  public_token         CHAR(32)     NOT NULL COMMENT 'для страницы /guides/thanks/, без ПД',
  person_id            INT UNSIGNED NULL,
  guide_code           VARCHAR(64)  NOT NULL,
  guide_title          VARCHAR(255) NOT NULL,
  amount               DECIMAL(10,2) NOT NULL,
  currency             CHAR(3)      NOT NULL DEFAULT 'RUB',
  email                VARCHAR(255) NULL COMMENT '[ПД] для ссылки и чека',
  status               ENUM('new','pending','paid','failed','refunded') NOT NULL DEFAULT 'new',
  idempotence_key      CHAR(36)     NOT NULL COMMENT 'Idempotence-Key запроса в ЮKassa',
  provider_payment_id  VARCHAR(64)  NULL COMMENT 'id платежа в ЮKassa',
  delivery_attempts    TINYINT UNSIGNED NOT NULL DEFAULT 0,
  created_at           DATETIME     NOT NULL,
  paid_at              DATETIME     NULL,
  delivered_at         DATETIME     NULL,
  refunded_at          DATETIME     NULL,
  deleted_at           DATETIME     NULL COMMENT 'обезличено по запросу субъекта',
  PRIMARY KEY (id),
  UNIQUE KEY uq_public_token (public_token),
  UNIQUE KEY uq_idempotence (idempotence_key),
  UNIQUE KEY uq_provider_payment (provider_payment_id),
  KEY ix_status_created (status, created_at),
  KEY ix_person (person_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Личные ссылки на скачивание. Хранится только SHA-256 от токена.
CREATE TABLE IF NOT EXISTS download_tokens (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id          INT UNSIGNED NOT NULL,
  token_hash        CHAR(64)     NOT NULL,
  expires_at        DATETIME     NOT NULL,
  max_downloads     TINYINT UNSIGNED NOT NULL DEFAULT 5,
  downloads         TINYINT UNSIGNED NOT NULL DEFAULT 0,
  last_download_at  DATETIME     NULL,
  revoked_at        DATETIME     NULL,
  created_at        DATETIME     NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_token_hash (token_hash),
  KEY ix_order (order_id),
  CONSTRAINT fk_download_order FOREIGN KEY (order_id) REFERENCES guide_orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Защита от повторной обработки уведомлений ЮKassa.
CREATE TABLE IF NOT EXISTS webhook_events (
  id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  event_key            VARCHAR(150) NOT NULL COMMENT 'объект:id:статус',
  provider_payment_id  VARCHAR(64)  NULL,
  event                VARCHAR(64)  NOT NULL,
  received_at          DATETIME     NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_event_key (event_key),
  KEY ix_payment (provider_payment_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Согласия: доказательная база и задел под будущую рассылку (purpose='marketing').
-- Сейчас рассылки нет, колонки confirmed_at / unsubscribe_hash пока не используются.
ALTER TABLE consents
  ADD COLUMN IF NOT EXISTS order_id          INT UNSIGNED NULL     COMMENT 'заказ гайда, если согласие дано при покупке',
  ADD COLUMN IF NOT EXISTS ip                VARCHAR(45)  NULL,
  ADD COLUMN IF NOT EXISTS user_agent        VARCHAR(255) NULL,
  ADD COLUMN IF NOT EXISTS confirmed_at      DATETIME     NULL     COMMENT 'двойное подтверждение подписки (на будущее)',
  ADD COLUMN IF NOT EXISTS unsubscribe_hash  CHAR(64)     NULL     COMMENT 'SHA-256 токена отписки (на будущее)',
  ADD COLUMN IF NOT EXISTS revoked_at        DATETIME     NULL     COMMENT 'отзыв согласия; запись не удаляется';

-- Индексы для согласий (IF NOT EXISTS поддерживается в MariaDB 10.1.4+)
CREATE INDEX IF NOT EXISTS ix_consents_order ON consents (order_id);
CREATE UNIQUE INDEX IF NOT EXISTS uq_consents_unsub ON consents (unsubscribe_hash);

-- Ускоряем ограничение частоты (access_log по событию и IP), если индекса еще нет
CREATE INDEX IF NOT EXISTS ix_access_event_ip_at ON access_log (event, ip, at);
