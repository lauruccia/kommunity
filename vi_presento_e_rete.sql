-- ============================================================
-- Kommunity — Vi presento, Chi posso presentare, La tua rete, Di cosa hai bisogno? (23/12/2026)
-- Da eseguire in phpMyAdmin PRIMA di "Update from Remote".
-- Sicuro da rilanciare: ogni passo controlla se è già stato fatto.
-- Tutte le funzioni nascono SPENTE.
-- ============================================================

-- 1. "Vi presento": chi ha proposto la presentazione e le due risposte
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'member_introductions' AND COLUMN_NAME = 'origin');
SET @q := IF(@c = 0,
  'ALTER TABLE `member_introductions` ADD COLUMN `origin` VARCHAR(10) NOT NULL DEFAULT ''request'', ADD COLUMN `requester_ok_at` TIMESTAMP NULL DEFAULT NULL, ADD COLUMN `target_ok_at` TIMESTAMP NULL DEFAULT NULL',
  'SELECT ''colonne già presenti''');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

-- 2. "Possono chiedermi di presentare le persone che conosco": acceso per tutti
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'member_profiles' AND COLUMN_NAME = 'match_bridge');
SET @q := IF(@c = 0,
  'ALTER TABLE `member_profiles` ADD COLUMN `match_bridge` TINYINT(1) NOT NULL DEFAULT 1',
  'SELECT ''colonna già presente''');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

-- 3. "Chi posso presentare": professioni
CREATE TABLE IF NOT EXISTS `member_profile_intro_profession` (
  `member_profile_id` BIGINT UNSIGNED NOT NULL,
  `profession_id` BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (`member_profile_id`, `profession_id`),
  KEY `member_profile_intro_profession_profession_id_foreign` (`profession_id`),
  CONSTRAINT `member_profile_intro_profession_member_profile_id_foreign` FOREIGN KEY (`member_profile_id`) REFERENCES `member_profiles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `member_profile_intro_profession_profession_id_foreign` FOREIGN KEY (`profession_id`) REFERENCES `professions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. "Chi posso presentare": tipi di cliente
CREATE TABLE IF NOT EXISTS `member_profile_intro_client_type` (
  `member_profile_id` BIGINT UNSIGNED NOT NULL,
  `company_interest_type_id` BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (`member_profile_id`, `company_interest_type_id`),
  KEY `intro_client_type_fk` (`company_interest_type_id`),
  CONSTRAINT `intro_client_profile_fk` FOREIGN KEY (`member_profile_id`) REFERENCES `member_profiles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `intro_client_type_fk` FOREIGN KEY (`company_interest_type_id`) REFERENCES `company_interest_types` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Interruttori in Admin › Feature flags (spenti)
INSERT INTO `feature_flags` (`key`, `name`, `group`, `description`, `is_enabled`, `settings`, `display_order`, `created_at`, `updated_at`)
SELECT 'kmatch_present', 'K-Match: «Vi presento»', 'engagement',
       'Dopo un 1:1, o dalla pagina Presentazioni, un membro può presentare due persone che conosce. Il match nasce solo se accettano entrambe.',
       0, NULL, 60, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `feature_flags` WHERE `key` = 'kmatch_present');

INSERT INTO `feature_flags` (`key`, `name`, `group`, `description`, `is_enabled`, `settings`, `display_order`, `created_at`, `updated_at`)
SELECT 'kmatch_can_introduce', 'K-Match: chi posso presentare', 'engagement',
       'Ogni membro indica a chi può presentare gli altri (professioni e tipi di cliente). Conta nel calcolo: da 8 a 12 punti se è quello che l''altra persona cerca.',
       0, NULL, 61, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `feature_flags` WHERE `key` = 'kmatch_can_introduce');

INSERT INTO `feature_flags` (`key`, `name`, `group`, `description`, `is_enabled`, `settings`, `display_order`, `created_at`, `updated_at`)
SELECT 'kmatch_network', 'K-Match: la tua rete', 'engagement',
       'Pagina con tre gruppi: chi conosci, chi ti possono presentare, chi è a due passaggi. Come conoscenze contano 1:1, messaggi con risposta, presentazioni, referenze, inviti e «Ci conosciamo già». Con conta_messaggi = 0 i messaggi non contano.',
       0, NULL, 62, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `feature_flags` WHERE `key` = 'kmatch_network');

INSERT INTO `feature_flags` (`key`, `name`, `group`, `description`, `is_enabled`, `settings`, `display_order`, `created_at`, `updated_at`)
SELECT 'kmatch_need', 'K-Match: di cosa hai bisogno?', 'engagement',
       'Una casella in K-Match: il membro scrive cosa gli serve, sceglie la zona e vede subito chi può aiutarlo o chi può presentargli la persona giusta. Se non c''è nessuno può pubblicarlo in Bacheca.',
       0, NULL, 63, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `feature_flags` WHERE `key` = 'kmatch_need');

INSERT INTO `feature_flags` (`key`, `name`, `group`, `description`, `is_enabled`, `settings`, `display_order`, `created_at`, `updated_at`)
SELECT 'kmatch_doors', 'K-Match: chi ti apre più porte', 'engagement',
       'A parità di affinità viene prima il match che avvicina più persone nuove, e nella scheda c''è scritto quante.',
       0, NULL, 64, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `feature_flags` WHERE `key` = 'kmatch_doors');

INSERT INTO `feature_flags` (`key`, `name`, `group`, `description`, `is_enabled`, `settings`, `display_order`, `created_at`, `updated_at`)
SELECT 'kmatch_pause_box', 'K-Match: pausa in evidenza', 'engagement',
       'Riquadro «In ferie o troppi match?» in cima ai K-Match: pausa e frequenza in un clic.',
       0, NULL, 65, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `feature_flags` WHERE `key` = 'kmatch_pause_box');

-- 6. Segna la migration come eseguita
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_23_300001_kmatch_presentations_and_network', b.next_batch
FROM (SELECT COALESCE(MAX(`batch`), 0) + 1 AS next_batch FROM `migrations`) b
WHERE NOT EXISTS (SELECT 1 FROM (SELECT `migration` FROM `migrations`) m
                  WHERE m.`migration` = '2026_12_23_300001_kmatch_presentations_and_network');

-- 7. Controllo finale: 3 colonne, 1 colonna, 2 tabelle e 6 interruttori con is_enabled = 0
SHOW COLUMNS FROM `member_introductions` WHERE Field IN ('origin', 'requester_ok_at', 'target_ok_at');
SHOW COLUMNS FROM `member_profiles` LIKE 'match_bridge';
SHOW TABLES LIKE 'member_profile_intro%';
SELECT `key`, `name`, `is_enabled` FROM `feature_flags` WHERE `key` IN ('kmatch_present', 'kmatch_can_introduce', 'kmatch_network', 'kmatch_need', 'kmatch_doors', 'kmatch_pause_box');
