-- For a database from before My account of a customer had a link for a new email, and a way to
-- delete an account that has had repairs. Every account, request, chat and review stays as it is.
--
-- A new database doesn't need this file, because mendly-schema.sql already has it. It can be
-- imported more than once: what is there already stays as it is.
SET NAMES utf8mb4;
USE mendly_db;

SET @sql = (
    SELECT IF(COUNT(*) = 0, 'ALTER TABLE customers ADD deleted_at TIMESTAMP NULL DEFAULT NULL', 'DO 0')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customers' AND COLUMN_NAME = 'deleted_at'
);
PREPARE change_table FROM @sql;
EXECUTE change_table;
DEALLOCATE PREPARE change_table;

CREATE TABLE IF NOT EXISTS customer_email_changes (
    customer_id INT PRIMARY KEY,
    new_email   VARCHAR(100) NOT NULL,
    token_hash  CHAR(64) NOT NULL UNIQUE,
    expires_at  DATETIME NOT NULL,

    FOREIGN KEY (customer_id) REFERENCES customers(customer_id) ON DELETE CASCADE
);
