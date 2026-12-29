'use strict';
// Standalone unit tests: node tests/run.js (parity with tests/run.php).
const rqd = require('../src/assets/dist/rental-quote-desk.js');

let pass = 0;
let fail = 0;
function check(label, cond) {
  if (cond) pass++;
  else { fail++; console.log('FAIL: ' + label); }
}
function eq(label, got, want) {
  check(label + ' (got ' + JSON.stringify(got) + ', want ' + JSON.stringify(want) + ')', got === want);
}
function hasError(result, needle) {
  return result.errors.some(function (e) { return e.includes(needle); });
}

function config(overrides) {
  return Object.assign({
    businessName: 'Riverside Hire Co.',
    currencySymbol: '$',
    currencyCode: 'USD',
    whatsappNumber: '+1 (555) 010-2030',
    contactEmail: 'hire@example.com',
    leadTimeDays: 2,
    minDays: 1,
    maxDays: 30,
    deliveryEnabled: true,
    deliveryFee: 25,
    freeDeliveryThreshold: 200,
    blackoutDates: ['2027-01-20'],
    termsText: 'Availability confirmed by the business.',
    items: [
      { id: 'folding-chairs-10', name: 'Folding Chairs (pack of 10)', description: 'Packs of ten', category: 'Party hire', dailyRate: 12, weeklyRate: 60, depositPerUnit: 40, stock: 20 },
      { id: 'marquee-3x6', name: 'Marquee 3m x 6m', description: 'Weatherproof', category: 'Party hire', dailyRate: 85, weeklyRate: 340, depositPerUnit: 200, stock: 4 },
      { id: 'pa-speaker', name: 'PA Speaker with Stand', description: 'Bluetooth PA', category: 'Audio', dailyRate: 35, weeklyRate: 140, depositPerUnit: 150, stock: 6 },
      { id: 'cargo-bike', name: 'Cargo Bike', description: 'Electric', category: 'Bikes', dailyRate: 25, weeklyRate: 110, depositPerUnit: 250, stock: 3 },
      { id: 'daily-only', name: 'Daily Only Drill', description: 'No weekly rate', category: 'Tools', dailyRate: 10, weeklyRate: null, depositPerUnit: 0, stock: 5 }
    ]
  }, overrides || {});
}
function input(overrides) {
  return Object.assign({
    lines: [
      { itemId: 'folding-chairs-10', quantity: 2 },
      { itemId: 'marquee-3x6', quantity: 1 }
    ],
    startDate: '2027-01-10',
    days: 8,
    fulfilment: 'delivery',
    customerName: 'Alex'
  }, overrides || {});
}
const today = '2027-01-01';

// Config validation
eq('default config valid', rqd.validateConfig(config()).length, 0);
check('empty business invalid', rqd.validateConfig(config({ businessName: '' })).length > 0);
check('bad currency code invalid', rqd.validateConfig(config({ currencyCode: 'US' })).length > 0);
check('bad whatsapp invalid', rqd.validateConfig(config({ whatsappNumber: 'abc' })).length > 0);
check('maxDays below min invalid', rqd.validateConfig(config({ minDays: 10, maxDays: 5 })).length > 0);
check('negative delivery fee invalid', rqd.validateConfig(config({ deliveryFee: -1 })).length > 0);
check('blackout Feb 30 invalid', rqd.validateConfig(config({ blackoutDates: ['2027-02-30'] })).length > 0);
check('duplicate blackout invalid', rqd.validateConfig(config({ blackoutDates: ['2027-01-20', '2027-01-20'] })).length > 0);
check('duplicate item id invalid', rqd.validateConfig(config({ items: [
  { id: 'a', name: 'A', dailyRate: 10, stock: 1 },
  { id: 'a', name: 'B', dailyRate: 10, stock: 1 }] })).length > 0);
check('dailyRate 0 invalid', rqd.validateConfig(config({ items: [
  { id: 'a', name: 'A', dailyRate: 0, stock: 1 }] })).length > 0);
check('weeklyRate 0 invalid', rqd.validateConfig(config({ items: [
  { id: 'a', name: 'A', dailyRate: 10, weeklyRate: 0, stock: 1 }] })).length > 0);
check('negative deposit invalid', rqd.validateConfig(config({ items: [
  { id: 'a', name: 'A', dailyRate: 10, depositPerUnit: -1, stock: 1 }] })).length > 0);
check('stock 0 invalid', rqd.validateConfig(config({ items: [
  { id: 'a', name: 'A', dailyRate: 10, stock: 0 }] })).length > 0);

// Best-rate unit hire (daily 10, weekly 60) — same table as PHP
[[1, 10, '1 day'], [5, 50, '5 days'], [6, 60, '1 week'], [7, 60, '1 week'],
 [8, 70, '1 week + 1 day'], [13, 120, '2 weeks'], [14, 120, '2 weeks'],
 [15, 130, '2 weeks + 1 day'], [20, 180, '3 weeks'], [21, 180, '3 weeks'],
 [30, 260, '4 weeks + 2 days']].forEach(function (c) {
  const u = rqd.unitHire(10, 60, c[0]);
  eq('unitHire 10/60 ' + c[0] + 'd charge', u.charge, c[1]);
  eq('unitHire 10/60 ' + c[0] + 'd basis', u.basis, c[2]);
});
eq('cheaper extra week (6d, weekly 50)', rqd.unitHire(10, 50, 6).charge, 50);
eq('no weekly rate 5d', rqd.unitHire(10, null, 5).charge, 50);
eq('weekly dearer than 7 daily ignored', rqd.unitHire(10, 100, 7).charge, 70);
eq('rounding daily-only 9.99 x3', rqd.unitHire(9.99, null, 3).charge, 29.97);

// Worked example — identical numbers to PHP
let r = rqd.quote(config(), input(), today);
check('worked example ok', r.ok);
eq('chairs unit hire 8d', r.lines[0].unitHire, 72);
eq('chairs rate basis', r.lines[0].rateBasis, '1 week + 1 day');
eq('chairs line hire', r.lines[0].hireCharge, 144);
eq('marquee unit hire 8d', r.lines[1].unitHire, 425);
eq('hire subtotal', r.hireSubtotal, 569);
eq('delivery free above threshold', r.deliveryFee, 0);
eq('deposit total separate', r.depositTotal, 280);
eq('amount due excludes deposit', r.amountDue, 569);
eq('total with deposit', r.totalWithDeposit, 849);
eq('end date inclusive', r.endDate, '2027-01-17');
eq('return date', r.returnDate, '2027-01-18');
check('reference format', /^RQ-20270110-[0-9A-F]{4}$/.test(r.reference));
eq('reference exact (PHP parity)', r.reference, 'RQ-20270110-77D8');
check('enquiry honest note', r.enquiryText.includes('no payment has been taken'));
check('enquiry nothing reserved', r.enquiryText.includes('nothing is reserved yet'));
check('whatsapp digits only', r.whatsappUrl.startsWith('https://wa.me/15550102030?text='));
check('mailto url', r.mailtoUrl.startsWith('mailto:hire@example.com?subject='));
eq('reference deterministic', rqd.quote(config(), input(), today).reference, r.reference);
eq('reference same regardless of line order',
  rqd.quote(config(), input({ lines: input().lines.slice().reverse() }), today).reference, r.reference);

// Delivery fee / threshold
r = rqd.quote(config(), input({ lines: [{ itemId: 'pa-speaker', quantity: 1 }], days: 1 }), today);
eq('delivery fee under threshold', r.deliveryFee, 25);
eq('amount due includes delivery not deposit', r.amountDue, 60);
eq('total with deposit', r.totalWithDeposit, 210);
const thresholdConfig = config({ items: [
  { id: 'exact', name: 'Exact', dailyRate: 200, weeklyRate: null, depositPerUnit: 0, stock: 2 },
  { id: 'under', name: 'Under', dailyRate: 199.99, weeklyRate: null, depositPerUnit: 0, stock: 2 }
] });
eq('free delivery at exact threshold',
  rqd.quote(thresholdConfig, input({ lines: [{ itemId: 'exact', quantity: 1 }], days: 1 }), today).deliveryFee, 0);
eq('delivery charged 1 cent under threshold',
  rqd.quote(thresholdConfig, input({ lines: [{ itemId: 'under', quantity: 1 }], days: 1 }), today).deliveryFee, 25);
eq('threshold 0 never free', rqd.quote(config({ freeDeliveryThreshold: 0 }), input(), today).deliveryFee, 25);
eq('collect no delivery fee', rqd.quote(config(), input({ fulfilment: 'collect' }), today).deliveryFee, 0);
r = rqd.quote(config({ deliveryEnabled: false }), input(), today);
check('delivery chosen but disabled rejected', !r.ok && hasError(r, 'Delivery is not available'));

// Duplicate lines merged, stock caps
r = rqd.quote(config(), input({
  lines: [{ itemId: 'cargo-bike', quantity: 1 }, { itemId: 'cargo-bike', quantity: 2 }],
  days: 2, fulfilment: 'collect' }), today);
check('duplicate lines merged ok', r.ok);
eq('merged quantity', r.lines[0].quantity, 3);
eq('merged hire', r.hireSubtotal, 150);
eq('merged deposit', r.depositTotal, 750);
r = rqd.quote(config(), input({
  lines: [{ itemId: 'cargo-bike', quantity: 2 }, { itemId: 'cargo-bike', quantity: 2 }] }), today);
check('merged over stock rejected', !r.ok && hasError(r, 'Only 3'));
check('quantity at stock ok',
  rqd.quote(config(), input({ lines: [{ itemId: 'marquee-3x6', quantity: 4 }] }), today).ok);
r = rqd.quote(config(), input({ lines: [{ itemId: 'marquee-3x6', quantity: 5 }] }), today);
check('quantity over stock rejected', !r.ok && hasError(r, 'Only 4'));
[0, -1, 1.5, 'two', null, true, [2], 999999999].forEach(function (badQty) {
  check('bad quantity rejected ' + JSON.stringify(badQty),
    !rqd.quote(config(), input({ lines: [{ itemId: 'marquee-3x6', quantity: badQty }] }), today).ok);
});
check('empty lines rejected', !rqd.quote(config(), input({ lines: [] }), today).ok);
check('unknown item rejected',
  !rqd.quote(config(), input({ lines: [{ itemId: 'nope', quantity: 1 }] }), today).ok);
check('lines wrong type rejected', !rqd.quote(config(), input({ lines: 'marquee' }), today).ok);

// Dates: past, lead time, blackout, leap year
r = rqd.quote(config(), input({ startDate: '2026-12-31' }), today);
check('past start rejected', !r.ok && hasError(r, 'in the past'));
r = rqd.quote(config(), input({ startDate: '2027-01-02' }), today);
check('inside lead time rejected', !r.ok && hasError(r, 'notice'));
check('lead-time boundary ok', rqd.quote(config(), input({ startDate: '2027-01-03', days: 1 }), today).ok);
check('lead 0 same-day ok',
  rqd.quote(config({ leadTimeDays: 0 }), input({ startDate: '2027-01-01', days: 1 }), today).ok);
['2027-02-30', '2027-13-01', '10/01/2027', '2027-1-10', '', null, 20270110].forEach(function (badDate) {
  check('bad start date rejected ' + JSON.stringify(badDate),
    !rqd.quote(config(), input({ startDate: badDate }), today).ok);
});
check('blackout first day rejected',
  !rqd.quote(config(), input({ startDate: '2027-01-20', days: 1 }), today).ok);
check('blackout middle day rejected',
  !rqd.quote(config(), input({ startDate: '2027-01-19', days: 3 }), today).ok);
check('blackout last day rejected',
  !rqd.quote(config(), input({ startDate: '2027-01-18', days: 3 }), today).ok);
check('hire ending day before blackout ok',
  rqd.quote(config(), input({ startDate: '2027-01-17', days: 3 }), today).ok);
check('hire starting day after blackout ok',
  rqd.quote(config(), input({ startDate: '2027-01-21', days: 2 }), today).ok);
r = rqd.quote(config({ blackoutDates: [] }), input({ startDate: '2028-02-28', days: 2 }), '2028-02-01');
eq('leap end date Feb 29', r.endDate, '2028-02-29');
eq('leap return date Mar 1', r.returnDate, '2028-03-01');
r = rqd.quote(config(), input({ startDate: '2027-12-31', days: 2 }), '2027-12-01');
eq('year boundary return', r.returnDate, '2028-01-02');

// Days / fulfilment / name / links
[0, -3, 1.5, 'eight', null, true, 999999999].forEach(function (badDays) {
  check('bad days rejected ' + JSON.stringify(badDays),
    !rqd.quote(config(), input({ days: badDays }), today).ok);
});
check('days over max rejected', !rqd.quote(config(), input({ days: 31 }), today).ok);
check('bad fulfilment rejected', !rqd.quote(config(), input({ fulfilment: 'post' }), today).ok);
r = rqd.quote(config({ whatsappNumber: '', contactEmail: '' }), input(), today);
check('no whatsapp no link', r.ok && r.whatsappUrl === null);
check('no email no mailto', r.mailtoUrl === null);
r = rqd.quote(config(), input({
  lines: [{ itemId: 'daily-only', quantity: 2 }], days: 9, fulfilment: 'collect' }), today);
eq('daily-only hire', r.hireSubtotal, 180);
eq('zero deposit', r.depositTotal, 0);

// XSS-ish strings raw in plain text, encoded in links
const xss = '<script>alert(1)</script>';
r = rqd.quote(config(), input({ customerName: xss }), today);
check('xss name quote still ok', r.ok);
check('xss raw in plain-text enquiry', r.enquiryText.includes(xss));
check('xss encoded in whatsapp url', !r.whatsappUrl.includes('<script>'));
check('xss encoded in mailto url', !r.mailtoUrl.includes('<script>'));

// Wrong-type input never throws
check('empty config+input no exception', !rqd.quote({}, {}, today).ok);
check('null config+input no exception', !rqd.quote(null, null, today).ok);
check('invalid today rejected', !rqd.quote(config(), input(), 'not-a-date').ok);
eq('formatMoney thousands', rqd.formatMoney('$', 1234.5), '$1,234.50');
check('isValidDate Feb 29 leap', rqd.isValidDate('2028-02-29'));
check('isValidDate Feb 29 non-leap false', !rqd.isValidDate('2027-02-29'));

console.log('\nJS: ' + pass + ' passed, ' + fail + ' failed');
process.exit(fail > 0 ? 1 : 0);
