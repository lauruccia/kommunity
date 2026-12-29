-- Codici sconto per l'abbonamento (29/12/2026)
-- Da eseguire in phpMyAdmin UNA volta, sul database di Kommunity, PRIMA di "Update from Remote".

-- 1. I codici: uno per Pianeta, per sconto e per mese
CREATE TABLE `subscription_discount_codes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `chapter_id` BIGINT UNSIGNED NULL,
  `percent` TINYINT UNSIGNED NOT NULL,
  `period` CHAR(7) NOT NULL,
  `code` VARCHAR(40) NOT NULL,
  `slot` VARCHAR(40) NULL,
  `created_by` BIGINT UNSIGNED NULL,
  `created_at` TIMESTAMP NULL,
  `updated_at` TIMESTAMP NULL,
  UNIQUE KEY `subscription_discount_codes_code_unique` (`code`),
  UNIQUE KEY `subscription_discount_codes_slot_unique` (`slot`),
  CONSTRAINT `subscription_discount_codes_chapter_id_foreign` FOREIGN KEY (`chapter_id`) REFERENCES `chapters` (`id`) ON DELETE CASCADE,
  CONSTRAINT `subscription_discount_codes_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Prezzo, sconto e importo da pagare su ogni richiesta di abbonamento
ALTER TABLE `member_subscriptions`
  ADD COLUMN `billing` VARCHAR(10) NULL,
  ADD COLUMN `list_price` DECIMAL(8,2) NULL,
  ADD COLUMN `discount_percent` TINYINT UNSIGNED NULL,
  ADD COLUMN `amount_due` DECIMAL(8,2) NULL,
  ADD COLUMN `discount_code_id` BIGINT UNSIGNED NULL,
  ADD CONSTRAINT `member_subscriptions_discount_code_id_foreign` FOREIGN KEY (`discount_code_id`) REFERENCES `subscription_discount_codes` (`id`) ON DELETE SET NULL;

-- 3. Nuovo permesso "codici sconto": lo riceve chi aveva già tutti gli altri
UPDATE `planet_roles` SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'discounts.manage')
WHERE JSON_CONTAINS(`permissions`, '["members.approve","members.manage","events.manage","announcements","limits.manage","planet.edit","roles.assign"]')
  AND NOT JSON_CONTAINS(`permissions`, '"discounts.manage"');

UPDATE `chapter_leaders` SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'discounts.manage')
WHERE JSON_CONTAINS(`permissions`, '["members.approve","members.manage","events.manage","announcements","limits.manage","planet.edit","roles.assign"]')
  AND NOT JSON_CONTAINS(`permissions`, '"discounts.manage"');

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_29_200001_create_subscription_discount_codes', COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`;

-- 4. Controllo: deve comparire la riga "discount_code_id"
SHOW COLUMNS FROM `member_subscriptions` LIKE 'discount_code_id';
