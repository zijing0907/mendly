-- For a database from before "location" became two columns, "state" and "city".
-- Import it once; every account stays. A new database doesn't need it, because
-- mendly-schema.sql already has the two columns.
SET NAMES utf8mb4;
USE mendly_db;

-- A second import stops here with an error and changes nothing
ALTER TABLE customers
    ADD state VARCHAR(50)  NOT NULL DEFAULT '' AFTER location,
    ADD city  VARCHAR(150) NOT NULL DEFAULT '' AFTER state;
ALTER TABLE experts
    ADD state VARCHAR(50)  NOT NULL DEFAULT '' AFTER location,
    ADD city  VARCHAR(150) NOT NULL DEFAULT '' AFTER state;

-- What the old text can end with, and which state that is
CREATE TEMPORARY TABLE endings (ending VARCHAR(50), state_name VARCHAR(50));
INSERT INTO endings VALUES
    ('Johor', 'Johor'), ('Kedah', 'Kedah'), ('Kelantan', 'Kelantan'), ('Melaka', 'Melaka'), ('Malacca', 'Melaka'),
    ('Negeri Sembilan', 'Negeri Sembilan'), ('Pahang', 'Pahang'), ('Penang', 'Penang'), ('Pulau Pinang', 'Penang'),
    ('Perak', 'Perak'), ('Perlis', 'Perlis'), ('Sabah', 'Sabah'), ('Sarawak', 'Sarawak'), ('Selangor', 'Selangor'),
    ('Terengganu', 'Terengganu'), ('Kuala Lumpur', 'Kuala Lumpur'), ('KL', 'Kuala Lumpur'), ('Labuan', 'Labuan'),
    ('Putrajaya', 'Putrajaya');

-- "Ipoh, Perak" is a city and a state, "Perak" is only a state. The old form asked
-- for "City, State or Country", so ", Malaysia" at the end is left out.
UPDATE customers SET location = REGEXP_REPLACE(location, ', *Malaysia *$', '');
UPDATE experts   SET location = REGEXP_REPLACE(location, ', *Malaysia *$', '');
UPDATE customers JOIN endings ON TRIM(SUBSTRING_INDEX(location, ',', -1)) = ending
SET state = state_name,
    city  = TRIM(LEFT(location, CHAR_LENGTH(location) - CHAR_LENGTH(SUBSTRING_INDEX(location, ',', -1)) - 1));
UPDATE experts JOIN endings ON TRIM(SUBSTRING_INDEX(location, ',', -1)) = ending
SET state = state_name,
    city  = TRIM(LEFT(location, CHAR_LENGTH(location) - CHAR_LENGTH(SUBSTRING_INDEX(location, ',', -1)) - 1));

-- Any other text is kept as the city. The site shows it as before, and the person
-- picks a state and city the next time they change something in My Account.
UPDATE customers SET city = location WHERE state = '';
UPDATE experts   SET city = location WHERE state = '';

-- The sample accounts had only a state. They get the city from mendly-data.sql.
UPDATE experts   SET city = 'Bangsar'       WHERE city = '' AND state = 'Kuala Lumpur' AND email = 'alex@mendly.com';
UPDATE experts   SET city = 'Petaling Jaya' WHERE city = '' AND state = 'Selangor'     AND email = 'sarah@mendly.com';
UPDATE experts   SET city = 'George Town'   WHERE city = '' AND state = 'Penang'       AND email = 'jason@mendly.com';
UPDATE experts   SET city = 'Johor Bahru'   WHERE city = '' AND state = 'Johor'        AND email = 'grace@mendly.com';
UPDATE experts   SET city = 'Batu Pahat'    WHERE city = '' AND state = 'Johor'        AND email = 'aisyah@mendly.com';
UPDATE experts   SET city = 'Cheras'        WHERE city = '' AND state = 'Kuala Lumpur' AND email = 'daniel@mendly.com';
UPDATE experts   SET city = 'Melaka City'   WHERE city = '' AND state = 'Melaka'       AND email = 'farah@mendly.com';
UPDATE customers SET city = 'Setapak'       WHERE city = '' AND state = 'Kuala Lumpur' AND email = 'emily@gmail.com';
UPDATE customers SET city = 'Bayan Lepas'   WHERE city = '' AND state = 'Penang'       AND email = 'michael@gmail.com';
UPDATE customers SET city = 'Muar'          WHERE city = '' AND state = 'Johor'        AND email = 'siti@gmail.com';

-- Everything has moved, so the old column can go
ALTER TABLE customers DROP location, ALTER state DROP DEFAULT, ALTER city DROP DEFAULT;
ALTER TABLE experts   DROP location, ALTER state DROP DEFAULT, ALTER city DROP DEFAULT;
