-- Abbonamento obbligatorio solo per chi si iscrive da ora in poi (29/12/2026)
-- Da eseguire in phpMyAdmin sul database di Kommunity, DOPO "Update from Remote" e "Deploy HEAD Commit".
-- Chi è già iscritto riceve un anno di abbonamento gratuito già attivo, senza email né notifiche.
-- Lanciarlo due volte non crea doppioni.

-- 1. Da quando è obbligatorio: adesso, e comunque dopo l'ultimo iscritto
INSERT IGNORE INTO `site_settings` (`key`, `value`, `created_at`, `updated_at`)
SELECT 'subscription_required_since',
       DATE_FORMAT(GREATEST(NOW(), COALESCE(DATE_ADD(MAX(`created_at`), INTERVAL 1 SECOND), NOW())), '%Y-%m-%d %H:%i:%s'),
       NOW(), NOW()
FROM `users`;

-- 2. Un anno gratuito a chi è già iscritto e non ha un abbonamento attivo
INSERT INTO `member_subscriptions`
  (`user_id`, `plan_id`, `status`, `payment_method`, `billing`, `list_price`, `amount_due`, `starts_at`, `ends_at`, `approved_at`, `admin_notes`, `created_at`, `updated_at`)
SELECT u.`id`, p.`id`, 'active', 'free', 'yearly', p.`price_yearly`, 0, NOW(), DATE_ADD(NOW(), INTERVAL 1 YEAR), NOW(),
       'Anno gratuito: iscritto prima dell''abbonamento obbligatorio', NOW(), NOW()
FROM `users` u
JOIN `site_settings` s ON s.`key` = 'subscription_required_since'
JOIN (SELECT `id`, `price_yearly` FROM `subscription_plans` WHERE `is_active` = 1
      ORDER BY (`price_yearly` > 0) DESC, `sort_order`, `id` LIMIT 1) p
WHERE (u.`created_at` IS NULL OR u.`created_at` < CAST(s.`value` AS DATETIME))
  AND NOT EXISTS (SELECT 1 FROM `member_subscriptions` m
                  WHERE m.`user_id` = u.`id` AND m.`status` = 'active' AND (m.`ends_at` IS NULL OR m.`ends_at` > NOW()));

-- 3. Registro delle migration
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_29_300001_require_subscription_for_new_members', COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`
HAVING SUM(`migration` = '2026_12_29_300001_require_subscription_for_new_members') = 0;

-- Controllo: "senza_abbonamento" deve essere 0
SELECT (SELECT COUNT(*) FROM `users`) AS iscritti,
       (SELECT COUNT(*) FROM `users` u WHERE NOT EXISTS (SELECT 1 FROM `member_subscriptions` m WHERE m.`user_id` = u.`id` AND m.`status` = 'active' AND (m.`ends_at` IS NULL OR m.`ends_at` > NOW()))) AS senza_abbonamento;
