<?php

namespace modules\wauw\services;

use Craft;
use craft\commerce\models\PaymentCurrency;
use craft\commerce\Plugin as CommercePlugin;
use Exception;
use SimpleXMLElement;

/**
 * Epic E1: daily EUR -> USD exchange rate, from the European Central Bank's free daily
 * reference-rate feed (no key, no auth - the standard source for this; published once
 * per EU business day, so running this on a weekend/holiday just re-applies the same
 * rate, not an error). `PaymentCurrency::$rate` is "units of this currency per 1 unit of
 * the store's primary currency" ({@see \craft\commerce\services\PaymentCurrencies::convertCurrency()}) -
 * since the store's primary currency is EUR and the feed already publishes "1 EUR = X
 * USD", the published rate maps onto `$rate` directly, no inversion needed.
 */
class ExchangeRates {
    private const string FEED_URL = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml';
    private const string ECB_NAMESPACE = 'http://www.ecb.int/vocabulary/2002-08-01/eurofxref';
    private const string CURRENCY = 'USD';

    /**
     * Fetches the current EUR -> USD rate and writes it onto Commerce's own USD
     * PaymentCurrency (creating it if it doesn't exist yet - it already does on this
     * store, but this keeps the command portable to an environment where it doesn't).
     *
     * @throws Exception if the feed can't be fetched/parsed, or the rate can't be saved.
     */
    public static function update(): float {
        $rate = self::fetchRate();

        $commerce = CommercePlugin::getInstance();
        $storeId = $commerce->getStores()->getPrimaryStore()->id;
        $currencies = $commerce->getPaymentCurrencies();

        $currency = $currencies->getPaymentCurrencyByIso(self::CURRENCY, $storeId)
            ?? new PaymentCurrency(['storeId' => $storeId, 'iso' => self::CURRENCY]);
        $currency->rate = $rate;

        if (!$currencies->savePaymentCurrency($currency)) {
            throw new Exception('Could not save the ' . self::CURRENCY . ' payment currency: ' . implode(', ', $currency->getErrorSummary(true)));
        }

        return $rate;
    }

    private static function fetchRate(): float {
        $response = Craft::createGuzzleClient()->get(self::FEED_URL);
        $xml = new SimpleXMLElement((string)$response->getBody());
        $xml->registerXPathNamespace('ecb', self::ECB_NAMESPACE);

        $nodes = $xml->xpath('//ecb:Cube[@currency="' . self::CURRENCY . '"]');

        if (empty($nodes)) {
            throw new Exception('No ' . self::CURRENCY . ' rate found in the ECB feed.');
        }

        return (float)$nodes[0]['rate'];
    }
}
