-- ============================================================
-- Kommunity — Primi passi dopo il 1:1 e traccia dell'incontro (23/12/2026)
-- Da eseguire in phpMyAdmin PRIMA di "Update from Remote".
-- Sicuro da rilanciare: ogni passo controlla se è già stato fatto.
-- Le due funzioni nascono SPENTE.
-- ============================================================

-- 1. Tabella dei primi passi ("cosa farò per te, entro quando")
CREATE TABLE IF NOT EXISTS `one_to_one_commitments` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `one_to_one_request_id` BIGINT UNSIGNED NOT NULL,
  `author_id` BIGINT UNSIGNED NOT NULL,
  `recipient_id` BIGINT UNSIGNED NOT NULL,
  `text` VARCHAR(300) NOT NULL,
  `due_on` DATE NOT NULL,
  `reminded_at` TIMESTAMP NULL DEFAULT NULL,
  `asked_at` TIMESTAMP NULL DEFAULT NULL,
  `outcome` VARCHAR(20) NULL DEFAULT NULL,
  `answered_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `oto_commitments_request_author_unique` (`one_to_one_request_id`, `author_id`),
  KEY `one_to_one_commitments_author_id_foreign` (`author_id`),
  KEY `one_to_one_commitments_recipient_id_foreign` (`recipient_id`),
  KEY `one_to_one_commitments_due_on_index` (`due_on`),
  CONSTRAINT `one_to_one_commitments_one_to_one_request_id_foreign` FOREIGN KEY (`one_to_one_request_id`) REFERENCES `one_to_one_requests` (`id`) ON DELETE CASCADE,
  CONSTRAINT `one_to_one_commitments_author_id_foreign` FOREIGN KEY (`author_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `one_to_one_commitments_recipient_id_foreign` FOREIGN KEY (`recipient_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Interruttori in Admin › Feature flags (spenti)
INSERT INTO `feature_flags` (`key`, `name`, `group`, `description`, `is_enabled`, `settings`, `display_order`, `created_at`, `updated_at`)
SELECT 'one_to_one_commitments', 'Primo passo dopo il 1:1', 'reminders',
       'Con 4 o 5 stelle il feedback chiede cosa farai per l''altra persona ed entro quando. Alla data scelta arriva un promemoria, una settimana dopo si chiede all''altro com''è andata. I passi mantenuti alzano l''affidabilità K-Match.',
       0, NULL, 22, NOW(), NOW()
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `feature_flags` WHERE `key` = 'one_to_one_commitments');

INSERT INTO `feature_flags` (`key`, `name`, `group`, `description`, `is_enabled`, `settings`, `display_order`, `created_at`, `updated_at`)
SELECT 'one_to_one_guide', 'Traccia dell''incontro', 'reminders',
       'Nella pagina del 1:1, prima dell''incontro: chi è l''altra persona, perché vi siete trovati e tre domande da fare.',
       0, NULL, 23, NOW(), NOW()
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `feature_flags` WHERE `key` = 'one_to_one_guide');

-- 3. Segna la migration come eseguita
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_23_200001_create_one_to_one_commitments', b.next_batch
FROM (SELECT COALESCE(MAX(`batch`), 0) + 1 AS next_batch FROM `migrations`) b
WHERE NOT EXISTS (SELECT 1 FROM (SELECT `migration` FROM `migrations`) m
                  WHERE m.`migration` = '2026_12_23_200001_create_one_to_one_commitments');

-- 4. Controllo finale: 12 colonne e due interruttori con is_enabled = 0
SHOW COLUMNS FROM `one_to_one_commitments`;
SELECT `key`, `name`, `is_enabled` FROM `feature_flags` WHERE `key` IN ('one_to_one_commitments', 'one_to_one_guide');
