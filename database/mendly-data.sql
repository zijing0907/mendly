-- Mendly sample/testing data
-- Import this AFTER mendly-schema.sql (needs the tables to already exist).

-- The file contains emoji; make sure the client reads it as UTF-8.
SET NAMES utf8mb4;
USE mendly_db;

-- IDs 1-8 line up with the category cards on the home page
-- (includes/main.php links to browse-services.php?category[]=N).
INSERT INTO categories (category_id, category_name, category_group, image_path) VALUES
(1, 'Clothing Alteration & Tailoring', 'textiles', 'assets/images/services/clothing-alteration.jpg'),
(2, 'Traditional Wear Restoration',    'textiles', 'assets/images/services/traditional-wear.jpg'),
(3, 'Home Textiles & Furnishing',      'textiles', 'assets/images/services/home-textiles.jpg'),
(4, 'Plushie & Doll Repair',           'toys',     'assets/images/services/plushie-doctor.jpg'),
(5, 'Book Restoration',                'toys',     'assets/images/services/book-restoration.jpg'),
(6, 'Paper Memorabilia & Artwork',     'toys',     'assets/images/services/paper-memorabilia.jpg'),
(7, 'Bag & Leather Goods',             'leather',  'assets/images/services/bag-refurbishment.jpg'),
(8, 'Footwear Repair',                 'leather',  'assets/images/services/footwear-repair.jpg');

-- Every sample account (customers, experts and the admin) uses the demo
-- password ChangeMe!2026 — the hash below is password_hash() of it.
INSERT INTO experts
(full_name, email, password, phone, state, city, business_name, experience,
 description, avatar, bio, years_experience, completed_repairs, response_rate, average_response_time, verified)
VALUES
('Alex Tan', 'alex@mendly.com', '$2y$10$T4YhVavDUHqgFEcv7Uy/AeclkNLlAHVVOv.pr2hPq9Cw4zVdvagma', '0123456789', 'Kuala Lumpur', 'Bangsar',
 'Alex Tan Leather Studio', '5-10', 'Luxury leather restoration specialist.', NULL,
 'Luxury leather restoration specialist.', 8, 312, 98.50, '2 hours', TRUE),

('Sarah Lim', 'sarah@mendly.com', '$2y$10$T4YhVavDUHqgFEcv7Uy/AeclkNLlAHVVOv.pr2hPq9Cw4zVdvagma', '0123456790', 'Selangor', 'Petaling Jaya',
 'Sarah Lim Alterations', '10+', 'Professional clothing alteration expert.', NULL,
 'Professional clothing alteration expert.', 10, 486, 99.20, '1 hour', TRUE),

('Jason Lee', 'jason@mendly.com', '$2y$10$T4YhVavDUHqgFEcv7Uy/AeclkNLlAHVVOv.pr2hPq9Cw4zVdvagma', '0123456791', 'Penang', 'George Town',
 'Jason Lee Book Restoration', '10+', 'Antique book restoration expert.', NULL,
 'Antique book restoration expert.', 12, 193, 97.00, '3 hours', TRUE),

('Grace Ng', 'grace@mendly.com', '$2y$10$T4YhVavDUHqgFEcv7Uy/AeclkNLlAHVVOv.pr2hPq9Cw4zVdvagma', '0123456792', 'Johor', 'Johor Bahru',
 'Grace Ng Toy & Doll Repair', '5-10', 'Plushie and doll restoration.', NULL,
 'Plushie and doll restoration.', 6, 241, 96.80, '2 hours', TRUE),

('Nur Aisyah', 'aisyah@mendly.com', '$2y$10$T4YhVavDUHqgFEcv7Uy/AeclkNLlAHVVOv.pr2hPq9Cw4zVdvagma', '0123456793', 'Johor', 'Batu Pahat',
 'Aisyah Shoe Repair', '5-10', 'Luxury shoe repair specialist.', NULL,
 'Luxury shoe repair specialist.', 7, 278, 98.00, '2 hours', TRUE),

('Daniel Wong', 'daniel@mendly.com', '$2y$10$T4YhVavDUHqgFEcv7Uy/AeclkNLlAHVVOv.pr2hPq9Cw4zVdvagma', '0123456794', 'Kuala Lumpur', 'Cheras',
 'Daniel Wong Leather Craft', '5-10', 'Vintage leather craftsman.', NULL,
 'Vintage leather craftsman.', 9, 354, 99.00, '1 hour', TRUE);

INSERT INTO customers (full_name, email, password, phone, state, city) VALUES
('Emily Tan',   'emily@gmail.com',   '$2y$10$T4YhVavDUHqgFEcv7Uy/AeclkNLlAHVVOv.pr2hPq9Cw4zVdvagma', '01111111111', 'Kuala Lumpur', 'Setapak'),
('Michael Lim', 'michael@gmail.com', '$2y$10$T4YhVavDUHqgFEcv7Uy/AeclkNLlAHVVOv.pr2hPq9Cw4zVdvagma', '01111111112', 'Penang', 'Bayan Lepas'),
('Siti Aminah', 'siti@gmail.com',    '$2y$10$T4YhVavDUHqgFEcv7Uy/AeclkNLlAHVVOv.pr2hPq9Cw4zVdvagma', '01111111113', 'Johor', 'Muar');

-- expert_id 1-6 map to Alex, Sarah, Jason, Grace, Aisyah, Daniel (insertion order above)
INSERT INTO services (expert_id, category_id, title, description, starting_price, estimated_duration) VALUES
(1, 7, 'Luxury Bag Repair',                   'Professional restoration for premium leather bags.', 80,  '3-5 Days'),
(2, 1, 'Wedding Dress Alteration',            'Custom fitting and alteration for wedding dresses.', 120, '5-7 Days'),
(3, 5, 'Book Restoration',                    'Repair damaged books and antique collections.',      40,  '2-4 Days'),
(4, 4, 'Vintage Doll Repair',                 'Restore damaged dolls and plushies.',                 55,  '3 Days'),
(5, 8, 'Luxury Shoe Repair',                  'Leather shoe cleaning and sole replacement.',         65,  '2-3 Days'),
(6, 7, 'Leather Wallet Restoration',          'Restore old leather wallets.',                        35,  '2 Days'),
(2, 2, 'Cheongsam & Baju Kurung Restoration', 'Embroidery repair, re-fitting and lining replacement for heritage and festive wear.', 90, '5-7 Days'),
(2, 3, 'Curtain & Cushion Repair',            'Re-hemming curtains, replacing cushion zips and patching sofa covers.',             50, '3-5 Days'),
(3, 6, 'Old Photo & Certificate Restoration', 'Cleaning, flattening and archival mounting for old photos, certificates and calligraphy.', 70, '5-7 Days');

INSERT INTO service_images (service_id, image_path, caption, display_order) VALUES
(1, 'assets/images/services/bag-refurbishment.jpg',   'Leather bag restoration', 1),
(2, 'assets/images/services/clothing-alteration.jpg', 'Dress alteration',        1),
(3, 'assets/images/services/book-restoration.jpg',    'Restored book',           1),
(4, 'assets/images/services/plushie-doctor.jpg',      'Plushie repair',          1),
(5, 'assets/images/services/footwear-repair.jpg',     'Shoe repair',             1),
(6, 'assets/images/services/bag-refurbishment.jpg',   'Leather goods',           1),
(7, 'assets/images/services/traditional-wear.jpg',    'Traditional wear',        1),
(8, 'assets/images/services/home-textiles.jpg',       'Home textiles',           1),
(9, 'assets/images/services/paper-memorabilia.jpg',   'Paper restoration',       1);

-- customer_id 1-3 map to Emily, Michael, Siti (insertion order above)
INSERT INTO repair_requests (customer_id, service_id, item_name, repair_description, reference_image, quoted_price, status, request_date) VALUES
(1, 1, 'Louis Vuitton Bag', 'Handle cracked and leather scratched.', 'uploads/request1.jpg', 120, 'Completed',   NOW() - INTERVAL 40 DAY),
(2, 3, 'Old Novel',         'Torn pages and damaged cover.',        'uploads/request2.jpg', 60,  'Completed',   NOW() - INTERVAL 30 DAY),
(3, 5, 'Leather Boots',     'Replace sole and polish.',              'uploads/request3.jpg', 90,  'In Progress', NOW() - INTERVAL 8 DAY),
(1, 4, 'Teddy Bear',        'Eye missing and torn arm.',             'uploads/request4.jpg', 45,  'Pending',     NOW() - INTERVAL 2 HOUR),
(2, 2, 'Wedding Dress',     'Need waist adjustment.',                'uploads/request5.jpg', 150, 'Accepted',    NOW() - INTERVAL 5 DAY);

-- Grace has quoted for the teddy bear, and Emily can accept it or not
INSERT INTO quotations (request_id, version, total, estimated_duration, status, sent_at, note) VALUES
(4, 1, 45, '3-5 Days', 'sent', NOW(), 'The new eye may look slightly different from the original.');
SET @quotation = LAST_INSERT_ID();
INSERT INTO quotation_items (quotation_id, description, amount, display_order) VALUES
(@quotation, 'Replace missing eye', 15, 1),
(@quotation, 'Restitch torn arm',   30, 2);

INSERT INTO reviews (request_id, rating, comment) VALUES
(1, 5, 'Amazing craftsmanship. My bag looks brand new.'),
(2, 5, 'Professional restoration with great attention to detail.');

INSERT INTO favorites (customer_id, service_id) VALUES
(1, 1),
(1, 3),
(2, 2),
(2, 5),
(3, 4);

-- ============================================================
-- More test reviews for Emily Tan (customer_id 1)
-- ============================================================
-- Adds 3 more COMPLETED repair requests for Emily across experts she
-- hasn't been matched with yet, then a review for each — with tags,
-- and media on one — so her review history has more depth for testing
-- review.php, expert-review.php, and profile-style "my reviews" views.

-- Emily Tan (customer_id 1) had shoes fixed by Aisyah (service_id 5)
INSERT INTO repair_requests (customer_id, service_id, item_name, repair_description, reference_image, quoted_price, status)
VALUES (1, 5, 'Suede Ankle Boots', 'Salt stains and a loose heel from the rainy season.', 'uploads/request11.jpg', 60, 'Completed');
SET @r11 = LAST_INSERT_ID();

-- Emily Tan (customer_id 1) had a dress altered by Sarah (service_id 2)
INSERT INTO repair_requests (customer_id, service_id, item_name, repair_description, reference_image, quoted_price, status)
VALUES (1, 2, 'Silk Slip Dress', 'Needed the hem taken up and a broken zip replaced.', 'uploads/request12.jpg', 45, 'Completed');
SET @r12 = LAST_INSERT_ID();

-- Emily Tan (customer_id 1) had a plushie repaired by Grace (service_id 4)
INSERT INTO repair_requests (customer_id, service_id, item_name, repair_description, reference_image, quoted_price, status)
VALUES (1, 4, 'Childhood Teddy Bear', 'Second bear from the same collection — missing an ear and faded fur.', 'uploads/request13.jpg', 42, 'Completed');
SET @r13 = LAST_INSERT_ID();

INSERT INTO reviews (request_id, rating, comment) VALUES
(@r11, 4, 'Boots came back looking clean and the heel is solid again. A bit pricier than I expected but good work.'),
(@r12, 5, 'Perfect fit and the zip is smoother than the original. Sarah was quick to respond to every message too.'),
(@r13, 5, 'Second time trusting Grace with a childhood toy and she nailed it again. So gentle with these old pieces.');

SET @rev11 = (SELECT review_id FROM reviews WHERE request_id = @r11);
SET @rev12 = (SELECT review_id FROM reviews WHERE request_id = @r12);
SET @rev13 = (SELECT review_id FROM reviews WHERE request_id = @r13);

INSERT INTO review_tags (review_id, tag_name) VALUES
(@rev11, 'Craftsmanship'),
(@rev12, 'Craftsmanship'),
(@rev12, 'Communication'),
(@rev13, 'Craftsmanship'),
(@rev13, 'Communication'),
(@rev13, 'Value');

-- ============================================================
-- Unreviewed completed repairs for Emily Tan (customer_id 1)
-- ============================================================
-- Completed but no matching row in `reviews`, so review.php's LEFT JOIN
-- leaves review_id NULL and these render in the "awaiting feedback" list.

-- Emily Tan (customer_id 1) — leather wallet by Daniel Wong (service_id 6)
INSERT INTO repair_requests (customer_id, service_id, item_name, repair_description, reference_image, quoted_price, status)
VALUES (1, 6, 'Bifold Leather Wallet', 'Edges were peeling and stitching had come loose on one corner.', 'uploads/request14.jpg', 38, 'Completed');

-- Emily Tan (customer_id 1) — book restoration by Jason Lee (service_id 3)
INSERT INTO repair_requests (customer_id, service_id, item_name, repair_description, reference_image, quoted_price, status)
VALUES (1, 3, 'Vintage Cookbook', 'Spine was cracked and several pages had come loose from the binding.', 'uploads/request15.jpg', 55, 'Completed');

-- Emily Tan (customer_id 1) — another bag repair by Alex Tan (service_id 1)
INSERT INTO repair_requests (customer_id, service_id, item_name, repair_description, reference_image, quoted_price, status)
VALUES (1, 1, 'Canvas Tote Bag', 'Strap had torn away from the base seam and needed reinforcing.', 'uploads/request16.jpg', 65, 'Completed');

INSERT INTO review_media (review_id, media_path, media_type, display_order) VALUES
(@rev13, 'assets/images/services/plushie-doctor.jpg', 'image', 1);

-- ============================================================
-- Repair requests
-- ============================================================

-- One more request at each status, so that every badge and every step can be seen:
--   #1  Pending               (just submitted, the expert hasn't quoted yet)
--   #2  Accepted              (the expert hasn't started)
--   #3  In Progress
--   #4  Ready for Collection
--   #5  Completed             (can be reviewed)
--   #6  Cancelled
--
-- Existing IDs this relies on:
--   customers: 1 Emily Tan, 2 Michael Lim, 3 Siti Aminah
--   experts:   1 Alex Tan (leather), 2 Sarah Lim (clothing), 3 Jason Lee (book),
--              4 Grace Ng (doll), 5 Nur Aisyah (shoe), 6 Daniel Wong (leather)
--   services:  1 Luxury Bag Repair (expert 1), 2 Wedding Dress Alteration (expert 2),
--              3 Book Restoration (expert 3), 4 Vintage Doll Repair (expert 4),
--              5 Luxury Shoe Repair (expert 5), 6 Leather Wallet Restoration (expert 6)

INSERT INTO repair_requests
    (customer_id, service_id, item_name, brand, repair_description, additional_notes, reference_image, quoted_price, status, request_date)
VALUES
-- #1 Pending — Emily -> Alex (leather), submitted a few minutes ago
(1, 1, 'Chanel Flap Bag', 'Chanel',
 'Corner of the bag is scuffed and the chain strap has lost some gold plating.',
 'Prefer WhatsApp updates if possible. No rush, within 2 weeks is fine.',
 'uploads/request_test1.jpg', NULL, 'Pending', NOW() - INTERVAL 10 MINUTE),

-- #2 Accepted — Michael -> Sarah (clothing), accepted, work not started
(2, 2, 'Navy Blazer', 'Zara',
 'Sleeves need to be shortened by about 2cm and the top button is loose.',
 'Item can be picked up/dropped off after 6pm on weekdays only.',
 'uploads/request_test2.jpg', 45.00, 'Accepted', NOW() - INTERVAL 2 DAY),

-- #3 In Progress — Siti -> Nur Aisyah (shoe), currently being repaired
(3, 5, 'Suede Chelsea Boots', 'Clarks',
 'Sole is separating from the upper on both boots, and there is a small tear near the left ankle.',
 NULL,
 'uploads/request_test3.jpg', 85.00, 'In Progress', NOW() - INTERVAL 4 DAY),

-- #4 Ready for Collection — Emily -> Grace (doll), finished, awaiting pickup
(1, 4, 'Vintage Porcelain Doll', NULL,
 'Cracked cheek and missing an eye. Family heirloom, handle with extra care.',
 'Customer requested photos before final collection.',
 'uploads/request_test4.jpg', 60.00, 'Ready for Collection', NOW() - INTERVAL 6 DAY),

-- #5 Completed — Michael -> Jason (book), eligible for review.php
(2, 3, 'First Edition Hardcover', NULL,
 'Spine is cracked and several pages are loose.',
 NULL,
 'uploads/request_test5.jpg', 70.00, 'Completed', NOW() - INTERVAL 12 DAY),

-- #6 Cancelled — Siti -> Daniel (leather), expert declined
(3, 6, 'Leather Card Holder', 'Coach',
 'Stitching has come undone along one edge.',
 'Customer cancelled after receiving a quote elsewhere.',
 'uploads/request_test6.jpg', NULL, 'Cancelled', NOW() - INTERVAL 1 DAY);

-- ============================================================
-- Conversations
-- ============================================================
-- One for each of these requests, and one where Emily asks about a service. They begin with
-- the request itself, and what happened to it since is in there too. The cards of these
-- messages take their words and amounts from the request and its quotation.

SET @bag       = 1;   -- the first requests above
SET @novel     = 2;
SET @boots     = 3;
SET @teddy     = 4;
SET @dress     = 5;
SET @flapbag   = (SELECT MAX(request_id) FROM repair_requests WHERE item_name = 'Chanel Flap Bag');
SET @blazer    = (SELECT MAX(request_id) FROM repair_requests WHERE item_name = 'Navy Blazer');
SET @chelsea   = (SELECT MAX(request_id) FROM repair_requests WHERE item_name = 'Suede Chelsea Boots');
SET @doll      = (SELECT MAX(request_id) FROM repair_requests WHERE item_name = 'Vintage Porcelain Doll');
SET @hardcover = (SELECT MAX(request_id) FROM repair_requests WHERE item_name = 'First Edition Hardcover');
SET @holder    = (SELECT MAX(request_id) FROM repair_requests WHERE item_name = 'Leather Card Holder');

INSERT INTO conversations (customer_id, expert_id, request_id, created_at)
SELECT rq.customer_id, s.expert_id, rq.request_id, rq.request_date
FROM repair_requests rq
INNER JOIN services s ON s.service_id = rq.service_id
WHERE rq.request_id IN (@bag, @novel, @boots, @teddy, @dress, @flapbag, @blazer, @chelsea, @doll, @hardcover, @holder)
ORDER BY rq.request_id;

INSERT INTO messages (conversation_id, sender_type, sender_id, message_type, is_read, sent_at, request_id)
SELECT conversation_id, 'customer', customer_id, 'request', TRUE, created_at, request_id
FROM conversations
ORDER BY conversation_id;

-- What people wrote, and the steps of the experts: who, in which conversation, when, what
INSERT INTO messages (conversation_id, sender_type, sender_id, message_type, message_text, is_read, sent_at, request_id)
SELECT c.conversation_id, line.sender_type, IF(line.sender_type = 'expert', c.expert_id, c.customer_id),
    line.message_type, line.message_text, line.is_read, line.sent_at, IF(line.message_type = 'text', NULL, c.request_id)
FROM (
    SELECT 1 AS place, @bag AS request_id, 'expert' AS sender_type, 'started' AS message_type, NULL AS message_text, 1 AS is_read, NOW() - INTERVAL 38 DAY AS sent_at
    UNION ALL SELECT  2, @bag, 'customer', 'text', 'Hi Alex, just checking in on my bag repair — any update?', 1, NOW() - INTERVAL 36 DAY
    UNION ALL SELECT  3, @bag, 'expert',   'text', 'The handle is done. The leather should be ready by Friday.', 1, NOW() - INTERVAL 36 DAY + INTERVAL 20 MINUTE
    UNION ALL SELECT  4, @bag, 'expert',   'ready',     NULL, 1, NOW() - INTERVAL 34 DAY
    UNION ALL SELECT  5, @bag, 'expert',   'completed', NULL, 1, NOW() - INTERVAL 32 DAY

    UNION ALL SELECT  6, @novel, 'customer', 'text', 'Two pages at the end are loose as well. Is that a problem?', 1, NOW() - INTERVAL 29 DAY
    UNION ALL SELECT  7, @novel, 'expert',   'text', 'Not at all, I’ll sew them back in with the others.', 1, NOW() - INTERVAL 29 DAY + INTERVAL 1 HOUR
    UNION ALL SELECT  8, @novel, 'expert',   'completed', NULL, 1, NOW() - INTERVAL 25 DAY

    UNION ALL SELECT  9, @boots, 'customer', 'text', 'What sizing do you need for the sole replacement?', 1, NOW() - INTERVAL 7 DAY
    UNION ALL SELECT 10, @boots, 'expert',   'text', 'The number inside the boots is enough. Happy to help with sizing!', 0, NOW() - INTERVAL 7 DAY + INTERVAL 25 MINUTE

    UNION ALL SELECT 11, @teddy, 'customer', 'text', 'Can you replace the eye and fix his arm?', 1, NOW() - INTERVAL 40 MINUTE
    UNION ALL SELECT 12, @teddy, 'expert',   'text', 'I can replace the eye and restitch the arm.', 1, NOW() - INTERVAL 35 MINUTE

    UNION ALL SELECT 13, @blazer, 'customer', 'text', 'Hi, just to confirm — can the sleeves be shortened without affecting the shoulder fit?', 1, NOW() - INTERVAL 2 DAY + INTERVAL 5 MINUTE
    UNION ALL SELECT 14, @blazer, 'expert',   'text', 'Yes. I shorten them at the cuffs, so the shoulders stay as they are.', 0, NOW() - INTERVAL 2 DAY + INTERVAL 30 MINUTE

    UNION ALL SELECT 15, @chelsea, 'expert', 'started', NULL, 0, NOW() - INTERVAL 3 DAY

    UNION ALL SELECT 16, @doll, 'expert', 'started', NULL, 1, NOW() - INTERVAL 5 DAY
    UNION ALL SELECT 17, @doll, 'expert', 'text', 'Your doll is ready! I’ve repaired the crack on her cheek.', 0, NOW() - INTERVAL 1 DAY
    UNION ALL SELECT 18, @doll, 'expert', 'ready', NULL, 0, NOW() - INTERVAL 1 DAY

    UNION ALL SELECT 19, @hardcover, 'expert', 'started',   NULL, 1, NOW() - INTERVAL 11 DAY
    UNION ALL SELECT 20, @hardcover, 'expert', 'ready',     NULL, 1, NOW() - INTERVAL 9 DAY
    UNION ALL SELECT 21, @hardcover, 'expert', 'completed', NULL, 1, NOW() - INTERVAL 7 DAY

    UNION ALL SELECT 22, @holder, 'expert', 'cancelled', NULL, 0, NOW() - INTERVAL 20 HOUR
) line
INNER JOIN conversations c ON c.request_id = line.request_id
ORDER BY line.place;

-- Grace's quotation for the teddy bear, sent when this file is imported
INSERT INTO messages (conversation_id, sender_type, sender_id, message_type, sent_at, request_id, quotation_id)
SELECT c.conversation_id, 'expert', c.expert_id, 'quotation', q.sent_at, q.request_id, q.quotation_id
FROM quotations q
INNER JOIN conversations c ON c.request_id = q.request_id;

-- Emily asks Sarah about the wedding dress alteration. That is no request.
INSERT INTO conversations (customer_id, expert_id, service_id, created_at) VALUES (1, 2, 2, NOW() - INTERVAL 3 DAY);
SET @enquiry = LAST_INSERT_ID();
INSERT INTO messages (conversation_id, sender_type, sender_id, message_text, is_read, sent_at) VALUES
(@enquiry, 'customer', 1, 'Can you shorten a lace hem?', 1, NOW() - INTERVAL 3 DAY),
(@enquiry, 'expert',   2, 'Yes, I can. Could you send a close-up of the hem?', 1, NOW() - INTERVAL 3 DAY + INTERVAL 15 MINUTE);

-- The newest message puts its conversation at the top of the list
UPDATE conversations c
SET last_message_at = (SELECT MAX(sent_at) FROM messages m WHERE m.conversation_id = c.conversation_id);

-- ============================================================
-- An expert waiting for approval
-- ============================================================
-- Signed up but not reviewed yet: hidden from customers until an admin
-- approves her in admin/experts.php. Login: farah@mendly.com / ChangeMe!2026
INSERT INTO experts
(full_name, email, password, phone, state, city, business_name, experience,
 description, bio, years_experience, completed_repairs, response_rate, average_response_time,
 verified, approval_status, first_login_done)
VALUES
('Farah Aziz', 'farah@mendly.com', '$2y$10$T4YhVavDUHqgFEcv7Uy/AeclkNLlAHVVOv.pr2hPq9Cw4zVdvagma', '0123456795', 'Melaka', 'Melaka City',
 'Farah Batik & Songket Care', '3-5', 'Hand-repair of batik, songket and other heritage fabrics.',
 'Hand-repair of batik, songket and other heritage fabrics.', 4, 0, 0, NULL,
 FALSE, 'pending', TRUE);
SET @farah = LAST_INSERT_ID();

INSERT INTO services (expert_id, category_id, title, description, starting_price, estimated_duration) VALUES
(@farah, 2, 'Songket & Batik Repair', 'Re-weaving loose songket threads and patching faded batik.', 75, '7-10 Days');

-- ============================================================
-- Admin account for admin/inquiries.php
-- ============================================================
-- Username: admin   Password: ChangeMe!2026 (change before deploying)
INSERT INTO admins (username, password) VALUES
('admin', '$2y$10$T4YhVavDUHqgFEcv7Uy/AeclkNLlAHVVOv.pr2hPq9Cw4zVdvagma');

-- A few sample inquiries so the admin page isn't empty on first run.
INSERT INTO inquiries (full_name, email, user_type, subject_type, message, status) VALUES
('Emily Tan', 'emily@gmail.com', 'Customer', 'Question',   'Do experts offer pickup for bulky items like curtains?', 'Pending'),
('Alex Tan',  'alex@mendly.com', 'Expert',   'Suggestion', 'It would help to upload more than one photo per service listing.', 'In Progress'),
('Jamie Ooi', 'jamie@example.com', 'Guest',  'Complaint',  'The reset link expired before I could use it.', 'Resolved');
