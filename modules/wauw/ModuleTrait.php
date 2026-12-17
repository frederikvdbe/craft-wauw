<?php

namespace modules\wauw;

use Craft;
use craft\base\conditions\BaseCondition;
use craft\commerce\elements\conditions\orders\ShippingMethodOrderCondition;
use craft\commerce\elements\Order;
use craft\commerce\elements\Product;
use craft\commerce\elements\Variant;
use craft\commerce\events\DefaultOrderStatusEvent;
use craft\commerce\events\MatchLineItemEvent;
use craft\commerce\events\OrderStatusEmailsEvent;
use craft\commerce\events\PdfRenderOptionsEvent;
use craft\commerce\events\TaxIdValidatorsEvent;
use craft\commerce\Plugin as CommercePlugin;
use craft\commerce\elements\db\OrderQuery;
use craft\commerce\services\Discounts;
use craft\commerce\services\OrderStatuses;
use craft\commerce\services\Pdfs;
use craft\commerce\services\Taxes;
use craft\events\DefineAttributeHtmlEvent;
use craft\events\ElementIndexTableAttributeEvent;
use craft\events\ModelEvent;
use craft\events\RegisterComponentTypesEvent;
use craft\events\RegisterConditionRulesEvent;
use craft\events\RegisterCpNavItemsEvent;
use craft\events\RegisterElementCardAttributesEvent;
use craft\events\RegisterElementDefaultTableAttributesEvent;
use craft\events\RegisterElementTableAttributesEvent;
use craft\events\RegisterUrlRulesEvent;
use craft\events\TemplateEvent;
use craft\helpers\Cp as CpHelper;
use craft\helpers\Html;
use craft\helpers\Json;
use craft\services\Utilities;
use craft\web\twig\variables\Cp;
use craft\web\UrlManager;
use craft\web\View;
use yii\base\Event;

use modules\wauw\conditions\orders\ProfessionalCustomerConditionRule;
use modules\wauw\helpers\CountryFlag;
use modules\wauw\helpers\LineItemProducts;
use modules\wauw\helpers\TaxHelper;
use modules\wauw\jobs\GenerateSpecSheet;
use modules\wauw\services\Invoicing;
use modules\wauw\taxidvalidators\OtherTaxIdValidator;
use modules\wauw\utilities\PlaygroundUtility;
use modules\wauw\web\twig\SiteTwigExtension;

trait ModuleTrait {
    private const HIDDEN_COMMERCE_NAV_ITEMS = ['subscriptions', 'subscription-plans', 'donations', 'inventory-transfers'];
    private const HIDDEN_COMMERCE_SETTINGS = ['subscriptions', 'transfers'];
    private const PICKUP_SHIPPING_METHODS = ['galleryPickup', 'terminalPickup', 'ownCarrierPickup'];
    private const ORDER_STATUS_AWAITING_PAYMENT = 'processingAwaitingPayment';
    private const ORDER_STATUS_AWAITING_SHIPMENT = 'processingAwaitingShipment';
    private const ORDER_STATUS_AWAITING_PICKUP = 'processingAwaitingPickup';
    private const ORDER_STATUS_RESERVED = 'reserved';

    private const CP_NAV_ORDER = [
        'dashboard',
        'commerce',
        'content',
        'assets',
        'globals',
        'core-seo-geo',
        '*',
        'utilities',
        'settings',
        'plugin-store',
    ];

    protected function registerEvents(): void {
        $this->registerSharedEvents();

        if (Craft::$app->request->isCpRequest) $this->registerCpEvents();
        if (Craft::$app->request->isSiteRequest) $this->registerSiteEvents();
    }

    protected function registerSharedEvents(): void {
        Event::on(Product::class, Product::EVENT_AFTER_SAVE, function(ModelEvent $event) {
            /** @var Product $product */
            $product = $event->sender;

            if ($product->getIsDraft() || $product->getIsRevision() || $product->propagating) {
                return;
            }

            Craft::$app->getQueue()->push(new GenerateSpecSheet([
                'productId' => $product->id,
                'siteId' => $product->siteId,
            ]));
        });

        $this->registerTaxIdValidators();
        $this->registerShippingMethodConditionRules();
        $this->registerOrderStatusAutomation();
        $this->registerTaxIdSnapshot();
        $this->registerDiscountExclusion();
        $this->registerTwigExtensions();
        $this->registerPdfChroot();
        $this->registerInvoicing();
        $this->registerManualOrderStatus();
        $this->registerOrderEmails();
    }

    /**
     * Commerce only ships EuVatIdValidator (VIES), so a non-EU business tax ID (US EIN,
     * UK VAT, Swiss UID, ...) fails Commerce's own organizationTaxId validation and blocks
     * checkout. This adds a fallback validator that accepts anything an EU country code
     * doesn't claim, while leaving EU-prefixed numbers to the real VIES check.
     */
    private function registerTaxIdValidators(): void {
        Event::on(Taxes::class, Taxes::EVENT_REGISTER_TAX_ID_VALIDATORS, function(TaxIdValidatorsEvent $event) {
            $event->validators[] = new OtherTaxIdValidator();
        });
    }

    /**
     * Commerce's shipping methods have a native "Order Condition" setting
     * ({@see \craft\commerce\base\ShippingMethod::matchOrder()} checks it before even
     * looking at shipping rules), but ships no rule type that inspects the order's VAT/tax
     * ID. This adds one so "professional customers only" can be a single setting on the
     * method itself, instead of a per-zone Twig formula on every shipping rule.
     */
    private function registerShippingMethodConditionRules(): void {
        Event::on(ShippingMethodOrderCondition::class, BaseCondition::EVENT_REGISTER_CONDITION_RULES, function(RegisterConditionRulesEvent $event) {
            $event->conditionRules[] = ProfessionalCustomerConditionRule::class;
        });
    }

    private const array ORDER_STATUSES_AWAITING_MANUAL_PAYMENT = [self::ORDER_STATUS_AWAITING_PAYMENT, self::ORDER_STATUS_RESERVED];

    /**
     * Commerce flips payment status to paid automatically but leaves the order status
     * alone, so staff saw orders sit on "Awaiting payment" after a Mollie payment or a
     * manually-confirmed bank transfer. `EVENT_AFTER_ORDER_PAID` only fires the moment an
     * order first becomes fully paid, regardless of gateway, so this covers both. Only
     * acts while the order is still on "Awaiting payment" or "Reserved" (the phone-sale
     * equivalent staff-completed orders land on instead, see
     * `registerManualOrderStatus()`), so it never overrides one that's already further
     * along (or cancelled/withdrawn).
     */
    private function registerOrderStatusAutomation(): void {
        Event::on(Order::class, Order::EVENT_AFTER_ORDER_PAID, function(Event $event) {
            /** @var Order $order */
            $order = $event->sender;

            if (!\in_array($order->getOrderStatus()?->handle, self::ORDER_STATUSES_AWAITING_MANUAL_PAYMENT, true)) {
                return;
            }

            $statusHandle = \in_array($order->shippingMethodHandle, self::PICKUP_SHIPPING_METHODS, true)
                ? self::ORDER_STATUS_AWAITING_PICKUP
                : self::ORDER_STATUS_AWAITING_SHIPMENT;

            $status = CommercePlugin::getInstance()->getOrderStatuses()->getOrderStatusByHandle($statusHandle);

            if (!$status) {
                return;
            }

            $order->orderStatusId = $status->id;
            Craft::$app->getElements()->saveElement($order, false);
        });
    }

    /**
     * Epic C7: records a point-in-time snapshot of the order's tax-ID status on
     * `taxIdStatusField`, so later changes to the customer's live address (or to VIES
     * itself) never retroactively change what an already-completed order looked like for
     * invoicing/Yuki/Peppol. `EVENT_AFTER_COMPLETE_ORDER` fires once, the moment an order
     * stops being a cart, on the order's own duplicated (not shared) address snapshot.
     * Historical Lightspeed-imported orders bypass this entirely (OrderImporter sets
     * `isCompleted` directly instead of calling `markAsComplete()`), which is intentional -
     * they must never be auto-(re)processed for invoicing (see Epic I11).
     */
    private function registerTaxIdSnapshot(): void {
        Event::on(Order::class, Order::EVENT_AFTER_COMPLETE_ORDER, function(Event $event) {
            /** @var Order $order */
            $order = $event->sender;

            $address = $order->getStore()->getUseBillingAddressForTax()
                ? $order->getBillingAddress()
                : $order->getShippingAddress();

            $taxId = $address?->organizationTaxId;

            $order->taxIdStatusField = match (true) {
                !$taxId => '',
                CommercePlugin::getInstance()->getVat()->isValidVatId($taxId) => TaxHelper::classifyTaxId($taxId),
                default => 'invalid',
            };

            Craft::$app->getElements()->saveElement($order, false);
        });
    }

    /**
     * Catalog Pricing Rules get per-product exclusion for free: Craft turns any Lightswitch
     * field on the product layout (here, `excludePriceReductionsField`) into a selectable
     * condition in the rule's own Product-matching builder automatically
     * ({@see \craft\elements\conditions\ElementCondition::selectableConditionRules()}).
     * Discounts (coupon codes) have no such generic condition builder for purchasables -
     * they match by an explicit "all purchasables" flag or purchasable/category ID list - so
     * this enforces the same flag there via the one line-item-level veto hook Commerce does
     * expose, regardless of how broadly a given discount is scoped.
     */
    private function registerDiscountExclusion(): void {
        Event::on(Discounts::class, Discounts::EVENT_DISCOUNT_MATCHES_LINE_ITEM, function(MatchLineItemEvent $event) {
            $purchasable = $event->lineItem->getPurchasable();

            if ($purchasable instanceof Variant && $purchasable->getProduct()?->excludePriceReductionsField) {
                $event->isValid = false;
            }
        });
    }

    /**
     * Epic I1: Commerce's own PDF renderer never sets dompdf's chroot, so it silently
     * defaults to dompdf's own package directory ({@see \Dompdf\Options::__construct()}).
     * Any template referencing a local file by an absolute `file://` path (the only way
     * to embed an image without `pdfAllowRemoteImages` turned on - see the comment in
     * `templates/pdf/_base.twig`) gets silently rejected by that default chroot. Widens
     * it to the web root via the one hook Commerce exposes for this
     * (`EVENT_MODIFY_RENDER_OPTIONS`), the same fix `SpecSheetGenerator` already applies
     * to its own, separately-constructed dompdf `Options`.
     */
    private function registerPdfChroot(): void {
        Event::on(Pdfs::class, Pdfs::EVENT_MODIFY_RENDER_OPTIONS, function(PdfRenderOptionsEvent $event) {
            $event->options->setChroot([Craft::getAlias('@webroot')]);
        });
    }

    /**
     * Epic I3: a pro forma number (own series, not an "official" fiscal number) the
     * moment an order is placed, and the official invoice number - which locks the
     * invoice in and flips `invoiceStatusField` to "Gefactureerd" - the moment it's
     * actually paid. `EVENT_AFTER_ORDER_PAID` is the exact same gateway-agnostic hook
     * Epic G already automates the logistics status on, so both pieces of post-payment
     * automation fire from one event. `Invoicing`'s own idempotency guards mean an
     * order that's cancelled before ever being paid simply never calls issueInvoice() -
     * satisfying I3's "unpaid/cancelled order never gets an official invoice" by
     * construction, no separate check needed here. Historical Lightspeed-imported
     * orders bypass both hooks entirely (OrderImporter sets `isCompleted` directly
     * instead of calling `markAsComplete()`/processing a real payment - see Epic I11),
     * so they're never retroactively invoiced by this.
     */
    private function registerInvoicing(): void {
        Event::on(Order::class, Order::EVENT_AFTER_COMPLETE_ORDER, function(Event $event) {
            Invoicing::issueProforma($event->sender);
        });

        Event::on(Order::class, Order::EVENT_AFTER_ORDER_PAID, function(Event $event) {
            Invoicing::issueInvoice($event->sender);
        });
    }

    /**
     * Phone-sale flow: most sales of these one-off design pieces happen over the phone,
     * with the owner building the order themselves in the CP and wanting it to land on
     * "Reserved" straight away instead of Commerce's own "Awaiting payment" default -
     * {@see \craft\commerce\elements\Order::markAsComplete()} always applies
     * `OrderStatuses::getDefaultOrderStatusForOrder()`'s result, overwriting whatever
     * `orderStatusId` was set beforehand, so there's no way to just pre-set it before
     * completing. `EVENT_DEFAULT_ORDER_STATUS` is Commerce's own override point for
     * exactly this - swap in "Reserved" instead of the CP-configured default.
     *
     * Scoped to CP requests, since `OrdersController::init()` requires one for every
     * action (including `actionSave()`, which calls `markAsComplete()`) - real customers
     * only ever complete an order from the storefront, never the CP, so this can't
     * misfire on a normal checkout. Skipped when the order is already paid (e.g. staff
     * recording a completed in-person payment in the same action) - "Reserved" implies
     * still awaiting payment, so a paid order should keep Commerce's own default.
     * `registerOrderStatusAutomation()` then moves a "Reserved" order forward once it
     * *does* get paid, the same way it already does for "Awaiting payment".
     */
    private function registerManualOrderStatus(): void {
        Event::on(OrderStatuses::class, OrderStatuses::EVENT_DEFAULT_ORDER_STATUS, function(DefaultOrderStatusEvent $event) {
            if (!Craft::$app->getRequest()->getIsCpRequest() || $event->order->getIsPaid()) {
                return;
            }

            $reserved = CommercePlugin::getInstance()->getOrderStatuses()
                ->getOrderStatusByHandle(self::ORDER_STATUS_RESERVED, $event->order->storeId);

            if ($reserved) {
                $event->orderStatus = $reserved;
            }
        });
    }

    private const string PAYMENT_INSTRUCTIONS_EMAIL_TEMPLATE = '_emails/orders/payment-instructions.twig';
    private const string NEW_ORDER_NOTIFICATION_EMAIL_NAME = 'New order (internal)';

    /**
     * Epic I10: the 2 lifecycle emails that aren't a plain "attach this Email to that
     * OrderStatus" project-config entry (see EmailsSetupController, which does that part
     * for the other 6):
     *
     * 1. The client's own explicit note - avoid duplicate/contradictory emails across
     *    consecutive status changes - matters here specifically because "Awaiting
     *    payment" is Commerce's own default status, assigned the instant *any* order
     *    completes, before payment is confirmed. For the normal async gateway flow
     *    (Mollie, bank transfer) that's correct - the order really is unpaid at that
     *    point, and "Payment instructions" is the right email. But if an order is
     *    already paid by the time this status's history row is written (a synchronous/
     *    manual path, e.g. staff confirming payment in the CP in the same action that
     *    completes the order), sending "please pay" after the fact would be wrong - so
     *    this vetoes just that one email, by matching its template path, whenever the
     *    order is already paid. Everything else attached to any other status is left
     *    untouched.
     * 2. The internal "new order" notification isn't tied to a customer-visible status
     *    at all (every order needs it, regardless of which status it lands on first),
     *    so it's never attached to an OrderStatus - sent directly here, the same way
     *    Epic I3 already hooks EVENT_AFTER_COMPLETE_ORDER for the pro forma number.
     */
    private function registerOrderEmails(): void {
        Event::on(OrderStatuses::class, OrderStatuses::EVENT_ORDER_STATUS_CHANGE_EMAILS, function(OrderStatusEmailsEvent $event) {
            if (!$event->order->getIsPaid()) {
                return;
            }

            $event->emails = array_values(array_filter(
                $event->emails,
                fn($email) => $email->templatePath !== self::PAYMENT_INSTRUCTIONS_EMAIL_TEMPLATE,
            ));
        });

        Event::on(Order::class, Order::EVENT_AFTER_COMPLETE_ORDER, function(Event $event) {
            /** @var Order $order */
            $order = $event->sender;
            $storeId = $order->getStore()->id;

            $email = CommercePlugin::getInstance()->getEmails()->getAllEmails($storeId)
                ->firstWhere('name', self::NEW_ORDER_NOTIFICATION_EMAIL_NAME);

            if ($email) {
                CommercePlugin::getInstance()->getEmails()->sendEmail($email, $order);
            }
        });
    }

    protected function registerCpEvents(): void {
        $this->registerCpNavOrder();
        $this->hideUnusedCommerceNavItems();
        $this->hideUnusedCommerceSettings();
        $this->registerShippingOverviewRoute();
        $this->addShippingOverviewNavItem();
        $this->registerPlaygroundUtility();
        $this->registerOrderIndexCustomizations();
        $this->registerOrderIndexCss();
    }

    /**
     * Utilities -> Playground: preview a real order's PDF documents inline. Grew out of
     * Epic I1's own debugging - the one place to check rendered output of a document/
     * email/etc. against real data, instead of a one-off console script each time.
     */
    private function registerPlaygroundUtility(): void {
        Event::on(Utilities::class, Utilities::EVENT_REGISTER_UTILITIES, function(RegisterComponentTypesEvent $event) {
            $event->types[] = PlaygroundUtility::class;
        });
    }

    private const array ORDER_INDEX_STATUS_FIELD_HANDLES = ['invoiceStatusField', 'yukiStatusField', 'peppolStatusField'];

    /**
     * Epic F4: the client's own column-title shortening table maps `orderStatus`'s
     * current label ("Status", translated from Commerce's own `Craft::t('commerce',
     * 'Status')`) to "Orderstatus" - but that exact source key is ALSO used by
     * Commerce's own `Product` element for its completely unrelated enabled/disabled
     * column (confirmed via grep across vendor/craftcms/commerce/src), so a blanket
     * translation-file override (as used for every other F4 label - see
     * translations/nl/commerce.php) would incorrectly rename the Products grid's
     * Status column too. This checks the current CP language directly instead, so a
     * non-Dutch CP user still sees Commerce's own correctly-localized "Status" label
     * unaffected, and the Products grid is never touched by this at all.
     */
    private function isDutchCp(): bool {
        return str_starts_with(Craft::$app->language, 'nl');
    }

    /**
     * Epic F1/F2/F6/F7 + default-column cleanup for the orders index. "Country" and
     * "Products" are brand new selectable attributes (table + card, both backed by the
     * same EVENT_DEFINE_ATTRIBUTE_HTML handler - Craft's list and card views both
     * render through `getAttributeHtml()`, so one handler covers both for free). The
     * default selection is only overridden for the real order sources (not
     * `carts:...`, which Commerce's own defaults already shape very differently) -
     * F1 asked for the flag "next to the customer name", so it's placed immediately
     * before `customer`; the status badge move ("first column") lands right after the
     * title/link column, which Craft's own index UI always pins first regardless of
     * array order. F4's other 7 column-title shortenings live entirely in
     * translations/nl/commerce.php - see that file's own comment for why `orderStatus`
     * is the one exception handled here instead.
     */
    private function registerOrderIndexCustomizations(): void {
        Event::on(Order::class, Order::EVENT_REGISTER_TABLE_ATTRIBUTES, function(RegisterElementTableAttributesEvent $event) {
            $event->tableAttributes['shippingCountry'] = ['label' => Craft::t('commerce', 'Country')];
            $event->tableAttributes['products'] = ['label' => Craft::t('commerce', 'Products')];

            if (isset($event->tableAttributes['orderStatus']) && $this->isDutchCp()) {
                $event->tableAttributes['orderStatus']['label'] = 'Orderstatus';
            }
        });

        Event::on(Order::class, Order::EVENT_REGISTER_CARD_ATTRIBUTES, function(RegisterElementCardAttributesEvent $event) {
            $event->cardAttributes['shippingCountry'] = [
                'label' => Craft::t('commerce', 'Country'),
                'placeholder' => CountryFlag::emoji('BE'),
            ];
            $event->cardAttributes['products'] = ['label' => Craft::t('commerce', 'Products')];

            if (isset($event->cardAttributes['orderStatus']) && $this->isDutchCp()) {
                $event->cardAttributes['orderStatus']['label'] = 'Orderstatus';
            }
        });

        Event::on(Order::class, Order::EVENT_DEFINE_ATTRIBUTE_HTML, function(DefineAttributeHtmlEvent $event) {
            /** @var Order $order */
            $order = $event->sender;

            if ($event->attribute === 'shippingCountry') {
                $countryCode = $order->getShippingAddress()?->countryCode;
                $flag = CountryFlag::emoji($countryCode);
                $event->html = $flag ? Html::tag('span', $flag, ['title' => $countryCode, 'style' => 'font-size: 24px;']) : '';
                return;
            }

            if ($event->attribute === 'products') {
                $event->html = $this->orderProductsHtml($order);
            }
        });

        Event::on(Order::class, Order::EVENT_PREP_QUERY_FOR_TABLE_ATTRIBUTE, function(ElementIndexTableAttributeEvent $event) {
            /** @var OrderQuery $query */
            $query = $event->query;

            match ($event->attribute) {
                'shippingCountry' => $query->withAddresses(),
                'products' => $query->withLineItems(),
                default => null,
            };
        });

        Event::on(Order::class, Order::EVENT_REGISTER_DEFAULT_TABLE_ATTRIBUTES, function(RegisterElementDefaultTableAttributesEvent $event) {
            if (str_starts_with($event->source, 'carts:')) {
                return;
            }

            $attributes = ['order', 'orderStatus', 'shippingCountry', 'customer', 'products', 'dateOrdered', 'datePaid', 'totalPaid', 'paidStatus'];

            if (str_starts_with($event->source, 'orderStatus:')) {
                // Commerce's own default already drops the redundant status column here.
                $attributes = array_values(array_diff($attributes, ['orderStatus']));
            }

            // Epic F7: these 3 fields are already selectable (every field-layout field
            // is, automatically, via Craft's own `field:{uid}` convention - nothing to
            // register), they just weren't part of the default selection for list view
            // (confirmed already correct for card view via the field layout's own
            // `cardView` config). Resolved by handle instead of hardcoding the UID, so
            // this doesn't silently break if a field is ever deleted and recreated.
            foreach (self::ORDER_INDEX_STATUS_FIELD_HANDLES as $handle) {
                $uid = Craft::$app->getFields()->getFieldByHandle($handle)?->uid;
                if ($uid) {
                    $attributes[] = "field:$uid";
                }
            }

            $event->tableAttributes = $attributes;
        });
    }

    /**
     * Epic F2 + F6: one Element chip per distinct product on the order - but rather
     * than stacking every chip side by side (which is what grew this column too wide
     * in the first place), a "first chip + `+N` button" pattern that swaps itself for
     * the rest of the chips via `jQuery(this).replaceWith(...)` on click, same idea as
     * Commerce's own native `variants` table attribute
     * ({@see \craft\commerce\elements\Product::attributeHtml()}, `case 'variants':` -
     * the client's own example screenshot came from this exact column). That Commerce
     * code has no wrapper element around the chip+button pair though, which is exactly
     * why its own button sits slightly misaligned against the chip (two differently-
     * sized `inline-flex` siblings default to baseline alignment with nothing
     * overriding it) - so this instead copies the OTHER native pattern, Craft core's
     * own `Cp::elementPreviewHtml()`, which wraps the same chip+button pair in a
     * `<div class="inline-chips no-truncate">` - Craft's own CSS already gives that
     * wrapper `display: flex; align-items: center;`
     * (`vendor/craftcms/cms/src/web/assets/cp/dist/css/cp.css`), which is what
     * actually centers the button against the chip correctly. `elementPreviewHtml()`
     * itself only accepts real `ElementInterface[]`, so it can't be called directly
     * here (one of our items can be a hand-built, non-element chip) - this reproduces
     * its wrapper/button markup by hand instead, over pre-rendered chip HTML strings.
     * Resolves each line item's product from its own frozen snapshot
     * ({@see LineItemProducts}), so this already satisfies "must survive historical
     * orders" for free - a line item with no resolvable product (a custom line item,
     * which never has a purchasable at all, or a historical one whose product/variant
     * is genuinely gone) falls back to a hand-built, text-only chip
     * ({@see textOnlyChipHtml}) carrying its own snapshotted `description` (already
     * the product's name at order time, independent of the live product - see Epic F's
     * discovery notes), satisfying "name must always show even with no image" - and
     * still participates in the same `+N` grouping as a real product chip, not a
     * separate mechanism.
     */
    private function orderProductsHtml(Order $order): string {
        $items = [];

        foreach ($order->getLineItems() as $lineItem) {
            $product = LineItemProducts::resolve($lineItem);
            $title = $product?->title ?? ($lineItem->description ?: Craft::t('commerce', 'Unknown product'));
            $key = $product?->id ?? ('text:' . $lineItem->description);

            if (isset($items[$key])) {
                continue;
            }

            $items[$key] = [
                'html' => $product
                    ? CpHelper::elementChipHtml($product, ['size' => CpHelper::CHIP_SIZE_SMALL])
                    : $this->textOnlyChipHtml($title),
                'title' => $title,
            ];
        }

        if (empty($items)) {
            return '';
        }

        $items = array_values($items);
        $first = array_shift($items);
        $html = $first['html'];

        if (!empty($items)) {
            $otherHtml = implode('', array_column($items, 'html'));

            $html .= Html::tag('span', '+' . Craft::$app->getFormatter()->asInteger(count($items)), [
                'title' => implode(', ', array_column($items, 'title')),
                'class' => 'btn small',
                'role' => 'button',
                'onclick' => 'jQuery(this).replaceWith(' . Json::encode($otherHtml) . ')',
            ]);
        }

        return Html::tag('div', $html, ['class' => ['inline-chips', 'no-truncate']]);
    }

    /**
     * A chip for something that isn't a real element (a custom line item has no
     * purchasable, so there's nothing `Cp::elementChipHtml()` could even render for it)
     * - same outer markup `Cp::chipHtml()` produces (`.chip > .chip-content >
     * .chip-label > div`, plus the trailing `.chip-actions` div it always renders, even
     * empty), stripped of everything that implies a real, clickable element: no thumb,
     * no status dot, no data-type/data-id/data-settings attributes, nothing for
     * Craft's own chip JS to hook into. Text only, visually consistent with a real chip
     * sitting right next to it in the same column.
     *
     * Truncates with an ellipsis exactly like a real element chip's label does
     * natively - Craft's own core CSS already has a rule for that
     * (`.chip .label .label-link { flex: 1 1 0; overflow: hidden; text-overflow:
     * ellipsis; white-space: nowrap; }`, confirmed in
     * `vendor/craftcms/cms/src/web/assets/cp/dist/css/cp.css`) - but it's scoped to
     * `.label .label-link`, the real element chip's own class names, which this
     * hand-built chip doesn't use (it follows `Cp::chipHtml()`'s OTHER, generic
     * non-element code path instead, `.chip-label > div`, which has no equivalent
     * native truncation rule at all). So this reproduces the same 4 properties inline,
     * on the matching two levels of our own markup, rather than renaming our structure
     * to match the element-chip selector (safer - avoids accidentally matching some
     * other, unrelated native `.label`/`.label-link` usage elsewhere in the CP).
     * `table.data tbody td { max-width: 33vw }` (also native, also already applies to
     * every column on this index) is what gives the ellipsis an actual width to clip
     * against - without that bound, overflow/ellipsis has nothing to do.
     */
    private function textOnlyChipHtml(string $label): string {
        $labelHtml = Html::tag('div', Html::encode($label), [
            'style' => 'overflow: hidden; text-overflow: ellipsis; white-space: nowrap;',
        ]);
        $labelHtml = Html::tag('div', $labelHtml, [
            'class' => 'chip-label',
            'style' => 'flex: 1; min-width: 0;',
        ]);
        $content = Html::tag('div', $labelHtml . Html::tag('div', '', ['class' => 'chip-actions']), ['class' => 'chip-content']);

        return Html::tag('div', $content, ['class' => ['chip', CpHelper::CHIP_SIZE_SMALL]]);
    }

    protected function registerSiteEvents(): void {
        $this->registerSiteRoutes();
    }

    private function registerCpNavOrder(): void {
        Event::on(Cp::class, Cp::EVENT_REGISTER_CP_NAV_ITEMS, function (RegisterCpNavItemsEvent $event) {
            $position = function (array $item): int {
                $index = array_search(explode('/', $item['url'])[0], self::CP_NAV_ORDER, true);

                return $index !== false ? $index : array_search('*', self::CP_NAV_ORDER, true);
            };

            usort($event->navItems, fn (array $a, array $b) => $position($a) <=> $position($b));
        });
    }

    private function hideUnusedCommerceNavItems(): void {
        Event::on(Cp::class, Cp::EVENT_REGISTER_CP_NAV_ITEMS, function (RegisterCpNavItemsEvent $event) {
            foreach ($event->navItems as &$item) {
                if (($item['url'] ?? null) === 'commerce') {
                    $item['subnav'] = array_diff_key($item['subnav'] ?? [], array_flip(self::HIDDEN_COMMERCE_NAV_ITEMS));
                }
            }
        });
    }

    /**
     * Epic F7 follow-up: the 3 status dropdown fields' own color-swatch-dropdown
     * preview HTML (`<div class="flex flex-inline gap-xs">...`) wraps onto two lines
     * once its column gets narrow. Forces `flex-wrap: nowrap` + `white-space: nowrap`
     * so the dot and label always stay on one line - scoped to just these 3 fields'
     * own `field:{uid}` cells (resolved by handle, not a hardcoded UID, same as
     * {@see registerOrderIndexCustomizations}), not every dropdown-with-a-swatch
     * column that might ever exist elsewhere in the CP.
     *
     * (The `products` column's own no-wrap fix lives as an inline style directly in
     * {@see orderProductsHtml} instead of here - no page-wide CSS needed for it.)
     */
    private function registerOrderIndexCss(): void {
        Event::on(View::class, View::EVENT_BEFORE_RENDER_PAGE_TEMPLATE, function (TemplateEvent $event) {
            if ($event->templateMode !== View::TEMPLATE_MODE_CP || $event->template !== 'commerce/orders/_index') {
                return;
            }

            $css = '';

            foreach (self::ORDER_INDEX_STATUS_FIELD_HANDLES as $handle) {
                $uid = Craft::$app->getFields()->getFieldByHandle($handle)?->uid;
                if (!$uid) {
                    continue;
                }

                $css .= <<<CSS

                    td[data-attr="field:$uid"] .flex.flex-inline {
                        flex-wrap: nowrap;
                        white-space: nowrap;
                    }
                    CSS;
            }

            if ($css !== '') {
                Craft::$app->getView()->registerCss($css);
            }
        });
    }

    private function hideUnusedCommerceSettings(): void {
        Event::on(View::class, View::EVENT_BEFORE_RENDER_PAGE_TEMPLATE, function (TemplateEvent $event) {
            if ($event->templateMode !== View::TEMPLATE_MODE_CP || !str_starts_with($event->template, 'commerce/settings')) {
                return;
            }

            $selectors = [
                '#updateBillingDetailsUrl-field',
                'h3:has(+ #updateBillingDetailsUrl-field)',
                'hr:has(+ h3 + #updateBillingDetailsUrl-field)',
            ];

            foreach (self::HIDDEN_COMMERCE_SETTINGS as $handle) {
                $link = "a[href*=\"commerce/settings/$handle\"]";
                $selectors[] = "li:has(> $link)";
                $selectors[] = "li.heading:has(+ li > $link)";
            }

            Craft::$app->getView()->registerCss(implode(',', $selectors) . ' { display: none; }');
        });
    }

    /**
     * Commerce builds its Store Management -> Shipping nav from its own hard-coded array
     * with no registration event, so the path for a plugin-provided page under that nav is
     * a CP URL rule for the "path" Commerce's nav links to ({@see addShippingOverviewNavItem})
     * pointing at our own controller. The method picker (one matrix per shipping method)
     * lives inside our own template, not this nav, so there's just this one entry point and
     * a second rule for the per-method page underneath it.
     */
    private function registerShippingOverviewRoute(): void {
        Event::on(UrlManager::class, UrlManager::EVENT_REGISTER_CP_URL_RULES, function(RegisterUrlRulesEvent $event) {
            $event->rules['commerce/store-management/<storeHandle:.+>/shipping-overview'] = 'wauw/shipping/index';
            $event->rules['commerce/store-management/<storeHandle:.+>/shipping-overview/<methodHandle:[\w-]+>'] = 'wauw/shipping/method';
        });
    }

    /**
     * Inserts a single "Shipping management" item into Commerce's own Store Management nav,
     * right below its Shipping Methods/Zones/Categories items. That nav array is only exposed
     * as a template variable (no registration event), so this rewrites it on its way into the
     * template. Commerce renders that nav as its own partial (not a page template), so this
     * has to hook the generic "before render template" event rather than the page-level one.
     */
    private function addShippingOverviewNavItem(): void {
        Event::on(View::class, View::EVENT_BEFORE_RENDER_TEMPLATE, function (TemplateEvent $event) {
            if ($event->template !== 'commerce/_includes/_storeManagementNav' || !isset($event->variables['storeSettingsNav'])) return;

            $nav = [];
            foreach ($event->variables['storeSettingsNav'] as $handle => $item) {
                $nav[$handle] = $item;

                if ($handle === 'shippingcategories') {
                    $nav['shipping-overview'] = [
                        'label' => Craft::t('app', 'Shipping Management'),
                        'path' => 'shipping-overview',
                    ];
                }
            }

            $event->variables['storeSettingsNav'] = $nav;
        });
    }

    /**
     * Was site-request-only until the "inches"/"pounds" filters it provides turned out to
     * be needed by `_pdfs/productSpecificationSheet`, which also renders from the
     * `GenerateSpecSheet` queue job (a console/queue request, not a site request) - so this
     * has to register unconditionally, like any other shared component/type registration.
     */
    private function registerTwigExtensions(): void {
        Craft::$app->view->registerTwigExtension(new SiteTwigExtension());
    }

    private function registerSiteRoutes(): void {
        Event::on(UrlManager::class, UrlManager::EVENT_REGISTER_SITE_URL_RULES, function(RegisterUrlRulesEvent $event) {
            $event->rules['products/<slug:[^\/]+>/product-sheet'] = 'wauw/product-sheet';
        });
    }
}
