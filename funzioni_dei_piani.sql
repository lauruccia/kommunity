-- Funzioni incluse in ogni piano di abbonamento (29/12/2026)
-- Da eseguire in phpMyAdmin UNA volta, sul database di Kommunity, PRIMA di "Update from Remote".
-- Tutti i piani restano con tutte le funzioni attive.

ALTER TABLE `subscription_plans` ADD COLUMN `blocked_abilities` JSON NULL;

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_29_400001_add_blocked_abilities_to_subscription_plans', COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`;

-- Controllo: deve comparire la riga "blocked_abilities"
SHOW COLUMNS FROM `subscription_plans` LIKE 'blocked_abilities';
