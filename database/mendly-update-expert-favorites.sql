-- For a database from before customers could save experts on Find experts. Saved services and
-- everything else stay as they are.
--
-- A new database doesn't need this file, because mendly-schema.sql already has the table. It
-- can be imported more than once: what is there already stays as it is.
SET NAMES utf8mb4;
USE mendly_db;

CREATE TABLE IF NOT EXISTS expert_favorites (
    customer_id INT NOT NULL,
    expert_id   INT NOT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (customer_id, expert_id),

    FOREIGN KEY (customer_id) REFERENCES customers(customer_id) ON DELETE CASCADE,
    FOREIGN KEY (expert_id)   REFERENCES experts(expert_id) ON DELETE CASCADE
);
