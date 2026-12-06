-- Migration: Add point table type column to point_tables
ALTER TABLE `point_tables`
    ADD COLUMN IF NOT EXISTS `table_type` VARCHAR(50) NOT NULL DEFAULT 'League Match' AFTER `table_name`;

UPDATE `point_tables`
SET `table_type` = 'League Match'
WHERE `table_type` IS NULL OR TRIM(`table_type`) = '';
