# Decisions and open items

## Decided

| Topic | Decision |
|---|---|
| Source | Public repo `LLnet-Inc-Clients/empire-theatre-wp`, GPL-2.0-or-later. Releases built by GitHub Actions on `v*` tags. |
| Shipping | A real plugin installed with `wp_install_plugin` from the release asset, activated on new.empirecochrane.ca only. No Code Tools, no snippets, nothing network-wide, no wp-config changes. |
| Design | Direction **B, “Main Street”**: red, blue, pink and gold, Archivo Black headings, Inter body, checkered strip. Fonts are self-hosted. |
| Pages | Built from Empire blocks by `empire/setup-pages`; the owner never edits layout. Page templates `empire-home` and `empire-page` come from the plugin. The theme’s header and footer parts are replaced with the Empire header and footer. |
| Tickets | The till price (with HST) is the source of truth; before-tax prices are derived (`ceil(total / 1.13)`), because $9.74 × 1.13 = $11.01, not $11. |
| Tax | HST 13%. Ontario’s $4 rule (prepared food of $4 or less pays 5% GST only) is built in and **on**, pending the owner’s confirmation. |
| Ordering | Built, **off**. Pickup only, pay at pickup, up to 7 days ahead, last order 30 min before close, 25 min default prep, $100 subtotal (before tax) limit, first-time customers confirm by phone and email, re-alert 3 min, auto-decline 15 min. Alerts: email + web push on; Pushover and Twilio text built but off. |
| Mail | Sent from wordpress@llnet-inc.ca for now. |
| Owner’s Claude | Easy MCP AI with a key limited to Empire abilities. Claude finds posters online; an upload link is the fallback. |
| Languages | English and French publish together (Claude translates). Moose Cree only for labels a fluent speaker has verified. “Meegwetch” was dropped from the footer: it isn’t clearly Moose Cree. |
| Bookings | Data model now (booking requests table, kinds); calendar later. |
| Sign-ups | Double opt-in for “tell me when it opens”. |
| Privacy | Order contact details erased after 180 days; spent sign-ups deleted after 30 days. Trailers load from YouTube only on click, with the poster as the cover. |
| Images | Bring over only images used on current pages. No menu photos yet. |
| Parties page | Text taken from the old home page (“One of a kind gaming experience”, “Help us continue to provide entertainment for northern Ontario”). GoFundMe link carried over: https://gofund.me/6d8ed176. |

## Open items (need the owner)

Confirm or provide:

- [ ] Opening hours for the theatre, kitchen and ice cream window (the site says “Call for today’s hours” until set).
- [ ] Matinee rule (placeholder: shows starting before 6 pm).
- [ ] Number of seats.
- [ ] Public email address.
- [ ] Owner’s name, and the email for order alerts.
- [ ] Facebook / Instagram links.
- [ ] Is the GoFundMe still active?
- [ ] Menu prices (migrated items show “Price TBC” until confirmed) and menu photos.
- [ ] Does the till apply the $4 rule? (It’s on until told otherwise.)
- [ ] Party prices and what’s included; how many arcade machines; whether gift cards are sold at the counter.
- [ ] A fluent Moose Cree speaker to verify labels.

Set up later:

- [ ] orders@empirecochrane.ca as the sender (SPF/DKIM on the domain).
- [ ] Google Business Profile: hours, link, menu link.
- [ ] Booking calendar, newsletter, loyalty card, online gift cards, online ticket sales (each showtime already has a price group, capacity and seats-sold count to build on).

## Before launch

- [ ] Migrate the images used on current pages, with alt text.
- [ ] Migrate the menu (from the old Menu page) with prices unconfirmed.
- [ ] 301 redirects: `/now-playing/` → `/movies/`, `/our-theater/` → `/movies/#coming-soon`, `/frozen-treats/` → `/menu/#icecream`, `/contact/` → `/visit/`, `/menu/` stays.
- [ ] Check the site’s timezone is America/Toronto.
- [ ] Home page weight under 500 KB (it’s about 155 KB locally without photos).
- [ ] If the site sits behind a proxy or CDN, every visitor can share one IP address and trip the order rate limit; check `REMOTE_ADDR` on the live server.
