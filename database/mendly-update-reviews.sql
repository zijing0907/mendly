-- For a database from before customers could change or delete their reviews. Every review stays,
-- and so do its day, its tags, its photos and its videos.
--
-- Import mendly-update-messages.sql first if there is no table quotation_drafts yet. A new
-- database doesn't need this file, because mendly-schema.sql already has all of it. It can be
-- imported more than once: what is there already stays as it is.
SET NAMES utf8mb4;
USE mendly_db;

-- When a review was changed last, and the photo of the request that the customer shows with it.
-- Nobody has agreed to show one yet, so it starts empty.
SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE reviews
            ADD updated_at   TIMESTAMP NULL DEFAULT NULL AFTER review_date,
            ADD before_photo VARCHAR(255) DEFAULT NULL AFTER updated_at',
        'DO 0')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reviews' AND COLUMN_NAME = 'before_photo'
);
PREPARE change_table FROM @sql;
EXECUTE change_table;
DEALLOCATE PREPARE change_table;

-- The expert hears of a review in the conversation about the repair
SET @sql = (
    SELECT IF(COUNT(*) = 1,
        'ALTER TABLE messages
            MODIFY message_type ENUM(''text'', ''request'', ''quotation'', ''accepted'', ''declined'', ''started'', ''ready'',
                ''completed'', ''cancelled'', ''collection'', ''confirmed'', ''dispatched'', ''reviewed'') NOT NULL DEFAULT ''text''',
        'DO 0')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'messages' AND COLUMN_NAME = 'message_type'
      AND COLUMN_TYPE NOT LIKE '%reviewed%'
);
PREPARE change_table FROM @sql;
EXECUTE change_table;
DEALLOCATE PREPARE change_table;
