-- Gestione Pianeta, seconda parte (22/12/2026)
-- Da eseguire in phpMyAdmin UNA volta, DOPO gestione_pianeta.sql e PRIMA di "Update from Remote".

-- 1. Storico delle decisioni
CREATE TABLE `planet_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `chapter_id` BIGINT UNSIGNED NOT NULL,
  `actor_id` BIGINT UNSIGNED NULL,
  `subject_id` BIGINT UNSIGNED NULL,
  `subject_name` VARCHAR(255) NULL,
  `action` VARCHAR(40) NOT NULL,
  `note` VARCHAR(500) NULL,
  `created_at` TIMESTAMP NULL,
  KEY `planet_logs_chapter_id_created_at_index` (`chapter_id`, `created_at`),
  CONSTRAINT `planet_logs_chapter_id_foreign` FOREIGN KEY (`chapter_id`) REFERENCES `chapters` (`id`) ON DELETE CASCADE,
  CONSTRAINT `planet_logs_actor_id_foreign` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `planet_logs_subject_id_foreign` FOREIGN KEY (`subject_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Promemoria e proposta di un altro Pianeta
ALTER TABLE `chapter_join_requests`
  ADD COLUMN `reminded_at` TIMESTAMP NULL,
  ADD COLUMN `escalated_at` TIMESTAMP NULL,
  ADD COLUMN `proposed_chapter_id` BIGINT UNSIGNED NULL,
  ADD CONSTRAINT `chapter_join_requests_proposed_chapter_id_foreign` FOREIGN KEY (`proposed_chapter_id`) REFERENCES `chapters` (`id`) ON DELETE SET NULL;

ALTER TABLE `membership_applications`
  ADD COLUMN `reminded_at` TIMESTAMP NULL,
  ADD COLUMN `escalated_at` TIMESTAMP NULL;

-- 3. Comunicazioni: destinatari, programmazione, letture
ALTER TABLE `planet_announcements`
  ADD COLUMN `profession_ids` JSON NULL,
  ADD COLUMN `send_at` TIMESTAMP NULL,
  ADD COLUMN `sent_at` TIMESTAMP NULL,
  ADD KEY `planet_announcements_sent_at_index` (`sent_at`);

UPDATE `planet_announcements` SET `sent_at` = `created_at`;

CREATE TABLE `planet_announcement_reads` (
  `planet_announcement_id` BIGINT UNSIGNED NOT NULL,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `read_at` TIMESTAMP NULL,
  PRIMARY KEY (`planet_announcement_id`, `user_id`),
  CONSTRAINT `planet_announcement_reads_planet_announcement_id_foreign` FOREIGN KEY (`planet_announcement_id`) REFERENCES `planet_announcements` (`id`) ON DELETE CASCADE,
  CONSTRAINT `planet_announcement_reads_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Lo storico parte dalle decisioni già registrate
INSERT INTO `planet_logs` (`chapter_id`, `actor_id`, `subject_id`, `action`, `note`, `created_at`)
SELECT `chapter_id`, `reviewed_by_user_id`, `user_id`,
  CASE WHEN `status` = 'accepted' THEN 'accepted' WHEN `rejection_reason` = 'Tolto dal Pianeta.' THEN 'removed' ELSE 'rejected' END,
  CASE WHEN `rejection_reason` = 'Tolto dal Pianeta.' THEN NULL ELSE SUBSTR(`rejection_reason`, 1, 500) END, `reviewed_at`
FROM `chapter_join_requests` WHERE `status` IN ('accepted', 'rejected') AND `reviewed_at` IS NOT NULL;

INSERT INTO `planet_logs` (`chapter_id`, `actor_id`, `subject_id`, `subject_name`, `action`, `note`, `created_at`)
SELECT `chapter_id`, `reviewed_by_user_id`, `created_user_id`, CASE WHEN `status` = 'approved' THEN NULL ELSE `name` END,
  CASE WHEN `status` = 'approved' THEN 'application_accepted' ELSE 'application_rejected' END, SUBSTR(`rejection_reason`, 1, 500), `reviewed_at`
FROM `membership_applications` WHERE `status` IN ('approved', 'rejected') AND `reviewed_at` IS NOT NULL AND `chapter_id` IS NOT NULL;

-- 5. Nuovo permesso "assegnare ruoli": lo riceve chi aveva già tutti gli altri
UPDATE `planet_roles` SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'roles.assign')
WHERE JSON_CONTAINS(`permissions`, '["members.approve","members.manage","events.manage","announcements","limits.manage","planet.edit"]')
  AND NOT JSON_CONTAINS(`permissions`, '"roles.assign"');

UPDATE `chapter_leaders` SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'roles.assign')
WHERE JSON_CONTAINS(`permissions`, '["members.approve","members.manage","events.manage","announcements","limits.manage","planet.edit"]')
  AND NOT JSON_CONTAINS(`permissions`, '"roles.assign"');

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_22_600001_planet_management_extras', COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`;
