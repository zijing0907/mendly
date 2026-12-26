# Design: Mendly

The locked look. Every page shares it, and every page has its own layout. Change it on purpose; this file is the rule.

## System

- Genre: editorial
- Shape of the first page: Patchwork, eight crafts sewn into one quilt
- Theme: brand (vibe: "warm workshop, hands at work, sturdy type")
- Axes: oat / slab / rose. Posture: committed
- Signature: the hand stitch in the logo's thread. It appears **only where two pieces meet** (a label on a photo, a label on cloth) or to show progress: how far a repair is, and which tab is chosen. Never as a border around a box that lies on nothing: a label in the page's own colour needs cloth or a photo behind all of its edges. One exception, Home's band for repairers, where it runs under the large link.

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
  --font-display: Besley, headings and prices;  --font-body: Public Sans, everything else;
  --radius-card: 4px;  --radius-round: people's photos only;  shadows: none
}
```

Space is a 4px scale (`--space-2xs` to `--space-3xl`). Type is `--text-xs` to `--text-statement` on the public pages. Working screens (accounts, forms, admin) use the fixed `--text-head` and `--text-subhead` instead of the sizes that grow with the window. A heading that can take two lines gets a line height of 1.12 or more, so its letters never touch.

## Page parts

- `base.css`: page head, breadcrumb, tabs, stars, status, the progress thread, tables, messages, empty state. `forms.css`: every field, and a choice joined to its button. `service-card.css`: the service card.
- Things to compare (an expert's services, inquiries, decisions) are a `.table`. Below 1024px each row becomes a block, and every value shows its column's name.
- Every page opens on cloth or a photo, because the logo hangs over the header's edge like a garment tag and needs something under it.
- Photos are the owner's own, shown big. A person without a photo gets their initials.

## Controls

- Primary: wine fill, 4px corners, 44px (52px beside a search field). One a page; in a list, one an item; with several forms on a page, one a form.
- Secondary: ink outline or a link with a plain underline, same corners and height. A status tag never has the main button's fill. Delete, cancel and reject use the error colour and ask first: a button (`.btn-danger`), or a link in a list (`.text-link-danger`).
- Fields: 2px edge that never changes width, a label above, one line below for help or the error. The edge is ink. When somebody leaves the field it turns green with a tick, or red with "!" and the message below. Nothing turns red while they are still typing, and an error goes away once its field is changed. What a field needs is in the help line before anybody types, and an error says what to change: "012 numbers have 10 digits. Yours has 8.", not "Invalid phone number". The password of a login gets no tick, because only the server knows if it's right.
- A new password (`newPasswordFields()` in `passwords.php`) has a strength meter, the list of its rules and one line of advice below it. All three follow every letter. An open rule has a grey circle and a met one a green tick. Red is only for the field's edge and that one line, once somebody has left the field. The second password gets no tick before the first one is right, and doesn't turn red while somebody is typing in either of them. Room for two lines of advice is kept free, so nothing jumps.
- On the public pages, every password field ends in an eye, crossed out while the password can be read. Its name for a screen reader is "Show password" or "Hide password".
- A list that waits for another one (City / Area for State) lies on oat cloth in quieter text and can't be opened. A new choice in the first list empties the second, without a mark. Fields that belong together share a `.form-row`: side by side on a desktop, stacked on a phone.
- The button of a form is grey until every needed field is right, then it takes its colour. Pressed while grey, it sends nothing and goes to the first mistake. `checkForm()` in `forms.js` does all this; a new form only brings its rules.
- Results are told on the page, never in a pop-up.

## Shapes in use

A new page takes the parts above and a shape of its own.

- Home: a quilt of photos and labels. About: a headline in four patches, then an index of values. Contact: the address sewn to the map.
- Browse: the search sewn on rose cloth, then a filter column beside sewn cards. Service: one label between photo and cloth. Experts: one craftsperson to a row. Reviews: the customers' words, large.
- Login and Forgot Password: one label across photo and cloth. Reset Password: one card, sewn on in the middle of oat cloth. Account type: two photo doors. Customer registration: a tall photo beside the form. Expert registration: a wide label over brown and oat cloth.
- My Requests: a ledger with the progress thread. Submit Request: a job card beside the order form. Wishlist: the count and filter in the band, cards below. Write a Review: one sheet per finished repair. My Account: settings in one column, the person's label beside them.
- My Services: a table. Add a Service: words on the left, photos on the right. Repair Requests: job tickets, with all photos of the item in one patch. A photo opens large on brown cloth, its label sewn on below it.
- Admin: a dark bar over plain tables.

## Words

- The owner's words stay. Labels are in sentence case and sit beside or under a heading, never above it.
- No arrows, middle dots, emoji or tracked capitals.

## Motion

- Calm. A seam is sewn on when a card is pointed at. Nothing moves on its own except the home page's label, once. Under reduced motion everything ends at once.

## Exports

`assets/css/global.css` in this project.
