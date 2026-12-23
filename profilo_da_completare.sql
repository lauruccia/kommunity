-- Profilo da completare (23/12/2026): promemoria e candidati mai attivati.
-- Da eseguire in phpMyAdmin UNA volta, PRIMA di "Update from Remote".

-- 1. Quanti promemoria ha ricevuto ogni membro, e quando l'ultimo
ALTER TABLE `member_profiles`
  ADD COLUMN `profile_reminders_sent` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  ADD COLUMN `profile_reminded_at` TIMESTAMP NULL;

-- 2. Interruttore dei promemoria: SPENTO. Finché resta spento non parte nessuna email.
INSERT INTO `feature_flags` (`key`, `name`, `group`, `description`, `is_enabled`, `display_order`, `created_at`, `updated_at`)
SELECT 'profile_reminders', 'Promemoria profilo da completare', 'networking',
       'Chi non ha ancora indicato professione, città o telefono riceve al massimo 3 messaggi (email, campanella e push): 2 giorni dopo l''iscrizione, dopo altri 5 e dopo altri 14. Si fermano appena il profilo è completo. Ogni giorno alle 10:30.',
       0, 76, NOW(), NOW()
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `feature_flags` f WHERE f.`key` = 'profile_reminders');

-- 3. Attiva chi è entrato da una candidatura approvata ed era rimasto non attivo.
--    Non tocca i profili sospesi.
UPDATE `member_profiles` mp
JOIN `users` u ON u.`id` = mp.`user_id`
SET mp.`is_active` = 1, mp.`status` = 'active', mp.`updated_at` = NOW()
WHERE u.`email_verified_at` IS NOT NULL
  AND (mp.`is_active` = 0 OR mp.`status` <> 'active')
  AND (mp.`status` IS NULL OR mp.`status` IN ('draft', 'pending_approval'))
  AND EXISTS (SELECT 1 FROM `membership_applications` a WHERE a.`created_user_id` = u.`id` AND a.`status` = 'approved');

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_23_100001_add_profile_reminders', COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`;
