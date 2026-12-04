-- Migration: Create & Edit Tournament updates
-- Target Database: if0_40705850_gully_cricket_db (InfinityFree) / gully_cricket_db (Local)
-- Safe to run on existing databases; preserves all existing tournament records.

-- 1. Add tournament_year and prize_count, and convert format/ground_type from ENUM to VARCHAR
ALTER TABLE `tournaments`
    ADD COLUMN IF NOT EXISTS `tournament_year` SMALLINT UNSIGNED NULL DEFAULT NULL AFTER `tournament_code`,
    ADD COLUMN IF NOT EXISTS `prize_count` INT NOT NULL DEFAULT 0 AFTER `ground_type`,
    ADD COLUMN IF NOT EXISTS `tournament_logo_public_id` VARCHAR(150) DEFAULT NULL AFTER `tournament_logo`,
    ADD COLUMN IF NOT EXISTS `tournament_banner_public_id` VARCHAR(150) DEFAULT NULL AFTER `tournament_banner`;

ALTER TABLE `tournaments`
    MODIFY COLUMN `format` VARCHAR(100) NOT NULL DEFAULT 'T20',
    MODIFY COLUMN `ground_type` VARCHAR(100) DEFAULT 'Grass';

-- Backfill tournament_year for existing tournaments from start_date
UPDATE `tournaments`
SET `tournament_year` = YEAR(`start_date`)
WHERE `tournament_year` IS NULL AND `start_date` IS NOT NULL;

-- 2. Dynamic prize structure table
CREATE TABLE IF NOT EXISTS `tournament_prizes` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `tournament_id` INT NOT NULL,
    `prize_position` INT NOT NULL,
    `prize_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_tournament_prize_pos` (`tournament_id`, `prize_position`),
    KEY `idx_tournament_prizes_tid` (`tournament_id`),
    CONSTRAINT `fk_tournament_prizes_tournament`
        FOREIGN KEY (`tournament_id`) REFERENCES `tournaments` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Backfill legacy single prize_amount rows into tournament_prizes as 1st Prize (only where none exist yet)
INSERT INTO `tournament_prizes` (`tournament_id`, `prize_position`, `prize_amount`)
SELECT t.`id`, 1, t.`prize_amount`
FROM `tournaments` t
LEFT JOIN `tournament_prizes` tp ON tp.`tournament_id` = t.`id`
WHERE t.`prize_amount` IS NOT NULL AND t.`prize_amount` > 0 AND tp.`id` IS NULL;

UPDATE `tournaments` t
SET t.`prize_count` = (
    SELECT COUNT(*) FROM `tournament_prizes` tp WHERE tp.`tournament_id` = t.`id`
)
WHERE t.`prize_count` = 0;

-- 3. Tournament organizers table (up to 5 organizers per tournament)
CREATE TABLE IF NOT EXISTS `tournament_organizers` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `tournament_id` INT NOT NULL,
    `sort_order` INT NOT NULL DEFAULT 1,
    `organizer_name` VARCHAR(150) NOT NULL,
    `mobile_number` VARCHAR(20) NOT NULL,
    `profile_image` VARCHAR(255) DEFAULT NULL,
    `profile_image_url` VARCHAR(500) DEFAULT NULL,
    `profile_image_public_id` VARCHAR(150) DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_tournament_organizers_tid` (`tournament_id`),
    CONSTRAINT `fk_tournament_organizers_tournament`
        FOREIGN KEY (`tournament_id`) REFERENCES `tournaments` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
