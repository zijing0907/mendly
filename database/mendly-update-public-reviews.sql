-- For a database from before experts could reply to reviews, and before anybody could report
-- one. Every review stays as it is, and everybody still sees it.
--
-- Import mendly-update-reviews.sql first if the table reviews has no column before_photo yet.
-- A new database doesn't need this file, because mendly-schema.sql already has all of it. It
-- can be imported more than once: what is there already stays as it is.
SET NAMES utf8mb4;
USE mendly_db;

-- An admin can hide a review. None is hidden yet.
SET @sql = (
    SELECT IF(COUNT(*) = 0, 'ALTER TABLE reviews ADD hidden_at TIMESTAMP NULL DEFAULT NULL AFTER before_photo', 'DO 0')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reviews' AND COLUMN_NAME = 'hidden_at'
);
PREPARE change_table FROM @sql;
EXECUTE change_table;
DEALLOCATE PREPARE change_table;

-- What the expert answers to a review
CREATE TABLE IF NOT EXISTS review_replies (
    reply_id   INT AUTO_INCREMENT PRIMARY KEY,
    review_id  INT NOT NULL UNIQUE,
    expert_id  INT NOT NULL,
    reply_text TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL,

    FOREIGN KEY (review_id) REFERENCES reviews(review_id) ON DELETE CASCADE,
    FOREIGN KEY (expert_id) REFERENCES experts(expert_id) ON DELETE CASCADE
);

-- The customer hears of it in the conversation about the repair
SET @sql = (
    SELECT IF(COUNT(*) = 1,
        'ALTER TABLE messages
            MODIFY message_type ENUM(''text'', ''request'', ''quotation'', ''accepted'', ''declined'', ''started'', ''ready'',
                ''completed'', ''cancelled'', ''collection'', ''confirmed'', ''dispatched'', ''reviewed'', ''replied'') NOT NULL DEFAULT ''text''',
        'DO 0')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'messages' AND COLUMN_NAME = 'message_type'
      AND COLUMN_TYPE NOT LIKE '%replied%'
);
PREPARE change_table FROM @sql;
EXECUTE change_table;
DEALLOCATE PREPARE change_table;

-- Reports about reviews, and what admins have decided
CREATE TABLE IF NOT EXISTS review_reports (
    report_id     INT AUTO_INCREMENT PRIMARY KEY,
    review_id     INT NOT NULL,
    reporter_type ENUM('customer', 'expert') NOT NULL,
    reporter_id   INT NOT NULL,
    reason        ENUM('fake', 'offensive', 'personal', 'other') NOT NULL,
    details       VARCHAR(500),
    status        ENUM('pending', 'dismissed', 'resolved') NOT NULL DEFAULT 'pending',
    is_open       BOOLEAN DEFAULT TRUE,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    handled_at    TIMESTAMP NULL DEFAULT NULL,
    handled_by    INT DEFAULT NULL,

    UNIQUE KEY unique_open_report (review_id, reporter_type, reporter_id, is_open),
    INDEX idx_review_reports_status (status, created_at),
    FOREIGN KEY (review_id)  REFERENCES reviews(review_id) ON DELETE CASCADE,
    FOREIGN KEY (handled_by) REFERENCES admins(admin_id)   ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS review_moderation (
    action_id  INT AUTO_INCREMENT PRIMARY KEY,
    request_id INT NOT NULL,
    review_id  INT NOT NULL,
    report_id  INT DEFAULT NULL,
    admin_id   INT DEFAULT NULL,
    action     ENUM('dismissed', 'hidden', 'restored') NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_review_moderation (request_id, action_id),
    FOREIGN KEY (request_id) REFERENCES repair_requests(request_id) ON DELETE CASCADE,
    FOREIGN KEY (admin_id)   REFERENCES admins(admin_id)            ON DELETE SET NULL
);
