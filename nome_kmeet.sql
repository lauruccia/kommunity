-- ============================================================
-- Kommunity — K-Match diventa K-Meet (28/12/2026)
-- Aggiorna il nome nei testi già salvati: Admin › Feature flags e notifiche già ricevute.
-- PRIMA DI TUTTO: in phpMyAdmin clicca a sinistra il database di KOMMUNITY.
-- Sicuro da rilanciare. Non accende e non spegne nulla.
-- ============================================================

-- 1. Controllo del database: se è quello sbagliato si ferma qui con un errore, senza toccare nulla
SELECT COUNT(*) AS profili_kommunity FROM `member_profiles`;

-- 2. Nomi e descrizioni in Admin › Feature flags
UPDATE `feature_flags`
SET `name` = REPLACE(REPLACE(`name`, 'K-Matches', 'K-Meets'), 'K-Match', 'K-Meet'),
    `description` = REPLACE(REPLACE(`description`, 'K-Matches', 'K-Meets'), 'K-Match', 'K-Meet')
WHERE `name` LIKE '%K-Match%' OR `description` LIKE '%K-Match%';

-- 3. Notifiche già ricevute (campanella)
UPDATE `notifications`
SET `data` = REPLACE(REPLACE(`data`, 'K-Matches', 'K-Meets'), 'K-Match', 'K-Meet')
WHERE `data` LIKE '%K-Match%';

-- 4. Segna la migration come eseguita
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_28_400001_rename_kmatch_to_kmeet', b.next_batch
FROM (SELECT COALESCE(MAX(`batch`), 0) + 1 AS next_batch FROM `migrations`) b
WHERE NOT EXISTS (SELECT 1 FROM (SELECT `migration` FROM `migrations`) m
                  WHERE m.`migration` = '2026_12_28_400001_rename_kmatch_to_kmeet');

-- 5. Controllo finale: deve dare 0
SELECT COUNT(*) AS nomi_vecchi_rimasti FROM `feature_flags`
WHERE `name` LIKE '%K-Match%' OR `description` LIKE '%K-Match%';
