<?php

namespace modules\wauw\console\controllers;

use craft\commerce\elements\Order;
use craft\commerce\Plugin as CommercePlugin;
use craft\console\Controller;
use modules\wauw\services\Invoicing;
use yii\console\ExitCode;

/**
 * Epic I3's "manual create final invoice from this order" action, for edge cases the
 * EVENT_AFTER_ORDER_PAID automation doesn't cover (e.g. an order confirmed paid outside
 * Commerce's normal payment-recording path). Calls the exact same Invoicing::issueInvoice()
 * the automatic hook does - same number series, same idempotency guard (running this on an
 * already-invoiced order is a safe no-op, not an error), same invoiceStatusField transition.
 *
 * Epic I10's "manual resend of invoice ... without creating a new document or number" -
 * `actionResend()` - reuses the exact same "Order confirmed" Commerce Email (and its
 * already-issued invoice number/PDF) the automatic send used, it just calls
 * `Emails::sendEmail()` directly instead of going through a status change.
 */
class InvoiceController extends Controller {
    private const string INVOICE_EMAIL_NAME = 'Order confirmed';

    /**
     * ddev craft wauw/invoice/create <order reference>
     */
    public function actionCreate(string $reference): int {
        $order = Order::find()->reference($reference)->one();

        if (!$order) {
            $this->stderr("No order found for reference \"$reference\".\n");
            return ExitCode::DATAERR;
        }

        if (!Invoicing::issueInvoice($order)) {
            $this->stdout("Order $reference already has an official invoice ({$order->invoiceNumbersField}); nothing done.\n");
            return ExitCode::OK;
        }

        $this->stdout("Issued invoice {$order->invoiceNumbersField} for order $reference.\n");
        return ExitCode::OK;
    }

    /**
     * ddev craft wauw/invoice/resend <order reference>
     */
    public function actionResend(string $reference): int {
        $order = Order::find()->reference($reference)->one();

        if (!$order) {
            $this->stderr("No order found for reference \"$reference\".\n");
            return ExitCode::DATAERR;
        }

        if (!$order->invoiceNumbersField) {
            $this->stderr("Order $reference has no official invoice yet; nothing to resend.\n");
            return ExitCode::DATAERR;
        }

        $emails = CommercePlugin::getInstance()->getEmails();
        $email = $emails->getAllEmails($order->getStore()->id)->firstWhere('name', self::INVOICE_EMAIL_NAME);

        if (!$email) {
            $this->stderr('Email "' . self::INVOICE_EMAIL_NAME . "\" is not set up; run `ddev craft wauw/emails-setup` first.\n");
            return ExitCode::DATAERR;
        }

        $error = '';
        if (!$emails->sendEmail($email, $order, null, null, $error)) {
            $this->stderr("Could not resend invoice for order $reference: $error\n");
            return ExitCode::UNSPECIFIED_ERROR;
        }

        $this->stdout("Resent invoice {$order->invoiceNumbersField} for order $reference.\n");
        return ExitCode::OK;
    }
}
