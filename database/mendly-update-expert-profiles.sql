-- For a database from before experts could pause new requests. Everybody goes on taking them.
--
-- A new database doesn't need this file, because mendly-schema.sql already has it. It can be
-- imported more than once: what is there already stays as it is.
SET NAMES utf8mb4;
USE mendly_db;

SET @sql = (
    SELECT IF(COUNT(*) = 0, 'ALTER TABLE experts ADD accepting_requests BOOLEAN NOT NULL DEFAULT TRUE AFTER verified', 'DO 0')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'experts' AND COLUMN_NAME = 'accepting_requests'
);
PREPARE change_table FROM @sql;
EXECUTE change_table;
DEALLOCATE PREPARE change_table;
