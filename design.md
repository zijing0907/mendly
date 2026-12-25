# Design: Mendly

The locked look. Every page shares it, and every page has its own layout. Change it on purpose; this file is the rule.

## System

- Genre: editorial
- Shape of the first page: Patchwork, eight crafts sewn into one quilt
- Theme: brand (vibe: "warm workshop, hands at work, sturdy type")
- Axes: oat / slab / rose. Posture: committed
- Signature: the hand stitch in the logo's thread. It appears **only where two pieces meet** (a label on a photo, a label on cloth) or to show progress. Never as a border around a single box.

## Tokens

`assets/css/global.css` is the source of truth. The roles:

```css
:root {
  --color-paper: oat white;  --color-paper-2: oat cloth, labels and bands;  --color-paper-3: rose cloth;
  --color-ink: caramel brown;  --color-ink-deep: footer;  --color-muted: quieter text, never on rose cloth;
  --color-accent: the logo's rose, deepened: the main button, links, the current choice;
  --color-thread: stitches only, never text;  --color-star: brass, ratings only;
  --font-display: Besley, headings and prices;  --font-body: Public Sans, everything else;
  --radius-card: 4px;  --radius-round: people's photos only;  shadows: none
}
```

Space is a 4px scale (`--space-2xs` to `--space-3xl`). Type is `--text-xs` to `--text-statement` on the public pages. Working screens (accounts, forms, admin) use the fixed `--text-head` and `--text-subhead` instead of the sizes that grow with the window.

## Page parts

- `base.css`: page head, breadcrumb, stars, status, messages, empty state. `forms.css`: every field. `service-card.css`: the service card.
- Every page opens on cloth or a photo, because the logo hangs over the header's edge like a garment tag and needs something under it.
- Photos are the owner's own, shown big. A person without a photo gets their initials.

## Controls

- Primary: wine fill, 4px corners, 44px (52px beside a search field). One a page.
- Secondary: ink outline or an underlined link, same corners and height. Delete and cancel are outlined in the error colour and ask first.
- Fields: 2px ink edge that never changes width, a label above, one line below for help or the error.

## Words

- The owner's words stay. Labels are in sentence case and sit beside or under a heading, never above it.
- No arrows, middle dots, emoji or tracked capitals.

## Motion

- Calm. A seam is sewn on when a card is pointed at. Nothing moves on its own except the home page's label, once. Under reduced motion everything ends at once.

## Exports

`assets/css/global.css` in this project.
