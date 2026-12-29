-- ============================================================
-- Kommunity — Anche la parola "match" da sola diventa K-Meet (29/12/2026)
-- Aggiorna i testi già salvati: Feature flags, notifiche già ricevute, evento online del mese.
-- Comprende anche nome_kmeet.sql: se quello non è stato lanciato, basta questo.
-- PRIMA DI TUTTO: in phpMyAdmin clicca a sinistra il database di KOMMUNITY.
-- Sicuro da rilanciare. Non accende e non spegne nulla.
-- ============================================================

-- 1. Controllo del database: se è quello sbagliato si ferma qui con un errore, senza toccare nulla
SELECT COUNT(*) AS profili_kommunity FROM `member_profiles`;

-- 2. Nomi e descrizioni in Admin › Feature flags
UPDATE `feature_flags`
SET `name` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`name`, 'K-Matches', 'K-Meets'), 'K-Match', 'K-Meet'), 'K-Meet: il tuo prossimo match', 'K-Meet: quando arriva il prossimo'), '(match automatici)', '(proposte automatiche)'), 'Match K-Meet', 'K-Meet'), ' match K-Meet', ' K-Meet'), ' match', ' K-Meet'),
    `description` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`description`, 'K-Matches', 'K-Meets'), 'K-Match', 'K-Meet'), 'K-Meet: il tuo prossimo match', 'K-Meet: quando arriva il prossimo'), '(match automatici)', '(proposte automatiche)'), 'Match K-Meet', 'K-Meet'), ' match K-Meet', ' K-Meet'), ' match', ' K-Meet')
WHERE `key` = 'ai_matching' OR `key` LIKE 'kmatch%';

UPDATE `feature_flags`
SET `description` = REPLACE(REPLACE(`description`, 'K-Matches', 'K-Meets'), 'K-Match', 'K-Meet')
WHERE `description` LIKE '%K-Match%';

-- 3. Notifiche già ricevute (campanella)
UPDATE `notifications`
SET `data` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`data`, 'K-Matches', 'K-Meets'), 'K-Match', 'K-Meet'), 'Match K-Meet', 'K-Meet'), ' match K-Meet', ' K-Meet'), 'K-Meet matches', 'K-Meets'), 'Match da approvare', 'K-Meet da approvare'), 'Matches to approve', 'K-Meets to approve'), ' matched ', ' introduced '), ' matches', ' K-Meets'), ' match', ' K-Meet')
WHERE (`type` LIKE '%KMatch%' AND `type` NOT LIKE '%KMatchHelp%') OR (`type` LIKE '%ActivityNotification' AND (`data` LIKE '%Match da approvare%' OR `data` LIKE '%Matches to approve%'));

UPDATE `notifications`
SET `data` = REPLACE(REPLACE(`data`, 'K-Matches', 'K-Meets'), 'K-Match', 'K-Meet')
WHERE `data` LIKE '%K-Match%';

-- 4. Descrizione degli incontri online del mese già creati
UPDATE `events`
SET `description` = REPLACE(REPLACE(`description`, 'allenarci sui match', 'allenarci a presentare le persone giuste'), 'practise finding matches', 'practise introducing the right people')
WHERE `description` LIKE '%allenarci sui match%';

-- 5. Segna le migration come eseguite
INSERT INTO `migrations` (`migration`, `batch`)
SELECT n.nome, b.next_batch
FROM (SELECT '2026_12_28_400001_rename_kmatch_to_kmeet' AS nome UNION ALL SELECT '2026_12_29_100001_replace_match_with_kmeet_in_texts') n
JOIN (SELECT COALESCE(MAX(`batch`), 0) + 1 AS next_batch FROM `migrations`) b
WHERE n.nome NOT IN (SELECT m.`migration` FROM (SELECT `migration` FROM `migrations`) m);

-- 6. Controllo finale: deve dare 0
SELECT COUNT(*) AS nomi_vecchi_rimasti FROM `feature_flags`
WHERE `name` LIKE '%K-Match%' OR `description` LIKE '%K-Match%' OR `name` LIKE '% match%' OR `description` LIKE '% match%';
