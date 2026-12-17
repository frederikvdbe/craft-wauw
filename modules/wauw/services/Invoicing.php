<?php

namespace modules\wauw\services;

use Craft;
use craft\commerce\elements\Order;
use DateTime;

/**
 * Epic I3: issues WAUW's own pro forma / official invoice numbers onto an order (not
 * Yuki's, not Craft's order reference - see DocumentNumbering). Each method is
 * idempotent: once a number is set it's never reissued, reassigned, or overwritten.
 * This is also what gives "an unpaid/cancelled order never gets an official invoice"
 * (I3) for free - issueInvoice() is only ever called from the moment an order is
 * actually paid (see ModuleTrait::registerInvoicing()), so an order cancelled before
 * that point simply never calls it.
 *
 * The manual "create final invoice from this order" action (I3's edge-case path) calls
 * issueInvoice() directly instead of duplicating its logic - see
 * console/controllers/InvoiceController.php.
 */
class Invoicing {
    public static function issueProforma(Order $order): bool {
        if ($order->proformaNumberField) {
            return false;
        }

        $order->proformaNumberField = DocumentNumbering::next('proformaInvoice', $order->dateOrdered ?? new DateTime());
        $order->invoiceStatusField = 'proformaCreated';

        return Craft::$app->getElements()->saveElement($order, false);
    }

    public static function issueInvoice(Order $order): bool {
        if ($order->invoiceNumbersField) {
            return false;
        }

        $order->invoiceNumbersField = DocumentNumbering::next('invoice', new DateTime());
        $order->invoiceDateField = new DateTime();
        $order->invoiceStatusField = 'invoiced';

        return Craft::$app->getElements()->saveElement($order, false);
    }
}
