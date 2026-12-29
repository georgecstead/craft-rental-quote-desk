<?php

namespace georgecstead\rentalquotedesk\assets;

use craft\web\AssetBundle;

class RentalQuoteDeskAsset extends AssetBundle
{
    public function init(): void
    {
        $this->sourcePath = __DIR__ . '/dist';
        $this->css = ['rental-quote-desk.css'];
        $this->js = ['rental-quote-desk.js'];
        parent::init();
    }
}
