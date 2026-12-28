-- ============================================================
-- Kommunity — Riepilogo del giorno via email (28/12/2026)
-- PRIMA DI TUTTO: in phpMyAdmin clicca a sinistra il database di KOMMUNITY.
-- Sicuro da rilanciare: ogni passo controlla se è già stato fatto.
-- L'interruttore nasce ACCESO: si spegne da Admin › Feature flags.
-- Le altre email nuove non richiedono SQL.
-- ============================================================

-- 1. Controllo del database: se è quello sbagliato si ferma qui con un errore, senza toccare nulla
SELECT COUNT(*) AS profili_kommunity FROM `member_profiles`;

-- 2. Interruttore in Admin › Feature flags (acceso)
INSERT INTO `feature_flags` (`key`, `name`, `group`, `description`, `is_enabled`, `settings`, `display_order`, `created_at`, `updated_at`)
SELECT 'daily_digest', 'Email: riepilogo del giorno', 'engagement',
       'Ogni giorno alle 18:30 un''email a chi non ha ancora visto le novità del suo Pianeta: chat, forum, bacheca, nuovi eventi, nuovi membri e iscrizioni ai propri eventi. Al massimo una al giorno, niente email se non c''è nulla di nuovo.',
       1, NULL, 78, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `feature_flags` WHERE `key` = 'daily_digest');

-- 3. Segna la migration come eseguita
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_28_300001_add_daily_digest_flag', b.next_batch
FROM (SELECT COALESCE(MAX(`batch`), 0) + 1 AS next_batch FROM `migrations`) b
WHERE NOT EXISTS (SELECT 1 FROM (SELECT `migration` FROM `migrations`) m
                  WHERE m.`migration` = '2026_12_28_300001_add_daily_digest_flag');

-- 4. Controllo finale: 1 riga con is_enabled = 1
SELECT `key`, `name`, `is_enabled` FROM `feature_flags` WHERE `key` = 'daily_digest';
