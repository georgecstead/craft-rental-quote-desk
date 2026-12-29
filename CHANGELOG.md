# Release Notes for Rental Quote Desk

## 1.0.0 - 2026-12-29

### Added
- Hire quote desk widget (`craft.rentalQuoteDesk.render()`) for equipment,
  party, bike and tool rental businesses: item quantity steppers with stock
  caps, start date, hire length, collection/delivery choice — without Craft
  Commerce or any external SaaS.
- Best-rate pricing per item (cheapest of all-daily, whole weeks + remaining
  days, or rounding up to whole weeks), refundable deposits shown separately
  from the amount due, flat delivery fee with free-delivery threshold, lead
  time, minimum/maximum hire length, and blackout dates no hire may overlap.
- Live quote summary with rate basis per line, inclusive end and return
  dates, deterministic enquiry reference, and WhatsApp / email / print
  enquiry buttons. The plugin takes no payment and reserves no availability
  or stock — the business confirms availability and the deposit itself. No
  visitor data stored, no external requests; dependency-free JS mirrors the
  tested PHP logic.
- Control-panel settings with validated JSON for hire items and blackout
  dates.
- Server-side `craft.rentalQuoteDesk.quote()` and `config()` for custom
  templates, with identical validation to the widget.
