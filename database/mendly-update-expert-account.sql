-- For a database from before My account of an expert had a starting year, a link for a new email,
-- and a way to delete an account that has had repairs. Every account, service, request and
-- review stays as it is. Nobody gets a starting year from this: until somebody chooses one, the
-- experience from the sign-up form goes on counting.
--
-- A new database doesn't need this file, because mendly-schema.sql already has it. It can be
-- imported more than once: what is there already stays as it is.
SET NAMES utf8mb4;
USE mendly_db;

SET @sql = (
    SELECT IF(COUNT(*) = 0, 'ALTER TABLE experts ADD repairing_since SMALLINT UNSIGNED DEFAULT NULL AFTER experience', 'DO 0')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'experts' AND COLUMN_NAME = 'repairing_since'
);
PREPARE change_table FROM @sql;
EXECUTE change_table;
DEALLOCATE PREPARE change_table;

SET @sql = (
    SELECT IF(COUNT(*) = 0, 'ALTER TABLE experts ADD deleted_at TIMESTAMP NULL DEFAULT NULL', 'DO 0')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'experts' AND COLUMN_NAME = 'deleted_at'
);
PREPARE change_table FROM @sql;
EXECUTE change_table;
DEALLOCATE PREPARE change_table;

CREATE TABLE IF NOT EXISTS email_changes (
    expert_id  INT PRIMARY KEY,
    new_email  VARCHAR(100) NOT NULL,
    token_hash CHAR(64) NOT NULL UNIQUE,
    expires_at DATETIME NOT NULL,

    FOREIGN KEY (expert_id) REFERENCES experts(expert_id) ON DELETE CASCADE
);
