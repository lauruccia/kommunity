-- ═══════════════════════════════════════════════════════════════════════
--  KOMMUNITY — K-Match + preferenze email (17/12/2026)
--  Da eseguire UNA VOLTA in phpMyAdmin sul database di PRODUZIONE,
--  PRIMA di fare Deploy HEAD (il codice nuovo usa queste colonne).
--  Equivalente delle migrazioni locali:
--    2026_12_17_000001_add_email_preferences_to_users_table.php
--    2026_12_17_000002_create_kmatch_tables.php
-- ═══════════════════════════════════════════════════════════════════════

-- 1. Preferenze email per categoria (NULL = tutte attive)
ALTER TABLE `users`
  ADD COLUMN `email_preferences` JSON NULL DEFAULT NULL;

-- 2. Preferenze K-Match sul profilo
ALTER TABLE `member_profiles`
  ADD COLUMN `match_enabled`   TINYINT(1)  NOT NULL DEFAULT 1,
  ADD COLUMN `match_frequency` VARCHAR(16) NOT NULL DEFAULT 'weekly',
  ADD COLUMN `match_scope`     VARCHAR(16) NOT NULL DEFAULT 'italy';

-- 3. Match (una riga per destinatario, due righe per coppia)
CREATE TABLE `member_matches` (
    `id`                    BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `user_id`               BIGINT UNSIGNED  NOT NULL,
    `matched_user_id`       BIGINT UNSIGNED  NOT NULL,
    `pair_key`              VARCHAR(32)      NOT NULL,
    `score`                 TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `breakdown`             JSON             NULL,
    `reasons`               JSON             NULL,
    `source`                VARCHAR(16)      NOT NULL DEFAULT 'auto',
    `status`                VARCHAR(20)      NOT NULL DEFAULT 'proposed',
    `decline_reason`        VARCHAR(40)      NULL,
    `feedback_rating`       TINYINT UNSIGNED NULL,
    `feedback_opportunity`  TINYINT(1)       NULL,
    `feedback_note`         TEXT             NULL,
    `one_to_one_request_id` BIGINT UNSIGNED  NULL,
    `created_by`            BIGINT UNSIGNED  NULL,
    `notified_at`           TIMESTAMP        NULL DEFAULT NULL,
    `seen_at`               TIMESTAMP        NULL DEFAULT NULL,
    `responded_at`          TIMESTAMP        NULL DEFAULT NULL,
    `reminded_at`           TIMESTAMP        NULL DEFAULT NULL,
    `reminder_count`        TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `feedback_at`           TIMESTAMP        NULL DEFAULT NULL,
    `expires_at`            TIMESTAMP        NULL DEFAULT NULL,
    `created_at`            TIMESTAMP        NULL DEFAULT NULL,
    `updated_at`            TIMESTAMP        NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `member_matches_user_matched_unique` (`user_id`, `matched_user_id`),
    KEY `member_matches_pair_key_index` (`pair_key`),
    KEY `member_matches_status_expires_idx` (`status`, `expires_at`),
    KEY `member_matches_matched_user_id_foreign` (`matched_user_id`),
    KEY `member_matches_one_to_one_request_id_foreign` (`one_to_one_request_id`),
    KEY `member_matches_created_by_foreign` (`created_by`),
    CONSTRAINT `member_matches_user_id_foreign`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `member_matches_matched_user_id_foreign`
        FOREIGN KEY (`matched_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `member_matches_one_to_one_request_id_foreign`
        FOREIGN KEY (`one_to_one_request_id`) REFERENCES `one_to_one_requests` (`id`) ON DELETE SET NULL,
    CONSTRAINT `member_matches_created_by_foreign`
        FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Registro dei calcoli
CREATE TABLE `member_match_runs` (
    `id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `started_at`       TIMESTAMP       NULL DEFAULT NULL,
    `finished_at`      TIMESTAMP       NULL DEFAULT NULL,
    `users_considered` INT UNSIGNED    NOT NULL DEFAULT 0,
    `pairs_created`    INT UNSIGNED    NOT NULL DEFAULT 0,
    `notes`            TEXT            NULL,
    `created_at`       TIMESTAMP       NULL DEFAULT NULL,
    `updated_at`       TIMESTAMP       NULL DEFAULT NULL,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Feature flag K-Match (resta SPENTO: lo accendi tu da /admin › Feature flags)
INSERT INTO `feature_flags` (`key`, `name`, `group`, `description`, `is_enabled`, `settings`, `display_order`, `created_at`, `updated_at`)
VALUES ('ai_matching', 'K-Match (match automatici)', 'engagement',
        'Proposte settimanali di persone da conoscere, con affinità, email e feedback.', 0,
        '{"min_score":"50","per_run":"1","max_open":"3","expire_days":"21","reminder_days":"7,14","require_subscription":"1","exclude_recent_days":"180"}',
        50, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    `name` = VALUES(`name`), `group` = VALUES(`group`), `description` = VALUES(`description`),
    `settings` = VALUES(`settings`), `updated_at` = NOW();

-- 6. Registra le migrazioni così `php artisan migrate` non le rifarà
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_17_000001_add_email_preferences_to_users_table', COALESCE(MAX(`batch`), 0) + 1
FROM `migrations`
HAVING SUM(`migration` = '2026_12_17_000001_add_email_preferences_to_users_table') = 0;

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_17_000002_create_kmatch_tables', COALESCE(MAX(`batch`), 0)
FROM `migrations`
HAVING SUM(`migration` = '2026_12_17_000002_create_kmatch_tables') = 0;

-- Verifica: deve restituire 1 riga con is_enabled = 0
SELECT `key`, `name`, `is_enabled`, `settings` FROM `feature_flags` WHERE `key` = 'ai_matching';
