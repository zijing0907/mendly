# Mendly: repair, don't replace

[![CI](https://github.com/zijing0907/mendly/actions/workflows/ci.yml/badge.svg)](https://github.com/zijing0907/mendly/actions/workflows/ci.yml)
![PHP](https://img.shields.io/badge/PHP-8.1%2B-777BB4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-8%20%2F%20MariaDB-4479A1?logo=mysql&logoColor=white)
![License: All rights reserved](https://img.shields.io/badge/license-all%20rights%20reserved-lightgrey)

A marketplace where people in Malaysia find local artisans to repair the things they love: bags, clothes, shoes,
books and toys.

![Home page of Mendly](docs/screenshots/home.jpg)

**Contents:** [Overview](#overview) · [Preview](#preview) · [Problem and goals](#problem-and-goals) ·
[Key features](#key-features) · [User journey](#user-journey) · [Tech stack](#tech-stack) ·
[Architecture](#architecture) · [Database](#database) · [Challenges and solutions](#challenges-and-solutions) ·
[Security and privacy](#security-and-privacy) · [Getting started](#getting-started) ·
[Project structure](#project-structure) · [Future improvements](#future-improvements) · [License](#license-and-credits)

## Overview

Mendly takes a repair from the first question to the finished item. A customer finds a service, sends photos of what
is broken and gets a quote. The repair starts only after the customer accepts it. Both sides chat in one place, and
the customer can write a review at the end.

| Who | What they use Mendly for |
| --- | --- |
| **Customers** | Find somebody who can repair an item, agree on a price and follow the repair |
| **Repair experts** | Show their services, answer requests, write quotes and build a reputation |
| **Admins** | Approve new experts, answer inquiries and deal with reported reviews |

It is written in plain PHP, MySQL, JavaScript and CSS, without a framework and without a build step.

## Preview

| Find a service | See what it includes |
| --- | --- |
| ![List of repair services with filters](docs/screenshots/browse.jpg) | ![Page of one repair service](docs/screenshots/service.jpg) |

| Follow every repair | Chat, with the quote in it |
| --- | --- |
| ![A customer's repair requests](docs/screenshots/my-requests.jpg) | ![Conversation with a repair quote](docs/screenshots/messages.jpg) |

| The expert's requests | The admin's applications |
| --- | --- |
| ![An expert's repair requests](docs/screenshots/expert-requests.jpg) | ![An application that an admin decides about](docs/screenshots/admin.jpg) |

**On a phone**

| Home | Services | My requests | Messages |
| --- | --- | --- | --- |
| <img src="docs/screenshots/m-home.jpg" alt="Home page on a phone" width="200"> | <img src="docs/screenshots/m-browse.jpg" alt="Repair services on a phone" width="200"> | <img src="docs/screenshots/m-requests.jpg" alt="My requests on a phone" width="200"> | <img src="docs/screenshots/m-messages.jpg" alt="A conversation on a phone" width="200"> |

## Problem and goals

Many things are thrown away although somebody could repair them. Small repair businesses are hard to find online,
their prices are often unclear, and details get lost between calls and chat apps.

Mendly wants to:

- make local repair experts easy to find, by category, place, price and rating
- give a clear price before any work starts
- keep photos, quotes, messages and collection of one repair together
- show only experts that an admin has approved
- work equally well on a phone and on a computer

## Key features

**Customers**

- Search and filter services, and save services and experts
- Request a repair with up to 5 photos, a preferred date and a way to hand the item over
- Accept a quote, or decline it with a reason and wait for a new one
- Choose pick-up or courier when the repair is ready
- Review a finished repair with stars, tags and photos

**Repair experts**

- Dashboard with what needs an answer first
- Create, edit, hide and delete services with up to 6 photos each, and pause new requests
- Write a quote in parts. Mendly adds them up, and the draft saves itself
- Move a repair forward step by step. The customer gets a message each time
- Public profile with reviews, and replies to them

**Admins**

- Approve or reject new experts, or ask them for more details
- Answer and resolve inquiries from the contact form
- Keep or hide a reported review, or only one of its photos

**Everyone**

- Messages with photos and videos, unread counts and saved drafts
- **Ask Mendly**, a helper that suggests matching services. It uses AI when a free Gemini key is set, and a built-in
  search when not
- Mendly never takes money. Customers and experts arrange the payment with each other

## User journey

```mermaid
flowchart TD
    subgraph S1["1. The expert joins"]
        direction LR
        X([Signs up]) --> Y[Adds a service] --> Z{Admin approves?}
        Z -- Needs details --> W[Sends more details] --> Z
    end
    subgraph S2["2. Both agree on the repair"]
        direction LR
        A([Customer finds the service]) --> B[Sends a request with photos] --> Q[Expert writes a quote] --> D{Customer accepts?}
        D -- No, with a reason --> Q
    end
    subgraph S3["3. The repair"]
        direction LR
        R[In progress] --> T[Ready for collection] --> P[Pick-up or courier] --> F[Completed] --> V([Customer writes a review])
    end
    S1 -- Yes --> S2
    S2 -- Yes --> S3
```

The customer and the expert can chat at every step. A customer can cancel until a quote is accepted.

## Tech stack

| Technology | What it is used for |
| --- | --- |
| ![HTML5](https://img.shields.io/badge/HTML5-E34F26?logo=html5&logoColor=white) | Pages that also make sense to screen readers |
| ![CSS](https://img.shields.io/badge/CSS-663399?logo=css&logoColor=white) | Own design system with custom properties, Grid and Flexbox |
| ![JavaScript](https://img.shields.io/badge/JavaScript-F7DF1E?logo=javascript&logoColor=black) | Chat, live search and form checks, with `fetch()` and no libraries |
| ![PHP](https://img.shields.io/badge/PHP%208-777BB4?logo=php&logoColor=white) | Pages, rules, logins and the JSON endpoints |
| ![MySQL](https://img.shields.io/badge/MySQL%208-4479A1?logo=mysql&logoColor=white) ![MariaDB](https://img.shields.io/badge/MariaDB-003545?logo=mariadb&logoColor=white) | All data, with foreign keys and transactions |
| ![Apache](https://img.shields.io/badge/Apache-D22128?logo=apache&logoColor=white) | Web server. Its `.htaccess` rules keep private files private |
| ![Google Gemini](https://img.shields.io/badge/Google%20Gemini-8E75B2?logo=googlegemini&logoColor=white) | Optional: answers of Ask Mendly and a safety check for photos |
| ![Lucide](https://img.shields.io/badge/Lucide-F56565?logo=lucide&logoColor=white) | Icons |

## Architecture

```mermaid
flowchart LR
    U["Browser<br>HTML, CSS, JavaScript"]
    subgraph PHP["Apache and PHP"]
        PG["pages/ and admin/<br>show a page"]
        AC["actions/<br>save a form, then redirect"]
        AP["api/<br>answer fetch() with JSON or a file"]
        IN["includes/<br>login, CSRF check, rules, database"]
    end
    DB[("MySQL<br>34 tables")]
    UP[("uploads/<br>photos and videos")]
    AI["Gemini API<br>optional"]
    ML["Email server<br>optional"]
    U --> PG & AC & AP
    PG & AC & AP --> IN
    IN --> DB
    IN --> UP
    IN -.-> AI
    IN -.-> ML
```

- Every request first passes the same checks: session, role and, for each POST, the CSRF token.
- The rules of a repair are in one file, `includes/lifecycle.php`. Pages and endpoints can't change a request on
  their own.
- The sign-up and login forms also work without JavaScript. JavaScript makes them faster and friendlier.

## Database

The main tables, simplified. There are 34 in all.

```mermaid
erDiagram
    CUSTOMERS ||--o{ REPAIR_REQUESTS : sends
    EXPERTS ||--o{ SERVICES : offers
    CATEGORIES ||--o{ SERVICES : groups
    SERVICES ||--o{ REPAIR_REQUESTS : receives
    REPAIR_REQUESTS ||--o{ QUOTATIONS : "is quoted in"
    QUOTATIONS ||--o{ QUOTATION_ITEMS : "is made of"
    REPAIR_REQUESTS ||--o{ COLLECTION_PREFERENCES : "is collected by"
    REPAIR_REQUESTS ||--o| REVIEWS : "is rated in"
    REPAIR_REQUESTS |o--o| CONVERSATIONS : "is discussed in"
    CUSTOMERS ||--o{ CONVERSATIONS : "takes part in"
    EXPERTS ||--o{ CONVERSATIONS : "takes part in"
    CONVERSATIONS ||--o{ MESSAGES : contains
```

The other tables are for photos, saved services and experts, logins, reset links, inquiries and the decisions of
admins. Everything is in [`database/mendly-schema.sql`](database/mendly-schema.sql).

## Challenges and solutions

| Challenge | Solution | Trade-off |
| --- | --- | --- |
| **Two people act at the same moment.** A customer accepts a quote while the expert sends a new one. | The request is locked in a transaction, and only the newest quote can be answered. The second person is told what changed. | Somebody sometimes has to look again and repeat a click. |
| **The same message arrives twice** after a double click or a bad connection. | Each message has its own key, and the database accepts a key only once. | One more column and index. |
| **Chat that feels live** on simple PHP hosting. | The browser asks for news every 4 seconds, only while the page is visible, and less often when the connection fails. | A message can take a few seconds. WebSockets would be faster but need a server that runs all the time. |
| **Private photos.** An address of a photo can be copied and shared. | Photos of repairs have no public address. PHP checks each time who is asking before it sends the file. | Slower than a plain file. The browser keeps a copy and only asks if it is still allowed. |
| **The AI service can be down** or over its free limit. | Ask Mendly then answers from a built-in search. | Photos are accepted without a safety check during that time, so that uploads don't stop. |
| **Old problems in the first version:** a debug file logged everybody in, uploads could run code, and messages could contain scripts. | Each was fixed at its source: real logins, uploads that are checked and renamed, and messages that are always shown as text. | Large parts had to be written again. |
| **A slow home page** with about 25 MB of images. | Smaller sizes for each screen and better formats, now less than 1 MB. | Photos have to be prepared before they are added. |

## Security and privacy

**Authentication**

- Passwords are stored as bcrypt hashes. New ones are checked for common words and patterns.
- After 5 wrong passwords, the login for that email pauses for 15 minutes.
- A new password ends all other logins. Reset links work once, for 30 minutes, and only their hash is stored.
- The login and reset pages don't tell whether an email has an account.

**Authorization**

- Each page and endpoint checks the role, and each change is limited to the owner's own data.
- Customers only see experts that an admin has approved. Experts can't write to customers who never contacted them.

**Data protection**

- All input goes to the database through prepared statements, and all output is escaped.
- CSRF tokens, a strict Content Security Policy and protected cookies guard forms and logins.
- Uploads are checked by their content, renamed, and can never run as a script.
- Emails and phone numbers of customers and experts are never public. Accounts can be deleted.
- Secrets are only in `.env`, which is never on GitHub.

## Getting started

You need PHP 8.1 or newer and MySQL 8 or MariaDB 10.4. [XAMPP](https://www.apachefriends.org) has both.

1. Put this folder into `htdocs/` of XAMPP, as `htdocs/mendly`.
2. Start **Apache** and **MySQL** in XAMPP.
3. In phpMyAdmin, import `database/mendly-schema.sql` and then `database/mendly-data.sql`.
   **The first file deletes an existing `mendly_db`.** Use it only for a new start on your own computer.
4. Copy `.env.example` to `.env`. Its values already fit XAMPP.
5. On macOS and Linux, let Apache save photos: `chmod 777 uploads`.
6. Open <http://localhost/mendly/>.

### Demo accounts

These work on your own computer, with the demo data. The password is always **`ChangeMe!2026`**.

| Role | Login | What to try |
| --- | --- | --- |
| Customer | `emily@gmail.com` | Open My requests and review the quote for the teddy bear |
| Expert | `alex@mendly.com` | Write a quote for the Chanel bag |
| New expert | `farah@mendly.com` | See what an expert sees before the approval |
| Admin | `admin` at `/admin/login.php` | Approve Farah, then find her service as a customer |

### Environment variables

| Name | Meaning |
| --- | --- |
| `APP_ENV` | `development` on your own computer, empty when the site is online |
| `APP_URL` | Address of the site when it is online, for links in emails and for https |
| `DB_HOST`, `DB_PORT`, `DB_USERNAME`, `DB_PASSWORD`, `DB_NAME` | The database |
| `MAIL_HOST` and the other `MAIL_…` | Email server. Without it, reset links are shown on the page in development |
| `GEMINI_API_KEY` | Optional, turns on the AI features |

[`.env.example`](.env.example) explains all of them.

<details>
<summary><b>Without XAMPP</b></summary>

```bash
mysql -u root -p < database/mendly-schema.sql
mysql -u root -p < database/mendly-data.sql
cp .env.example .env
php -S localhost:8000
```

Set `DB_PASSWORD` in `.env`, then open <http://localhost:8000>. With the MySQL of XAMPP on a Mac, also set
`DB_HOST=127.0.0.1`.

</details>

<details>
<summary><b>Putting it online</b></summary>

1. Use Apache with `.htaccess` turned on. Without it, private photos would be open to everybody.
2. Make an empty database and import **only** `database/mendly-init.sql`. It makes the tables and never deletes
   anything.
3. Make a `.env` on the server. Leave `APP_ENV` empty, and fill in `APP_URL`, the database and the email server.
4. Make the first admin with `php database/create-admin.php yourname`. Without a terminal on the server, add `--sql`
   on your own computer and paste the result into phpMyAdmin.
5. Keep the folder `uploads/` when you update the site. It holds the photos of your users.

</details>

<details>
<summary><b>Updating an older copy</b></summary>

Replace the files, then import what your database is missing, in this order. Accounts and requests stay.

| File in `database/` | Import it if |
| --- | --- |
| `mendly-update-state-city.sql` (only once) | accounts have one location instead of a state and a city |
| `mendly-update-request-details.sql` | repair requests have no preferred date |
| `mendly-update-quotations.sql` | there is no table `quotations` |
| `mendly-update-messages.sql` | there is no table `quotation_drafts` |
| `mendly-update-reviews.sql` | `reviews` has no column `before_photo` |
| `mendly-update-public-reviews.sql` | there is no table `review_replies` |
| `mendly-update-expert-favorites.sql` | there is no table `expert_favorites` |
| `mendly-update-expert-profiles.sql` | `experts` has no column `accepting_requests` |
| `mendly-update-expert-account.sql` | `experts` has no column `repairing_since` |
| `mendly-update-inquiries.sql` | there is no table `inquiry_replies` |
| `mendly-update-applications.sql` | there is no table `application_actions` |
| `mendly-update-moderation.sql` | there is no table `hidden_photos` |
| `mendly-update-customer-account.sql` | there is no table `customer_email_changes` |

</details>

## Project structure

```
mendly/
├── index.php     home page
├── pages/        the other pages: services, requests, messages, accounts
├── admin/        applications, inquiries and review reports
├── actions/      save a form, then send the visitor to the next page
├── api/          endpoints for fetch(), and private photos
├── includes/     shared code, never opened directly
├── assets/       CSS, JavaScript, images and fonts
├── database/     tables, demo data and updates
├── tests/        automatic checks
├── docs/         pictures of this page
└── uploads/      photos of users, never on GitHub
```

<details>
<summary><b>Important files in <code>includes/</code></b></summary>

| File | What it does |
| --- | --- |
| `helpers.php` | Session, security headers, roles and the CSRF check |
| `db.php` | Connection, prepared statements and transactions |
| `env.php` | Settings from `.env` |
| `lifecycle.php` | The steps of a repair, quotes and collection |
| `chat.php`, `messages.php` | Conversations and what the pages show of them |
| `photos.php`, `send-file.php` | Who may see a photo, and sending it |
| `passwords.php`, `login-guard.php`, `auth.php` | Password rules, login limits and staying logged in |
| `reviews.php`, `moderation.php`, `reports.php` | Reviews, reporting them and deciding about them |
| `ai.php`, `assistant.php` | The photo check and Ask Mendly |
| `mailer.php` | Sends emails over SMTP |

</details>

## Future improvements

- Integrate online payments through FPX, e-wallets and cards.
- Support Google and Apple sign-in.
- Enable real-time messaging through WebSockets or Server-Sent Events.
- Send email and push notifications for quotations, messages and repair updates.
- Support Bahasa Melayu and Chinese alongside English.
- Integrate courier booking and parcel tracking.
- Recommend nearby repair experts based on customer location.
- Extend AI-powered content moderation to uploaded videos.

## License and credits

Copyright © 2026 Zijing and the Mendly project team. **All rights reserved.** This code is public for portfolio viewing
only. Please don't copy or reuse it, also not as coursework. See [LICENSE](LICENSE).

Mendly began as a [group assignment](https://github.com/wanxi31/WAD_Asgmt) at Universiti Tunku Abdul Rahman (UTAR) in
2026. It was redesigned and improved afterwards with the help of [Claude Code](https://claude.com/claude-code), an AI
coding tool.

Icons: [Lucide](https://lucide.dev) ([ISC](docs/lucide-LICENSE.txt)), [Feather](https://feathericons.com) (MIT) and
[Simple Icons](https://simpleicons.org) (CC0). Fonts: [Besley](https://github.com/indestructible-type/Besley) and
[Public Sans](https://github.com/uswds/public-sans) (SIL Open Font License, in `assets/fonts/`).
