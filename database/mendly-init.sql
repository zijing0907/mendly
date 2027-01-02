-- The database of a site that goes online. It makes the tables that aren't there yet, and the eight
-- categories. It never deletes or changes anything, so it can be imported more than once.
--
-- Create an empty database at your hosting company first, choose it in phpMyAdmin, and import this
-- file there. There are no accounts in it: database/create-admin.php makes the first admin.
--
-- On your own computer use mendly-schema.sql and mendly-data.sql instead: they begin again with a
-- new database, full of examples. The tables are the same in both (tests/production-test.sh).
-- Works on MySQL 8+ and MariaDB 10.4+.
SET NAMES utf8mb4;

-- ============================================================
-- Accounts
-- ============================================================

-- One row per customer account.
-- password stores a bcrypt hash (via PHP password_hash), never plain text.
-- The site only accepts a state and city from the lists in includes/locations.php.
CREATE TABLE IF NOT EXISTS customers (
    customer_id INT AUTO_INCREMENT PRIMARY KEY,
    full_name   VARCHAR(100) NOT NULL,
    email       VARCHAR(100) NOT NULL UNIQUE,
    phone       VARCHAR(20)  NOT NULL,
    state       VARCHAR(50)  NOT NULL,
    city        VARCHAR(150) NOT NULL, -- a city or area in that state
    password    VARCHAR(255) NOT NULL,
    avatar      MEDIUMBLOB,
    avatar_mime VARCHAR(20),
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    -- When they deleted their account. The row only stays for the repairs that experts have done,
    -- without a name, and is never shown anywhere else (includes/customer-account.php).
    deleted_at  TIMESTAMP NULL DEFAULT NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- One row per repair expert account. Business + public profile details
-- (avatar, bio, stats shown on Browse Services / Service Details) live on
-- the same row.
CREATE TABLE IF NOT EXISTS experts (
    expert_id              INT AUTO_INCREMENT PRIMARY KEY,
    full_name               VARCHAR(100) NOT NULL,
    email                    VARCHAR(100) NOT NULL UNIQUE,
    phone                    VARCHAR(20)  NOT NULL,
    state                    VARCHAR(50)  NOT NULL,
    city                     VARCHAR(150) NOT NULL,
    password                 VARCHAR(255) NOT NULL,
    business_name            VARCHAR(150) NOT NULL,
    experience                VARCHAR(20)  NOT NULL,

    -- The year they began, chosen in My account. NULL: nobody has said it, so what the sign-up
    -- form asked for ("experience") counts.
    repairing_since           SMALLINT UNSIGNED DEFAULT NULL,
    description              TEXT,

    -- Set to FALSE for a newly registered expert, so their first login
    -- redirects them to add-service.php to set up their first service
    -- listing (category, price, etc.) instead of the home page. Flips to
    -- TRUE the moment that first login happens, whether or not they
    -- actually finish adding a service — it's a one-time nudge, not a
    -- permanent gate. Defaults to TRUE here so any experts inserted
    -- directly via seed data aren't forced through onboarding.
    first_login_done         BOOLEAN DEFAULT TRUE,

    photo_path                MEDIUMBLOB,
    photo_path_mime           VARCHAR(20),

    -- Public profile fields used by Browse Services / Service Details
    avatar                    MEDIUMBLOB,
    avatar_mime               VARCHAR(20),
    bio                       TEXT,
    years_experience          INT DEFAULT 0,
    completed_repairs         INT DEFAULT 0,
    response_rate             DECIMAL(5,2) DEFAULT 0,
    average_response_time     VARCHAR(50),
    verified                  BOOLEAN DEFAULT FALSE,

    -- FALSE while an expert takes a break (My Services): customers still see the profile and
    -- can write about a repair, but nobody can send a new request
    accepting_requests        BOOLEAN NOT NULL DEFAULT TRUE,

    -- New experts start as 'pending' and stay hidden from customers until
    -- an admin approves them (admin/experts.php). Defaults to 'approved' so
    -- experts inserted directly via seed data are live straight away.
    approval_status           ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'approved',
    rejection_reason          VARCHAR(255),
    reviewed_at               DATETIME,

    created_at                TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    -- When they deleted their account. The row only stays for the repairs of their customers,
    -- without a name, and is never shown anywhere else (includes/expert-account.php).
    deleted_at                TIMESTAMP NULL DEFAULT NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- A new email that waits until its owner opens the link in it. Only a hash of that link is
-- here, and until then the old email counts. This one is for experts.
CREATE TABLE IF NOT EXISTS email_changes (
    expert_id  INT PRIMARY KEY,
    new_email  VARCHAR(100) NOT NULL,
    token_hash CHAR(64) NOT NULL UNIQUE,
    expires_at DATETIME NOT NULL,

    FOREIGN KEY (expert_id) REFERENCES experts(expert_id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- The same for customers
CREATE TABLE IF NOT EXISTS customer_email_changes (
    customer_id INT PRIMARY KEY,
    new_email   VARCHAR(100) NOT NULL,
    token_hash  CHAR(64) NOT NULL UNIQUE,
    expires_at  DATETIME NOT NULL,

    FOREIGN KEY (customer_id) REFERENCES customers(customer_id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ============================================================
-- Services catalogue
-- ============================================================

-- category_group buckets each category under one of the three sections
-- shown on the home page and the Experts page. image_path is the
-- category's cover photo, also used as a fallback thumbnail for any
-- service that has no photos of its own yet.
CREATE TABLE IF NOT EXISTS categories (
    category_id    INT AUTO_INCREMENT PRIMARY KEY,
    category_name  VARCHAR(100) NOT NULL,
    category_group ENUM('textiles', 'toys', 'leather') NOT NULL,
    image_path     VARCHAR(255)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS services (
    service_id         INT AUTO_INCREMENT PRIMARY KEY,
    expert_id          INT NOT NULL,
    category_id        INT NOT NULL,
    title              VARCHAR(150) NOT NULL,
    description        TEXT,
    starting_price     DECIMAL(10,2),
    estimated_duration VARCHAR(50),
    status             ENUM('active', 'inactive') DEFAULT 'active',
    created_at         TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (expert_id)   REFERENCES experts(expert_id) ON DELETE CASCADE,
    FOREIGN KEY (category_id) REFERENCES categories(category_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS service_images (
    image_id      INT AUTO_INCREMENT PRIMARY KEY,
    service_id    INT NOT NULL,
    image_path    VARCHAR(255) NOT NULL,
    caption       VARCHAR(255),
    display_order INT DEFAULT 1,

    FOREIGN KEY (service_id) REFERENCES services(service_id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ============================================================
-- Repair requests, reviews, favorites
-- ============================================================

CREATE TABLE IF NOT EXISTS repair_requests (
    request_id         INT AUTO_INCREMENT PRIMARY KEY,
    customer_id         INT NOT NULL,
    service_id          INT NOT NULL,
    item_name            VARCHAR(150),
    brand                 VARCHAR(100),
    repair_description   TEXT,
    additional_notes      TEXT,
    preferred_date        DATE,                                  -- NULL: no date asked for
    handover_method       ENUM('chat', 'drop_off', 'courier'),   -- NULL: an older request
    reference_image      VARCHAR(255),
    quoted_price          DECIMAL(10,2),

    status ENUM(
        'Pending',
        'Accepted',
        'In Progress',
        'Ready for Collection',
        'Completed',
        'Cancelled'
    ) DEFAULT 'Pending',

    request_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    -- When it reached the other steps. NULL: it hasn't, or nobody noted it at the time
    accepted_at  TIMESTAMP NULL DEFAULT NULL,
    started_at   TIMESTAMP NULL DEFAULT NULL,
    ready_at     TIMESTAMP NULL DEFAULT NULL,
    completed_at TIMESTAMP NULL DEFAULT NULL,
    cancelled_at TIMESTAMP NULL DEFAULT NULL,

    FOREIGN KEY (customer_id) REFERENCES customers(customer_id),
    FOREIGN KEY (service_id)  REFERENCES services(service_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS request_images (
    image_id      INT AUTO_INCREMENT PRIMARY KEY,
    request_id    INT NOT NULL,
    image_path    VARCHAR(255) NOT NULL,
    display_order INT DEFAULT 1,

    FOREIGN KEY (request_id) REFERENCES repair_requests(request_id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- What an expert asks for a repair. The highest version of a request is the one that counts,
-- and the earlier ones stay as its history. The customer's yes makes the request 'Accepted'.
CREATE TABLE IF NOT EXISTS quotations (
    quotation_id       INT AUTO_INCREMENT PRIMARY KEY,
    request_id         INT NOT NULL,
    version            SMALLINT UNSIGNED NOT NULL,
    total              DECIMAL(10,2) NOT NULL,        -- the sum of its items
    estimated_duration VARCHAR(50),
    status             ENUM('sent', 'accepted', 'declined', 'replaced') NOT NULL DEFAULT 'sent',
    sent_at            TIMESTAMP NULL DEFAULT NULL,   -- NULL: a price from before there were quotations
    accepted_at        TIMESTAMP NULL DEFAULT NULL,
    declined_at        TIMESTAMP NULL DEFAULT NULL,
    decline_reason     VARCHAR(500),
    note               VARCHAR(500),                  -- what the expert tells the customer about it

    UNIQUE KEY unique_version (request_id, version),
    FOREIGN KEY (request_id) REFERENCES repair_requests(request_id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS quotation_items (
    item_id       INT AUTO_INCREMENT PRIMARY KEY,
    quotation_id  INT NOT NULL,
    description   VARCHAR(150) NOT NULL,
    amount        DECIMAL(10,2) NOT NULL,
    display_order INT NOT NULL DEFAULT 1,

    FOREIGN KEY (quotation_id) REFERENCES quotations(quotation_id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- What an expert has typed into a quotation and not sent yet: one draft for each request
CREATE TABLE IF NOT EXISTS quotation_drafts (
    request_id INT PRIMARY KEY,
    based_on   SMALLINT UNSIGNED NOT NULL,   -- the version that it would replace, 0 for none
    content    TEXT NOT NULL,                -- as JSON: the parts, the time and the note, as they were typed
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (request_id) REFERENCES repair_requests(request_id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- How a finished repair gets back to its owner. One of the two proposes it, and the other one
-- confirms it or proposes something else. The last row of a request counts, and the earlier
-- ones stay as its history. The time, the place and the payment are agreed in the chat, and
-- none of this makes a request 'Completed': the expert does that once the item is back.
CREATE TABLE IF NOT EXISTS collection_preferences (
    preference_id   INT AUTO_INCREMENT PRIMARY KEY,
    request_id      INT NOT NULL,
    proposed_by     ENUM('customer', 'expert') NOT NULL DEFAULT 'customer',
    method          ENUM('pick_up', 'courier') NOT NULL,
    preferred_date  DATE,                              -- NULL: no date asked for
    status          ENUM('proposed', 'confirmed', 'replaced') NOT NULL DEFAULT 'proposed',
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    confirmed_at    TIMESTAMP NULL DEFAULT NULL,
    courier_name    VARCHAR(60),                       -- these three: once the courier has it
    tracking_number VARCHAR(60),
    dispatched_at   TIMESTAMP NULL DEFAULT NULL,

    FOREIGN KEY (request_id) REFERENCES repair_requests(request_id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- What a customer says about a finished repair. A request has one review at most (UNIQUE), so
-- a change goes into the same row, and review_date stays the day it was written.
CREATE TABLE IF NOT EXISTS reviews (
    review_id    INT AUTO_INCREMENT PRIMARY KEY,
    request_id   INT NOT NULL UNIQUE,
    rating       INT NOT NULL,
    comment      TEXT,
    review_date  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP NULL DEFAULT NULL,   -- NULL: never changed
    before_photo VARCHAR(255) DEFAULT NULL,     -- the photo of the request that the customer shows with it, if any
    hidden_at    TIMESTAMP NULL DEFAULT NULL,   -- NULL: everybody sees it. An admin has hidden the others.

    FOREIGN KEY (request_id) REFERENCES repair_requests(request_id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS favorites (
    favorite_id INT AUTO_INCREMENT PRIMARY KEY,
    customer_id INT NOT NULL,
    service_id  INT NOT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    UNIQUE(customer_id, service_id),

    FOREIGN KEY (customer_id) REFERENCES customers(customer_id) ON DELETE CASCADE,
    FOREIGN KEY (service_id)  REFERENCES services(service_id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- The experts that a customer has saved on Find experts
CREATE TABLE IF NOT EXISTS expert_favorites (
    customer_id INT NOT NULL,
    expert_id   INT NOT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (customer_id, expert_id),

    FOREIGN KEY (customer_id) REFERENCES customers(customer_id) ON DELETE CASCADE,
    FOREIGN KEY (expert_id)   REFERENCES experts(expert_id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ============================================================
-- Password reset tokens
-- ============================================================

-- A short-lived token generated when someone requests a password reset.
-- Since the project can't send real email, the reset link is shown
-- directly on screen instead — in production this table would be the
-- same, just paired with an actual email being sent.
CREATE TABLE IF NOT EXISTS password_resets (
    reset_id   INT AUTO_INCREMENT PRIMARY KEY,
    email      VARCHAR(100) NOT NULL,
    role       ENUM('customer', 'expert') NOT NULL,
    token      VARCHAR(64) NOT NULL UNIQUE,
    expires_at DATETIME NOT NULL,
    used       BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ============================================================
-- Chat
-- ============================================================

-- A conversation is about one thing: a repair request, or a service that a customer asks
-- about before there is a request. So two repairs with the same expert are two conversations.
-- One that has neither is from before that, or its service was deleted since.
CREATE TABLE IF NOT EXISTS conversations (
    conversation_id  INT AUTO_INCREMENT PRIMARY KEY,
    customer_id      INT NOT NULL,
    expert_id        INT NOT NULL,
    service_id       INT DEFAULT NULL,
    request_id       INT DEFAULT NULL,
    last_message_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY unique_enquiry (customer_id, expert_id, service_id),
    UNIQUE KEY unique_request (request_id),
    INDEX idx_conversations_customer (customer_id, last_message_at),
    INDEX idx_conversations_expert (expert_id, last_message_at),
    FOREIGN KEY (customer_id) REFERENCES customers(customer_id)       ON DELETE CASCADE,
    FOREIGN KEY (expert_id)   REFERENCES experts(expert_id)           ON DELETE CASCADE,
    FOREIGN KEY (service_id)  REFERENCES services(service_id)         ON DELETE SET NULL,
    FOREIGN KEY (request_id)  REFERENCES repair_requests(request_id)  ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- What somebody writes is a 'text', also when it is only a photo. The other types say what
-- happened to a repair. Their words and amounts aren't kept here: they come from the request,
-- the quotation or the arrangement that the message leads to, so its card is always up to date.
CREATE TABLE IF NOT EXISTS messages (
    message_id       INT AUTO_INCREMENT PRIMARY KEY,
    conversation_id  INT NOT NULL,
    sender_type      ENUM('customer', 'expert') NOT NULL,
    sender_id        INT NOT NULL, -- matches customer_id or expert_id depending on sender_type
    message_type     ENUM(
        'text',
        'request',                                          -- the customer has sent the request
        'quotation', 'accepted', 'declined',
        'started', 'ready', 'completed', 'cancelled',
        'collection', 'confirmed', 'dispatched',            -- an arrangement, the yes to it, its courier
        'reviewed', 'replied'                               -- a review, and the expert's reply to it
    ) NOT NULL DEFAULT 'text',
    message_text     TEXT,
    attachment_path  VARCHAR(255) DEFAULT NULL,
    is_read          BOOLEAN DEFAULT FALSE,
    sent_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    request_id       INT DEFAULT NULL,
    quotation_id     INT DEFAULT NULL,
    preference_id    INT DEFAULT NULL,
    send_key         CHAR(32) DEFAULT NULL, -- sent twice with the same key, it is still one message

    UNIQUE KEY unique_send (conversation_id, sender_type, send_key),
    INDEX idx_messages_conversation (conversation_id, message_id),
    INDEX idx_messages_unread (conversation_id, is_read, sender_type),
    FOREIGN KEY (conversation_id) REFERENCES conversations(conversation_id)        ON DELETE CASCADE,
    FOREIGN KEY (request_id)      REFERENCES repair_requests(request_id)           ON DELETE SET NULL,
    FOREIGN KEY (quotation_id)    REFERENCES quotations(quotation_id)              ON DELETE SET NULL,
    FOREIGN KEY (preference_id)   REFERENCES collection_preferences(preference_id) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ============================================================
-- Review
-- ============================================================
CREATE TABLE IF NOT EXISTS review_tags (
    review_tag_id INT AUTO_INCREMENT PRIMARY KEY,
    review_id     INT NOT NULL,
    tag_name      VARCHAR(50) NOT NULL,
 
    INDEX idx_review_tags_review (review_id),
    FOREIGN KEY (review_id) REFERENCES reviews(review_id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
 
 
CREATE TABLE IF NOT EXISTS review_media (
    media_id      INT AUTO_INCREMENT PRIMARY KEY,
    review_id     INT NOT NULL,
    media_path    VARCHAR(255) NOT NULL,
    media_type    ENUM('image', 'video') NOT NULL,
    display_order INT DEFAULT 1,
 
    INDEX idx_review_media_review (review_id),
    FOREIGN KEY (review_id) REFERENCES reviews(review_id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
 
-- What the expert answers to a review, below it. There is one reply at most, and it goes with
-- its review.
CREATE TABLE IF NOT EXISTS review_replies (
    reply_id   INT AUTO_INCREMENT PRIMARY KEY,
    review_id  INT NOT NULL UNIQUE,
    expert_id  INT NOT NULL,
    reply_text TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL,   -- NULL: never changed

    FOREIGN KEY (review_id) REFERENCES reviews(review_id) ON DELETE CASCADE,
    FOREIGN KEY (expert_id) REFERENCES experts(expert_id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ============================================================
-- Contact form inquiries + admin accounts
-- ============================================================

-- One row per message sent through the Contact page. user_type is worked
-- out from the email address at submit time (registered customer, expert,
-- or guest). Admins deal with them in admin/inquiries.php: 'Pending' and
-- 'In Progress' wait, and 'Resolved' is done.
CREATE TABLE IF NOT EXISTS inquiries (
    inquiry_id   INT AUTO_INCREMENT PRIMARY KEY,
    full_name    VARCHAR(100) NOT NULL,
    email        VARCHAR(100) NOT NULL,
    user_type    ENUM('Guest', 'Customer', 'Expert') NOT NULL DEFAULT 'Guest',
    subject_type ENUM('Suggestion', 'Complaint', 'Question') NOT NULL,
    message      TEXT NOT NULL,
    status       ENUM('Pending', 'In Progress', 'Resolved') NOT NULL DEFAULT 'Pending',
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    resolved_at  TIMESTAMP NULL DEFAULT NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Staff accounts for the admin area. Kept separate from customers/experts
-- so a normal account can never be promoted to admin by mistake.
CREATE TABLE IF NOT EXISTS admins (
    admin_id   INT AUTO_INCREMENT PRIMARY KEY,
    username   VARCHAR(50) NOT NULL UNIQUE,
    password   VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- What admins reply to an inquiry, and whether it was sent. Each reply has its own send_key, so
-- that the same one never goes out twice. 'sent' means that Mendly's email server has taken it.
-- 'confirmed' is a reply from somebody's own email app, which Mendly can't see: an admin says so.
CREATE TABLE IF NOT EXISTS inquiry_replies (
    reply_id   INT AUTO_INCREMENT PRIMARY KEY,
    inquiry_id INT NOT NULL,
    admin_id   INT DEFAULT NULL,
    reply_text TEXT NOT NULL,
    outcome    ENUM('sending', 'sent', 'failed', 'confirmed') NOT NULL,
    send_key   CHAR(32) NOT NULL UNIQUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,   -- the last time that somebody tried

    FOREIGN KEY (inquiry_id) REFERENCES inquiries(inquiry_id) ON DELETE CASCADE,
    FOREIGN KEY (admin_id)   REFERENCES admins(admin_id)      ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- What admins have decided about inquiries, who it was and when
CREATE TABLE IF NOT EXISTS inquiry_actions (
    action_id     INT AUTO_INCREMENT PRIMARY KEY,
    inquiry_id    INT NOT NULL,
    admin_id      INT DEFAULT NULL,
    action        ENUM('resolved', 'undone', 'reopened') NOT NULL,
    status_before ENUM('Pending', 'In Progress', 'Resolved') NOT NULL,   -- where undoing it leads
    reply_id      INT DEFAULT NULL,   -- the reply it was resolved with, if there was one
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_inquiry_actions (inquiry_id, action_id),
    FOREIGN KEY (inquiry_id) REFERENCES inquiries(inquiry_id)     ON DELETE CASCADE,
    FOREIGN KEY (admin_id)   REFERENCES admins(admin_id)          ON DELETE SET NULL,
    FOREIGN KEY (reply_id)   REFERENCES inquiry_replies(reply_id) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- What happened to the application of an expert (admin/experts.php). An admin can ask for details,
-- and the expert answers ('answered', with no admin). Until somebody decides, the expert stays
-- 'pending', so nobody else sees them. The last 'asked' without an answer after it is still open.
CREATE TABLE IF NOT EXISTS application_actions (
    action_id     INT AUTO_INCREMENT PRIMARY KEY,
    expert_id     INT NOT NULL,
    admin_id      INT DEFAULT NULL,
    action        ENUM('asked', 'answered', 'approved', 'rejected', 'undone') NOT NULL,
    status_before ENUM('pending', 'approved', 'rejected') NOT NULL,
    note          TEXT,                             -- what was asked or answered, or the reason for a no
    is_emailed    BOOLEAN NOT NULL DEFAULT FALSE,   -- the expert has an email that says so
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_application_actions (expert_id, action_id),
    FOREIGN KEY (expert_id) REFERENCES experts(expert_id) ON DELETE CASCADE,
    FOREIGN KEY (admin_id)  REFERENCES admins(admin_id)   ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- The photos that came with an answer. Only admins and the expert see them
-- (api/application-photo.php).
CREATE TABLE IF NOT EXISTS application_photos (
    photo_id   INT AUTO_INCREMENT PRIMARY KEY,
    action_id  INT NOT NULL,
    image_path VARCHAR(255) NOT NULL,

    FOREIGN KEY (action_id) REFERENCES application_actions(action_id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- A review that somebody finds wrong. An admin decides about it (admin/reviews.php), and until
-- then nothing changes. Somebody has one open report about a review at most: is_open is NULL
-- once it is handled, and NULL is never the same as another NULL.
CREATE TABLE IF NOT EXISTS review_reports (
    report_id     INT AUTO_INCREMENT PRIMARY KEY,
    review_id     INT NOT NULL,
    reporter_type ENUM('customer', 'expert') NOT NULL,
    reporter_id   INT NOT NULL,              -- matches customer_id or expert_id depending on reporter_type
    reason        ENUM('fake', 'offensive', 'personal', 'other') NOT NULL,
    details       VARCHAR(500),
    status        ENUM('pending', 'dismissed', 'resolved') NOT NULL DEFAULT 'pending',
    is_open       BOOLEAN DEFAULT TRUE,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    handled_at    TIMESTAMP NULL DEFAULT NULL,
    handled_by    INT DEFAULT NULL,
    photo         VARCHAR(30) DEFAULT NULL,  -- the photo it is about ("review-12", see includes/photos.php). NULL: the whole review
    closed_by     INT DEFAULT NULL,          -- what an admin decided (review_moderation)

    UNIQUE KEY unique_open_report (review_id, reporter_type, reporter_id, is_open),
    INDEX idx_review_reports_status (status, created_at),
    FOREIGN KEY (review_id)  REFERENCES reviews(review_id) ON DELETE CASCADE,
    FOREIGN KEY (handled_by) REFERENCES admins(admin_id)   ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- What admins have decided about reviews, and who it was. It belongs to the repair, so it
-- stays when the customer deletes the review: if the last one was hidden, the next one is too,
-- until an admin has seen it. What was undone stays in it, too.
CREATE TABLE IF NOT EXISTS review_moderation (
    action_id    INT AUTO_INCREMENT PRIMARY KEY,
    request_id   INT NOT NULL,
    review_id    INT NOT NULL,                 -- it may be gone by now
    report_id    INT DEFAULT NULL,             -- the report that led to it, if it was one
    admin_id     INT DEFAULT NULL,
    action       ENUM('dismissed', 'hidden', 'restored', 'photo_hidden', 'photo_restored', 'undone') NOT NULL,
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    photo        VARCHAR(30) DEFAULT NULL,     -- the photo it is about. NULL: the whole review
    state_before ENUM('shown', 'hidden') DEFAULT NULL,
    reason       ENUM('fake', 'offensive', 'personal', 'other') DEFAULT NULL,   -- of the report, which goes with its review
    undoes       INT DEFAULT NULL,             -- what was undone: another action_id

    INDEX idx_review_moderation (request_id, action_id),
    FOREIGN KEY (request_id) REFERENCES repair_requests(request_id) ON DELETE CASCADE,
    FOREIGN KEY (admin_id)   REFERENCES admins(admin_id)            ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- The photos that admins have hidden from the public. They belong to the repair, with a print of
-- the file: if the customer adds the same photo again, or writes a new review, it stays hidden.
CREATE TABLE IF NOT EXISTS hidden_photos (
    photo      VARCHAR(30) PRIMARY KEY,
    request_id INT NOT NULL,
    file_print CHAR(64) NOT NULL,   -- SHA-256
    hidden_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_hidden_photos (request_id, file_print),
    FOREIGN KEY (request_id) REFERENCES repair_requests(request_id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ============================================================
-- "Remember me" logins
-- ============================================================
-- The cookie holds "selector:validator". Only a SHA-256 hash of the
-- validator is stored, so someone who reads this table still can't log in.
-- Rows are deleted on logout, password change/reset and account deletion.
CREATE TABLE IF NOT EXISTS remember_tokens (
    token_id   INT AUTO_INCREMENT PRIMARY KEY,
    user_type  ENUM('customer', 'expert') NOT NULL,
    user_id    INT NOT NULL,
    selector   CHAR(24) NOT NULL UNIQUE,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_remember_user (user_type, user_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ============================================================
-- AI usage counter
-- ============================================================
-- How many times each AI feature was used per day, so the site can stop
-- calling Gemini once a daily limit is reached (see includes/ai.php).
CREATE TABLE IF NOT EXISTS ai_usage (
    usage_date DATE NOT NULL,
    feature    VARCHAR(30) NOT NULL,
    uses       INT NOT NULL DEFAULT 0,

    PRIMARY KEY (usage_date, feature)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ============================================================
-- Login protection
-- ============================================================
-- Every login / admin login / password-reset attempt, so repeated failures
-- can be slowed down (see includes/login-guard.php). identifier is the
-- email or admin username typed in, stored even if no such account exists,
-- so the limits can't be used to discover which accounts are real.
CREATE TABLE IF NOT EXISTS login_attempts (
    attempt_id   INT AUTO_INCREMENT PRIMARY KEY,
    scope        ENUM('login', 'admin', 'reset') NOT NULL,
    identifier   VARCHAR(190) NOT NULL,
    ip_address   VARCHAR(45) NOT NULL,
    success      BOOLEAN NOT NULL DEFAULT FALSE,
    attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_attempts_identifier (scope, identifier, attempted_at),
    INDEX idx_attempts_ip (scope, ip_address, attempted_at)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ============================================================
-- What every Mendly site needs
-- ============================================================
INSERT IGNORE INTO categories (category_id, category_name, category_group, image_path) VALUES
(1, 'Clothing Alteration & Tailoring', 'textiles', 'assets/images/services/clothing-alteration.jpg'),
(2, 'Traditional Wear Restoration',    'textiles', 'assets/images/services/traditional-wear.jpg'),
(3, 'Home Textiles & Furnishing',      'textiles', 'assets/images/services/home-textiles.jpg'),
(4, 'Plushie & Doll Repair',           'toys',     'assets/images/services/plushie-doctor.jpg'),
(5, 'Book Restoration',                'toys',     'assets/images/services/book-restoration.jpg'),
(6, 'Paper Memorabilia & Artwork',     'toys',     'assets/images/services/paper-memorabilia.jpg'),
(7, 'Bag & Leather Goods',             'leather',  'assets/images/services/bag-refurbishment.jpg'),
(8, 'Footwear Repair',                 'leather',  'assets/images/services/footwear-repair.jpg');
