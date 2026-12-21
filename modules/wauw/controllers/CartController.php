<?php

namespace modules\wauw\controllers;

use Craft;
use craft\commerce\elements\Order;
use craft\commerce\helpers\Currency;
use craft\commerce\Plugin as CommercePlugin;
use craft\web\Controller;
use craft\web\Response;
use modules\wauw\services\ShippingPreview;

class CartController extends Controller {
    private const array PAYMENT_OPTIONS = [
        'bancontact' => 0,
        'ideal' => 0,
        'creditcard' => 108,
        'wire' => 0,
    ];

    private const string PAYMENT_METHOD_SESSION_KEY = 'wauw.cart.paymentMethodHandle';

    protected array|bool|int $allowAnonymous = true;

    public function actionData(): Response {
        $this->requireAcceptsJson();

        $cart = CommercePlugin::getInstance()->getCarts()->getCart();
        $currencyIso = $cart->paymentCurrency;

        return $this->asJson([
            'totalQty' => $cart->getTotalQty(),
            'totalPrice' => $cart->getTotalPrice(),
            'totalPriceAsCurrency' => Currency::formatAsCurrency($cart->getTotalPrice(), $currencyIso, true),
            'paymentCurrency' => $currencyIso,
            'lineItems' => array_map(fn($lineItem) => [
                'id' => $lineItem->id,
                'purchasableId' => $lineItem->purchasableId,
                'qty' => $lineItem->qty,
            ], $cart->getLineItems()),
            'shippingMethodHandle' => $cart->shippingMethodHandle,
            'shippingOptions' => ShippingPreview::optionsFor($cart, null, null, $currencyIso),
            'paymentMethodHandle' => $this->getPaymentMethodHandle(),
            'paymentOptions' => $this->getPaymentOptions($currencyIso),
            'discounts' => $this->getDiscounts($cart, $currencyIso),
        ]);
    }

    public function actionSetPaymentMethod(): Response {
        $this->requirePostRequest();
        $this->requireAcceptsJson();

        $handle = Craft::$app->getRequest()->getRequiredBodyParam('paymentMethodHandle');
        Craft::$app->getSession()->set(self::PAYMENT_METHOD_SESSION_KEY, $handle);

        return $this->asJson(['paymentMethodHandle' => $handle]);
    }

    private function getPaymentMethodHandle(): string {
        return Craft::$app->getSession()->get(self::PAYMENT_METHOD_SESSION_KEY, 'creditcard');
    }

    /**
     * One discount can produce several line-item-level adjustments (one per matching
     * line), so these are grouped by name and summed into a single line per discount.
     */
    private function getDiscounts(Order $cart, string $currencyIso): array {
        $amounts = [];
        foreach ($cart->getAdjustmentsByType('discount') as $adjustment) {
            $amounts[$adjustment->name] = ($amounts[$adjustment->name] ?? 0) + $adjustment->amount;
        }

        return array_map(fn($name, $amount) => [
            'name' => $name,
            'amountAsCurrency' => Currency::formatAsCurrency($amount, $currencyIso, true),
        ], array_keys($amounts), $amounts);
    }

    private function getPaymentOptions(string $currencyIso): array {
        $options = [];
        foreach (self::PAYMENT_OPTIONS as $handle => $price) {
            $options[$handle] = [
                'price' => $price,
                'priceAsCurrency' => $price > 0 ? Currency::formatAsCurrency($price, $currencyIso, true) : Craft::t('site', 'Free'),
            ];
        }

        return $options;
    }
}
