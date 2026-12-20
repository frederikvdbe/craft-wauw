<?php

namespace modules\wauw\conditions\orders;

use Craft;
use craft\base\conditions\BaseLightswitchConditionRule;
use craft\base\ElementInterface;
use craft\commerce\elements\Order;
use craft\elements\conditions\ElementConditionRuleInterface;
use craft\elements\db\ElementQueryInterface;
use Imagine\Exception\NotSupportedException;
use modules\wauw\helpers\TaxHelper;

/**
 * Matches orders whose tax-relevant address (billing or shipping, per the store's "use
 * billing address for tax" setting) has a filled-in organizationTaxId. Checkout only ever
 * saves that field once it's passed Commerce's VAT validation (Vat::isValidVatId(), with
 * modules\wauw\taxidvalidators\OtherTaxIdValidator covering non-EU numbers), so "has a tax
 * ID" and "has a validated tax ID" are the same condition here - this rule exists so a
 * shipping method's native Order Condition can gate on it directly, instead of a per-zone
 * Twig formula that only checked whether the field was filled in. The actual check lives in
 * TaxHelper::isProfessionalCustomer() so Epic C's order-level VAT snapshot can reuse it.
 */
class ProfessionalCustomerConditionRule extends BaseLightswitchConditionRule implements ElementConditionRuleInterface {
    public function getLabel(): string {
        return Craft::t('app', 'Professional customer');
    }

    public function getExclusiveQueryParams(): array {
        return [];
    }

    public function modifyQuery(ElementQueryInterface $query): void {
        throw new NotSupportedException('ProfessionalCustomerConditionRule does not support queries.');
    }

    public function matchElement(ElementInterface $element): bool {
        /** @var Order $element */
        return $this->matchValue(TaxHelper::isProfessionalCustomer($element));
    }
}
