<?php

namespace georgecstead\rentalquotedesk\variables;

use Craft;
use georgecstead\rentalquotedesk\assets\RentalQuoteDeskAsset;
use georgecstead\rentalquotedesk\Plugin;
use georgecstead\rentalquotedesk\services\RentalQuoteDesk;
use Twig\Markup;

class RentalQuoteDeskVariable
{
    /** Full plugin config (items, rates, deposits, delivery, blackout dates). */
    public function config(): array
    {
        return Plugin::getInstance()->getSettings()->toConfig();
    }

    /**
     * Build a hire quote enquiry server-side, same logic as the widget.
     * This takes no payment and reserves nothing — the business confirms
     * availability and the refundable deposit itself.
     *
     * {{ craft.rentalQuoteDesk.quote({lines: [{itemId: 'marquee-3x6',
     *    quantity: 1}], startDate: '2027-01-10', days: 8,
     *    fulfilment: 'delivery'}) }}
     */
    public function quote(array $input = []): array
    {
        return RentalQuoteDesk::quote($this->config(), $input);
    }

    /**
     * Render the rental quote desk widget. Options: heading, intro, idPrefix.
     *
     * {{ craft.rentalQuoteDesk.render() }}
     */
    public function render(array $options = []): Markup
    {
        $view = Craft::$app->getView();
        $view->registerAssetBundle(RentalQuoteDeskAsset::class);
        $config = $this->config();

        $html = $view->renderTemplate('rental-quote-desk/widget', [
            'config' => $config,
            'heading' => $options['heading'] ?? 'Hire quote',
            'intro' => $options['intro'] ?? 'Choose what you need and your dates, then send us '
                . 'the enquiry — we confirm availability and the deposit.',
            'idPrefix' => $options['idPrefix'] ?? 'rental-quote-desk',
        ]);

        return new Markup($html, Craft::$app->charset);
    }
}
