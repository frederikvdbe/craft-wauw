<?php

namespace modules\wauw\console\controllers;

use Craft;
use craft\commerce\elements\Order;
use craft\commerce\models\Email;
use craft\commerce\Plugin as CommercePlugin;
use craft\commerce\records\Email as EmailRecord;
use craft\commerce\services\Orders;
use craft\console\Controller;
use craft\fieldlayoutelements\CustomField;
use craft\helpers\StringHelper;
use craft\models\FieldLayoutTab;
use yii\console\ExitCode;

/**
 * Epic I10: the lifecycle/invoicing Email configs (Store Management -> Emails,
 * project-config backed - same mechanism `wauw/invoicing-setup` already uses for the
 * Pdf configs) plus the 2 new order fields a shipping-confirmation email needs
 * (`trackingNumberField`/`trackingUrlField` - nothing in Lightspeed or Commerce tracks
 * this today). Safe to run again, same idiom as `lightspeed/setup` / `wauw/invoicing-setup`.
 *
 * Commerce fires an order's status-change emails automatically the moment its
 * `orderStatusId` changes ({@see \craft\commerce\services\OrderStatuses::statusChangeHandler()},
 * queued via Commerce's own `SendEmail` job) - purely from each `OrderStatus`'s own
 * `emailIds`, so attaching an email to a status here is the entire "trigger" for 7 of
 * the 10 emails below, no extra event wiring needed. That includes `Payment request`
 * on `reserved`: a staff-completed phone order lands there directly instead of on the
 * usual "Awaiting payment" default (see `ModuleTrait::registerManualOrderStatus()`), and
 * `orderStatusId` going from null to that status's ID on completion is itself a "change"
 * Commerce's handler reacts to, same as `Payment instructions` already relies on for the
 * normal default-status case. The 2 that aren't tied to a status change most customers
 * ever see (the internal "new order" notification, and suppressing "payment
 * instructions" when an order is already paid the instant it's placed) are handled in
 * `ModuleTrait::registerOrderEmails()` - see that method's own docblock for why.
 *
 * `Email` has no `handle` property (unlike `Pdf`), so idempotency here is by `name`
 * instead - matching on the exact name this controller itself gives each email.
 *
 * Two emails are deliberately scaffolded but not wired to anything yet:
 * - `deliveryConfirmation` ("(optional)" in the client's own source doc, and the
 *   `delivered` order status it would attach to is itself an orphan - nothing moves an
 *   order into it automatically today, see the Epic I10 discovery notes) - built so it's
 *   ready, not attached to any status until the client confirms they want it.
 * - `creditNote` - Epic I4 (credit notes) is itself on hold pending client answers; no
 *   number/PDF exists yet for it to attach to. Scaffolded so I4 has an email ready the
 *   moment it needs one.
 */
class EmailsSetupController extends Controller {
    private const string PDF_INVOICE = 'invoice';
    private const string PDF_CREDIT_NOTE = 'creditNote';

    /**
     * name => [subject (Twig, rendered with `order` in scope), templatePath, pdfHandle|null, [orderStatus handles]]
     */
    private const array EMAILS = [
        'Payment instructions' => [
            "{{ 'Payment instructions for order {reference}'|t('site', {reference: order.reference}) }}",
            '_emails/orders/payment-instructions.twig',
            null,
            ['processingAwaitingPayment'],
        ],
        'Payment request' => [
            "{{ 'Payment request for order {reference}'|t('site', {reference: order.reference}) }}",
            '_emails/orders/payment-request.twig',
            null,
            ['reserved'],
        ],
        'Order confirmed' => [
            "{{ 'Your order {reference} is confirmed'|t('site', {reference: order.reference}) }}",
            '_emails/orders/order-confirmed.twig',
            self::PDF_INVOICE,
            ['processingAwaitingShipment', 'processingAwaitingPickup'],
        ],
        'Ready for pickup' => [
            "{{ 'Order {reference} is ready for pickup'|t('site', {reference: order.reference}) }}",
            '_emails/orders/ready-for-pickup.twig',
            null,
            ['processingReadyForPickup'],
        ],
        'Shipping confirmation' => [
            "{{ 'Order {reference} is on its way'|t('site', {reference: order.reference}) }}",
            '_emails/orders/shipping-confirmation.twig',
            null,
            ['completedShipped'],
        ],
        'Delivery confirmation' => [
            "{{ 'Order {reference} has been delivered'|t('site', {reference: order.reference}) }}",
            '_emails/orders/delivery-confirmation.twig',
            null,
            [], // not attached yet, see class docblock
        ],
        'Cancellation confirmation' => [
            "{{ 'Order {reference} has been cancelled'|t('site', {reference: order.reference}) }}",
            '_emails/orders/cancellation-confirmation.twig',
            null,
            ['cancelled'],
        ],
        'Withdrawal confirmation' => [
            "{{ 'Order {reference} has been withdrawn'|t('site', {reference: order.reference}) }}",
            '_emails/orders/withdrawal-confirmation.twig',
            null,
            ['withdrawn'],
        ],
        'Credit note' => [
            "{{ 'Credit note for order {reference}'|t('site', {reference: order.reference}) }}",
            '_emails/orders/credit-note.twig',
            self::PDF_CREDIT_NOTE,
            [], // not attached yet, see class docblock
        ],
    ];

    public function actionIndex(): int {
        $this->setupOrderFields();
        $this->setupEmails();

        $this->stdout("Emails setup done\n");
        return ExitCode::OK;
    }

    /**
     * `trackingNumberField`/`trackingUrlField`: I10's "tracking number + link when
     * available" general requirement, but nothing in the content model holds this yet -
     * filled in by hand by staff for now (no carrier API integration exists to set it
     * automatically).
     */
    private function setupOrderFields(): void {
        $fields = Craft::$app->getFields();
        $trackingNumber = $fields->getFieldByHandle('singleLineTextField')
            ?? throw new \Exception('Base field singleLineTextField is missing');
        $trackingUrl = $fields->getFieldByHandle('externalUrlField')
            ?? throw new \Exception('Base field externalUrlField is missing');

        $newElements = [
            new CustomField($trackingNumber, ['handle' => 'trackingNumberField', 'label' => 'Tracking number']),
            new CustomField($trackingUrl, ['handle' => 'trackingUrlField', 'label' => 'Tracking URL']),
        ];

        $layout = $fields->getLayoutByType(Order::class);
        $tabs = $layout->getTabs();
        $tab = $tabs[0] ?? new FieldLayoutTab(['name' => 'Content', 'layout' => $layout]);
        $elements = $tab->getElements();

        foreach ($newElements as $element) {
            if (!$layout->isFieldIncluded($element->attribute())) {
                $elements[] = $element;
            }
        }

        $tab->setElements($elements);
        $layout->setTabs($tabs ?: [$tab]);

        // Commerce's Order field layout lives under its own project config path
        // (commerce.orders.fieldLayouts), not Craft's generic field-layout path -
        // Fields::saveLayout() writes to the wrong place for an Order layout. Same
        // mechanism lightspeed/setup's own setupOrders() already uses.
        $layout->uid ??= StringHelper::UUID();
        Craft::$app->getProjectConfig()->set(Orders::CONFIG_FIELDLAYOUT_KEY, [$layout->uid => $layout->getConfig()]);
    }

    private function setupEmails(): void {
        $emails = CommercePlugin::getInstance()->getEmails();
        $orderStatuses = CommercePlugin::getInstance()->getOrderStatuses();
        $pdfs = CommercePlugin::getInstance()->getPdfs();
        $storeId = CommercePlugin::getInstance()->getStores()->getPrimaryStore()->id;

        $existingByName = $emails->getAllEmails($storeId)->keyBy('name');
        $emailIdsByStatusHandle = [];

        foreach (self::EMAILS as $name => [$subject, $templatePath, $pdfHandle, $statusHandles]) {
            $email = $existingByName->get($name) ?? new Email(['storeId' => $storeId]);
            $email->name = $name;
            $email->subject = $subject;
            $email->templatePath = $templatePath;
            $email->recipientType = EmailRecord::TYPE_CUSTOMER;
            $email->language = EmailRecord::LOCALE_ORDER_LANGUAGE;
            $email->enabled = true;
            $email->pdfId = $pdfHandle ? $pdfs->getPdfByHandle($pdfHandle, $storeId)?->id : null;

            $emails->saveEmail($email) || $this->fail($email);

            foreach ($statusHandles as $statusHandle) {
                $emailIdsByStatusHandle[$statusHandle][] = $email->id;
            }
        }

        $this->setupNewOrderNotification($emails, $storeId);

        foreach ($emailIdsByStatusHandle as $statusHandle => $emailIds) {
            $status = $orderStatuses->getOrderStatusByHandle($statusHandle, $storeId);
            if (!$status) {
                continue;
            }

            $existingEmailIds = $status->getEmailIds();
            $orderStatuses->saveOrderStatus($status, array_values(array_unique([...$existingEmailIds, ...$emailIds])))
                || $this->fail($status);
        }
    }

    /**
     * The internal "new order" notification isn't a customer-facing status email at
     * all (it needs to fire on every new order, not on a specific status) - it's never
     * attached to an `OrderStatus`. `ModuleTrait::registerOrderEmails()` sends it
     * directly on `EVENT_AFTER_COMPLETE_ORDER`, the same event Epic I3 already hooks
     * for the pro forma. `WAUW_STAFF_NOTIFICATION_EMAIL` is a `.env` placeholder until
     * the client gives us the real inbox to use.
     */
    private function setupNewOrderNotification(\craft\commerce\services\Emails $emails, int $storeId): void {
        $existing = $emails->getAllEmails($storeId)->firstWhere('name', 'New order (internal)');
        $email = $existing ?? new Email(['storeId' => $storeId]);
        $email->name = 'New order (internal)';
        $email->subject = "{{ 'New order: {reference}'|t('site', {reference: order.reference}) }}";
        $email->templatePath = '_emails/orders/new-order-notification.twig';
        $email->recipientType = EmailRecord::TYPE_CUSTOM;
        $email->setTo('$WAUW_STAFF_NOTIFICATION_EMAIL');
        $email->language = EmailRecord::LOCALE_ORDER_LANGUAGE;
        $email->enabled = true;

        $emails->saveEmail($email) || $this->fail($email);
    }

    private function fail(object $model): never {
        $errors = method_exists($model, 'getErrorSummary') ? implode(', ', $model->getErrorSummary(true)) : '';
        throw new \Exception('Could not save ' . $model::class . ": $errors");
    }
}
