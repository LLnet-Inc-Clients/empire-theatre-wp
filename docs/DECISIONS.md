# Decisions and open items

## Decided

| Topic | Decision |
|---|---|
| Source | Public repo `LLnet-Inc-Clients/empire-theatre-wp`, GPL-2.0-or-later. Releases built by GitHub Actions: a merge to `main` carrying a new plugin version tags `v<version>` and publishes the release (decided 2026-12-15, because Claude’s session can push only its own branch, not tags or `main`). A `v*` tag pushed by hand still works. |
| Shipping | A real plugin installed with `wp_install_plugin` from the release asset, activated on new.empirecochrane.ca only. No Code Tools, no snippets, nothing network-wide, no wp-config changes. |
| Design | Direction **B, “Main Street”**: red, blue, pink and gold, Archivo Black headings, Inter body, checkered strip. Fonts are self-hosted. |
| Pages | Built from Empire blocks by `empire/setup-pages`; the owner never edits layout. Page templates `empire-home` and `empire-page` come from the plugin. The theme’s header and footer parts are replaced with the Empire header and footer. |
| Tickets | The till price (with HST) is the source of truth; before-tax prices are derived (`ceil(total / 1.13)`), because $9.74 × 1.13 = $11.01, not $11. |
| Tax | HST 13%. Ontario’s $4 rule (prepared food of $4 or less pays 5% GST only) is built in and **on**, pending the owner’s confirmation. |
| Ordering | Built, **off**. Pickup only, pay at pickup, up to 7 days ahead, last order 30 min before close, 25 min default prep, $100 subtotal (before tax) limit, first-time customers confirm by phone and email, re-alert 3 min, auto-decline 15 min. Alerts: email + web push on; Pushover and Twilio text built but off. |
| Mail | Sent from wordpress@llnet-inc.ca for now. |
| Owner’s Claude | Easy MCP AI with a key limited to Empire abilities. Claude finds posters online; an upload link is the fallback. |
| Languages | English and French publish together (Claude translates). Moose Cree only for labels a fluent speaker has verified. “Meegwetch” was dropped from the footer: it isn’t clearly Moose Cree. |
| Film titles and language | Decided 2026-12-15. A film’s title is the title of the version being shown, the same on English and French pages, so an English film is never mistaken for the French version. Almost every film is English. Translate the title into French or Cree only when the film is shown in that language. Each film has a language field (plugin 0.1.2): `en` (default), `fr`, `crm` (Cree) or `other` (needs a note). A label appears when the film isn’t in the page’s language (“En anglais” on French pages, “In French” on English pages) or when there is a note, such as subtitles. A film shown in French or Cree can show its English title as a small second line. The old French-title field is retired. |
| Migrated data | Decided 2026-12-15. Information from the old site goes in as is (e.g. the Avengers: Doomsday showtimes, Dec 18–24). Corrections are made when the first production version goes live. |
| Bookings | Data model now (booking requests table, kinds); calendar later. |
| Sign-ups | Double opt-in for “tell me when it opens”. |
| Privacy | Order contact details erased after 180 days; spent sign-ups deleted after 30 days. Trailers load from YouTube only on click, with the poster as the cover. |
| Images | Bring over only images used on current pages. No menu photos yet. Sizes WordPress generates from a JPEG are WebP at quality 70 (plugin 0.1.4, 2026-12-15). The original upload stays JPEG and is used for link previews (`og:image`), because not every app shows WebP there. |
| Claude permissions | Decided 2026-12-15, on the developer’s instruction. `.claude/settings.json` lets Claude use every tool of the new site’s connector (Empirecochrane MCP) without asking, WP-CLI included. The old site’s connector still asks. Claude’s rules stay the same: only the two Empire sites, nothing network-wide, no wp-config, and the old site read-only. |
| Printed menu | Decided 2026-12-15. The website menu is also the printed menu: `/menu.pdf` and `/fr/menu.pdf` (Letter, as many pages as needed) are built from the same items, with photos, prices (“Price TBC” until confirmed), sizes, add-ons, labels and hours. The owner keeps one menu, on the site; customers download or print the same file. The owner had no printed menu or official price list (developer, 2026-12-15), so this becomes the first one. |
| Menu versioning | Decided 2026-12-15. Every page of the PDF says “Menu updated <date> · Version <n>”, and the file name carries the version. Only what’s printed counts: sold out, daily specials and today’s flavours don’t. A change gets a new number only once the current version has been downloaded; until then edits keep the number and update the date. The history (last 20) is in `empire/get-menu-pdf`. The version count was reset to 1 before launch (2026-12-15). |
| Ice cream | Decided 2026-12-15. A generic list, since flavours change too often to maintain, following the owner’s current list (below): hard ice cream, sundaes, banana split, milkshakes, frozen yogurt, floats, parfaits. “Today’s flavours” is optional: `empire/set-flavours` shows them on the website (menu and home page) only, and they hide after 14 days without an update. They never go in the PDF. |
| Parties page | Text taken from the old home page (“One of a kind gaming experience”, “Help us continue to provide entertainment for northern Ontario”). GoFundMe link carried over: https://gofund.me/6d8ed176. |

## Open items (need the owner)

Confirm or provide:

- [ ] Opening hours for the theatre, kitchen and ice cream window (the site says “Call for today’s hours” until set).
- [ ] Matinee rule (placeholder: shows starting before 6 pm).
- [ ] Number of seats.
- [ ] Public email address.
- [ ] The email for order alerts. Owner: Jean (developer, 2026-12-15); full name to confirm.
- [ ] Facebook / Instagram links.
- [ ] Is the GoFundMe still active?
- [ ] Menu prices. There is no official price list yet (developer, 2026-12-15): every item shows “Price TBC” until the owner sets it through the site (`set-menu-price`), and the printed menu then follows. Menu photos: 8 items have one (2026-12-15), more can come from the owner’s Facebook page.
- [ ] Does the till apply the $4 rule? (It’s on until told otherwise.)
- [ ] Party prices and what’s included; how many arcade machines; whether gift cards are sold at the counter.
- [ ] A fluent Moose Cree speaker to verify labels.
- [x] Menu items from the owner’s current list (sent by the developer 2026-12-15; prices stay “Price TBC”). Kitchen: fish and chips; chili; chili fries (cheese optional); soup of the day; salad; burger, cheeseburger and bacon cheeseburger (handmade 5 oz all-beef); veggie burger; hamburg steak platter (new, 110); pulled pork sandwich; fresh-cut fries and poutine (small, medium or large, in the description until there are prices per size); chicken strips; chicken wings; pogo; panini; onion rings, cheese sticks, mushroom caps, jalapeño poppers, deep-fried pickles; desserts. Ice cream: hard ice cream (105), sundae with chocolate, caramel or strawberry (103), banana split (104), milkshake (111), frozen yogurt (112), float (113), parfait (114). Photos on the sundae, banana split and hard ice cream. Not on the owner’s list, so **hidden, not deleted** (`save-menu-item` with `hidden: false` brings one back): chicken burger (42), chili cheese dog (47), hot dog (48), jumbo dog (49), pizza fingers (58), corned beef on rye (60), Reuben (61), cold sandwich (62), soft serve (102), sorbet (106), slush (107). The home page ice cream heading is now “Ice cream, sundaes & shakes”. `/menu/#icecream` has its anchor.
- [ ] “Jean-François” on the owner’s list, between deep-fried pickles and desserts. Jean is the owner (developer, 2026-12-15): is this a house item named after him (what is in it?), or his name on the list? Not added.
- [ ] Soft serve and slush: the old window banner advertises “24 flavors of soft serve”, and the old site had a slush; neither is on the owner’s current list, so both are hidden. Confirm.
- [ ] Menu details: whether soup, salad, panini and dessert should be daily specials instead of fixed items; which items get dietary labels (none set yet, not even vegetarian on the veggie burger); what comes with the hamburg steak platter.
- [ ] Photos of the arcade, a birthday party and a live show (none on the old site).

- [ ] January films: the opening dates and showtimes, and the Ontario ratings (all three show NR).
- [x] Villeneuve: the French version plays here (owner, 2026-12-15). Film 93 is now “Villeneuve : L'ascension d'une légende”, `language` fr, with “Villeneuve: Rise of a Legend” as `title_en`. Its address is /films/villeneuve-lascension-dune-legende/; the old one redirects.

- [ ] Upload size limit: PHP allows 2 MB per file on the server (`upload_max_filesize`, `post_max_size` 8 MB). That is a server/network setting Claude may not change. Plugin builds fit (0.1.9 is 1.07 MB), but phone photos often don’t: raise it to about 16 MB on the server before the owner starts sending photos, or resize photos before upload.
- [ ] History of the Empire for an About page: two images on the Facebook page hold a French history of the business (developer, 2026-12-15). To transcribe, translate to English, and have the owner check the translation.

Set up later:

- [ ] orders@empirecochrane.ca as the sender (SPF/DKIM on the domain).
- [ ] Google Business Profile: hours, link, menu link.
- [ ] Booking calendar, newsletter, loyalty card, online gift cards, online ticket sales (each showtime already has a price group, capacity and seats-sold count to build on).
- [x] Plugin: French alt text for images (0.1.8, 2026-12-15). WordPress keeps one alt text per image, so the French one is stored on the image as `_empire_alt_fr`. On /fr/ pages it replaces the image’s English alt text. An image without one keeps its English text there, marked `lang="en"` so screen readers read it in English. Alt text a block chooses on purpose (a film title on a thumbnail, an empty alt for a decorative image) is left alone. New abilities `list-images` (with `missing_fr`) and `set-image-alt`. Films take `poster_alt_fr`, and upload links take `alt_fr`; a new poster with no alt text given gets “Poster for …” / “Affiche de …”. All 22 images on the site have French alt text, written 2026-12-15, posters included; Doctor Doom is “le Docteur Fatalis”, and English text printed on a poster is quoted as it reads with a translation. Checked: on /fr/ pages every photo and poster reads in French and none is marked `lang="en"`; English pages are unchanged.
- [x] Plugin: printable, versioned menu (0.1.9, 2026-12-15). See “Printed menu”, “Menu versioning” and “Ice cream” above. New abilities `set-flavours` and `get-menu-pdf`; `save-menu-item` takes `photo` (an image id, 0 removes it). `/menu/` redesigned to look like the print: red section bands, two columns, dotted leaders, bigger photos, Download and Print buttons with the version. Kitchen photos placed: fish and chips (28), soup of the day (29), chili (30), poutine (31). Checked on new.empirecochrane.ca: both PDFs build in under a second (2 Letter pages, about 240 KB); an edit before any download keeps the number, an edit after a download makes the next one; sold out changes nothing; flavours show on the site and not in the PDF; desktop and phone screenshots; page HTML about 80 KB.
- [x] Plugin: genre names in French on /fr/ pages (0.1.6, 2026-12-15): Aventure, Comédie, Drame, Science-fiction, Suspense (thriller) and the other common genres are built in (`FilmType::GENRES_FR`). A genre term’s `_empire_name_fr` meta overrides the built-in name. Saving a film with a genre that has no French name returns a warning. Structured data and `showtimes.json` keep the English names.
- [x] Plugin: the French home page title (0.1.7, 2026-12-15): /fr/ now shows the site name like the English home page, in both `<title>` and `og:title`, instead of just “Accueil”. Other French pages keep “French name – site name”. Since the rename (see the launch items) both read “Empire Theatre Cochrane”.

## Before launch

- [x] **Images** — 18 images from the old pages are in the new media library with alt text (ids 19–36). Placed 2026-12-15: home hero = exterior in summer (19); ice cream block = banana split (32); PlayStation parties = PS5 on the big screen (23); private screenings = auditorium seats (25); support the Empire = vintage postcard (20). The three party photos also show in the home page’s parties band. A `setup-pages` refresh keeps the hero and ice cream photos (0.1.1; tested on new.empirecochrane.ca 2026-12-15). Uploaded but no slot yet: title card (21), cow mascot (22), split-screen gaming (24), dining room (26), food and ice cream photos (27–36, kept for when menu photos are decided).
  Not brought over: the ticket-price graphic (the ticket prices block replaces it), the duplicate seats photo, two generic stock graphics (“Now showing” marquee, “Stand up comedy”), a stock sorbet graphic claiming “less calories”, and Slush Puppie brand artwork. Film posters (Avengers: Doomsday, January coming-soon) go in with the films, not here.
- [x] **Menu** — 30 kitchen items from the old Menu page (id 8), English and French names, no price and `price_confirmed: false`. Published 2026-12-15: /menu/ shows them with “Price TBC” (“Prix à confirmer” in French).
- [x] **Avengers: Doomsday** — published 2026-12-15 (film 79) with the old site’s 9 showtimes, Dec 18–24 (PG and 150 min as the old site says; IMDb tt21357150). Poster: on the developer’s instruction, the image from the live site (empirecochrane.ca) was used, because Marvel, Disney, Wikipedia and TMDB can’t be reached from Claude’s session. It has no title, may be fan-made, and says “December 18th to 30th” while the showtimes end on the 24th. Kept as is (see “Migrated data”). Swap in an official poster at launch if wanted.
- [x] **Remove the French test film** (removed 2026-12-15; in the trash, its page now 404) “Le film d’essai” (film 82, one showing Jan 10, 2027), added 2026-12-15 to check how a film shown in French displays. Checked: the title stays French on both pages, the English title shows underneath, “In French” shows on English pages, nothing extra shows on French pages, and `lang="fr"` is set. Remove it with `empire/remove-film` before launch.
- [x] **January films** — added 2026-12-15 from the three posters on the old Coming Soon page, as Coming Soon with no dates (the old page says only “January”): Dune: Part Three (film 87), Jumanji: Open World (90), Villeneuve : L'ascension d'une légende (93, French version). Their posters are the old site’s files. Details were looked up online: runtime, director, cast, IMDb id and general release date. The Dune runtime (140 min) comes from an IMAX listing that may be a placeholder; Jumanji’s (126 min) from one source. All three are rated NR until their Ontario ratings are known.
- [x] **301 redirects** — in plugin 0.1.1 (`includes/Redirects.php`), installed on new.empirecochrane.ca 2026-12-15 and tested: all four old paths, the /fr/ versions, no trailing slash and capitals answer 301 to the right page; unknown paths stay 404. On launch day, recheck them on empirecochrane.ca.
- [x] Site timezone is America/Toronto (checked 2026-12-15).
- [x] **Home page weight under 500 KB.** Measured 2026-12-15 in a browser, scrolled to the bottom, with the five photos, on 0.1.1 after regenerating images 19–36 at quality 70: 312 KB on a standard screen, 403 KB on a retina desktop, 426 KB on an iPhone (on 0.1.0 it was 627–629 KB on those two). Recheck whenever a photo is added to the home page. With the Avengers poster added it went over (531 KB retina, 554 KB iPhone). It is back under since 0.1.4 switched generated sizes to WebP and images 19–36 and the poster (84) were regenerated, 2026-12-15: 347 KB standard screen, 405 KB retina desktop, 416 KB iPhone. Largest files now: hero 80 KB, page HTML 73 KB, poster 47 KB.
- [x] Rename the site from “Empire Theatre Cochrane (redesign)” to “Empire Theatre Cochrane” (done 2026-12-15 in the site’s own settings on new.empirecochrane.ca; no plugin change). Checked: `<title>`, `og:site_name` and llms.txt on English and French pages; “redesign” no longer appears. The old site’s name was not touched.
- [ ] If the site sits behind a proxy or CDN, every visitor can share one IP address and trip the order rate limit; check `REMOTE_ADDR` on the live server.

## Launch-day redirect plan

On launch, empirecochrane.ca points at the new site, so the old URLs have to be answered by the new site. Custom code lives only in the Empire plugin, so the redirects ship in a plugin release (no redirect plugin, nothing at the server or network level).

| Old URL | 301 to | Note |
|---|---|---|
| `/now-playing/` | `/movies/` | |
| `/our-theater/` | `/movies/#coming-soon` | anchor exists now |
| `/frozen-treats/` | `/menu/#icecream` | anchor exists now (0.1.9) |
| `/contact/` | `/visit/` | the old contact form (bookings) has no equivalent yet |
| `/menu/` | stays | same slug on the new site |
| `/home/` | `/` | WordPress already does this |

How: a small `Redirects` class in the plugin, hooked on `template_redirect`, acting **only on a 404** (so a real page with that slug always wins), mapping the old path to `Settings::get('pages')` slugs, `wp_safe_redirect( $url, 301 )`. A `#fragment` in `Location` is allowed and browsers keep it. Safe to ship before launch: those paths are 404 on the new site today.

Launch-day steps:

1. Done 2026-12-15: plugin 0.1.1 installed on new.empirecochrane.ca, built with `bin/build-zip.sh` from commit e6a40fc (sha256 e4e9de63…ee2c6) and installed from the media library (item 69), as 0.1.0 was. Then 0.1.2 (film language field) from commit 243fa0b (sha256 82477647…b960bab, media item 81), tested the same day: every page and its /fr/ version 200 with no PHP errors, feeds OK. Then 0.1.3 (poster `sizes`) from commit c07069d (sha256 950860aa…bb61f7, media item 85). Then 0.1.4 (WebP) from commit a1facbd (sha256 068f6f9d…ecbc0, media item 86). Released 2026-12-15: pull request #1 merged into `main` (412fc3c), and the release workflow published [v0.1.4](https://github.com/LLnet-Inc-Clients/empire-theatre-wp/releases/tag/v0.1.4) with `empire.zip` and `empire-0.1.4.zip`, the same files as the installed build. 0.1.1–0.1.3 have no release; 0.1.4 replaces them. Then 0.1.5 (plain-text film titles in the Facebook text, calendar files, `llms.txt` and the owner overview; menu lookup by stored name) from commit f4e178c (sha256 aa121e36…6b057, media item 97), installed and checked 2026-12-15, released as v0.1.5. Then 0.1.6 (French genre names) from commit 58246d9 (sha256 d1323732…0b541d, media item 98), released as v0.1.6. Then 0.1.7 (French home page title) from commit 8874ef8 (sha256 d8469e86…921fe8, media item 99), released as v0.1.7. Then 0.1.8 (French alt text for images) from commit e5b37b7 (sha256 c90e7782…f045b6, media item 100). Then 0.1.9 (printable, versioned menu; generic ice cream; today’s flavours) from commit b209c32 (sha256 1894378b…ec2970, media item 115); three earlier 0.1.9 builds (media 101, 108, 109) were replaced the same day after live checks.
2. Move the domain: the old site to an archive address, then empirecochrane.ca onto the new site. This is a Network Admin › Sites change, outside what Claude may touch: the developer does it.
3. Check each old URL returns 301 to the right page, the new pages return 200, and `/showtimes.json`, `/showtimes.ics` and `/llms.txt` answer on the new domain.
4. Known gap: old image links (`/wp-content/uploads/sites/2/…`, shared on Facebook) are served by the web server, not WordPress, so they 404 after the move. Low priority.
