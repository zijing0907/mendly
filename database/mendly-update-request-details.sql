-- For a database from before a repair request had a preferred date and a way of
-- handing the item over. Import it once; every request stays, and the earlier ones
-- just don't have the two. A new database doesn't need it, because mendly-schema.sql
-- already has the two columns.
SET NAMES utf8mb4;
USE mendly_db;

-- A column that is there already stays as it is, so a second import changes nothing.
-- Only MariaDB knows "ADD COLUMN IF NOT EXISTS". This works in MySQL as well.
SET @sql = (
    SELECT IF(COUNT(*) = 0, 'ALTER TABLE repair_requests ADD preferred_date DATE NULL AFTER additional_notes', 'DO 0')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'repair_requests' AND COLUMN_NAME = 'preferred_date'
);
PREPARE add_column FROM @sql;
EXECUTE add_column;
DEALLOCATE PREPARE add_column;

SET @sql = (
    SELECT IF(COUNT(*) = 0, "ALTER TABLE repair_requests ADD handover_method ENUM('chat', 'drop_off', 'courier') NULL AFTER preferred_date", 'DO 0')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'repair_requests' AND COLUMN_NAME = 'handover_method'
);
PREPARE add_column FROM @sql;
EXECUTE add_column;
DEALLOCATE PREPARE add_column;
