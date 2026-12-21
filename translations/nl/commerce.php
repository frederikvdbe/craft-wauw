<?php

/**
 * Epic F4: overrides for Craft Commerce's own `commerce` message category (nl) -
 * shortens a handful of order-grid column titles per the client's own table. Craft's
 * `PhpMessageSource::allowOverrides` (set on Commerce's own translation source) merges
 * this file over Commerce's core `vendor/craftcms/commerce/src/translations/nl/
 * commerce.php` for the exact same keys - the official way to override a plugin's own
 * translated strings without touching vendor files.
 *
 * Checked every key below against Commerce's own source first: each is only ever used
 * for an order-grid/order-related label (confirmed via grep across
 * vendor/craftcms/commerce/src), so none of these bleed into an unrelated screen. The
 * one exception is 'Status', which Commerce's own Product element ALSO uses (for its
 * unrelated enabled/disabled column) - that one is deliberately NOT overridden here;
 * it's handled as a scoped, Order-only attribute-label override in
 * `ModuleTrait::registerOrderIndexCustomizations()` instead, so the Products grid's own
 * "Status" column is never affected.
 *
 * 'Shipping Method' is intentionally absent - the client's own table asks to keep it
 * unchanged ("Verzendmethode" -> "Verzendmethode").
 */
return [
    'Order' => 'Order',
    'Billing Full Name' => 'Klant',
    'Billing Business Name' => 'Bedrijf',
    'Date Ordered' => 'Besteldatum',
    'Paid Status' => 'Betaling',
    'Total Shipping' => 'Transportkosten',
    'Total Price' => 'Totaalbedrag',
];
