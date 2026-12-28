-- ============================================================
-- Kommunity — Ospiti agli eventi (28/12/2026)
-- PRIMA DI TUTTO: in phpMyAdmin clicca a sinistra il database di KOMMUNITY.
-- Da eseguire DOPO favori_regali_e_incontro_mensile.sql e PRIMA di "Update from Remote".
-- Sicuro da rilanciare: ogni passo controlla se è già stato fatto.
-- La funzione nasce SPENTA. La pagina admin "Cosa funziona" non richiede SQL.
-- ============================================================

-- 1. Controllo del database: se è quello sbagliato si ferma qui con un errore, senza toccare nulla
SELECT COUNT(*) AS profili_kommunity FROM `member_profiles`;

-- 2. Evento aperto agli ospiti: sì o no, lo decide chi lo gestisce
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'events' AND COLUMN_NAME = 'guests_open');
SET @q := IF(@c = 0,
  'ALTER TABLE `events` ADD COLUMN `guests_open` TINYINT(1) NOT NULL DEFAULT 0',
  'SELECT ''colonna già presente''');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

-- 3. Elenco degli ospiti
CREATE TABLE IF NOT EXISTS `event_guests` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `event_id` BIGINT UNSIGNED NOT NULL,
  `inviter_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `name` VARCHAR(100) NOT NULL,
  `email` VARCHAR(255) NOT NULL,
  `profession` VARCHAR(150) NOT NULL,
  `locale` VARCHAR(5) NOT NULL DEFAULT 'it',
  `token` VARCHAR(40) NOT NULL,
  `attended_at` TIMESTAMP NULL DEFAULT NULL,
  `reminder_sent_at` TIMESTAMP NULL DEFAULT NULL,
  `after_sent_at` TIMESTAMP NULL DEFAULT NULL,
  `membership_application_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `event_guests_event_id_email_unique` (`event_id`, `email`),
  UNIQUE KEY `event_guests_token_unique` (`token`),
  KEY `event_guests_inviter_id_foreign` (`inviter_id`),
  KEY `event_guests_membership_application_id_foreign` (`membership_application_id`),
  CONSTRAINT `event_guests_event_id_foreign` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE,
  CONSTRAINT `event_guests_inviter_id_foreign` FOREIGN KEY (`inviter_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `event_guests_membership_application_id_foreign` FOREIGN KEY (`membership_application_id`) REFERENCES `membership_applications` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Interruttore in Admin › Feature flags (spento)
INSERT INTO `feature_flags` (`key`, `name`, `group`, `description`, `is_enabled`, `settings`, `display_order`, `created_at`, `updated_at`)
SELECT 'event_guests', 'Eventi: ospiti non iscritti', 'engagement',
       'Chi non è iscritto può partecipare a un evento lasciando nome, email e professione. Dopo riceve la candidatura già compilata. Chi gestisce l''evento decide se aprirlo agli ospiti. massimo = ospiti per evento. L''incontro online del mese nasce già aperto: per evitarlo aggiungi ospiti = 0 nel flag monthly_meeting.',
       0, '{"massimo":"30"}', 77, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `feature_flags` WHERE `key` = 'event_guests');

-- 5. Segna la migration come eseguita
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_28_200001_create_event_guests', b.next_batch
FROM (SELECT COALESCE(MAX(`batch`), 0) + 1 AS next_batch FROM `migrations`) b
WHERE NOT EXISTS (SELECT 1 FROM (SELECT `migration` FROM `migrations`) m
                  WHERE m.`migration` = '2026_12_28_200001_create_event_guests');

-- 6. Controllo finale: 1 colonna, 1 tabella e 1 interruttore con is_enabled = 0
SHOW COLUMNS FROM `events` LIKE 'guests\_open';
SHOW TABLES LIKE 'event\_guests';
SELECT `key`, `name`, `is_enabled` FROM `feature_flags` WHERE `key` = 'event_guests';
