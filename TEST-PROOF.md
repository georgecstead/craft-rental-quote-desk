# Deep testing proof — Rental Quote Desk 1.0.0 (2026-12-29)

- Unit tests: PHP `tests/run.php` **172/172 pass** (config validation edge
  cases; best-rate weekly optimisation boundaries at 1/5/6/7/8/13/14/15/
  20/21/30 days incl. cheaper-extra-week and weekly-dearer-than-daily;
  deposit separation; free-delivery threshold exact and 1 cent under;
  threshold 0 = never free; delivery chosen but disabled; duplicate lines
  merged and merged-over-stock rejected; stock cap at/over; lead-time
  boundary and lead 0 same-day; blackout first/middle/last hire day, day
  before/after, and return-on-blackout allowed; invalid dates incl.
  Feb 30 and Feb 29 non-leap; leap-year end/return dates; year boundary;
  wrong-type/huge quantity, days, lines, name and dates with no
  exceptions; XSS-ish strings raw in plain-text enquiry and URL-encoded
  in WhatsApp/mailto links; reference determinism and line-order
  independence).
  JS `tests/run.js` **127/127 pass** (same fixture and numbers, parity
  with PHP; reference hash verified identical: `RQ-20270110-77D8` on
  both sides).
- `php -l` clean on all 6 PHP files; `node --check` clean on the JS.
- Worked example (both suites + live Craft): 2 × Folding Chairs +
  1 × Marquee, 8 days from 2027-01-10, delivery → hire subtotal $569.00
  (chairs 2 × $72 "1 week + 1 day", marquee $425), delivery free
  (≥ $200 threshold), refundable deposit $280.00 separate, amount due
  $569.00, total with deposit $849.00, end 2027-01-17, return
  2027-01-18, ref `RQ-20270110-77D8`.
- Live install: real Craft CMS 5 + MariaDB harness
  (~/workspace/live-test/craft-site). Note: the VM had restarted and
  PHP/MariaDB were absent at run start (OS package replay in progress);
  installed php-cli 8.3 + extensions and MariaDB via apt, started
  MariaDB, and the harness database had been wiped again (no
  `craft_test` DB / `livetest` user) — recreated both from the site's
  own `.env`, reinstalled Craft (project config reinstalled the existing
  4 plugins), added the composer path repo
  (`COMPOSER_ALLOW_SUPERUSER=1`), then
  `php craft plugin/install rental-quote-desk` success. `plugin/list`:
  Rental Quote Desk 1.0.0 Installed/Enabled Yes, alongside Servings
  Quote 1.1.1 / Preorder Slots 1.0.1 / Allergen Menu Board 1.0.0 /
  Gift Voucher Desk 1.0.0.
- Settings: validate=yes; `savePluginSettings=ok` and persistence
  verified in a fresh process (businessName/WhatsApp/email/lead/min/max/
  fee/threshold read back — console scripts must flush Craft's deferred
  project-config write); invalid `itemsJson` (bad id, dailyRate 0,
  stock 0), non-JSON `itemsJson`, and invalid blackout date
  (2027-02-30) all rejected by validation; CP settings template
  rendered 9,879 bytes with `itemsJson` and `blackoutDatesJson` fields.
- Server-side quote inside Craft (variable): worked example ok=1,
  subtotal=569, delivery=0, deposit=280, due=569, total=849,
  return=2027-01-18, ref=RQ-20270110-77D8, WhatsApp URL digits-only;
  over-stock (99 × marquee) rejected with "Only 4 × Marquee 3m x 6m
  available to hire."
- Front end (php built-in server, temporary template section, restored
  byte-exact afterwards — sha256 verified): HTTP 200, 34,025 bytes;
  widget rendered with all 4 default items, quantity steppers with
  accessible labels, honest "no payment is taken here / nothing is
  reserved yet" note, saved business name, WhatsApp + email + print
  buttons, CSS+JS assets enqueued, config JSON attribute-escaped; Twig
  `quote()` matched the worked example exactly.
- Existing plugins unaffected on the same page: Servings Quote calc
  ok=1 total=1050 deposit=315; Preorder Slots DATES count=15; Allergen
  Menu Board filter shown=2 of 4 (milk hidden); Gift Voucher Desk
  order ok=1 subtotal=90 payable=90.
- Security/privacy: no external requests, no visitor data stored, no
  payment taken, no availability/stock reserved (stated in README,
  widget, settings and every enquiry), JS renders visitor text with
  `textContent` only, config JSON attribute-escaped in widget, enquiry
  links URL-encoded.
- Not tested: real browser click-through of the JS widget (logic covered
  by Node parity tests + server render; no browser in this run), Craft 4
  (declared ^5.0.0 only), screenshots (none claimed), actual WhatsApp/
  email delivery (links only, by design).
