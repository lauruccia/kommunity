-- ============================================================
-- Kommunity — K-Match in un minuto e La tua prossima mossa (23/12/2026)
-- Da eseguire in phpMyAdmin PRIMA di "Update from Remote".
-- Sicuro da rilanciare: ogni passo controlla se è già stato fatto.
-- Le due funzioni nascono SPENTE.
-- ============================================================

-- 1. Fino a quando non riproporre le domande a chi ha scelto "Più tardi"
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'member_profiles' AND COLUMN_NAME = 'quick_setup_snoozed_until');
SET @q := IF(@c = 0,
  'ALTER TABLE `member_profiles` ADD COLUMN `quick_setup_snoozed_until` TIMESTAMP NULL DEFAULT NULL',
  'SELECT ''colonna già presente''');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

-- 2. Interruttori in Admin › Feature flags (spenti)
INSERT INTO `feature_flags` (`key`, `name`, `group`, `description`, `is_enabled`, `settings`, `display_order`, `created_at`, `updated_at`)
SELECT 'kmatch_quick_setup', 'K-Match in un minuto', 'engagement',
       'Tre domande rapide a chi non ha ancora risposto: chi vuole conoscere, chi sono i suoi clienti, quando è libero per un 1:1. Compaiono dopo il primo profilo, in dashboard e in K-Match. Con «Più tardi» tornano dopo 14 giorni.',
       0, NULL, 71, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `feature_flags` WHERE `key` = 'kmatch_quick_setup');

INSERT INTO `feature_flags` (`key`, `name`, `group`, `description`, `is_enabled`, `settings`, `display_order`, `created_at`, `updated_at`)
SELECT 'dashboard_next_move', 'Dashboard: la tua prossima mossa', 'engagement',
       'In cima alla dashboard una sola cosa da fare per volta: prima le persone che aspettano una risposta, poi il resto. Tiene conto solo delle funzioni accese.',
       0, NULL, 72, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `feature_flags` WHERE `key` = 'dashboard_next_move');

-- 3. Segna la migration come eseguita
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_23_500001_kmatch_quick_setup_and_next_move', b.next_batch
FROM (SELECT COALESCE(MAX(`batch`), 0) + 1 AS next_batch FROM `migrations`) b
WHERE NOT EXISTS (SELECT 1 FROM (SELECT `migration` FROM `migrations`) m
                  WHERE m.`migration` = '2026_12_23_500001_kmatch_quick_setup_and_next_move');

-- 4. Controllo finale: 1 colonna e 2 interruttori con is_enabled = 0
SHOW COLUMNS FROM `member_profiles` LIKE 'quick\_setup\_snoozed\_until';
SELECT `key`, `name`, `is_enabled` FROM `feature_flags` WHERE `key` IN ('kmatch_quick_setup', 'dashboard_next_move');
