# Design: Mendly

The locked look. Every page shares it, and every page has its own layout. Change it on purpose; this file is the rule.

## System

- Genre: editorial
- Shape of the first page: Patchwork, eight crafts sewn into one quilt
- Theme: brand (vibe: "warm workshop, hands at work, sturdy type")
- Axes: oat / slab / rose. Posture: committed
- Signature: the hand stitch in the logo's thread. It appears **only where two pieces meet** (a label on a photo, a label on cloth) or to show progress: how far a repair is, how far a form in steps is, and which tab is chosen. Never as a border around a box that lies on nothing: a label in the page's own colour needs cloth or a photo behind all of its edges. One exception, Home's band for repairers, where it runs under the large link.

## Tokens

`assets/css/global.css` is the source of truth. The roles:

```css
:root {
  --color-paper: oat white;  --color-paper-2: oat cloth, labels and bands;  --color-paper-3: rose cloth;
  --color-ink: caramel brown;  --color-ink-deep: footer;  --color-muted: quieter text, never on rose cloth;
  --color-accent: the logo's rose, deepened: the main button, links, the current choice;
  --color-thread: stitches only, never text;  --color-star: brass, ratings only;
  --color-error: mistakes, delete and cancel;  --color-ok: a field that is right;  --color-off: a button that isn't ready;
  --color-open: a password rule that isn't met yet;  --color-fair: a password that could be stronger;
  --color-edge: the thin edge of a field;
  --font-display: Besley, headings and prices;  --font-body: Public Sans, everything else;
  --radius-soft: 12px, buttons and fields;  --radius-large: 16px, cards;  --radius-sheet: 20px, dialogs and sheets;  --radius-round: people's photos, and the circles of the steps;
  --control-compact: 44px;  --control: 48px;  --control-large: 52px;
  --shadow-soft: cards and dialogs;  --shadow-menu: menus;  --focus-ring: the field in use;
}
```

Space is a 4px scale (`--space-2xs` to `--space-3xl`). Type is `--text-xs` to `--text-lg`, and for headings `--text-page`, `--text-section`, `--text-part` and `--text-dialog`. A heading that can take two lines gets a line height of 1.12 or more, so its letters never touch.

## Page parts

- `global.css`: every token and button. `base.css`: the one look of a field, stars, status, messages, empty state. `forms.css`: labels, help and errors. `home-shared.css`: header, menus, search, footer and toasts. `details-shared.css`: tabs (`.tabs`) and round choices (`.radio`). `request-dialogs.css`: dialogs and sheets. `service-card.css`: the service card.
- Every page has the same header and footer (`home-header.php`, `home-footer.php`); its links come from `nav-links.php`, and the page we are on has `aria-current`. A sign-up page in steps has the small header instead (`auth-header.php`): the logo's mark and name side by side on the left, "Log in" on the right. No menu, no footer, nothing that leads away from the form.
- A form in steps (`stepper()`, `takeSteps()` in `stepper.js`, `stepper.css`) shows one group of fields at a time, below a row of circles. The step that is open is the main button's rose, a finished one the thread's rose with a tick, a later one only an outline. The circle of a step that was open before can be pressed. The stitches between them are marked first and sewn when the step is done. Any number of steps works.
- Photos are the owner's own, shown big. A person without a photo gets their initials.

## Controls

- Primary: wine fill, 12px corners, 48px high (44px in a tight place, 52px for the main step). One a page; in a list, one an item; with several forms on a page, one a form.
- Secondary: wine outline on white or a link with a plain underline, same corners and height. A status tag never has the main button's fill. Delete, cancel and reject ask first; the button that deletes or cancels has the error colour (`.btn-danger`).
- Fields: 48px high, a thin edge, 12px corners, a label above, one line below for help or the error. When somebody leaves the field it turns green with a tick, or red with "!" and the message below. Nothing turns red while they are still typing, and an error goes away once its field is changed. What a field needs is in the help line before anybody types, and an error says what to change: "012 numbers have 10 digits. Yours has 8.", not "Invalid phone number". The password of a login gets no tick, because only the server knows if it's right.
- A new password (`newPasswordFields()` in `passwords.php`) has a strength meter, the list of its rules and one line of advice below it. All three follow every letter. An open rule has a grey circle and a met one a green tick. Red is only for the field's edge and that one line, once somebody has left the field. The second password gets no tick before the first one is right, and doesn't turn red while somebody is typing in either of them. Room for two lines of advice is kept free, so nothing jumps.
- On the public pages, every password field ends in an eye, crossed out while the password can be read. Its name for a screen reader is "Show password" or "Hide password".
- A list that waits for another one (City / Area for State) lies on oat cloth in quieter text and can't be opened. A new choice in the first list empties the second, without a mark. Both are fields to type in (`pick-list.js`): the names that fit open next to the field, and only one of them counts. Every other list, in a form or for an order, opens the same way without typing (`data-pick`), so nobody sees the browser's own list. The answer so far has a tick. Fields that belong together share a `.form-row`: side by side on a desktop, stacked on a phone.
- The button of a form is grey until every needed field is right, then it takes its colour. Pressed while grey, it sends nothing and goes to the first mistake. `checkForm()` in `forms.js` does all this; a new form only brings its rules.
- A sign-up page in steps is softer than the working screens: fields and buttons have the full width. Its buttons have an arrow that says which way they go. "Back" is an outline beside the main button and takes a third of the row, or less when the main button has a long name.
- There the password starts with one line of help. The meter and the list open when somebody comes to the field, and stay open. They say what is right, so these two fields keep their plain edge.
- A phone number with a fixed +60 (`.phone-wrap`): the code stands in the field, behind a fine line, and can't be changed. Typed or pasted once more, it goes away.
- A button that takes a while (`data-busy`) says what it is doing, beside a turning ring, until the next page is there.
- Results are told on the page, never in a pop-up.

## Shapes in use

A new page takes the parts above and a shape of its own.

- Home, Browse, Service, Request a Repair and My Requests are newer and softer than the rest: `home-shared.css` has their exact brand colours, 12 to 16px corners and soft shadows, `details-shared.css` what the last three share. Home opens with the search and shows the crafts as photos. Browse has its filters beside the cards, or in a sheet on a phone. Service: the gallery beside the price and the expert. Request a Repair: the form beside a card of the service and what happens next; on a phone one column, the service first. A field there has no tick, and its calendar opens below it, or as a sheet on a phone. My Requests: a white card for each request, first those that need an answer, below tabs, a search and an order. Its details open inside the card: the six stages in a row (one below the other on a phone), then the customer's words beside the facts. A quote, the collection and a review open in a dialog, on a phone in a sheet that can be pulled down. The soft amber, pink, blue, green and grey belong to the badges there and to nothing else.
- What these pages share: the calendar (`calendar.php`, `date-picker.js`), the photos of a form (`photo-picker.js`), photos in full screen (`lightbox.php`, `lightbox.js`), sheets (`sheet.js`), what a review says (`review-body.php`, `reviews.css`) and the softer fields (`request-fields.css`).
- About: a photo with a stitched edge, then an album of three prints beside the story. Contact (`contact.css`): on blush, a teddy bear with a letter between the ways to reach us and a white card with the form, then the studio beside a drawn map; the owner wants small tracked capitals there, above the heading and above each way.
- Experts: one craftsperson to a row. Reviews: the customers' words, large.
- Login and Forgot Password: one label across photo and cloth. Reset Password: one card, sewn on in the middle of oat cloth. Account type: two photo doors. Customer and expert registration (`register.css`): a photo as high as the window, with a label of woven cloth sewn on near its lower corner, beside a form in two or three steps; only the form's side changes, and a phone shows just the form. The expert's business photo is one card: preview, what is allowed, and the button. Terms and Privacy: two headings, each beside its own list.
- Saved (`wishlist.php`): two tabs over a stitched line, then one white card with a row for each service or expert. My account (`my-account.css`): who they are on a card with embroidery, the photo or letter half over it, beside two cards with a row for each setting; a click anywhere on a row opens its dialog or sheet. A customer's card has the phone number, the area and Edit profile (`customer-account.css`). An expert has two tabs over a stitched line: the public profile, a form beside a card with its preview (on a tablet or a phone in a sheet), and these cards for what is private.
- My Services: a row for each service on one white card. Add a Service: words on the left, photos on the right. Repair Requests: job tickets, with all photos of the item in one patch. A photo opens large on brown cloth, its label sewn on below it.
- Admin: a dark bar with a number beside each link for what waits. Inquiries, Expert applications and Review reports share a workbench (`workbench.css`, `workbench.js`, `workbench-queue.php`) that other admin pages can use too: the queue on warm cloth, the open one on a white panel with stitches, its decisions always below it. On a phone the queue and the open one are a page each.

## Words

- The owner's words stay. Labels are in sentence case and sit beside or under a heading, never above it.
- No arrows, middle dots, emoji or tracked capitals. The owner wants one exception, a sign-up page in steps: arrows on its buttons and on the way back, and the page's name in small tracked capitals above the steps. There the line below a heading, and the one on the photo's label, are Besley too.

## Motion

- Calm. A seam is sewn on when a card is pointed at. The next step of a form comes in from the right, an earlier one from the left. Nothing moves on its own except the home page's label, once. Under reduced motion everything ends at once.

## Exports

`assets/css/global.css` in this project.
