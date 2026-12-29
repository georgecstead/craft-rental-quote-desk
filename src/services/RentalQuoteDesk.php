<?php

namespace georgecstead\rentalquotedesk\services;

/**
 * Rental Quote Desk core logic. Pure PHP with no Craft dependencies so it
 * can be unit-tested standalone; the frontend JS mirrors quote() exactly.
 *
 * Honest scope: this builds a hire quote ENQUIRY only. No payment is
 * taken, no availability or stock is reserved, no visitor data is stored
 * and no external requests are made. The business confirms availability
 * and the refundable deposit itself.
 */
class RentalQuoteDesk
{
    public const FULFILMENT = ['collect', 'delivery'];
    public const MAX_NAME_LENGTH = 80;
    public const MAX_LINES = 50;

    /** @return string[] validation errors (empty = valid) */
    public static function validateConfig(array $config): array
    {
        $errors = [];

        $businessName = $config['businessName'] ?? null;
        if (!is_string($businessName) || trim($businessName) === '' || self::len($businessName) > 120) {
            $errors[] = 'Business name is required (max 120 characters).';
        }

        $symbol = $config['currencySymbol'] ?? null;
        if (!is_string($symbol) || trim($symbol) === '' || self::len($symbol) > 5) {
            $errors[] = 'Currency symbol is required (max 5 characters).';
        }

        $code = $config['currencyCode'] ?? null;
        if (!is_string($code) || !preg_match('/^[A-Za-z]{3}$/', $code)) {
            $errors[] = 'Currency code must be a 3-letter ISO code.';
        }

        $whatsapp = $config['whatsappNumber'] ?? '';
        if (!is_string($whatsapp)) {
            $errors[] = 'WhatsApp number must be a string.';
        } elseif (trim($whatsapp) !== '') {
            $digits = preg_replace('/\D+/', '', $whatsapp);
            if (!preg_match('/^\+?[\d\s\-()]+$/', trim($whatsapp)) || strlen($digits) < 7 || strlen($digits) > 15) {
                $errors[] = 'WhatsApp number must contain 7 to 15 digits.';
            }
        }

        $email = $config['contactEmail'] ?? '';
        if (!is_string($email) || (trim($email) !== '' && !self::isEmail(trim($email)))) {
            $errors[] = 'Contact email must be a valid email address.';
        }

        if (!self::isIntIn($config['leadTimeDays'] ?? null, 0, 365)) {
            $errors[] = 'Lead time days must be a whole number from 0 to 365.';
        }
        $minDays = $config['minDays'] ?? null;
        $maxDays = $config['maxDays'] ?? null;
        if (!self::isIntIn($minDays, 1, 365)) {
            $errors[] = 'Minimum hire days must be a whole number from 1 to 365.';
        }
        if (!self::isIntIn($maxDays, 1, 365)) {
            $errors[] = 'Maximum hire days must be a whole number from 1 to 365.';
        } elseif (self::isIntIn($minDays, 1, 365) && (int)$maxDays < (int)$minDays) {
            $errors[] = 'Maximum hire days must be at least the minimum hire days.';
        }

        if (!is_bool($config['deliveryEnabled'] ?? null)) {
            $errors[] = 'Delivery enabled must be true or false.';
        }
        $deliveryFee = $config['deliveryFee'] ?? null;
        if (!self::isMoney($deliveryFee) || (float)$deliveryFee < 0) {
            $errors[] = 'Delivery fee must be zero or more.';
        }
        $threshold = $config['freeDeliveryThreshold'] ?? null;
        if (!self::isMoney($threshold) || (float)$threshold < 0) {
            $errors[] = 'Free delivery threshold must be zero or more (0 means delivery is never free).';
        }

        $blackout = $config['blackoutDates'] ?? [];
        if (!is_array($blackout) || count($blackout) > 366) {
            $errors[] = 'Blackout dates must be a list of at most 366 dates.';
        } else {
            $seen = [];
            foreach ($blackout as $date) {
                if (!is_string($date) || !self::isValidDate($date)) {
                    $errors[] = 'Blackout dates must be valid dates (YYYY-MM-DD).';
                    break;
                }
                if (isset($seen[$date])) {
                    $errors[] = 'Blackout dates must not repeat.';
                    break;
                }
                $seen[$date] = true;
            }
        }

        $terms = $config['termsText'] ?? '';
        if (!is_string($terms) || self::len($terms) > 2000) {
            $errors[] = 'Terms text must be a string of at most 2000 characters.';
        }

        $items = $config['items'] ?? null;
        if (!is_array($items) || $items === [] || count($items) > 100) {
            $errors[] = 'At least one hire item is required (max 100).';
        } else {
            $seenIds = [];
            foreach ($items as $i => $item) {
                $label = 'Item ' . ($i + 1);
                if (!is_array($item)) {
                    $errors[] = "$label must be an object.";
                    continue;
                }
                $id = $item['id'] ?? null;
                if (!is_string($id) || !preg_match('/^[a-z0-9][a-z0-9\-_]*$/', $id)) {
                    $errors[] = "$label id must use lowercase letters, numbers, hyphens or underscores.";
                } elseif (isset($seenIds[$id])) {
                    $errors[] = "$label id '$id' is used more than once.";
                } else {
                    $seenIds[$id] = true;
                }
                $name = $item['name'] ?? null;
                if (!is_string($name) || trim($name) === '' || self::len($name) > 100) {
                    $errors[] = "$label name is required (max 100 characters).";
                }
                $description = $item['description'] ?? '';
                if (!is_string($description) || self::len($description) > 300) {
                    $errors[] = "$label description must be at most 300 characters.";
                }
                $category = $item['category'] ?? '';
                if (!is_string($category) || self::len($category) > 60) {
                    $errors[] = "$label category must be at most 60 characters.";
                }
                $daily = $item['dailyRate'] ?? null;
                if (!self::isMoney($daily) || (float)$daily <= 0) {
                    $errors[] = "$label dailyRate must be greater than zero.";
                }
                $weekly = $item['weeklyRate'] ?? null;
                if ($weekly !== null && (!self::isMoney($weekly) || (float)$weekly <= 0)) {
                    $errors[] = "$label weeklyRate must be greater than zero, or null for no weekly rate.";
                }
                $deposit = $item['depositPerUnit'] ?? 0;
                if (!self::isMoney($deposit) || (float)$deposit < 0) {
                    $errors[] = "$label depositPerUnit must be zero or more.";
                }
                if (!self::isIntIn($item['stock'] ?? null, 1, 10000)) {
                    $errors[] = "$label stock must be a whole number from 1 to 10000.";
                }
            }
        }

        return $errors;
    }

    /**
     * Best-rate hire charge for ONE unit over $days days: the cheapest of
     * all-daily, whole weeks + remaining days, and rounding up to whole
     * weeks (an extra week can be cheaper than the remaining days).
     *
     * @return array{charge:float,basis:string} basis e.g. "1 week + 1 day"
     */
    public static function unitHire(float $dailyRate, ?float $weeklyRate, int $days): array
    {
        $daily = round($dailyRate, 2);
        if ($weeklyRate === null) {
            return ['charge' => round($days * $daily, 2), 'basis' => self::daysLabel($days)];
        }
        $weekly = round($weeklyRate, 2);
        $wholeWeeks = intdiv($days, 7);
        $remainder = $days % 7;
        // Tie preference: whole weeks, then weeks+days, then all-daily.
        $best = round((int)ceil($days / 7) * $weekly, 2);
        $basis = self::weeksLabel((int)ceil($days / 7));
        $mixed = round($wholeWeeks * $weekly + $remainder * $daily, 2);
        if ($mixed < $best) {
            $best = $mixed;
            $basis = $wholeWeeks > 0
                ? self::weeksLabel($wholeWeeks) . ($remainder > 0 ? ' + ' . self::daysLabel($remainder) : '')
                : self::daysLabel($days);
        }
        $allDaily = round($days * $daily, 2);
        if ($allDaily < $best) {
            $best = $allDaily;
            $basis = self::daysLabel($days);
        }
        return ['charge' => $best, 'basis' => $basis];
    }

    /**
     * Build a hire quote enquiry. Never throws on bad input.
     *
     * @return array{ok:bool,errors:string[],reference:?string,lines:array,
     *   hireSubtotal:?float,deliveryFee:?float,depositTotal:?float,
     *   amountDue:?float,totalWithDeposit:?float,startDate:?string,
     *   endDate:?string,returnDate:?string,days:?int,fulfilment:?string,
     *   enquiryText:?string,whatsappUrl:?string,mailtoUrl:?string}
     */
    public static function quote(array $config, array $input, ?string $today = null): array
    {
        $fail = static fn(array $errors): array => [
            'ok' => false,
            'errors' => $errors,
            'reference' => null,
            'lines' => [],
            'hireSubtotal' => null,
            'deliveryFee' => null,
            'depositTotal' => null,
            'amountDue' => null,
            'totalWithDeposit' => null,
            'startDate' => null,
            'endDate' => null,
            'returnDate' => null,
            'days' => null,
            'fulfilment' => null,
            'enquiryText' => null,
            'whatsappUrl' => null,
            'mailtoUrl' => null,
        ];

        $configErrors = self::validateConfig($config);
        if ($configErrors !== []) {
            return $fail($configErrors);
        }

        $today ??= date('Y-m-d');
        if (!self::isValidDate($today)) {
            return $fail(['Invalid reference date.']);
        }

        $errors = [];
        $itemsById = [];
        foreach ($config['items'] as $item) {
            $itemsById[$item['id']] = $item;
        }

        // --- lines (duplicate item lines are merged) ---
        $merged = []; // itemId => quantity, first-seen order
        $rawLines = $input['lines'] ?? null;
        if (!is_array($rawLines) || $rawLines === []) {
            $errors[] = 'Please choose at least one item to hire.';
        } elseif (count($rawLines) > self::MAX_LINES) {
            $errors[] = 'Too many lines (max ' . self::MAX_LINES . ').';
        } else {
            foreach ($rawLines as $line) {
                if (!is_array($line)) {
                    $errors[] = 'Each line must choose an item and a quantity.';
                    continue;
                }
                $itemId = $line['itemId'] ?? null;
                if (!is_string($itemId) || !isset($itemsById[$itemId])) {
                    $errors[] = 'One of the chosen items is not available.';
                    continue;
                }
                $quantity = self::parseWhole($line['quantity'] ?? null);
                if ($quantity === null || $quantity < 1) {
                    $errors[] = 'Quantity for ' . trim($itemsById[$itemId]['name'])
                        . ' must be a whole number of at least 1.';
                    continue;
                }
                $merged[$itemId] = ($merged[$itemId] ?? 0) + $quantity;
            }
            foreach ($merged as $itemId => $quantity) {
                $stock = (int)$itemsById[$itemId]['stock'];
                if ($quantity > $stock) {
                    $errors[] = 'Only ' . $stock . ' × ' . trim($itemsById[$itemId]['name'])
                        . ' available to hire.';
                }
            }
        }

        // --- dates and duration ---
        $startDate = $input['startDate'] ?? null;
        if (!is_string($startDate) || !self::isValidDate($startDate)) {
            $errors[] = 'Start date must be a valid date (YYYY-MM-DD).';
            $startDate = null;
        } elseif ($startDate < $today) {
            $errors[] = 'Start date cannot be in the past.';
        } elseif ($startDate < self::addDays($today, (int)$config['leadTimeDays'])) {
            $errors[] = 'We need at least ' . (int)$config['leadTimeDays']
                . ' day' . ((int)$config['leadTimeDays'] === 1 ? '' : 's')
                . ' notice — earliest start is ' . self::addDays($today, (int)$config['leadTimeDays']) . '.';
        }

        $days = self::parseWhole($input['days'] ?? null);
        if ($days === null) {
            $errors[] = 'Hire length must be a whole number of days.';
        } elseif ($days < (int)$config['minDays'] || $days > (int)$config['maxDays']) {
            $errors[] = 'Hire length must be between ' . (int)$config['minDays']
                . ' and ' . (int)$config['maxDays'] . ' days.';
        }

        if ($startDate !== null && $days !== null && $days >= 1 && $days <= 366
            && !empty($config['blackoutDates'])) {
            $blackout = array_flip($config['blackoutDates']);
            for ($offset = 0; $offset < $days; $offset++) {
                $date = self::addDays($startDate, $offset);
                if (isset($blackout[$date])) {
                    $errors[] = 'We are closed on ' . $date . ' — please choose dates that avoid it.';
                    break;
                }
            }
        }

        // --- fulfilment ---
        $fulfilment = $input['fulfilment'] ?? null;
        if (!is_string($fulfilment) || !in_array($fulfilment, self::FULFILMENT, true)) {
            $errors[] = 'Please choose collection or delivery.';
            $fulfilment = null;
        } elseif ($fulfilment === 'delivery' && $config['deliveryEnabled'] !== true) {
            $errors[] = 'Delivery is not available — collection only.';
        }

        $customerName = self::cleanText($input['customerName'] ?? '');
        if ($customerName === null) {
            $errors[] = 'Your name must be text.';
            $customerName = '';
        } elseif (self::len($customerName) > self::MAX_NAME_LENGTH) {
            $errors[] = 'Your name must be at most ' . self::MAX_NAME_LENGTH . ' characters.';
        }

        if ($errors !== []) {
            return $fail($errors);
        }

        // --- pricing ---
        $lines = [];
        $hireSubtotal = 0.0;
        $depositTotal = 0.0;
        foreach ($merged as $itemId => $quantity) {
            $item = $itemsById[$itemId];
            $daily = round((float)$item['dailyRate'], 2);
            $weekly = isset($item['weeklyRate']) && $item['weeklyRate'] !== null
                ? round((float)$item['weeklyRate'], 2) : null;
            $depositPerUnit = round((float)($item['depositPerUnit'] ?? 0), 2);
            $unit = self::unitHire($daily, $weekly, $days);
            $hireCharge = round($unit['charge'] * $quantity, 2);
            $deposit = round($depositPerUnit * $quantity, 2);
            $hireSubtotal = round($hireSubtotal + $hireCharge, 2);
            $depositTotal = round($depositTotal + $deposit, 2);
            $lines[] = [
                'itemId' => $itemId,
                'name' => trim($item['name']),
                'category' => trim((string)($item['category'] ?? '')),
                'quantity' => $quantity,
                'dailyRate' => $daily,
                'weeklyRate' => $weekly,
                'depositPerUnit' => $depositPerUnit,
                'unitHire' => $unit['charge'],
                'rateBasis' => $unit['basis'],
                'hireCharge' => $hireCharge,
                'deposit' => $deposit,
            ];
        }

        $deliveryFee = 0.0;
        if ($fulfilment === 'delivery') {
            $threshold = round((float)$config['freeDeliveryThreshold'], 2);
            $deliveryFee = ($threshold > 0 && $hireSubtotal >= $threshold)
                ? 0.0
                : round((float)$config['deliveryFee'], 2);
        }
        $amountDue = round($hireSubtotal + $deliveryFee, 2);
        $totalWithDeposit = round($amountDue + $depositTotal, 2);
        $endDate = self::addDays($startDate, $days - 1);
        $returnDate = self::addDays($startDate, $days);

        $canonicalLines = [];
        foreach ($lines as $line) {
            $canonicalLines[] = $line['itemId'] . ':' . $line['quantity'];
        }
        sort($canonicalLines);
        $reference = self::reference([
            implode(',', $canonicalLines), $startDate, $days, $fulfilment, $customerName,
            number_format($hireSubtotal, 2, '.', ''),
            number_format($depositTotal, 2, '.', ''),
            number_format($amountDue, 2, '.', ''),
        ], $startDate);

        $symbol = $config['currencySymbol'];
        $text = [
            'Hire quote enquiry ' . $reference . ' — ' . trim($config['businessName']),
        ];
        if ($customerName !== '') {
            $text[] = 'Name: ' . $customerName;
        }
        $text[] = 'Hire from ' . $startDate . ' to ' . $endDate . ' (' . self::daysLabel($days)
            . '), return on ' . $returnDate . '.';
        foreach ($lines as $line) {
            $text[] = $line['quantity'] . ' × ' . $line['name'] . ' (' . $line['rateBasis']
                . ' at ' . self::formatMoney($symbol, $line['unitHire']) . ' each): '
                . self::formatMoney($symbol, $line['hireCharge'])
                . ($line['deposit'] > 0
                    ? ' + ' . self::formatMoney($symbol, $line['deposit']) . ' refundable deposit'
                    : '');
        }
        $text[] = 'Hire subtotal: ' . self::formatMoney($symbol, $hireSubtotal);
        $text[] = $fulfilment === 'delivery'
            ? 'Delivery: ' . ($deliveryFee > 0 ? self::formatMoney($symbol, $deliveryFee) : 'Free')
            : 'Collection: no delivery fee';
        $text[] = 'Amount due for hire: ' . self::formatMoney($symbol, $amountDue);
        $text[] = 'Refundable deposit (separate, returned on safe return): '
            . self::formatMoney($symbol, $depositTotal);
        $text[] = 'Total including deposit: ' . self::formatMoney($symbol, $totalWithDeposit);
        $text[] = 'This is an enquiry only — no payment has been taken and nothing is '
            . 'reserved yet. ' . trim($config['businessName'])
            . ' will confirm availability and the deposit.';
        $enquiryText = implode("\n", $text);

        $whatsappUrl = null;
        $digits = preg_replace('/\D+/', '', (string)($config['whatsappNumber'] ?? ''));
        if ($digits !== '') {
            $whatsappUrl = 'https://wa.me/' . $digits . '?text=' . rawurlencode($enquiryText);
        }

        $mailtoUrl = null;
        $contactEmail = trim((string)($config['contactEmail'] ?? ''));
        if ($contactEmail !== '') {
            $mailtoUrl = 'mailto:' . $contactEmail
                . '?subject=' . rawurlencode('Hire quote enquiry ' . $reference)
                . '&body=' . rawurlencode($enquiryText);
        }

        return [
            'ok' => true,
            'errors' => [],
            'reference' => $reference,
            'lines' => $lines,
            'hireSubtotal' => $hireSubtotal,
            'deliveryFee' => $deliveryFee,
            'depositTotal' => $depositTotal,
            'amountDue' => $amountDue,
            'totalWithDeposit' => $totalWithDeposit,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'returnDate' => $returnDate,
            'days' => $days,
            'fulfilment' => $fulfilment,
            'enquiryText' => $enquiryText,
            'whatsappUrl' => $whatsappUrl,
            'mailtoUrl' => $mailtoUrl,
        ];
    }

    /** Deterministic enquiry reference, e.g. RQ-20270110-9F3A. Not a booking. */
    public static function reference(array $parts, string $startDate): string
    {
        $canonical = implode('|', array_map(
            static fn($part): string => is_float($part) ? number_format($part, 2, '.', '') : (string)$part,
            $parts
        ));
        // FNV-1a 32-bit, mirrored in JS so both sides agree.
        $hash = 2166136261;
        $length = strlen($canonical);
        for ($i = 0; $i < $length; $i++) {
            $hash ^= ord($canonical[$i]);
            $hash = ($hash * 16777619) & 0xFFFFFFFF;
        }
        return 'RQ-' . str_replace('-', '', $startDate) . '-'
            . strtoupper(substr(str_pad(dechex($hash), 8, '0', STR_PAD_LEFT), 0, 4));
    }

    public static function formatMoney(string $symbol, float $amount): string
    {
        $rounded = round($amount, 2);
        $sign = $rounded < 0 ? '-' : '';
        return $sign . $symbol . number_format(abs($rounded), 2, '.', ',');
    }

    public static function isValidDate(string $date): bool
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
            return false;
        }
        return checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
    }

    public static function addDays(string $date, int $days): string
    {
        $dt = new \DateTimeImmutable($date . 'T00:00:00+00:00');
        return $dt->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d');
    }

    private static function daysLabel(int $days): string
    {
        return $days . ' day' . ($days === 1 ? '' : 's');
    }

    private static function weeksLabel(int $weeks): string
    {
        return $weeks . ' week' . ($weeks === 1 ? '' : 's');
    }

    /** Whole number from int/float/numeric-string input; null otherwise. */
    private static function parseWhole(mixed $value): ?int
    {
        if (is_bool($value) || $value === null || $value === '' || !is_numeric($value)) {
            return null;
        }
        $float = (float)$value;
        if (!is_finite($float) || $float !== floor($float) || abs($float) > 1000000) {
            return null;
        }
        return (int)$float;
    }

    private static function isMoney(mixed $value): bool
    {
        return !is_bool($value) && is_numeric($value) && is_finite((float)$value)
            && abs((float)$value) <= 100000;
    }

    private static function isIntIn(mixed $value, int $min, int $max): bool
    {
        if (is_bool($value) || !is_numeric($value) || (float)$value !== floor((float)$value)) {
            return false;
        }
        return (int)$value >= $min && (int)$value <= $max;
    }

    private static function isEmail(string $email): bool
    {
        return strlen($email) <= 254
            && (bool)preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]+$/', $email);
    }

    private static function cleanText(mixed $value): ?string
    {
        if (is_bool($value) || (!is_string($value) && !is_numeric($value))) {
            return null;
        }
        return trim((string)$value);
    }

    private static function len(string $value): int
    {
        return function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);
    }
}
