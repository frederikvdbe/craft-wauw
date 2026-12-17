<?php

namespace modules\wauw\controllers;

use Craft;
use craft\commerce\elements\conditions\orders\ShippingAddressZoneConditionRule;
use craft\commerce\elements\conditions\orders\ShippingRuleOrderCondition;
use craft\commerce\models\ShippingRule;
use craft\commerce\models\ShippingRuleCategory;
use craft\commerce\Plugin as CommercePlugin;
use craft\commerce\records\ShippingRuleCategory as ShippingRuleCategoryRecord;
use craft\helpers\MoneyHelper;
use craft\web\Controller;
use craft\web\Response;
use yii\web\NotFoundHttpException;

class ShippingController extends Controller {
    public function beforeAction($action): bool {
        $this->requirePermission('commerce-manageShipping');

        return parent::beforeAction($action);
    }

    public function actionIndex(): Response {
        $store = CommercePlugin::getInstance()->getStores()->getPrimaryStore();
        $firstMethod = CommercePlugin::getInstance()->getShippingMethods()->getAllShippingMethods($store->id)->first();

        if (!$firstMethod) throw new NotFoundHttpException('No shipping methods configured yet.');

        return $this->redirect($store->getStoreSettingsUrl("shipping-overview/{$firstMethod->handle}"));
    }

    public function actionMethod(string $methodHandle): Response {
        $store = CommercePlugin::getInstance()->getStores()->getPrimaryStore();
        $methods = CommercePlugin::getInstance()->getShippingMethods()->getAllShippingMethods($store->id);
        $method = CommercePlugin::getInstance()->getShippingMethods()->getShippingMethodByHandle($methodHandle, $store->id);

        if (!$method) {
            throw new NotFoundHttpException('Shipping method not found.');
        }

        $zones = CommercePlugin::getInstance()->getShippingZones()->getAllShippingZones($store->id);
        $categories = CommercePlugin::getInstance()->getShippingCategories()->getAllShippingCategories($store->id);

        $this->syncRulesForMethod($method->id, $zones, $store->id);

        $rates = [];
        $ruleUrls = [];
        $ruleEnabled = [];
        foreach ($zones as $zone) {
            $rule = $this->findRuleForZone($method->id, $zone->id);
            $ruleUrls[$zone->id] = $rule
                ? $store->getStoreSettingsUrl("shippingmethods/{$method->id}/shippingrules/{$rule->id}")
                : $method->getCpEditUrl();
            $ruleEnabled[$zone->id] = $rule?->enabled ?? false;

            foreach ($categories as $category) {
                $ruleCategory = $rule?->getShippingRuleCategories()[$category->id] ?? null;
                $rates[$zone->id][$category->id] = $ruleCategory && $ruleCategory->condition !== ShippingRuleCategoryRecord::CONDITION_DISALLOW
                    ? $ruleCategory->perItemRate
                    : null;
            }
        }

        $currency = $store->getCurrency();

        return $this->renderTemplate('wauw/shipping/_method.twig', [
            'store' => $store,
            'methods' => $methods,
            'method' => $method,
            'zones' => $zones,
            'categories' => $categories,
            'rates' => $rates,
            'ruleUrls' => $ruleUrls,
            'ruleEnabled' => $ruleEnabled,
            'currency' => $currency,
            'decimals' => CommercePlugin::getInstance()->getCurrencies()->getSubunitFor($currency),
        ]);
    }

    public function actionSave(): ?Response {
        $this->requirePostRequest();

        $store = CommercePlugin::getInstance()->getStores()->getPrimaryStore();
        $methodId = (int)$this->request->getRequiredBodyParam('methodId');
        $zones = CommercePlugin::getInstance()->getShippingZones()->getAllShippingZones($store->id);
        $categories = CommercePlugin::getInstance()->getShippingCategories()->getAllShippingCategories($store->id);
        $submitted = $this->request->getBodyParam('rates', []);

        $this->syncRulesForMethod($methodId, $zones, $store->id);

        foreach ($submitted as $zoneId => $categoryRates) {
            $rule = $this->findRuleForZone($methodId, (int)$zoneId);

            if (!$rule) {
                return $this->asFailure(Craft::t('app', 'Couldn’t save shipping prices.'));
            }

            $ruleCategories = [];
            foreach ($categories as $category) {
                $input = $categoryRates[$category->id] ?? null;

                $ruleCategories[$category->id] = $this->isEmptyMoneyInput($input)
                    ? new ShippingRuleCategory([
                        'shippingCategoryId' => $category->id,
                        'condition' => ShippingRuleCategoryRecord::CONDITION_DISALLOW,
                    ])
                    : new ShippingRuleCategory([
                        'shippingCategoryId' => $category->id,
                        'condition' => ShippingRuleCategoryRecord::CONDITION_ALLOW,
                        'perItemRate' => $this->parseMoney($input, $store->getCurrency()),
                    ]);
            }
            $rule->setShippingRuleCategories($ruleCategories);

            if (!CommercePlugin::getInstance()->getShippingRules()->saveShippingRule($rule)) {
                return $this->asFailure(Craft::t('app', 'Couldn’t save shipping prices.'));
            }
        }

        return $this->asSuccess(Craft::t('app', 'Shipping prices saved.'));
    }

    private function isEmptyMoneyInput(mixed $input): bool {
        return !is_array($input) || trim($input['value'] ?? '') === '';
    }

    private function parseMoney(array $input, string $currency): float {
        $money = MoneyHelper::toMoney($input + ['currency' => $currency]);

        return $money ? (float)MoneyHelper::toDecimal($money) : 0.0;
    }

    private function syncRulesForMethod(int $methodId, iterable $zones, int $storeId): void {
        foreach ($zones as $zone) {
            if ($this->findRuleForZone($methodId, $zone->id)) continue;

            CommercePlugin::getInstance()->getShippingRules()->saveShippingRule($this->createRule($methodId, $zone->id, $storeId));
        }
    }

    private function findRuleForZone(int $methodId, int $zoneId): ?ShippingRule {
        foreach (CommercePlugin::getInstance()->getShippingRules()->getAllShippingRulesByShippingMethodId($methodId) as $rule) {
            foreach ($rule->getOrderCondition()->getConditionRules() as $conditionRule) {
                if (
                    $conditionRule instanceof ShippingAddressZoneConditionRule &&
                    \in_array($zoneId, array_map('intval', $conditionRule->getValues()), true)
                ) {
                    return $rule;
                }
            }
        }

        return null;
    }

    private function createRule(int $methodId, int $zoneId, int $storeId): ShippingRule {
        $zone = CommercePlugin::getInstance()->getShippingZones()->getShippingZoneById($zoneId, $storeId);

        $zoneCondition = new ShippingAddressZoneConditionRule();
        $zoneCondition->setValues([$zoneId]);

        $orderCondition = new ShippingRuleOrderCondition();
        $orderCondition->storeId = $storeId;
        $orderCondition->addConditionRule($zoneCondition);

        $rule = new ShippingRule();
        $rule->storeId = $storeId;
        $rule->methodId = $methodId;
        $rule->name = $zone->name;
        $rule->setOrderCondition($orderCondition);

        return $rule;
    }
}
