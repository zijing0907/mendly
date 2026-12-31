-- For a database from before Messages, when a customer and an expert had one conversation for
-- everything. Now each repair request has its own, and so has each service that a customer
-- asks about. Quotations and arrangements get what the new pages keep of them.
--
-- Every message stays, and so does its time. Those that were saved with the number of a
-- request move to the conversation of that request. For the others nobody knows for certain
-- what they are about, so they stay together where they are, as "Earlier messages".
--
-- Import mendly-update-quotations.sql first if there is no table quotations yet. A new
-- database doesn't need any of this, because mendly-schema.sql already has it. This file can
-- be imported more than once: what is done already stays as it is.
SET NAMES utf8mb4;
USE mendly_db;

-- ============================================================
-- Quotations and arrangements
-- ============================================================

-- What the expert tells the customer about a quotation
SET @sql = (
    SELECT IF(COUNT(*) = 0, 'ALTER TABLE quotations ADD note VARCHAR(500)', 'DO 0')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'quotations' AND COLUMN_NAME = 'note'
);
PREPARE change_table FROM @sql;
EXECUTE change_table;
DEALLOCATE PREPARE change_table;

CREATE TABLE IF NOT EXISTS quotation_drafts (
    request_id INT PRIMARY KEY,
    based_on   SMALLINT UNSIGNED NOT NULL,
    content    TEXT NOT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (request_id) REFERENCES repair_requests(request_id) ON DELETE CASCADE
);

-- Who proposed an arrangement, whether the other one has confirmed it, and its courier
SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE collection_preferences
            ADD proposed_by ENUM(''customer'', ''expert'') NOT NULL DEFAULT ''customer'' AFTER request_id,
            ADD status ENUM(''proposed'', ''confirmed'', ''replaced'') NOT NULL DEFAULT ''proposed'' AFTER preferred_date,
            ADD confirmed_at    TIMESTAMP NULL DEFAULT NULL,
            ADD courier_name    VARCHAR(60),
            ADD tracking_number VARCHAR(60),
            ADD dispatched_at   TIMESTAMP NULL DEFAULT NULL',
        'DO 0')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'collection_preferences' AND COLUMN_NAME = 'status'
);
PREPARE change_table FROM @sql;
EXECUTE change_table;
DEALLOCATE PREPARE change_table;

-- Only the last wish of a request counts
UPDATE collection_preferences earlier
INNER JOIN (
    SELECT request_id, MAX(preference_id) AS preference_id FROM collection_preferences GROUP BY request_id
) newest ON newest.request_id = earlier.request_id AND newest.preference_id > earlier.preference_id
SET earlier.status = 'replaced'
WHERE earlier.status <> 'replaced';

-- ============================================================
-- Conversations and messages
-- ============================================================

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE conversations
            ADD service_id INT DEFAULT NULL AFTER expert_id,
            ADD request_id INT DEFAULT NULL AFTER service_id,
            ADD UNIQUE KEY unique_enquiry (customer_id, expert_id, service_id),
            ADD UNIQUE KEY unique_request (request_id),
            ADD INDEX idx_conversations_customer (customer_id, last_message_at),
            ADD INDEX idx_conversations_expert (expert_id, last_message_at),
            ADD FOREIGN KEY (service_id) REFERENCES services(service_id) ON DELETE SET NULL,
            ADD FOREIGN KEY (request_id) REFERENCES repair_requests(request_id) ON DELETE SET NULL',
        'DO 0')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'conversations' AND COLUMN_NAME = 'request_id'
);
PREPARE change_table FROM @sql;
EXECUTE change_table;
DEALLOCATE PREPARE change_table;

-- The rule that two people can only have one conversation goes
SET @sql = (
    SELECT IF(COUNT(*) > 0, 'ALTER TABLE conversations DROP INDEX unique_pair', 'DO 0')
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'conversations' AND INDEX_NAME = 'unique_pair'
);
PREPARE change_table FROM @sql;
EXECUTE change_table;
DEALLOCATE PREPARE change_table;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE messages
            ADD message_type ENUM(''text'', ''request'', ''quotation'', ''accepted'', ''declined'', ''started'', ''ready'',
                ''completed'', ''cancelled'', ''collection'', ''confirmed'', ''dispatched'') NOT NULL DEFAULT ''text'' AFTER sender_id,
            ADD quotation_id  INT DEFAULT NULL AFTER request_id,
            ADD preference_id INT DEFAULT NULL AFTER quotation_id,
            ADD INDEX idx_messages_unread (conversation_id, is_read, sender_type),
            ADD FOREIGN KEY (quotation_id)  REFERENCES quotations(quotation_id)              ON DELETE SET NULL,
            ADD FOREIGN KEY (preference_id) REFERENCES collection_preferences(preference_id) ON DELETE SET NULL',
        'DO 0')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'messages' AND COLUMN_NAME = 'message_type'
);
PREPARE change_table FROM @sql;
EXECUTE change_table;
DEALLOCATE PREPARE change_table;

-- The messages of a conversation come in the order of their numbers
SET @sql = (
    SELECT IF(COUNT(*) > 0,
        'ALTER TABLE messages
            DROP INDEX idx_messages_conversation,
            ADD INDEX idx_messages_conversation (conversation_id, message_id)',
        'DO 0')
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'messages'
      AND INDEX_NAME = 'idx_messages_conversation' AND COLUMN_NAME = 'sent_at'
);
PREPARE change_table FROM @sql;
EXECUTE change_table;
DEALLOCATE PREPARE change_table;

-- ============================================================
-- The messages that say which request they are about
-- ============================================================

-- A conversation for each of these requests. It begins with the first of its messages.
INSERT INTO conversations (customer_id, expert_id, request_id, created_at, last_message_at)
SELECT c.customer_id, c.expert_id, m.request_id, MIN(m.sent_at), MAX(m.sent_at)
FROM messages m
INNER JOIN conversations c    ON c.conversation_id = m.conversation_id AND c.request_id IS NULL
INNER JOIN repair_requests rq ON rq.request_id = m.request_id AND rq.customer_id = c.customer_id
INNER JOIN services s         ON s.service_id = rq.service_id AND s.expert_id = c.expert_id
WHERE NOT EXISTS (SELECT 1 FROM conversations own WHERE own.request_id = m.request_id)
GROUP BY c.customer_id, c.expert_id, m.request_id;

UPDATE messages m
INNER JOIN conversations c   ON c.conversation_id = m.conversation_id AND c.request_id IS NULL
INNER JOIN conversations own ON own.request_id = m.request_id
    AND own.customer_id = c.customer_id AND own.expert_id = c.expert_id
SET m.conversation_id = own.conversation_id;

-- Each conversation has the time of its own last message
UPDATE conversations c
INNER JOIN (
    SELECT conversation_id, MAX(sent_at) AS sent_at FROM messages GROUP BY conversation_id
) newest ON newest.conversation_id = c.conversation_id
SET c.last_message_at = newest.sent_at
WHERE c.last_message_at <> newest.sent_at;

-- ============================================================
-- What Mendly wrote by itself
-- ============================================================
-- These are the exact words that Mendly used, about the item of the request that the message
-- was saved with. They become cards. The words stay in the database, and whatever a person
-- wrote stays a message.

UPDATE messages m
INNER JOIN repair_requests rq ON rq.request_id = m.request_id
SET m.message_type = CASE m.message_text
    WHEN CONCAT('🔧 Your repair request for ', rq.item_name, ' is now In Progress — our expert has started repairing it.') THEN 'started'
    WHEN CONCAT('📦 Good news — your ', rq.item_name, ' is repaired and ready for collection.') THEN 'ready'
    WHEN CONCAT('🎉 Your repair request for ', rq.item_name, ' is marked Completed. Thanks for using Mendly!') THEN 'completed'
    WHEN CONCAT('❌ Your repair request for ', rq.item_name, ' has been cancelled. Reach out in chat if you have any questions.') THEN 'cancelled'
    WHEN CONCAT('❌ I''ve cancelled my repair request for ', rq.item_name, '.') THEN 'cancelled'
    ELSE 'text'
END
WHERE m.message_type = 'text' AND m.send_key IS NULL AND m.attachment_path IS NULL;

-- The first message of a request was in the name of the expert. It is the customer who sends
-- a request, and the expert has had it since.
UPDATE messages m
INNER JOIN repair_requests rq ON rq.request_id = m.request_id
SET m.message_type = 'request', m.sender_type = 'customer', m.sender_id = rq.customer_id, m.is_read = TRUE
WHERE m.message_type = 'text' AND m.send_key IS NULL AND m.attachment_path IS NULL
  AND m.message_text = CONCAT('🔔 New repair request received: ', rq.item_name,
        IF(COALESCE(rq.brand, '') = '', '', CONCAT(' (', rq.brand, ')')),
        '.\nStatus: Pending — we''ll review your item and get back to you shortly.');

-- A quotation and its message were saved in the same moment, and the message has the price.
-- The same goes for the customer's answer to it.
UPDATE messages m
INNER JOIN repair_requests rq ON rq.request_id = m.request_id
INNER JOIN quotations q       ON q.request_id = m.request_id AND ABS(TIMESTAMPDIFF(SECOND, q.sent_at, m.sent_at)) <= 10
SET m.message_type = 'quotation', m.quotation_id = q.quotation_id
WHERE m.message_type = 'text' AND m.send_key IS NULL AND m.sender_type = 'expert'
  AND (LOCATE(CONCAT('🧾 Your quotation for ', rq.item_name, ' is ready: RM ', FORMAT(q.total, IF(q.total = FLOOR(q.total), 0, 2)), ','), m.message_text) = 1
    OR LOCATE(CONCAT('🧾 Your new quotation for ', rq.item_name, ' is ready: RM ', FORMAT(q.total, IF(q.total = FLOOR(q.total), 0, 2)), ','), m.message_text) = 1);

UPDATE messages m
INNER JOIN repair_requests rq ON rq.request_id = m.request_id
INNER JOIN quotations q       ON q.request_id = m.request_id AND q.status = 'accepted' AND ABS(TIMESTAMPDIFF(SECOND, q.accepted_at, m.sent_at)) <= 10
SET m.message_type = 'accepted', m.quotation_id = q.quotation_id
WHERE m.message_type = 'text' AND m.send_key IS NULL AND m.sender_type = 'customer'
  AND LOCATE(CONCAT('✅ I''ve accepted the quotation of RM ', FORMAT(q.total, IF(q.total = FLOOR(q.total), 0, 2)), ' for ', rq.item_name, '.'), m.message_text) = 1;

UPDATE messages m
INNER JOIN repair_requests rq ON rq.request_id = m.request_id
INNER JOIN quotations q       ON q.request_id = m.request_id AND q.status = 'declined' AND ABS(TIMESTAMPDIFF(SECOND, q.declined_at, m.sent_at)) <= 10
SET m.message_type = 'declined', m.quotation_id = q.quotation_id
WHERE m.message_type = 'text' AND m.send_key IS NULL AND m.sender_type = 'customer'
  AND LOCATE(CONCAT('❌ I''ve declined the quotation of RM ', FORMAT(q.total, IF(q.total = FLOOR(q.total), 0, 2)), ' for ', rq.item_name, '.'), m.message_text) = 1;

-- What a customer wrote when they arranged the collection. The arrangement knew its message;
-- now the message knows its arrangement, like all other cards. The old way to say it goes.
SET @sql = (
    SELECT IF(COUNT(*) > 0,
        'UPDATE messages m
         INNER JOIN collection_preferences p ON p.message_id = m.message_id
         SET m.message_type = ''collection'', m.preference_id = p.preference_id',
        'DO 0')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'collection_preferences' AND COLUMN_NAME = 'message_id'
);
PREPARE change_table FROM @sql;
EXECUTE change_table;
DEALLOCATE PREPARE change_table;

SET @sql = (
    SELECT IF(COUNT(*) > 0, CONCAT('ALTER TABLE collection_preferences DROP FOREIGN KEY `', MAX(CONSTRAINT_NAME), '`'), 'DO 0')
    FROM information_schema.KEY_COLUMN_USAGE
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'collection_preferences'
      AND COLUMN_NAME = 'message_id' AND REFERENCED_TABLE_NAME = 'messages'
);
PREPARE change_table FROM @sql;
EXECUTE change_table;
DEALLOCATE PREPARE change_table;

SET @sql = (
    SELECT IF(COUNT(*) > 0, 'ALTER TABLE collection_preferences DROP COLUMN message_id', 'DO 0')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'collection_preferences' AND COLUMN_NAME = 'message_id'
);
PREPARE change_table FROM @sql;
EXECUTE change_table;
DEALLOCATE PREPARE change_table;
