-- For a database from before somebody could report one photo of a review, and before admins could
-- hide a photo without the review. Every review, photo, report and decision stays as it is. An
-- earlier report is about the whole review.
--
-- A new database doesn't need this file, because mendly-schema.sql already has it. It can be
-- imported more than once: what is there already stays as it is.
SET NAMES utf8mb4;
USE mendly_db;

-- Which photo a report is about, and the decision that closed it
SET @sql = (
    SELECT IF(COUNT(*) = 0, 'ALTER TABLE review_reports
        ADD photo VARCHAR(30) DEFAULT NULL,
        ADD closed_by INT DEFAULT NULL', 'DO 0')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'review_reports' AND COLUMN_NAME = 'closed_by'
);
PREPARE change_table FROM @sql;
EXECUTE change_table;
DEALLOCATE PREPARE change_table;

-- What admins decide about a photo, how it was before, why, and what they undo
SET @sql = (
    SELECT IF(COUNT(*) = 0, "ALTER TABLE review_moderation
        MODIFY action ENUM('dismissed', 'hidden', 'restored', 'photo_hidden', 'photo_restored', 'undone') NOT NULL,
        ADD photo VARCHAR(30) DEFAULT NULL,
        ADD state_before ENUM('shown', 'hidden') DEFAULT NULL,
        ADD reason ENUM('fake', 'offensive', 'personal', 'other') DEFAULT NULL,
        ADD undoes INT DEFAULT NULL", 'DO 0')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'review_moderation' AND COLUMN_NAME = 'undoes'
);
PREPARE change_table FROM @sql;
EXECUTE change_table;
DEALLOCATE PREPARE change_table;

-- The photos that admins have hidden from the public, with a print of each file
CREATE TABLE IF NOT EXISTS hidden_photos (
    photo      VARCHAR(30) PRIMARY KEY,
    request_id INT NOT NULL,
    file_print CHAR(64) NOT NULL,
    hidden_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_hidden_photos (request_id, file_print),
    FOREIGN KEY (request_id) REFERENCES repair_requests(request_id) ON DELETE CASCADE
);
