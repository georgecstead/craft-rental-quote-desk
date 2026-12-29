# Rental Quote Desk for Craft CMS

A hire quote desk for equipment, party, bike and tool rental businesses —
**without Craft Commerce** and without any external SaaS. Visitors pick
items and quantities, choose their dates, and send you the quote as a
WhatsApp, email or print enquiry; you confirm availability and the
refundable deposit your usual way.

**Honest scope, up front:** this plugin takes **no payment**, reserves
**no availability or stock**, stores **no visitor data** and makes **no
external requests**. It is a quote enquiry builder with correct hire
maths — not a booking system, not a calendar and not a checkout. If you
need online card payment and live availability, you need Craft Commerce
or a dedicated rental service; if you quote hire by phone, DM and email
today, this gives that process a proper front door.

Store price: **$39 + $15/yr** renewal on the Craft Plugin Store.

## Features

- Hire items with daily rate, optional weekly rate, refundable deposit
  per unit and a stock cap per enquiry — party hire, audio, bikes, tools,
  whatever you rent out.
- **Best-rate pricing, always:** each item is charged at the cheapest of
  all-daily, whole weeks + remaining days, or rounding up to whole weeks
  (6 days at $10/day with a $50 weekly rate costs $50, not $60). The
  widget and enquiry show the rate basis, e.g. "1 week + 1 day".
- **Deposits shown separately, never hidden in the total:** hire
  subtotal, delivery fee, amount due for hire, refundable deposit, and
  the total including deposit are each their own line.
- Delivery with a flat fee and a free-delivery threshold (free when the
  hire subtotal reaches it; 0 means never free), or collection only.
- Lead time (minimum notice), minimum/maximum hire length, and blackout
  dates no hire may overlap — closed days, holidays, maintenance.
- Start, inclusive end and return dates worked out for the visitor
  (leap years and month ends included), plus a deterministic enquiry
  reference (`RQ-20270110-77D8`) they can quote. The reference is **not**
  a booking.
- One-tap enquiry buttons: WhatsApp (`wa.me`), email (`mailto:`) and
  print — each hidden automatically when not configured.
- Control-panel settings with validated JSON for items and blackout
  dates, so agencies can version them in project config.
- Server-side `craft.rentalQuoteDesk.quote()` with exactly the same
  rules as the frontend widget (PHP and JS logic are mirror-tested).
- Dependency-free frontend JS/CSS; all visitor text is rendered with
  `textContent`, never as HTML.

## Requirements

- Craft CMS 5.0+
- PHP 8.2+

## Installation

Install from the Craft Plugin Store, or with Composer:

```bash
composer require georgecstead/craft-rental-quote-desk
php craft plugin/install rental-quote-desk
```

## Setup

In **Settings → Plugins → Rental Quote Desk**, set your business name,
currency, WhatsApp number and/or contact email, lead time, hire-length
limits, delivery fee and free-delivery threshold, blackout dates, and
your hire items as JSON:

```json
[
  {"id": "folding-chairs-10", "name": "Folding Chairs (pack of 10)",
   "description": "Sturdy folding chairs, in packs of ten",
   "category": "Party hire", "dailyRate": 12, "weeklyRate": 60,
   "depositPerUnit": 40, "stock": 20},
  {"id": "marquee-3x6", "name": "Marquee 3m x 6m",
   "description": "Weatherproof marquee with side walls",
   "category": "Party hire", "dailyRate": 85, "weeklyRate": 340,
   "depositPerUnit": 200, "stock": 4}
]
```

`weeklyRate` may be `null` for daily-only items. `stock` caps how many
of an item one enquiry can ask for — it does **not** track live
availability across enquiries; you confirm that yourself.

Then add the widget to any template:

```twig
{{ craft.rentalQuoteDesk.render() }}
```

Options: `heading`, `intro` and `idPrefix` (for multiple widgets on one
page):

```twig
{{ craft.rentalQuoteDesk.render({heading: 'Get a hire quote'}) }}
```

## Server-side quotes

Build the same quote in Twig for custom templates, emails or landing
pages:

```twig
{% set quote = craft.rentalQuoteDesk.quote({
    lines: [
        {itemId: 'folding-chairs-10', quantity: 2},
        {itemId: 'marquee-3x6', quantity: 1},
    ],
    startDate: '2027-01-10',
    days: 8,
    fulfilment: 'delivery',
    customerName: 'Alex',
}) %}

{% if quote.ok %}
    <p>Hire subtotal: ${{ quote.hireSubtotal|number_format(2) }}</p>
    <p>Delivery: ${{ quote.deliveryFee|number_format(2) }}</p>
    <p>Amount due for hire: ${{ quote.amountDue|number_format(2) }}</p>
    <p>Refundable deposit: ${{ quote.depositTotal|number_format(2) }}</p>
    <p>Return on {{ quote.returnDate }} · Ref {{ quote.reference }}</p>
{% else %}
    <ul>{% for error in quote.errors %}<li>{{ error }}</li>{% endfor %}</ul>
{% endif %}
```

With the default items above, that example returns: chairs
2 × ($60 week + $12 day) = $144.00, marquee 1 × ($340 week + $85 day) =
$425.00, hire subtotal **$569.00**, delivery **free** (subtotal over the
$200 threshold), refundable deposit **$280.00** shown separately, amount
due **$569.00**, total including deposit **$849.00**, hire
2027-01-10 to 2027-01-17, return 2027-01-18, reference
`RQ-20270110-77D8`.

`craft.rentalQuoteDesk.config()` returns the full settings array if you
need it in a template.

## FAQ

**Does it need Craft Commerce?**
No. It is deliberately Commerce-free: no products, carts or checkout.

**Does it take payment?**
No. Visitors send an enquiry by WhatsApp, email or print; you take
payment (and the deposit) your usual way once you confirm the hire.

**How are deposits handled?**
Each item has a `depositPerUnit`. The quote shows the refundable deposit
total on its own line, separate from the amount due for hire, plus a
total including deposit so there are no surprises. Collecting and
refunding the deposit stays with you.

**Does it check real availability?**
No — and it says so on the widget. Stock caps stop one enquiry asking
for more than you own, and blackout dates block closed days, but two
enquiries can ask for the same marquee on the same weekend. You confirm
availability before anything is reserved.

**How does the weekly rate work?**
The visitor always pays the cheapest combination: daily rate, whole
weeks plus leftover days, or an extra whole week when that is cheaper
than the leftover days. The basis is printed on the quote.

**Is any visitor data stored?**
No. Nothing is saved to the database and the widget makes no external
requests. The enquiry only leaves the browser when the visitor taps
WhatsApp or email.

## AI assistance disclosure

This plugin was built with AI assistance and then deep-tested by the
developer: automated PHP and JS test suites (including weekly-rate
boundaries, blackout/lead-time edges and leap-year dates), a live
install on real Craft CMS 5, settings validation, and front-end widget
rendering. Test evidence ships in `TEST-PROOF.md`.

## License

Proprietary Craft License — see `LICENSE.md`. One licensed copy per
production project.
