<?php

namespace georgecstead\rentalquotedesk\models;

use craft\base\Model;
use georgecstead\rentalquotedesk\services\RentalQuoteDesk;

/**
 * Rental Quote Desk settings, edited in Settings → Plugins.
 * Hire items and blackout dates are stored as validated JSON so agencies
 * can version them in project config; validation reuses
 * RentalQuoteDesk::validateConfig(), the same rules the widget uses.
 *
 * The plugin builds hire quote enquiries only: no payment is taken and
 * no availability or stock is reserved — the business confirms
 * availability and the refundable deposit itself.
 */
class Settings extends Model
{
    public string $businessName = 'Riverside Hire Co.';
    public string $currencySymbol = '$';
    public string $currencyCode = 'USD';
    public string $whatsappNumber = '';
    public string $contactEmail = '';
    public int $leadTimeDays = 2;
    public int $minDays = 1;
    public int $maxDays = 30;
    public bool $deliveryEnabled = true;
    public float $deliveryFee = 25.0;

    /** @var float hire subtotal at/above which delivery is free; 0 = never free */
    public float $freeDeliveryThreshold = 200.0;

    /** @var string JSON list of YYYY-MM-DD closed dates */
    public string $blackoutDatesJson = '[]';

    /** @var string JSON list of hire items; weeklyRate null = daily rate only */
    public string $itemsJson = '[{"id":"folding-chairs-10","name":"Folding Chairs (pack of 10)","description":"Sturdy folding chairs, in packs of ten","category":"Party hire","dailyRate":12,"weeklyRate":60,"depositPerUnit":40,"stock":20},{"id":"marquee-3x6","name":"Marquee 3m x 6m","description":"Weatherproof marquee with side walls","category":"Party hire","dailyRate":85,"weeklyRate":340,"depositPerUnit":200,"stock":4},{"id":"pa-speaker","name":"PA Speaker with Stand","description":"Bluetooth PA speaker, stand and microphone","category":"Audio","dailyRate":35,"weeklyRate":140,"depositPerUnit":150,"stock":6},{"id":"cargo-bike","name":"Cargo Bike","description":"Electric cargo bike with child seats and lock","category":"Bikes","dailyRate":25,"weeklyRate":110,"depositPerUnit":250,"stock":3}]';

    public string $termsText = 'Quotes are enquiries only — availability is confirmed by the '
        . 'business before anything is reserved. The refundable deposit is returned on safe '
        . 'return of the equipment. Please quote your enquiry reference.';

    public function rules(): array
    {
        return [
            [['businessName', 'currencySymbol', 'currencyCode'], 'required'],
            [['currencyCode'], 'string', 'length' => 3],
            [['leadTimeDays', 'minDays', 'maxDays'], 'integer'],
            [['deliveryFee', 'freeDeliveryThreshold'], 'number'],
            [['deliveryEnabled'], 'boolean'],
            [['itemsJson'], 'validateItemsJson'],
        ];
    }

    public function validateItemsJson(string $attribute): void
    {
        if (!is_array(json_decode($this->itemsJson, true))) {
            $this->addError($attribute, 'Hire items must be a JSON list of item objects.');
            return;
        }
        if (!is_array(json_decode($this->blackoutDatesJson, true))) {
            $this->addError($attribute, 'Blackout dates must be a JSON list of dates, e.g. ["2026-12-25"].');
            return;
        }
        foreach (RentalQuoteDesk::validateConfig($this->toConfig()) as $error) {
            $this->addError($attribute, $error);
        }
    }

    /** Config array consumed by RentalQuoteDesk and the frontend widget. */
    public function toConfig(): array
    {
        return [
            'businessName' => $this->businessName,
            'currencySymbol' => $this->currencySymbol,
            'currencyCode' => strtoupper($this->currencyCode),
            'whatsappNumber' => $this->whatsappNumber,
            'contactEmail' => $this->contactEmail,
            'leadTimeDays' => $this->leadTimeDays,
            'minDays' => $this->minDays,
            'maxDays' => $this->maxDays,
            'deliveryEnabled' => $this->deliveryEnabled,
            'deliveryFee' => $this->deliveryFee,
            'freeDeliveryThreshold' => $this->freeDeliveryThreshold,
            'blackoutDates' => json_decode($this->blackoutDatesJson, true) ?: [],
            'termsText' => $this->termsText,
            'items' => json_decode($this->itemsJson, true) ?: [],
        ];
    }
}
