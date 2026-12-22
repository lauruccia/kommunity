-- Gestione del Pianeta per i leader + limite membri (22/12/2026)
-- Da eseguire in phpMyAdmin UNA volta, PRIMA di "Update from Remote".

ALTER TABLE `chapters`
  ADD COLUMN `max_members` INT UNSIGNED NULL AFTER `cover_image`;

ALTER TABLE `chapter_leaders`
  ADD COLUMN `permissions` JSON NULL AFTER `user_id`;

CREATE TABLE `planet_announcements` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `chapter_id` BIGINT UNSIGNED NOT NULL,
  `user_id` BIGINT UNSIGNED NULL,
  `title` VARCHAR(150) NOT NULL,
  `body` TEXT NOT NULL,
  `sent_by_email` TINYINT(1) NOT NULL DEFAULT 0,
  `recipients_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NULL,
  `updated_at` TIMESTAMP NULL,
  CONSTRAINT `planet_announcements_chapter_id_foreign` FOREIGN KEY (`chapter_id`) REFERENCES `chapters` (`id`) ON DELETE CASCADE,
  CONSTRAINT `planet_announcements_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Il ruolo "Leader" del Pianeta parte con tutti i permessi (finora i permessi dei ruoli non avevano effetto).
UPDATE `planet_roles`
SET `permissions` = '["forum.moderate","members.invite","content.pin","members.approve","members.manage","events.manage","announcements","limits.manage","planet.edit"]'
WHERE `slug` LIKE '%leader%' OR `name` LIKE '%leader%';

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_22_100001_planet_limits_and_leader_permissions', COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`;
