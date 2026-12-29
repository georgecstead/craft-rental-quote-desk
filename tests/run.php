<?php
// Standalone unit tests: php tests/run.php (no Craft needed).
require __DIR__ . '/../src/services/RentalQuoteDesk.php';

use georgecstead\rentalquotedesk\services\RentalQuoteDesk;

$pass = 0;
$fail = 0;
function check(string $label, bool $cond): void
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
    } else {
        $fail++;
        echo "FAIL: $label\n";
    }
}
function eq(string $label, mixed $got, mixed $want): void
{
    check($label . ' (got ' . var_export($got, true) . ', want ' . var_export($want, true) . ')', $got === $want);
}
function hasError(array $result, string $needle): bool
{
    foreach ($result['errors'] as $error) {
        if (str_contains($error, $needle)) {
            return true;
        }
    }
    return false;
}

function config(array $overrides = []): array
{
    return array_merge([
        'businessName' => 'Riverside Hire Co.',
        'currencySymbol' => '$',
        'currencyCode' => 'USD',
        'whatsappNumber' => '+1 (555) 010-2030',
        'contactEmail' => 'hire@example.com',
        'leadTimeDays' => 2,
        'minDays' => 1,
        'maxDays' => 30,
        'deliveryEnabled' => true,
        'deliveryFee' => 25,
        'freeDeliveryThreshold' => 200,
        'blackoutDates' => ['2027-01-20'],
        'termsText' => 'Availability confirmed by the business.',
        'items' => [
            ['id' => 'folding-chairs-10', 'name' => 'Folding Chairs (pack of 10)', 'description' => 'Packs of ten',
                'category' => 'Party hire', 'dailyRate' => 12, 'weeklyRate' => 60, 'depositPerUnit' => 40, 'stock' => 20],
            ['id' => 'marquee-3x6', 'name' => 'Marquee 3m x 6m', 'description' => 'Weatherproof',
                'category' => 'Party hire', 'dailyRate' => 85, 'weeklyRate' => 340, 'depositPerUnit' => 200, 'stock' => 4],
            ['id' => 'pa-speaker', 'name' => 'PA Speaker with Stand', 'description' => 'Bluetooth PA',
                'category' => 'Audio', 'dailyRate' => 35, 'weeklyRate' => 140, 'depositPerUnit' => 150, 'stock' => 6],
            ['id' => 'cargo-bike', 'name' => 'Cargo Bike', 'description' => 'Electric',
                'category' => 'Bikes', 'dailyRate' => 25, 'weeklyRate' => 110, 'depositPerUnit' => 250, 'stock' => 3],
            ['id' => 'daily-only', 'name' => 'Daily Only Drill', 'description' => 'No weekly rate',
                'category' => 'Tools', 'dailyRate' => 10, 'weeklyRate' => null, 'depositPerUnit' => 0, 'stock' => 5],
        ],
    ], $overrides);
}

function input(array $overrides = []): array
{
    return array_merge([
        'lines' => [
            ['itemId' => 'folding-chairs-10', 'quantity' => 2],
            ['itemId' => 'marquee-3x6', 'quantity' => 1],
        ],
        'startDate' => '2027-01-10',
        'days' => 8,
        'fulfilment' => 'delivery',
        'customerName' => 'Alex',
    ], $overrides);
}

$today = '2027-01-01';

// --- config validation ---
eq('default config valid', RentalQuoteDesk::validateConfig(config()), []);
check('empty business invalid', RentalQuoteDesk::validateConfig(config(['businessName' => ''])) !== []);
check('long business invalid', RentalQuoteDesk::validateConfig(config(['businessName' => str_repeat('a', 121)])) !== []);
check('empty symbol invalid', RentalQuoteDesk::validateConfig(config(['currencySymbol' => ''])) !== []);
check('bad currency code invalid', RentalQuoteDesk::validateConfig(config(['currencyCode' => 'US'])) !== []);
check('numeric currency code invalid', RentalQuoteDesk::validateConfig(config(['currencyCode' => '123'])) !== []);
check('bad whatsapp invalid', RentalQuoteDesk::validateConfig(config(['whatsappNumber' => 'abc'])) !== []);
check('short whatsapp invalid', RentalQuoteDesk::validateConfig(config(['whatsappNumber' => '+123'])) !== []);
check('bad contact email invalid', RentalQuoteDesk::validateConfig(config(['contactEmail' => 'nope'])) !== []);
check('negative lead invalid', RentalQuoteDesk::validateConfig(config(['leadTimeDays' => -1])) !== []);
check('fractional lead invalid', RentalQuoteDesk::validateConfig(config(['leadTimeDays' => 1.5])) !== []);
check('minDays 0 invalid', RentalQuoteDesk::validateConfig(config(['minDays' => 0])) !== []);
check('maxDays below min invalid', RentalQuoteDesk::validateConfig(config(['minDays' => 10, 'maxDays' => 5])) !== []);
check('maxDays 366 invalid', RentalQuoteDesk::validateConfig(config(['maxDays' => 366])) !== []);
check('deliveryEnabled non-bool invalid', RentalQuoteDesk::validateConfig(config(['deliveryEnabled' => 'yes'])) !== []);
check('negative delivery fee invalid', RentalQuoteDesk::validateConfig(config(['deliveryFee' => -1])) !== []);
check('negative threshold invalid', RentalQuoteDesk::validateConfig(config(['freeDeliveryThreshold' => -5])) !== []);
check('threshold 0 valid (never free)', RentalQuoteDesk::validateConfig(config(['freeDeliveryThreshold' => 0])) === []);
check('bad blackout format invalid', RentalQuoteDesk::validateConfig(config(['blackoutDates' => ['15-01-2027']])) !== []);
check('blackout Feb 30 invalid', RentalQuoteDesk::validateConfig(config(['blackoutDates' => ['2027-02-30']])) !== []);
check('duplicate blackout invalid', RentalQuoteDesk::validateConfig(config(['blackoutDates' => ['2027-01-20', '2027-01-20']])) !== []);
check('blackout non-list invalid', RentalQuoteDesk::validateConfig(config(['blackoutDates' => '2027-01-15'])) !== []);
check('no items invalid', RentalQuoteDesk::validateConfig(config(['items' => []])) !== []);
check('duplicate item id invalid', RentalQuoteDesk::validateConfig(config(['items' => [
    ['id' => 'a', 'name' => 'A', 'dailyRate' => 10, 'stock' => 1],
    ['id' => 'a', 'name' => 'B', 'dailyRate' => 10, 'stock' => 1]]])) !== []);
check('bad item id invalid', RentalQuoteDesk::validateConfig(config(['items' => [
    ['id' => 'Bad ID!', 'name' => 'A', 'dailyRate' => 10, 'stock' => 1]]])) !== []);
check('empty item name invalid', RentalQuoteDesk::validateConfig(config(['items' => [
    ['id' => 'a', 'name' => '', 'dailyRate' => 10, 'stock' => 1]]])) !== []);
check('dailyRate 0 invalid', RentalQuoteDesk::validateConfig(config(['items' => [
    ['id' => 'a', 'name' => 'A', 'dailyRate' => 0, 'stock' => 1]]])) !== []);
check('dailyRate negative invalid', RentalQuoteDesk::validateConfig(config(['items' => [
    ['id' => 'a', 'name' => 'A', 'dailyRate' => -10, 'stock' => 1]]])) !== []);
check('weeklyRate 0 invalid', RentalQuoteDesk::validateConfig(config(['items' => [
    ['id' => 'a', 'name' => 'A', 'dailyRate' => 10, 'weeklyRate' => 0, 'stock' => 1]]])) !== []);
check('weeklyRate null valid', RentalQuoteDesk::validateConfig(config(['items' => [
    ['id' => 'a', 'name' => 'A', 'dailyRate' => 10, 'weeklyRate' => null, 'stock' => 1]]])) === []);
check('negative deposit invalid', RentalQuoteDesk::validateConfig(config(['items' => [
    ['id' => 'a', 'name' => 'A', 'dailyRate' => 10, 'depositPerUnit' => -1, 'stock' => 1]]])) !== []);
check('stock 0 invalid', RentalQuoteDesk::validateConfig(config(['items' => [
    ['id' => 'a', 'name' => 'A', 'dailyRate' => 10, 'stock' => 0]]])) !== []);
check('stock fractional invalid', RentalQuoteDesk::validateConfig(config(['items' => [
    ['id' => 'a', 'name' => 'A', 'dailyRate' => 10, 'stock' => 1.5]]])) !== []);
check('huge dailyRate invalid', RentalQuoteDesk::validateConfig(config(['items' => [
    ['id' => 'a', 'name' => 'A', 'dailyRate' => 999999999, 'stock' => 1]]])) !== []);

// --- best-rate unit hire (daily 10, weekly 60) ---
$unitCases = [
    // [days, charge, basis]
    [1, 10.0, '1 day'],
    [5, 50.0, '5 days'],
    [6, 60.0, '1 week'],          // extra week ties 6 daily days
    [7, 60.0, '1 week'],
    [8, 70.0, '1 week + 1 day'],
    [13, 120.0, '2 weeks'],       // 1wk+6d ties 2 weeks; whole weeks win
    [14, 120.0, '2 weeks'],
    [15, 130.0, '2 weeks + 1 day'],
    [20, 180.0, '3 weeks'],
    [21, 180.0, '3 weeks'],
    [30, 260.0, '4 weeks + 2 days'],
];
foreach ($unitCases as [$days, $charge, $basis]) {
    $u = RentalQuoteDesk::unitHire(10, 60, $days);
    eq("unitHire 10/60 {$days}d charge", $u['charge'], $charge);
    eq("unitHire 10/60 {$days}d basis", $u['basis'], $basis);
}
eq('cheaper extra week (6d, weekly 50)', RentalQuoteDesk::unitHire(10, 50, 6), ['charge' => 50.0, 'basis' => '1 week']);
eq('no weekly rate 5d', RentalQuoteDesk::unitHire(10, null, 5), ['charge' => 50.0, 'basis' => '5 days']);
eq('weekly dearer than 7 daily ignored', RentalQuoteDesk::unitHire(10, 100, 7), ['charge' => 70.0, 'basis' => '7 days']);
eq('weekly dearer 14d all daily', RentalQuoteDesk::unitHire(10, 100, 14)['charge'], 140.0);
eq('rounding daily-only 9.99 x3', RentalQuoteDesk::unitHire(9.99, null, 3)['charge'], 29.97);

// --- worked example: 2x chairs + 1x marquee, 8 days, delivery ---
$r = RentalQuoteDesk::quote(config(), input(), $today);
check('worked example ok', $r['ok']);
eq('chairs unit hire 8d (60+12)', $r['lines'][0]['unitHire'], 72.0);
eq('chairs rate basis', $r['lines'][0]['rateBasis'], '1 week + 1 day');
eq('chairs line hire', $r['lines'][0]['hireCharge'], 144.0);
eq('marquee unit hire 8d (340+85)', $r['lines'][1]['unitHire'], 425.0);
eq('hire subtotal', $r['hireSubtotal'], 569.0);
eq('delivery free above threshold', $r['deliveryFee'], 0.0);
eq('deposit total separate', $r['depositTotal'], 280.0);
eq('amount due excludes deposit', $r['amountDue'], 569.0);
eq('total with deposit', $r['totalWithDeposit'], 849.0);
eq('end date inclusive', $r['endDate'], '2027-01-17');
eq('return date', $r['returnDate'], '2027-01-18');
check('reference format', (bool)preg_match('/^RQ-20270110-[0-9A-F]{4}$/', $r['reference']));
eq('reference exact (JS parity)', $r['reference'], 'RQ-20270110-77D8');
check('enquiry honest note', str_contains($r['enquiryText'], 'no payment has been taken'));
check('enquiry nothing reserved', str_contains($r['enquiryText'], 'nothing is reserved yet'));
check('enquiry deposit separate line', str_contains($r['enquiryText'], 'Refundable deposit (separate'));
check('whatsapp url digits only', str_starts_with($r['whatsappUrl'], 'https://wa.me/15550102030?text='));
check('mailto url', str_starts_with($r['mailtoUrl'], 'mailto:hire@example.com?subject='));
eq('reference deterministic', RentalQuoteDesk::quote(config(), input(), $today)['reference'], $r['reference']);
check('reference changes with quantity',
    RentalQuoteDesk::quote(config(), input(['lines' => [['itemId' => 'marquee-3x6', 'quantity' => 2]]]), $today)['reference'] !== $r['reference']);
check('reference same regardless of line order',
    RentalQuoteDesk::quote(config(), input(['lines' => array_reverse(input()['lines'])]), $today)['reference'] === $r['reference']);

// --- delivery fee / threshold ---
$r = RentalQuoteDesk::quote(config(), input([
    'lines' => [['itemId' => 'pa-speaker', 'quantity' => 1]], 'days' => 1]), $today);
eq('small hire subtotal', $r['hireSubtotal'], 35.0);
eq('delivery fee charged under threshold', $r['deliveryFee'], 25.0);
eq('amount due includes delivery not deposit', $r['amountDue'], 60.0);
eq('deposit still separate', $r['depositTotal'], 150.0);
eq('total with deposit', $r['totalWithDeposit'], 210.0);

$thresholdConfig = config(['items' => [
    ['id' => 'exact', 'name' => 'Exact', 'dailyRate' => 200, 'weeklyRate' => null, 'depositPerUnit' => 0, 'stock' => 2],
    ['id' => 'under', 'name' => 'Under', 'dailyRate' => 199.99, 'weeklyRate' => null, 'depositPerUnit' => 0, 'stock' => 2],
]]);
$r = RentalQuoteDesk::quote($thresholdConfig, input([
    'lines' => [['itemId' => 'exact', 'quantity' => 1]], 'days' => 1]), $today);
eq('free delivery at exact threshold', $r['deliveryFee'], 0.0);
$r = RentalQuoteDesk::quote($thresholdConfig, input([
    'lines' => [['itemId' => 'under', 'quantity' => 1]], 'days' => 1]), $today);
eq('delivery charged 1 cent under threshold', $r['deliveryFee'], 25.0);
$r = RentalQuoteDesk::quote(config(['freeDeliveryThreshold' => 0]), input(), $today);
eq('threshold 0 never free', $r['deliveryFee'], 25.0);
$r = RentalQuoteDesk::quote(config(), input(['fulfilment' => 'collect']), $today);
eq('collect no delivery fee', $r['deliveryFee'], 0.0);
check('collect enquiry line', str_contains($r['enquiryText'], 'Collection: no delivery fee'));
$r = RentalQuoteDesk::quote(config(['deliveryEnabled' => false]), input(), $today);
check('delivery chosen but disabled rejected', !$r['ok'] && hasError($r, 'Delivery is not available'));

// --- duplicate lines merged ---
$r = RentalQuoteDesk::quote(config(), input([
    'lines' => [['itemId' => 'cargo-bike', 'quantity' => 1], ['itemId' => 'cargo-bike', 'quantity' => 2]],
    'days' => 2, 'fulfilment' => 'collect']), $today);
check('duplicate lines merged ok', $r['ok']);
eq('merged single line', count($r['lines']), 1);
eq('merged quantity', $r['lines'][0]['quantity'], 3);
eq('merged hire (25x2x3)', $r['hireSubtotal'], 150.0);
eq('merged deposit (250x3)', $r['depositTotal'], 750.0);
$r = RentalQuoteDesk::quote(config(), input([
    'lines' => [['itemId' => 'cargo-bike', 'quantity' => 2], ['itemId' => 'cargo-bike', 'quantity' => 2]]]), $today);
check('merged over stock rejected', !$r['ok'] && hasError($r, 'Only 3'));

// --- stock / quantity validation ---
$r = RentalQuoteDesk::quote(config(), input(['lines' => [['itemId' => 'marquee-3x6', 'quantity' => 4]]]), $today);
check('quantity at stock ok', $r['ok']);
$r = RentalQuoteDesk::quote(config(), input(['lines' => [['itemId' => 'marquee-3x6', 'quantity' => 5]]]), $today);
check('quantity over stock rejected', !$r['ok'] && hasError($r, 'Only 4'));
foreach ([0, -1, 1.5, 'two', null, true, [2], 999999999] as $badQty) {
    $r = RentalQuoteDesk::quote(config(), input(['lines' => [['itemId' => 'marquee-3x6', 'quantity' => $badQty]]]), $today);
    check('bad quantity rejected ' . var_export($badQty, true), !$r['ok']);
}
$r = RentalQuoteDesk::quote(config(), input(['lines' => [['itemId' => 'marquee-3x6', 'quantity' => '2']]]), $today);
check('numeric string quantity ok', $r['ok'] && $r['lines'][0]['quantity'] === 2);
$r = RentalQuoteDesk::quote(config(), input(['lines' => []]), $today);
check('empty lines rejected', !$r['ok'] && hasError($r, 'at least one item'));
$r = RentalQuoteDesk::quote(config(), input(['lines' => [['itemId' => 'nope', 'quantity' => 1]]]), $today);
check('unknown item rejected', !$r['ok'] && hasError($r, 'not available'));
$r = RentalQuoteDesk::quote(config(), input(['lines' => 'marquee']), $today);
check('lines wrong type rejected', !$r['ok']);
$r = RentalQuoteDesk::quote(config(), input(['lines' => ['junk']]), $today);
check('line wrong type rejected', !$r['ok']);

// --- dates: past, lead time, blackout, leap year ---
$r = RentalQuoteDesk::quote(config(), input(['startDate' => '2026-12-31']), $today);
check('past start rejected', !$r['ok'] && hasError($r, 'in the past'));
$r = RentalQuoteDesk::quote(config(), input(['startDate' => '2027-01-02']), $today);
check('inside lead time rejected', !$r['ok'] && hasError($r, 'notice'));
$r = RentalQuoteDesk::quote(config(), input(['startDate' => '2027-01-03', 'days' => 1]), $today);
check('lead-time boundary (today+2) ok', $r['ok']);
$r = RentalQuoteDesk::quote(config(['leadTimeDays' => 0]), input(['startDate' => '2027-01-01', 'days' => 1]), $today);
check('lead 0 same-day ok', $r['ok']);
foreach (['2027-02-30', '2027-13-01', '10/01/2027', '2027-1-10', '', null, 20270110, ['2027-01-10']] as $badDate) {
    $r = RentalQuoteDesk::quote(config(), input(['startDate' => $badDate]), $today);
    check('bad start date rejected ' . var_export($badDate, true), !$r['ok']);
}
// blackout 2027-01-20: first / middle / last day of hire, and just outside
$r = RentalQuoteDesk::quote(config(), input(['startDate' => '2027-01-20', 'days' => 1]), $today);
check('blackout first day rejected', !$r['ok'] && hasError($r, 'closed on 2027-01-20'));
$r = RentalQuoteDesk::quote(config(), input(['startDate' => '2027-01-19', 'days' => 3]), $today);
check('blackout middle day rejected', !$r['ok'] && hasError($r, 'closed on 2027-01-20'));
$r = RentalQuoteDesk::quote(config(), input(['startDate' => '2027-01-18', 'days' => 3]), $today);
check('blackout last day rejected', !$r['ok'] && hasError($r, 'closed on 2027-01-20'));
$r = RentalQuoteDesk::quote(config(), input(['startDate' => '2027-01-17', 'days' => 3]), $today);
check('hire ending day before blackout ok', $r['ok']);
$r = RentalQuoteDesk::quote(config(), input(['startDate' => '2027-01-21', 'days' => 2]), $today);
check('hire starting day after blackout ok', $r['ok']);
$r = RentalQuoteDesk::quote(config(), input(['startDate' => '2027-01-19', 'days' => 1]), $today);
check('return on blackout day ok (not a hire day)', $r['ok'] && $r['returnDate'] === '2027-01-20');
// leap year: 2028 is a leap year
$r = RentalQuoteDesk::quote(config(['blackoutDates' => []]),
    input(['startDate' => '2028-02-28', 'days' => 2]), '2028-02-01');
check('leap hire ok', $r['ok']);
eq('leap end date Feb 29', $r['endDate'], '2028-02-29');
eq('leap return date Mar 1', $r['returnDate'], '2028-03-01');
$r = RentalQuoteDesk::quote(config(['blackoutDates' => []]),
    input(['startDate' => '2027-02-28', 'days' => 1]), '2027-02-01');
eq('non-leap return Mar 1', $r['returnDate'], '2027-03-01');
$r = RentalQuoteDesk::quote(config(), input(['startDate' => '2027-12-31', 'days' => 2]), '2027-12-01');
eq('year boundary end date', $r['endDate'], '2028-01-01');
eq('year boundary return', $r['returnDate'], '2028-01-02');

// --- days validation ---
foreach ([0, -3, 1.5, 'eight', null, true, 999999999] as $badDays) {
    $r = RentalQuoteDesk::quote(config(), input(['days' => $badDays]), $today);
    check('bad days rejected ' . var_export($badDays, true), !$r['ok']);
}
$r = RentalQuoteDesk::quote(config(), input(['days' => 31]), $today);
check('days over max rejected', !$r['ok'] && hasError($r, 'between 1 and 30'));
$r = RentalQuoteDesk::quote(config(['minDays' => 3]), input(['days' => 2]), $today);
check('days under min rejected', !$r['ok'] && hasError($r, 'between 3 and 30'));
$r = RentalQuoteDesk::quote(config(['blackoutDates' => []]), input(['days' => 30]), $today);
check('days at max ok', $r['ok']);
$r = RentalQuoteDesk::quote(config(), input(['days' => '8']), $today);
check('numeric string days ok', $r['ok'] && $r['days'] === 8);

// --- fulfilment / name / contact links ---
$r = RentalQuoteDesk::quote(config(), input(['fulfilment' => 'post']), $today);
check('bad fulfilment rejected', !$r['ok']);
$r = RentalQuoteDesk::quote(config(), input(['customerName' => '']), $today);
check('empty customer name ok', $r['ok'] && !str_contains($r['enquiryText'], 'Name:'));
$r = RentalQuoteDesk::quote(config(), input(['customerName' => str_repeat('a', 81)]), $today);
check('long customer name rejected', !$r['ok']);
$r = RentalQuoteDesk::quote(config(), input(['customerName' => ['Alex']]), $today);
check('array customer name rejected', !$r['ok']);
$r = RentalQuoteDesk::quote(config(['whatsappNumber' => '', 'contactEmail' => '']), input(), $today);
check('no whatsapp no link', $r['ok'] && $r['whatsappUrl'] === null);
check('no email no mailto', $r['mailtoUrl'] === null);

// --- daily-only item, zero deposit ---
$r = RentalQuoteDesk::quote(config(), input([
    'lines' => [['itemId' => 'daily-only', 'quantity' => 2]], 'days' => 9, 'fulfilment' => 'collect']), $today);
check('daily-only ok', $r['ok']);
eq('daily-only hire 10x9x2', $r['hireSubtotal'], 180.0);
eq('zero deposit', $r['depositTotal'], 0.0);
eq('due equals total with zero deposit', $r['amountDue'], $r['totalWithDeposit']);

// --- XSS-ish strings stay raw in plain text, encoded in links ---
$xss = '<script>alert(1)</script>';
$r = RentalQuoteDesk::quote(config(), input(['customerName' => $xss]), $today);
check('xss name quote still ok', $r['ok']);
check('xss raw in plain-text enquiry', str_contains($r['enquiryText'], $xss));
check('xss encoded in whatsapp url', !str_contains($r['whatsappUrl'], '<script>')
    && str_contains($r['whatsappUrl'], rawurlencode($xss)));
check('xss encoded in mailto url', !str_contains($r['mailtoUrl'], '<script>'));

// --- invalid config / wrong-type input never throws ---
$r = RentalQuoteDesk::quote(config(['items' => []]), input(), $today);
check('invalid config rejected with errors', !$r['ok'] && $r['errors'] !== []);
$r = RentalQuoteDesk::quote([], [], $today);
check('empty config+input no exception', !$r['ok']);
$r = RentalQuoteDesk::quote(config(), [], $today);
check('empty input no exception', !$r['ok'] && count($r['errors']) >= 3);
$r = RentalQuoteDesk::quote(config(), input(), 'not-a-date');
check('invalid today rejected', !$r['ok']);
eq('formatMoney thousands', RentalQuoteDesk::formatMoney('$', 1234.5), '$1,234.50');
eq('formatMoney zero', RentalQuoteDesk::formatMoney('£', 0), '£0.00');
check('isValidDate Feb 29 leap', RentalQuoteDesk::isValidDate('2028-02-29'));
check('isValidDate Feb 29 non-leap false', !RentalQuoteDesk::isValidDate('2027-02-29'));

echo "\nPHP: $pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);
