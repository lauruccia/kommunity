-- ═══════════════════════════════════════════════════════════════════════
--  KOMMUNITY — Flag "Card (etichetta)" sugli utenti
--  Da eseguire in phpMyAdmin sul database di PRODUZIONE.
--  Equivalente della migrazione locale:
--    2026_07_27_000001_add_card_label_flag_to_users_table.php
-- ═══════════════════════════════════════════════════════════════════════

ALTER TABLE `users`
  ADD COLUMN `card_label_flag` TINYINT(1) NOT NULL DEFAULT 0 AFTER `show_read_receipts`,
  ADD COLUMN `card_label_flagged_at` TIMESTAMP NULL DEFAULT NULL AFTER `card_label_flag`,
  ADD INDEX `users_card_label_flag_idx` (`card_label_flag`);

-- Registra la migrazione così `php artisan migrate` non tenterà di ricrearla
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_07_27_000001_add_card_label_flag_to_users_table', COALESCE(MAX(`batch`), 0) + 1
FROM `migrations`
HAVING SUM(`migration` = '2026_07_27_000001_add_card_label_flag_to_users_table') = 0;
