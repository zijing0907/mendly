-- For a database from before admins could ask an expert for details, and before Mendly kept who
-- decided about an application and when. Every expert keeps their account, services and approval.
-- Of earlier decisions nobody knows any more who made them.
--
-- A new database doesn't need this file, because mendly-schema.sql already has it. It can be
-- imported more than once: what is there already stays as it is.
SET NAMES utf8mb4;
USE mendly_db;

-- What happened to an application: what admins asked for and decided, and what the expert answered
CREATE TABLE IF NOT EXISTS application_actions (
    action_id     INT AUTO_INCREMENT PRIMARY KEY,
    expert_id     INT NOT NULL,
    admin_id      INT DEFAULT NULL,
    action        ENUM('asked', 'answered', 'approved', 'rejected', 'undone') NOT NULL,
    status_before ENUM('pending', 'approved', 'rejected') NOT NULL,
    note          TEXT,
    is_emailed    BOOLEAN NOT NULL DEFAULT FALSE,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_application_actions (expert_id, action_id),
    FOREIGN KEY (expert_id) REFERENCES experts(expert_id) ON DELETE CASCADE,
    FOREIGN KEY (admin_id)  REFERENCES admins(admin_id)   ON DELETE SET NULL
);

-- The photos that came with an answer
CREATE TABLE IF NOT EXISTS application_photos (
    photo_id   INT AUTO_INCREMENT PRIMARY KEY,
    action_id  INT NOT NULL,
    image_path VARCHAR(255) NOT NULL,

    FOREIGN KEY (action_id) REFERENCES application_actions(action_id) ON DELETE CASCADE
);
