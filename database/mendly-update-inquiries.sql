-- For a database from before admins could reply to inquiries, and before Mendly kept who resolved
-- one and when. Every inquiry keeps its words and its status. Those that are resolved already have
-- no day for it, because nobody knows it any more.
--
-- A new database doesn't need this file, because mendly-schema.sql already has it. It can be
-- imported more than once: what is there already stays as it is.
SET NAMES utf8mb4;
USE mendly_db;

SET @sql = (
    SELECT IF(COUNT(*) = 0, 'ALTER TABLE inquiries ADD resolved_at TIMESTAMP NULL DEFAULT NULL', 'DO 0')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'inquiries' AND COLUMN_NAME = 'resolved_at'
);
PREPARE change_table FROM @sql;
EXECUTE change_table;
DEALLOCATE PREPARE change_table;

-- What admins reply, and whether it was sent
CREATE TABLE IF NOT EXISTS inquiry_replies (
    reply_id   INT AUTO_INCREMENT PRIMARY KEY,
    inquiry_id INT NOT NULL,
    admin_id   INT DEFAULT NULL,
    reply_text TEXT NOT NULL,
    outcome    ENUM('sending', 'sent', 'failed', 'confirmed') NOT NULL,
    send_key   CHAR(32) NOT NULL UNIQUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (inquiry_id) REFERENCES inquiries(inquiry_id) ON DELETE CASCADE,
    FOREIGN KEY (admin_id)   REFERENCES admins(admin_id)      ON DELETE SET NULL
);

-- What admins have decided, who it was and when
CREATE TABLE IF NOT EXISTS inquiry_actions (
    action_id     INT AUTO_INCREMENT PRIMARY KEY,
    inquiry_id    INT NOT NULL,
    admin_id      INT DEFAULT NULL,
    action        ENUM('resolved', 'undone', 'reopened') NOT NULL,
    status_before ENUM('Pending', 'In Progress', 'Resolved') NOT NULL,
    reply_id      INT DEFAULT NULL,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_inquiry_actions (inquiry_id, action_id),
    FOREIGN KEY (inquiry_id) REFERENCES inquiries(inquiry_id)     ON DELETE CASCADE,
    FOREIGN KEY (admin_id)   REFERENCES admins(admin_id)          ON DELETE SET NULL,
    FOREIGN KEY (reply_id)   REFERENCES inquiry_replies(reply_id) ON DELETE SET NULL
);
