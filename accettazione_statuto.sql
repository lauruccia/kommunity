-- ═══════════════════════════════════════════════════════════════════════
--  KOMMUNITY — Accettazione dello Statuto (22/12/2026)
--  Da eseguire UNA VOLTA in phpMyAdmin, PRIMA di fare Deploy HEAD.
--  Equivalente della migrazione 2026_12_22_500001_add_statute_acceptance.php
--  Non attiva nulla: la casella compare solo quando la pagina "Statuto"
--  viene compilata e pubblicata da Admin → Sito → Pagine CMS.
-- ═══════════════════════════════════════════════════════════════════════

-- 1. Copia dei testi accettati
CREATE TABLE `statute_versions` (
    `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `hash`       CHAR(64)        NOT NULL,
    `title`      VARCHAR(255)    NOT NULL,
    `content`    LONGTEXT        NOT NULL,
    `created_at` TIMESTAMP       NULL DEFAULT NULL,
    `updated_at` TIMESTAMP       NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `statute_versions_hash_unique` (`hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Data e versione accettata da utenti e candidati
ALTER TABLE `users`
    ADD COLUMN `statute_accepted_at` TIMESTAMP NULL DEFAULT NULL,
    ADD COLUMN `statute_version_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    ADD CONSTRAINT `users_statute_version_id_foreign`
        FOREIGN KEY (`statute_version_id`) REFERENCES `statute_versions` (`id`) ON DELETE SET NULL;

ALTER TABLE `membership_applications`
    ADD COLUMN `statute_accepted_at` TIMESTAMP NULL DEFAULT NULL,
    ADD COLUMN `statute_version_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    ADD CONSTRAINT `membership_applications_statute_version_id_foreign`
        FOREIGN KEY (`statute_version_id`) REFERENCES `statute_versions` (`id`) ON DELETE SET NULL;

-- 3. Pagina "Statuto" in bozza, vuota (se esiste gia' non viene toccata)
INSERT IGNORE INTO `pages`
    (`title`, `slug`, `content`, `show_in_nav`, `show_in_footer`, `nav_order`, `footer_order`, `is_published`, `created_at`, `updated_at`)
VALUES
    ('Statuto', 'statuto', NULL, 0, 1, 0, 4, 0, NOW(), NOW());

-- 4. Registro migrazioni
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_22_500001_add_statute_acceptance', COALESCE(MAX(`batch`), 0)
FROM `migrations`
HAVING SUM(`migration` = '2026_12_22_500001_add_statute_acceptance') = 0;

-- Verifica: deve restituire 1 riga con is_published = 0
SELECT `id`, `title`, `slug`, `is_published` FROM `pages` WHERE `slug` = 'statuto';
