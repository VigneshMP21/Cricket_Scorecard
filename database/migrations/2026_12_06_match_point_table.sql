-- Migration: Add optional point_table_id to matches and widen match_type column
-- Target Database: if0_40705850_gully_cricket_db (InfinityFree) / gully_cricket_db (Local)

ALTER TABLE `matches`
    ADD COLUMN IF NOT EXISTS `point_table_id` INT NULL DEFAULT NULL AFTER `tournament_id`;

ALTER TABLE `matches`
    MODIFY COLUMN `match_type` VARCHAR(50) NOT NULL DEFAULT 'League';
