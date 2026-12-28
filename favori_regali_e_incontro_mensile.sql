-- ============================================================
-- Kommunity — Ricambia il favore, Regala un incontro, Il tuo prossimo match, incontro online del mese (28/12/2026)
-- PRIMA DI TUTTO: in phpMyAdmin clicca a sinistra il database di KOMMUNITY.
-- Da eseguire PRIMA di "Update from Remote".
-- Sicuro da rilanciare: ogni passo controlla se è già stato fatto.
-- Le quattro funzioni nascono SPENTE.
-- ============================================================

-- 1. Quando è partita l'ultima email "Il tuo prossimo match"
-- (è il primo passo: se il database è sbagliato si ferma qui con un errore, senza toccare nulla)
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'member_profiles' AND COLUMN_NAME = 'match_next_mail_at');
SET @q := IF(@c = 0,
  'ALTER TABLE `member_profiles` ADD COLUMN `match_next_mail_at` TIMESTAMP NULL DEFAULT NULL',
  'SELECT ''colonna già presente''');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

-- 2. Come sono stati ricambiati i favori (outcome: presented, team, skipped)
CREATE TABLE IF NOT EXISTS `kmatch_favors` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `other_id` BIGINT UNSIGNED NOT NULL,
  `outcome` VARCHAR(20) NOT NULL,
  `note` VARCHAR(300) NULL DEFAULT NULL,
  `handled_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `kmatch_favors_user_id_other_id_index` (`user_id`, `other_id`),
  KEY `kmatch_favors_outcome_handled_at_index` (`outcome`, `handled_at`),
  KEY `kmatch_favors_other_id_foreign` (`other_id`),
  CONSTRAINT `kmatch_favors_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `kmatch_favors_other_id_foreign` FOREIGN KEY (`other_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Inviti "Regala un incontro": della persona non iscritta solo nome e lavoro
CREATE TABLE IF NOT EXISTS `gift_invites` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `member_id` BIGINT UNSIGNED NOT NULL,
  `guest_name` VARCHAR(40) NOT NULL,
  `guest_job` VARCHAR(100) NOT NULL,
  `reason` VARCHAR(300) NOT NULL,
  `token` VARCHAR(40) NOT NULL,
  `status` VARCHAR(20) NOT NULL DEFAULT 'pending',
  `answered_at` TIMESTAMP NULL DEFAULT NULL,
  `guest_user_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `joined_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `gift_invites_token_unique` (`token`),
  KEY `gift_invites_member_id_status_index` (`member_id`, `status`),
  KEY `gift_invites_user_id_foreign` (`user_id`),
  KEY `gift_invites_guest_user_id_foreign` (`guest_user_id`),
  CONSTRAINT `gift_invites_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `gift_invites_member_id_foreign` FOREIGN KEY (`member_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `gift_invites_guest_user_id_foreign` FOREIGN KEY (`guest_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Interruttori in Admin › Feature flags (spenti)
INSERT INTO `feature_flags` (`key`, `name`, `group`, `description`, `is_enabled`, `settings`, `display_order`, `created_at`, `updated_at`)
SELECT 'kmatch_favors', 'K-Match: ricambia il favore', 'engagement',
       'A chi ha ricevuto una referenza confermata o una presentazione andata bene propone chi presentare in cambio, tra i suoi contatti. Se non trova nessuno può chiedere al team (Admin › Favori da ricambiare). Richiede «Vi presento» acceso.',
       0, NULL, 73, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `feature_flags` WHERE `key` = 'kmatch_favors');

INSERT INTO `feature_flags` (`key`, `name`, `group`, `description`, `is_enabled`, `settings`, `display_order`, `created_at`, `updated_at`)
SELECT 'gift_meeting', 'Regala un incontro', 'engagement',
       'Un membro invita una persona non iscritta con un messaggio pronto. Il nome del membro che potrebbe conoscere compare solo se quel membro ha detto sì. Il messaggio lo manda chi invita, non il sito.',
       0, NULL, 74, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `feature_flags` WHERE `key` = 'gift_meeting');

INSERT INTO `feature_flags` (`key`, `name`, `group`, `description`, `is_enabled`, `settings`, `display_order`, `created_at`, `updated_at`)
SELECT 'kmatch_next_date', 'K-Match: il tuo prossimo match', 'engagement',
       'Dopo un match, un''email dice da quando può arrivarne un altro e permette di chiederne di più o fare una pausa. giorni_tra_email: distanza minima tra due email alla stessa persona.',
       0, '{"giorni_tra_email":"28"}', 75, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `feature_flags` WHERE `key` = 'kmatch_next_date');

INSERT INTO `feature_flags` (`key`, `name`, `group`, `description`, `is_enabled`, `settings`, `display_order`, `created_at`, `updated_at`)
SELECT 'monthly_meeting', 'Incontro online del mese', 'engagement',
       'Crea da solo un evento online al mese per tutta Kommunity. settimana: 1-4 oppure ultima. giorno: 1 = lunedì, 7 = domenica. durata in minuti. link: la stanza Zoom o Meet, vuoto = stanza Jitsi nuova ogni mese. giorni_prima: quanto prima creare l''evento. Per saltare un mese annulla l''evento, non eliminarlo.',
       0, '{"settimana":"2","giorno":"3","ora":"18:30","durata":"60","link":"","giorni_prima":"14"}', 76, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `feature_flags` WHERE `key` = 'monthly_meeting');

-- 5. Segna la migration come eseguita
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_28_100001_favors_gifts_rhythm_and_monthly_meeting', b.next_batch
FROM (SELECT COALESCE(MAX(`batch`), 0) + 1 AS next_batch FROM `migrations`) b
WHERE NOT EXISTS (SELECT 1 FROM (SELECT `migration` FROM `migrations`) m
                  WHERE m.`migration` = '2026_12_28_100001_favors_gifts_rhythm_and_monthly_meeting');

-- 6. Controllo finale: 1 colonna, 2 tabelle e 4 interruttori con is_enabled = 0
SHOW COLUMNS FROM `member_profiles` LIKE 'match\_next\_mail\_at';
SHOW TABLES LIKE 'kmatch\_favors';
SHOW TABLES LIKE 'gift\_invites';
SELECT `key`, `name`, `is_enabled` FROM `feature_flags` WHERE `key` IN ('kmatch_favors', 'gift_meeting', 'kmatch_next_date', 'monthly_meeting') ORDER BY `display_order`;
