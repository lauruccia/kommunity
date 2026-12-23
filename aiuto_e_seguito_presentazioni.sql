-- ============================================================
-- Kommunity — Chi manca, seguito delle presentazioni, rete cresciuta, richieste di aiuto, conosciuti a un evento (23/12/2026)
-- Da eseguire in phpMyAdmin PRIMA di "Update from Remote" e DOPO vi_presento_e_rete.sql.
-- Sicuro da rilanciare: ogni passo controlla se è già stato fatto.
-- Tutte le funzioni nascono SPENTE.
-- ============================================================

-- 1. Ricerche senza risposta (senza il nome di chi cercava)
CREATE TABLE IF NOT EXISTS `kmatch_missing_needs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `need_key` CHAR(40) NOT NULL,
  `need` VARCHAR(200) NOT NULL,
  `mode` VARCHAR(10) NOT NULL,
  `region_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `times` INT UNSIGNED NOT NULL DEFAULT 1,
  `last_searched_at` TIMESTAMP NULL DEFAULT NULL,
  `handled_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `kmatch_missing_needs_need_key_unique` (`need_key`),
  KEY `kmatch_missing_needs_region_id_foreign` (`region_id`),
  CONSTRAINT `kmatch_missing_needs_region_id_foreign` FOREIGN KEY (`region_id`) REFERENCES `regions` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Seguito delle presentazioni: primo incontro e prima referenza
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'member_introductions' AND COLUMN_NAME = 'met_at');
SET @q := IF(@c = 0,
  'ALTER TABLE `member_introductions` ADD COLUMN `met_at` TIMESTAMP NULL DEFAULT NULL, ADD COLUMN `referral_at` TIMESTAMP NULL DEFAULT NULL',
  'SELECT ''colonne già presenti''');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

-- 3. "Puoi aiutare qualcuno?": richieste
CREATE TABLE IF NOT EXISTS `kmatch_help_requests` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `need` VARCHAR(200) NOT NULL,
  `mode` VARCHAR(10) NOT NULL,
  `closed_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `kmatch_help_requests_user_id_foreign` (`user_id`),
  CONSTRAINT `kmatch_help_requests_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. "Puoi aiutare qualcuno?": risposte
CREATE TABLE IF NOT EXISTS `kmatch_help_replies` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `kmatch_help_request_id` BIGINT UNSIGNED NOT NULL,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `offered` TINYINT(1) NULL DEFAULT NULL,
  `note` VARCHAR(300) NULL DEFAULT NULL,
  `answered_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `kmatch_help_replies_kmatch_help_request_id_user_id_unique` (`kmatch_help_request_id`, `user_id`),
  KEY `kmatch_help_replies_user_id_foreign` (`user_id`),
  CONSTRAINT `kmatch_help_replies_kmatch_help_request_id_foreign` FOREIGN KEY (`kmatch_help_request_id`) REFERENCES `kmatch_help_requests` (`id`) ON DELETE CASCADE,
  CONSTRAINT `kmatch_help_replies_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. "Ci siamo conosciuti" agli eventi
CREATE TABLE IF NOT EXISTS `event_acquaintances` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `event_id` BIGINT UNSIGNED NOT NULL,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `other_id` BIGINT UNSIGNED NOT NULL,
  `met` TINYINT(1) NOT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `event_acquaintances_event_id_user_id_other_id_unique` (`event_id`, `user_id`, `other_id`),
  KEY `event_acquaintances_user_id_foreign` (`user_id`),
  KEY `event_acquaintances_other_id_foreign` (`other_id`),
  CONSTRAINT `event_acquaintances_event_id_foreign` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE,
  CONSTRAINT `event_acquaintances_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `event_acquaintances_other_id_foreign` FOREIGN KEY (`other_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Interruttori in Admin › Feature flags (spenti)
INSERT INTO `feature_flags` (`key`, `name`, `group`, `description`, `is_enabled`, `settings`, `display_order`, `created_at`, `updated_at`)
SELECT 'kmatch_missing', 'K-Match: chi manca in Kommunity', 'engagement',
       'Quando «Di cosa hai bisogno?» non trova nessuno, la ricerca compare in Admin › Chi manca in Kommunity, senza il nome di chi cercava. Chi cerca può invitare una persona adatta. Serve acceso anche «Di cosa hai bisogno?».',
       0, NULL, 66, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `feature_flags` WHERE `key` = 'kmatch_missing');

INSERT INTO `feature_flags` (`key`, `name`, `group`, `description`, `is_enabled`, `settings`, `display_order`, `created_at`, `updated_at`)
SELECT 'kmatch_intro_outcome', 'K-Match: che fine ha fatto la presentazione', 'engagement',
       'Chi presenta due persone viene a sapere se si sono incontrate e se è nata una referenza, mai i dettagli. Ogni presentazione che porta a un incontro vale +5 di affidabilità, al massimo +15.',
       0, NULL, 67, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `feature_flags` WHERE `key` = 'kmatch_intro_outcome');

INSERT INTO `feature_flags` (`key`, `name`, `group`, `description`, `is_enabled`, `settings`, `display_order`, `created_at`, `updated_at`)
SELECT 'kmatch_network_growth', 'K-Match: la tua rete è cresciuta', 'engagement',
       'Dopo un 1:1 il membro vede chi gli può presentare la persona incontrata, con il pulsante per chiederlo. Compare anche nel riepilogo settimanale, se è acceso.',
       0, NULL, 68, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `feature_flags` WHERE `key` = 'kmatch_network_growth');

INSERT INTO `feature_flags` (`key`, `name`, `group`, `description`, `is_enabled`, `settings`, `display_order`, `created_at`, `updated_at`)
SELECT 'kmatch_help', 'K-Match: puoi aiutare qualcuno?', 'engagement',
       'Da «Di cosa hai bisogno?» il membro può mandare la richiesta, con il suo nome e solo se lo conferma, a un massimo di 5 persone adatte. Loro decidono se offrirsi. Serve acceso anche «Di cosa hai bisogno?».',
       0, NULL, 69, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `feature_flags` WHERE `key` = 'kmatch_help');

INSERT INTO `feature_flags` (`key`, `name`, `group`, `description`, `is_enabled`, `settings`, `display_order`, `created_at`, `updated_at`)
SELECT 'kmatch_event_network', 'K-Match: conosciuti a un evento', 'engagement',
       'Nella pagina di un evento iniziato i partecipanti indicano chi hanno conosciuto, entro 30 giorni. Entra nella rete solo se confermano entrambi. Se è stato usato il check-in contano solo i presenti.',
       0, NULL, 70, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `feature_flags` WHERE `key` = 'kmatch_event_network');

-- 7. Segna la migration come eseguita
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_23_400001_kmatch_help_outcomes_and_events', b.next_batch
FROM (SELECT COALESCE(MAX(`batch`), 0) + 1 AS next_batch FROM `migrations`) b
WHERE NOT EXISTS (SELECT 1 FROM (SELECT `migration` FROM `migrations`) m
                  WHERE m.`migration` = '2026_12_23_400001_kmatch_help_outcomes_and_events');

-- 8. Controllo finale: 2 colonne, 4 tabelle e 5 interruttori con is_enabled = 0
SHOW COLUMNS FROM `member_introductions` WHERE Field IN ('met_at', 'referral_at');
SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('kmatch_missing_needs', 'kmatch_help_requests', 'kmatch_help_replies', 'event_acquaintances');
SELECT `key`, `name`, `is_enabled` FROM `feature_flags` WHERE `key` IN ('kmatch_missing', 'kmatch_intro_outcome', 'kmatch_network_growth', 'kmatch_help', 'kmatch_event_network');
