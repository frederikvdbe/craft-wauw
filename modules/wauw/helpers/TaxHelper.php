<?php

namespace modules\wauw\helpers;

use craft\commerce\elements\Order;
use modules\wauw\taxidvalidators\OtherTaxIdValidator;

/**
 * Shared tax-ID logic (Epic C): whether an order counts as a "professional customer" for
 * shipping/pricing gates, and which family of validator a given tax ID belongs to, for the
 * order-level validation snapshot. Kept here instead of duplicated inline so Epic A2's
 * shipping condition and Epic C7's order snapshot read the same rule.
 */
class TaxHelper {
    /**
     * Whether the order's tax-relevant address (billing or shipping, per the store's
     * "use billing address for tax" setting) has a filled-in organization tax ID. Checkout
     * only ever saves that field once it has passed Commerce's VAT validation
     * (Vat::isValidVatId(), with OtherTaxIdValidator covering non-EU numbers), so "has a tax
     * ID" and "has a validated tax ID" are the same condition for an order built through
     * checkout. A CP-edited order's address does not go through that same validation.
     */
    public static function isProfessionalCustomer(Order $order): bool {
        $address = $order->getStore()->getUseBillingAddressForTax()
            ? $order->getBillingAddress()
            : $order->getShippingAddress();

        return (bool)($address?->organizationTaxId);
    }

    /**
     * Classifies a tax ID by format alone (no network call): 'eu' for an EU-prefixed number,
     * 'other' for anything OtherTaxIdValidator would accept as a non-EU tax ID. Returns null
     * for an empty value. Used to record which validator family accepted a tax ID without
     * re-running the real (network) validation a second time.
     */
    public static function classifyTaxId(?string $taxId): ?string {
        if (!$taxId) {
            return null;
        }

        return (new OtherTaxIdValidator())->validateFormat($taxId) ? 'other' : 'eu';
    }
}
