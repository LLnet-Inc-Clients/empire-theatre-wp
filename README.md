# Empire Theatre — WordPress plugin

The **Empire** plugin runs [empirecochrane.ca](https://empirecochrane.ca), the one-screen
theatre, kitchen and ice cream window at 156 6th Avenue, Cochrane, Ontario.

Everything the owner changes is structured data, not page layout:

| Area | What it holds |
|---|---|
| Films | Title (EN/FR), synopsis, poster, trailer, rating, runtime, showtimes. Films move from *coming soon* to *now playing* to *ended* by date, on their own. |
| Menu | Sections, items, sizes, add-ons, dietary labels, sold-out flag, photo, daily specials, today’s ice cream flavours. A price can stay “Price TBC” until confirmed. The same data makes a printable, versioned PDF menu in English and French. |
| Orders | Pickup-only online ordering, pay at pickup. **Built and switched off.** |
| Site info | Hours (by area, plus holidays), ticket prices, notices, business details, parties page listings. |
| Live events | Event pages with date, price and ticket link. |

The public site is built from the plugin’s blocks (category **Empire** in the editor), so
the owner never touches layout. The owner’s Claude changes the data through WordPress
**Abilities** (`empire/*`), for example “add a film”, “set showtimes”, “mark poutine sold out”.

## Abilities

Start with `empire/get-overview`.

- **Films:** list-films, get-film, add-film, update-film, set-showtimes, set-showtime-status, publish-film, remove-film, get-upload-link, get-facebook-post
- **Menu:** list-menu, set-menu-price, set-sold-out, save-menu-item (with `photo`), set-daily-special, set-flavours, get-menu-pdf
- **Site:** get-site-info, set-hours, set-holiday-hours, post-notice, clear-notice, set-ticket-price, set-ticket-rules, set-business-info, set-offering, set-story, list-events, save-event, get-activity, list-images, set-image-alt
- **Orders:** list-orders, get-order, accept-order, decline-order, update-order, pause-orders, resume-orders, set-ordering
- **Developer only:** setup-pages, set-page-french, set-cree-label

Capabilities: `empire_manage` (films, menu, notices, events), `empire_manage_orders`, `empire_manage_settings`.
The `empire_manager` role has all three plus uploads, for an owner account that can’t touch plugins, themes or users.

## Blocks

Site header, footer, logo, language switch, notices, home banner, checkered strip, live event
banner, live events, event details, ticket prices, visit us, opening hours, this week at the
movies, films, film details, showtimes, tell me when it opens, from the kitchen, ice cream
window, menu, order for pickup, parties and more, our story, section heading, privacy policy.

Every block renders on the server in the visitor’s language (`/fr/` prefix for French).
Moose Cree (`/crm/`) appears only once labels are verified by a fluent speaker.

## Printable menu

`/menu.pdf` and `/fr/menu.pdf` are the menu as a Letter-size PDF, built from the same items as
`/menu/`: photos, prices before tax and with tax (or “Price TBC”), sizes, add-ons, labels, hours
and a footer on every page with the date and version (“Menu updated 15 December 2026 ·
Version 3”). Anyone can download or print it, and it is always the current menu.

- **Version:** `includes/Menu/MenuVersion.php` fingerprints everything the PDF prints. Sold-out
  flags, daily specials and today’s flavours are not part of it. When the fingerprint changes,
  the menu gets a new date; it gets a new version number only if the previous version had been
  downloaded, so a run of edits makes one new version. The file name carries the version
  (`empire-menu-v3-2026-12-15.pdf`, `menu-empire-v3-…` in French).
- **Build:** `includes/Menu/MenuPdf.php` renders with Dompdf when a PDF is first asked for, and in
  the background after a change, and stores it in `uploads/empire-menu/`. A plugin update
  rebuilds it without a new version number.
- **Dompdf** is bundled in `plugin/empire/vendor/` (committed, because the release zip ships
  the folder as is) and loaded only to build a PDF. Rebuild it with `./bin/vendor.sh`, which
  installs from `composer.lock` and drops what the zip doesn’t need (tests, docs, the DejaVu
  fonts). The PDF fonts are subset Inter and Archivo Black in `assets/fonts/pdf/`.

## Our story

`/our-story/` (French `/fr/our-story/`) tells the theatre’s history. The text lives in the
`story` setting, not in the page, so `empire/set-story` changes it without a release: intro,
title, body and “The Empire today”, each with a `_fr` version, plus the credit, a lead photo,
a photo row (`gallery`) and the scans of the original article (`scans`). Paragraphs are
separated by a blank line. English pages credit the translation and link to the French
original. The footer links to the page, and the Visit page’s photo links to it too.

## Feeds and SEO

- JSON-LD: MovieTheater + Restaurant, Movie + ScreeningEvent, Menu, Event.
- Meta description and Open Graph on every page; alt text fallback on every image.
- `/showtimes.json`, `/showtimes.ics`, `/llms.txt`, `/menu.pdf`, and per-showtime `.ics` files.
- Menu items stay out of the sitemap; `/order-desk/` is kept out of search.

## Ordering (off by default)

Pickup only, pay at the counter. Orders over $100 before tax are told to call. First-time
customers confirm by email and the owner phones them before accepting. The owner gets alerts
by email and web push (iPhone/iPad home-screen app, Windows browser) at `/order-desk/`;
Pushover and Twilio text are built in but off. Re-alerts every 3 minutes, auto-decline after
15, all configurable with `empire/set-ordering`. Turning ordering on is refused until every
orderable item has a confirmed price and an alert email is set.

## Privacy

Order names, phones, emails and notes are erased after 180 days (`privacy.order_days`).
Opening-day sign-ups are deleted 30 days after the email goes out. Trailers load from YouTube
only on click. The privacy page block states exactly this.

## Install and update

Releases are built by GitHub Actions: bump the version in `plugin/empire/empire.php` (the
header and `EMPIRE_VERSION`), merge to `main`, and the workflow tags `v<version>` and publishes
a release with the zip attached as `empire.zip` and `empire-<version>.zip`. A version that
already has a release is skipped. Pushing a `v*` tag by hand works too.

```bash
./bin/build-zip.sh
```

On the site, install or update the plugin from the release asset URL, activate it **on the
Empire site only** (never network-wide), then run the `empire/setup-pages` ability once to
create the pages, set the front page and put the Empire header and footer into the theme.

Uninstalling removes the plugin’s tables, options and role for that site, unless
`EMPIRE_KEEP_DATA` is defined.

## Development

A local multisite with the plugin symlinked in is enough. The smoke test resets the
plugin’s data and runs every ability end to end (it refuses to run off localhost):

```bash
wp --url=localhost:8080/empire/ eval-file tests/smoke.php
```

## Licences

- Plugin code: GPL-2.0-or-later (see `LICENSE`).
- Fonts in `plugin/empire/assets/fonts/`: Archivo Black (© The Archivo Black Project
  Authors) and Inter (© The Inter Project Authors), both under the SIL Open Font License 1.1;
  the licence texts sit next to the font files.

Built by LLnet (Lake Land Networks).
