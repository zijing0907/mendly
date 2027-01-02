# Mendly — craft repair marketplace

[![CI](https://github.com/zijing0907/mendly/actions/workflows/ci.yml/badge.svg)](https://github.com/zijing0907/mendly/actions/workflows/ci.yml)
![PHP](https://img.shields.io/badge/PHP-8.1%2B-777BB4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-8%20%2F%20MariaDB-4479A1?logo=mysql&logoColor=white)
![License: All rights reserved](https://img.shields.io/badge/license-all%20rights%20reserved-lightgrey)

Mendly connects people who want to **repair rather than replace** their belongings with independent repair
artisans in Malaysia: tailors, cobblers, book binders, plushie "doctors" and leather workers. Customers browse
services, save services and experts, submit repair requests with photos, chat with the expert, and review the finished
job. Experts list services and move each request through a tracked workflow that sends automatic chat updates
to the customer.

Built with **PHP, MySQL, HTML, CSS and JavaScript** and no build step. Routing, auth, validation, the messages
and the responsive layout are hand-written. External libraries are welcome where they clearly help, once their
licence, their size and the site's Content-Security-Policy have been checked.

![Home page](docs/screenshots/home.jpg)

## Features

**Customers**
- Browse and search services with filters for category, location, price and rating, plus sorting and pagination
- Service detail pages with a photo gallery, expert profile and reviews
- Saved services and experts, removed in place with `fetch()` and an Undo
- Request a repair with up to 5 photos, a preferred date and a way to hand the item over; cancel until a quote is
  accepted
- **My requests:** tabs, search and sorting, with what needs an answer first. Each card opens to show how far the
  repair is, from Submitted, Quoted, Accepted, In progress and Ready for collection to Completed
- **Quotes:** see every part of the repair and what it costs, then accept, or decline with a reason and wait for a
  new one. No repair starts before that
- **Collection:** when a repair is ready, ask to pick it up or have it sent by courier. The expert confirms it or
  suggests something else, and adds the tracking number of the courier
- **Reviews:** rate a finished repair with stars, tags, a few words and up to 3 photos, and change or delete that
  later. A photo of the request is shown with them, as "Before", only if the customer agrees
- **Messages:** ask about a service right beside it. Each question and each repair request has its own
  conversation with photos and videos, and the quotes and the collection are in it too. The list has a search and an
  unread count, drafts are kept, and what couldn't be sent can be sent again
- **My account:** the details and photo on one card, the login beside it. A new email counts once the link sent to it is
  opened. The account can be deleted as soon as no repair is open; experts keep their records, without the name

**Repair experts**
- Self-registration with a business profile; first login goes straight to creating a listing
- **Admin approval:** new experts can set up services straight away, but customers only see them once an
  admin approves the account. Until then they see a "being reviewed" banner, what the admin still needs (they
  answer with words and photos), or the reason if rejected.
- **My Services** dashboard: create, edit, deactivate and delete listings, with up to 6 photos each
- Manage incoming requests and open every photo the customer sent. Write a quote in parts beside the conversation,
  with the time the repair takes; its draft saves itself. Send a new one if the customer declines it
- Move an accepted request on, step by step; the customer gets an automatic chat message each time
- Public reviews page; a new review also shows up in the conversation about the repair
- **My account:** the public profile, with a live preview of what customers see, and apart from it the private email,
  phone number and password. A new email counts once the link sent to it is opened. An expert can delete the account
  as soon as nothing is open; customers keep their requests, quotes, chats and reviews, without the expert's name

**Everyone / admin**
- Mendly takes no money: customers and experts arrange payment and courier fees with each other in the chat
- Registration and login for two account types, with **Remember me** (stays signed in for 30 days)
- Profile editing with photo upload, password change, account deletion
- Password reset by email over SMTP, or an on-screen link in demo mode when no mail server is configured
- Contact form, with a workbench for its inquiries (`/admin`): the longest waiting one comes first, and admins
  search, reply by email, resolve, undo and reopen. Without an email server they reply from their own email app
- Admin area: besides inquiries a workbench for **expert applications** with their photos, services and prices.
  Admins approve, ask for details, or reject with a reason, and can undo a decision for 10 minutes. Who did what is
  kept, and the expert is emailed when email is configured
- **Review reports:** customers and experts report a review, or only one photo of it. Admins keep it, hide the photo
  (the review and its stars stay) or hide the whole review, and can show both again. Nothing is ever deleted
- **Login protection:** after 5 wrong passwords, logging in to that account pauses for 15 minutes
- **Sign-up in steps:** two for customers, three for repair experts, who also introduce their business and can add
  a photo. Stitched circles show how far you are, a step opens when the one before it is right, and going back
  loses nothing, not even with the browser's own buttons. An email that already has an account is said right after
  the first step. If the server refuses something later, the form opens at that step again. It is one form, sent
  once at the end, so it also works without JavaScript.
- **Forms that check themselves:** the button stays grey until every needed field is right, and each field shows
  a green tick or what is wrong with it once you leave it. The server still checks what it receives.
- **Names and phone numbers:** "Muthu A/L Raman" is a name and "123" isn't. A Malaysian number can be typed in any
  way ("+60 12-345 6789") and is saved as plain digits. A wrong one gets a message that says what to change:
  "012 numbers have 10 digits. Yours has 8." On the sign-up pages the +60 stands in the field already, and it
  doesn't matter whether somebody types or pastes it again.
- **New passwords:** while you type, a list ticks off what a password needs, a meter goes from Weak to Strong, and
  one line says what to change: "Please add 4 more characters." An eye shows what you typed. Password managers
  and pasting work.
- **State, then city or area:** type a few letters ("ipo" finds Ipoh) or open the whole list. The second one only
  offers places in the chosen state. All 13 states and 3 federal territories of Malaysia are there, and the server
  checks that the two belong together.
- A short page that says in plain words what the terms are and what Mendly stores
- Fully responsive layout using only CSS media queries, with a slide-out drawer on mobile

**AI features (optional, free with a Gemini API key)**
- **Ask Mendly** helper in the site's header: describe what's broken and it recommends matching services from the
  live catalogue, with links, and explains how requests, prices and pickup work. Without a key, or when the
  free quota runs out, it answers from a built-in keyword search and FAQ, so it always works.
- **Photo safety check**: every uploaded photo (profile pictures, service photos, repair-request photos, chat and
  review images) is checked for gore, violence and sexual content before it's saved, using Gemini's image
  understanding with a JSON schema for the verdict

| Browse & filter | Meet the experts |
| --- | --- |
| ![Browse services](docs/screenshots/browse-services.jpg) | ![Experts](docs/screenshots/experts.jpg) |

| Chat with an expert | Expert dashboard |
| --- | --- |
| ![Chat widget](docs/screenshots/chat.jpg) | ![My Services](docs/screenshots/expert-services.jpg) |

| Mobile menu | Ask Mendly helper |
| --- | --- |
| <img src="docs/screenshots/mobile-menu.jpg" alt="Mobile menu" width="220"> | <img src="docs/screenshots/assistant-mobile.jpg" alt="Ask Mendly helper" width="220"> |

## Tech stack

| Layer | Technology |
| --- | --- |
| Front end | HTML5, CSS3 (custom properties, Grid/Flexbox, media queries), JavaScript (`fetch`, DOM APIs), Lucide icons |
| Back end | PHP 8 (procedural, `mysqli` prepared statements, sessions) |
| Database | MySQL 8 / MariaDB, 28 tables with foreign keys and cascades |
| AI | Google Gemini API over plain REST (cURL): system instructions, image input, JSON-schema output |
| Tooling | GitHub Actions CI: PHP lint on 8.1–8.3 plus an end-to-end smoke test against a real MySQL |

## Security notes

- **SQL injection:** every query that takes user input uses `mysqli` prepared statements, including the
  dynamic filter query on Browse Services.
- **Passwords:** stored with `password_hash()` (bcrypt) and checked with `password_verify()`. New ones need at
  least 8 characters, and there is no rule about capitals, numbers or symbols, as [NIST SP
  800-63B-4](https://pages.nist.gov/800-63-4/sp800-63b.html) says, the US government's advice from 2025. (It
  asks for 15 characters where a password is all that a login asks for. Mendly stays with the 8 that people
  know.) A password is refused when little is left of it without common passwords, patterns like `12345` and
  your own name or email, or when it is a single common word like `orange12`, and the message says what is
  wrong. The page and the server use the same rule. Older, shorter passwords still log in. Not done: comparing
  with lists of leaked passwords, and making characters that can be stored in two ways equal (Unicode
  normalisation).
- **Login sessions:** the session ID is regenerated on login, and each session remembers which password it was
  opened with. A new password logs out every other browser at once, so someone who got in can't stay in.
- **Brute-force protection:** every login, admin login and password-reset request is recorded. Five wrong
  passwords for one email (or 25 from one IP) in 15 minutes pause that email (or IP) for 15 minutes, using
  a sliding window. It's checked *before* the password, and a successful login clears the user's earlier
  mistakes. An email without an account gets the same answer and takes just as long, so the login page doesn't
  reveal who is registered. (The sign-up page does have to say when an email is already taken. One IP can only ask
  that 30 times in 15 minutes.)
- **Fake experts:** expert accounts start as pending. Every customer-facing query (browse, details, the
  experts page, requests, the AI helper) only includes approved experts.
- **XSS:** server output goes through `htmlspecialchars()`. JavaScript puts messages into the page as text, never
  as HTML.
- **Browser protection:** a Content Security Policy only lets the site's own script files run, so code that
  somebody managed to plant in a page would do nothing. Other sites can't show Mendly inside a frame. The login
  cookie is hidden from JavaScript, isn't sent with POST requests from other sites and, on an HTTPS site, never
  travels unencrypted.
- **File uploads:** the type is detected from the file's bytes, not its name. Files are stored under random
  names with an extension the server picks, and `uploads/.htaccess` refuses to serve scripts.
- **Photos of repairs and reviews:** pages only know the name of a photo. `api/photo.php` looks up who may see it at that
  moment: everybody for a public review, otherwise only the people of the repair, and admins. A photo that an admin
  hides also gets a new file name, so its old address leads nowhere. Apache doesn't serve these folders at all
  (`uploads/.htaccess`). On another server, block all of `uploads/` except `uploads/services/`.
- **Access control:** every page and endpoint checks the role, and every write is scoped to the owner
  (`WHERE ... AND expert_id = ?`), so changing an ID in a request can't touch someone else's data. Customers
  can ask about any service of an approved expert, experts can only answer. A photo in a conversation has no public
  address: only the two people in it get the file.
- **Quotations:** `includes/lifecycle.php` has the only code that changes a request, and it knows who may take which
  step. The server adds up the parts. A request is locked while it changes, only the last quotation can be
  answered, and a message sent twice is saved once, so two clicks or two open tabs can't do any harm.
- **CSRF:** every form and `fetch()` call carries a per-session secret token. One check in `helpers.php`,
  which every PHP file loads first, rejects any POST without it, so new forms are protected automatically.
- **Remember me:** the cookie holds a random selector and validator, and only a SHA-256 hash of the validator
  is stored. Tokens are single-use (replaced on every visit) and are revoked on logout, password change or
  reset, and account deletion.
- **Password reset:** one-time links that expire after 30 minutes. As soon as the password changes, all older
  links stop working too. The response is the same whether or not the email has an account, and when real
  emails are turned on it's sent before the account is looked up, so the waiting time gives nothing away.
- **AI:** visitors' messages are passed to the model as conversation, never as instructions, and replies are
  shown as plain text. The widget turns only `[name](service:ID)` into links, so a reply can't inject HTML.
  The API key is sent in a header, never in a URL. Each visitor gets 20 questions an hour and the site has a
  daily cap (`AI_DAILY_LIMIT`), so a public demo can't use up the free quota.
- **Config:** database and mail credentials come from environment variables or a git-ignored `.env`,
  which `.htaccess` stops Apache from serving.

## Getting started

### Option A: XAMPP (Windows / macOS)

1. Copy this folder into `htdocs/` (for example `htdocs/mendly`).
2. Start **Apache** and **MySQL** in the XAMPP control panel.
3. Open phpMyAdmin → **Import** → run `database/mendly-schema.sql`, then `database/mendly-data.sql`.
4. **macOS / Linux only:** let Apache save uploaded photos with `chmod 777 uploads`. On these systems Apache
   runs as a different user from you.
5. Visit <http://localhost/mendly/>.

> **Updating an older copy?** Replace the files, then import what its database is missing instead of step 3. Every
> account and request stays.
>
> - `mendly-update-state-city.sql`, once, if accounts have one location instead of a state and a city
> - `mendly-update-request-details.sql`, if repair requests have no preferred date and no handover yet
> - `mendly-update-quotations.sql`, if there is no table `quotations` yet
> - `mendly-update-messages.sql`, after that one, if there is no table `quotation_drafts` yet
> - `mendly-update-reviews.sql`, after that one, if the table `reviews` has no column `before_photo` yet
> - `mendly-update-expert-account.sql`, if the table `experts` has no column `repairing_since` yet
> - `mendly-update-inquiries.sql`, if there is no table `inquiry_replies` yet
> - `mendly-update-applications.sql`, if there is no table `application_actions` yet
> - `mendly-update-moderation.sql`, if there is no table `hidden_photos` yet
> - `mendly-update-customer-account.sql`, if there is no table `customer_email_changes` yet

The default settings match XAMPP (host `localhost`, port `3306`, user `root`, empty password). If yours
differ, copy `.env.example` to `.env` and edit it. The root `.htaccess` stops Apache from serving `.env`.

> Using the PHP built-in server with XAMPP's MySQL on a Mac? Set `DB_HOST=127.0.0.1` in `.env`, because
> `localhost` makes PHP look for a MySQL socket file in the wrong place.

### Option B: PHP built-in server

```bash
mysql -u root -p < database/mendly-schema.sql
mysql -u root -p < database/mendly-data.sql
cp .env.example .env        # then set DB_PASSWORD etc.
php -S localhost:8000
```

Then open <http://localhost:8000>. Requires PHP 8.1+ with the `mysqli` and `mbstring` extensions (XAMPP has both).

### Optional: send real password-reset emails

By default the site runs in **demo mode**: the reset link, and the link that confirms an expert's new email, are
shown on screen. That's fine on your own computer, but don't put the site online like that. To send real emails,
fill in the `MAIL_*` settings in `.env`. With Gmail:

1. Turn on 2-Step Verification for the Google account.
2. Create an **App Password** at <https://myaccount.google.com/apppasswords>.
3. In `.env`, set `MAIL_HOST=smtp.gmail.com`, `MAIL_USERNAME` and `MAIL_FROM` to the Gmail address, and
   `MAIL_PASSWORD` to the 16-character app password with no spaces.
4. When the site is online, also set `APP_URL` (e.g. `https://mendly.example.com`) so links in emails
   point to the right address.

The SMTP client in `includes/mailer.php` is written from scratch: it handles STARTTLS and AUTH LOGIN with
no libraries.

### Optional: turn on the AI features (free)

1. Create a free API key at <https://aistudio.google.com/apikey> (sign in with a Google account).
2. Put it in `.env`: `GEMINI_API_KEY=your-key`.

That's it: the helper starts answering with AI and uploaded photos get checked. Leave the key out and both
features quietly switch off: the helper uses its built-in search, and photos are accepted. If Gemini is
down or over its limit, photos are also accepted (and the error is logged) rather than blocking all uploads.

On the free tier Google may use what's sent to improve its products, so use it with demo data, not real
customers. MP4 videos aren't checked, because they're too large to send inline.

### Demo accounts

All seed accounts use the password **`ChangeMe!2026`**.

| Role | Login |
| --- | --- |
| Customer | `emily@gmail.com` (has requests, reviews and chats) |
| Expert | `sarah@mendly.com` (3 services) or `alex@mendly.com` |
| Expert waiting for approval | `farah@mendly.com` (approve or reject her at `/admin/experts.php`) |
| Admin | username `admin` at `/admin/login.php` |

### Running the tests

```bash
tests/smoke-test.sh http://localhost:8000
```

The script logs in as each role, loads every page, and fails on any PHP warning or error, unexpected status
code, broken access rule, missing CSRF or browser protection, broken expert approval, login, password or
location rule, broken quotation or review step, or broken link (477 checks). Run it against a freshly seeded
database. CI runs the same script on every push.

## Project structure

```
├── index.php        home page (the site's entry point)
├── pages/           every other page a visitor opens: browse, service details, login, profile, ...
├── actions/         form handlers: validate the POST, write to the database, redirect back
├── api/             JSON endpoints called with fetch(): chat, saved services, reviews, quotations, request status
├── includes/        shared code, never requested directly (blocked by .htaccess)
│   ├── db.php           connection, .env loading, shared database helpers
│   ├── helpers.php      session, security headers, url()/redirect(), escaping, role checks, CSRF check
│   ├── auth.php         login sessions and "Remember me" tokens
│   ├── passwords.php    rules and fields for new passwords, and how they are stored
│   ├── locations.php    the states and cities of Malaysia, and the two lists that offer them
│   ├── registration.php what the two sign-up pages share: fields and messages
│   ├── stepper.php      the circles above a form in steps
│   ├── login-guard.php  brute-force protection for logins and password resets
│   ├── mailer.php       minimal SMTP client for password-reset emails
│   ├── ai.php           Gemini API client, daily limits, photo safety check
│   ├── requests.php     repair requests: what the form offers, how it is checked and saved, dates and photos
│   ├── lifecycle.php    the way of a request: its stages, quotations and collection, and who may take which step
│   ├── chat.php         conversations, and messages that are saved only once
│   ├── messages.php     what the pages show of them: the list, a conversation, its quotes and arrangements
│   ├── reviews.php      reviews: who may write, change and delete them, their photos, and the ratings they give
│   ├── account.php      My account, what customers and experts share: photo, password, and a new email
│   ├── customer-account.php, expert-account.php  the rest of it: their details, and deleting the account
│   ├── inquiries.php    inquiries: finding them, replying to them, resolving them and taking that back
│   ├── applications.php  expert applications: finding them, deciding, asking for details and undoing
│   ├── moderation.php   reporting a review, or one photo of it
│   ├── reports.php      what admins decide about these reports: keeping, hiding, showing again and undoing
│   ├── photos.php       the photos of repairs and reviews: their names, who may see them, and hiding them
│   ├── send-file.php    sends a photo or video that has no public address
│   ├── own-application.php  what an expert sees of their own, and the details they send
│   ├── admin.php        what every admin page needs: who may see it, and how much waits
│   ├── uploads.php      deletes uploaded files that nothing needs any more
│   ├── assistant.php    "Ask Mendly" prompt, live catalogue, FAQ fallback
│   ├── conversation.php, quote-editor.php, request-card.php, request-dialogs.php, calendar.php, lightbox.php,
│   │   review-dialogs.php, review-body.php, rating-bars.php, my-account-expert.php, my-account-customer.php,
│   │   leave-sheet.php, report-photos.php, admin-nav.php, workbench-queue.php, ask-sheet.php
│   └── home-header.php, home-footer.php, nav-links.php, account-menu.php, auth-header.php, main.php,
│       assistant-widget.php
├── admin/           admin login, inquiries, expert applications, review reports
├── assets/          css/, js/, images/, fonts/
├── database/        schema, seed data and updates for older databases (blocked by .htaccess)
├── tests/           end-to-end smoke test
├── docs/            README screenshots, licence of the Lucide icons
└── uploads/         user uploads, git-ignored; scripts can't run here
```

Pages print a `<base href>` tag pointing at the project root, and `url()` builds server-side redirects, so
the app works both at `localhost/mendly/` (XAMPP) and at the web root (`php -S`) with no configuration.

## Data model

```mermaid
erDiagram
    customers ||--o{ repair_requests : submits
    customers ||--o{ favorites : saves
    experts ||--o{ services : offers
    categories ||--o{ services : groups
    services ||--o{ service_images : has
    services ||--o{ repair_requests : receives
    repair_requests ||--o{ request_images : has
    repair_requests ||--o{ quotations : "quoted in"
    quotations ||--o{ quotation_items : has
    repair_requests ||--o{ collection_preferences : "collected as in"
    repair_requests ||--o| quotation_drafts : "being quoted in"
    repair_requests |o--o| conversations : "talked about in"
    repair_requests ||--o| reviews : "reviewed by"
    reviews ||--o{ review_tags : has
    reviews ||--o{ review_media : has
    services |o--o{ conversations : "asked about in"
    customers ||--o{ conversations : ""
    experts ||--o{ conversations : ""
    conversations ||--o{ messages : contains
```

Also: `password_resets` (one-time reset tokens), `email_changes` and `customer_email_changes` (a new email that waits for its link), `remember_tokens` (Remember me), `ai_usage` (daily AI limits), `login_attempts` (login protection), `inquiries` (contact form), `inquiry_replies` and `inquiry_actions` (what admins answer and decide) and `admins`.

## Post-submission improvements

After the course ended I audited the codebase and fixed the problems that only show up when all the pages run
together. I used [Claude Code](https://claude.com/claude-code), an AI coding tool, for these improvements and for
the redesign of every page. The full list is in the
[commit history](https://github.com/zijing0907/mendly/commits/main). Highlights:

- **Fake login:** a leftover debug file logged *every* visitor in as a demo customer. It loaded because of how
  PHP resolves relative `include` paths.
- **Remote code execution:** the repair-request upload kept the user's file extension, so an image with PHP
  appended and named `.php` could be uploaded and run.
- **No admin auth:** the admin inbox, with every user's name and email, was public.
- **Stored XSS:** chat messages were inserted into the page as HTML.
- **Logins that never ended:** changing a password didn't log out anyone who was already in the account.
- **Open chat:** an expert could write to any customer, even before an admin had approved them.
- **Crashes:** four pages queried tables or columns that didn't exist. The chat only worked through the fake
  login, because it read a session key the real login never set.
- **Performance:** the home page went from ~25 MB of images to ~2.7 MB.
- **CRUD:** built the missing expert service-management page and request cancellation.

## Team & credits

Mendly was built as a four-person group assignment for **UECS2194 Web Application Development** at
Universiti Tunku Abdul Rahman (UTAR), 2026. The original team repository is
[wanxi31/WAD_Asgmt](https://github.com/wanxi31/WAD_Asgmt).

Icons are from [Feather Icons](https://feathericons.com) (MIT licence) and its successor
[Lucide](https://lucide.dev) ([ISC licence](docs/lucide-LICENSE.txt)), and the social media logos are from
[Simple Icons](https://simpleicons.org) (CC0). Headings are set in [Besley](https://github.com/indestructible-type/Besley)
and text in [Public Sans](https://github.com/uswds/public-sans), both under the SIL Open Font License; the licences
are in `assets/fonts/`.

## License

Copyright © 2026 Zijing and the Mendly project team. **All rights reserved.**

This code is public for portfolio viewing only. It is not open source: please don't copy it or reuse it,
including as coursework, without permission. See [LICENSE](LICENSE).
