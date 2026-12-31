-- For a database from before experts sent quotations and customers accepted them, and before
-- a chat message knew which repair it is about. Every request, price, review and message
-- stays. A new database doesn't need it, because mendly-schema.sql already has all this.
--
-- It can be imported more than once: what is there already stays as it is.
SET NAMES utf8mb4;
USE mendly_db;

-- When a request reached each step. The earlier ones stay empty: nobody noted it at the time.
SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE repair_requests
            ADD accepted_at  TIMESTAMP NULL DEFAULT NULL AFTER request_date,
            ADD started_at   TIMESTAMP NULL DEFAULT NULL AFTER accepted_at,
            ADD ready_at     TIMESTAMP NULL DEFAULT NULL AFTER started_at,
            ADD completed_at TIMESTAMP NULL DEFAULT NULL AFTER ready_at,
            ADD cancelled_at TIMESTAMP NULL DEFAULT NULL AFTER completed_at',
        'DO 0')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'repair_requests' AND COLUMN_NAME = 'accepted_at'
);
PREPARE change_table FROM @sql;
EXECUTE change_table;
DEALLOCATE PREPARE change_table;

CREATE TABLE IF NOT EXISTS quotations (
    quotation_id       INT AUTO_INCREMENT PRIMARY KEY,
    request_id         INT NOT NULL,
    version            SMALLINT UNSIGNED NOT NULL,
    total              DECIMAL(10,2) NOT NULL,
    estimated_duration VARCHAR(50),
    status             ENUM('sent', 'accepted', 'declined', 'replaced') NOT NULL DEFAULT 'sent',
    sent_at            TIMESTAMP NULL DEFAULT NULL,
    accepted_at        TIMESTAMP NULL DEFAULT NULL,
    declined_at        TIMESTAMP NULL DEFAULT NULL,
    decline_reason     VARCHAR(500),

    UNIQUE KEY unique_version (request_id, version),
    FOREIGN KEY (request_id) REFERENCES repair_requests(request_id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS quotation_items (
    item_id       INT AUTO_INCREMENT PRIMARY KEY,
    quotation_id  INT NOT NULL,
    description   VARCHAR(150) NOT NULL,
    amount        DECIMAL(10,2) NOT NULL,
    display_order INT NOT NULL DEFAULT 1,

    FOREIGN KEY (quotation_id) REFERENCES quotations(quotation_id) ON DELETE CASCADE
);

-- The repair that a message is about, and the key that keeps one from being saved twice.
-- For the earlier messages nobody knows it for certain, so they stay without.
SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE messages
            ADD request_id INT DEFAULT NULL,
            ADD send_key   CHAR(32) DEFAULT NULL,
            ADD UNIQUE KEY unique_send (conversation_id, sender_type, send_key),
            ADD FOREIGN KEY (request_id) REFERENCES repair_requests(request_id) ON DELETE SET NULL',
        'DO 0')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'messages' AND COLUMN_NAME = 'request_id'
);
PREPARE change_table FROM @sql;
EXECUTE change_table;
DEALLOCATE PREPARE change_table;

CREATE TABLE IF NOT EXISTS collection_preferences (
    preference_id  INT AUTO_INCREMENT PRIMARY KEY,
    request_id     INT NOT NULL,
    method         ENUM('pick_up', 'courier') NOT NULL,
    preferred_date DATE,
    message_id     INT,
    created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (request_id) REFERENCES repair_requests(request_id) ON DELETE CASCADE,
    FOREIGN KEY (message_id) REFERENCES messages(message_id) ON DELETE SET NULL
);

-- A price that is waiting for the customer becomes the first quotation of its request, so
-- they can accept or decline it. When it was sent, and what it is made of, isn't known.
-- Requests that the expert accepted earlier don't get one: no customer has agreed to it.
INSERT INTO quotations (request_id, version, total, status)
SELECT rq.request_id, 1, rq.quoted_price, 'sent'
FROM repair_requests rq
WHERE rq.status = 'Pending' AND rq.quoted_price > 0
  AND NOT EXISTS (SELECT 1 FROM quotations q WHERE q.request_id = rq.request_id);
