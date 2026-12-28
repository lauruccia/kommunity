-- ============================================================
-- Kommunity — Regala un incontro: invito per email e link a tempo (28/12/2026)
-- PRIMA DI TUTTO: in phpMyAdmin clicca a sinistra il database di KOMMUNITY.
-- Da eseguire DOPO ospiti_agli_eventi.sql e PRIMA di "Update from Remote".
-- Sicuro da rilanciare: ogni passo controlla se è già stato fatto.
-- Non accende e non spegne nulla: l'interruttore resta com'è.
-- ============================================================

-- 1. Controllo del database: se è quello sbagliato si ferma qui con un errore, senza toccare nulla
SELECT COUNT(*) AS profili_kommunity FROM `member_profiles`;

-- 2. Colonne nuove degli inviti (tutte insieme: se c'è la prima ci sono tutte)
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gift_invites' AND COLUMN_NAME = 'email_hash');
SET @q := IF(@c = 0,
  'ALTER TABLE `gift_invites`
     ADD COLUMN `guest_email` VARCHAR(255) NULL DEFAULT NULL,
     ADD COLUMN `email_hash` VARCHAR(64) NULL DEFAULT NULL,
     ADD COLUMN `locale` VARCHAR(5) NOT NULL DEFAULT ''it'',
     ADD COLUMN `invited_at` TIMESTAMP NULL DEFAULT NULL,
     ADD COLUMN `expires_at` TIMESTAMP NULL DEFAULT NULL,
     ADD COLUMN `opened_at` TIMESTAMP NULL DEFAULT NULL,
     ADD COLUMN `closed_at` TIMESTAMP NULL DEFAULT NULL,
     ADD COLUMN `closed_by` VARCHAR(20) NULL DEFAULT NULL,
     ADD COLUMN `meeting_at` TIMESTAMP NULL DEFAULT NULL,
     ADD COLUMN `meeting_link` VARCHAR(500) NULL DEFAULT NULL,
     ADD COLUMN `note` VARCHAR(500) NULL DEFAULT NULL,
     ADD COLUMN `proposals` JSON NULL DEFAULT NULL,
     ADD COLUMN `meeting_reminder_at` TIMESTAMP NULL DEFAULT NULL,
     ADD COLUMN `expiry_reminder_at` TIMESTAMP NULL DEFAULT NULL,
     ADD COLUMN `introduction_id` BIGINT UNSIGNED NULL DEFAULT NULL,
     ADD COLUMN `one_to_one_request_id` BIGINT UNSIGNED NULL DEFAULT NULL,
     ADD KEY `gift_invites_email_hash_index` (`email_hash`),
     ADD KEY `gift_invites_expires_at_index` (`expires_at`),
     ADD KEY `gift_invites_meeting_at_index` (`meeting_at`),
     ADD KEY `gift_invites_introduction_id_index` (`introduction_id`)',
  'SELECT ''colonne già presenti''');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

-- 3. Chi ha scelto "Non scrivermi più": solo un codice, mai l'indirizzo
CREATE TABLE IF NOT EXISTS `gift_email_blocks` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email_hash` VARCHAR(64) NOT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `gift_email_blocks_email_hash_unique` (`email_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Testo e durata del link nell'interruttore (acceso o spento resta com'era)
UPDATE `feature_flags`
SET `description` = 'Un membro invita per email una persona non iscritta a conoscere un suo contatto. L''email parte solo dopo il sì del contatto. Con il link la persona fissa quella sola videochiamata e, se vuole, si iscrive. giorni: quanto vale il link (da 8 a 90).',
    `updated_at` = NOW()
WHERE `key` = 'gift_meeting';
UPDATE `feature_flags` SET `settings` = '{"giorni":"30"}' WHERE `key` = 'gift_meeting' AND `settings` IS NULL;

-- 5. Segna la migration come eseguita
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_28_300001_gift_meeting_by_email', b.next_batch
FROM (SELECT COALESCE(MAX(`batch`), 0) + 1 AS next_batch FROM `migrations`) b
WHERE NOT EXISTS (SELECT 1 FROM (SELECT `migration` FROM `migrations`) m
                  WHERE m.`migration` = '2026_12_28_300001_gift_meeting_by_email');

-- 6. Controllo finale: 1 colonna, 1 tabella e l'interruttore con giorni = 30
SHOW COLUMNS FROM `gift_invites` LIKE 'email\_hash';
SHOW TABLES LIKE 'gift\_email\_blocks';
SELECT `key`, `is_enabled`, `settings` FROM `feature_flags` WHERE `key` = 'gift_meeting';
