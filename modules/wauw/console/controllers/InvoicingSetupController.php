<?php

namespace modules\wauw\console\controllers;

use Craft;
use craft\commerce\models\Pdf;
use craft\commerce\Plugin as CommercePlugin;
use craft\console\Controller;
use craft\elements\GlobalSet;
use craft\fieldlayoutelements\CustomField;
use craft\models\FieldLayoutTab;
use yii\console\ExitCode;

/**
 * Epic I1: the "Company details" global set (the seller-side legal information every
 * PDF footer needs: name, address, VAT number, company number, IBAN/BIC) and the 8
 * Commerce PDF configs (the 3 already-scaffolded ones, enabled, plus the 5 further
 * document types the client asked for). Safe to run again, same idiom as
 * `lightspeed/setup`.
 *
 * Nobody has given us WAUW's real legal details yet, so this only creates the fields
 * (with an obvious "[TODO]" instruction on each, not a guessed value) - it never
 * touches the actual content. Fill the real values in once via Settings -> Globals ->
 * Company details; every PDF template reads them from there.
 *
 * `fileNameFormat` for `invoice`/`proformaInvoice` now uses the order's real official/
 * pro forma number once Epic I3 has issued one, falling back to the order's own
 * `{reference}` before that (e.g. for a Playground preview on an unpaid order) -
 * `|default()`, not Twig's `??`, since `??` only works on a plain variable, not a
 * property-path expression, inside Commerce's object-template `{}` shorthand.
 * `creditNote` still uses `{reference}` only - its own number doesn't exist until
 * Epic I4 builds it.
 */
class InvoicingSetupController extends Controller {
    private const array PDFS = [
        'invoice' => ['Invoice', '_pdfs/invoice.twig', 'Invoice-{invoiceNumbersField|default(reference)}'],
        'creditNote' => ['Credit Note', '_pdfs/credit-note.twig', 'CreditNote-{reference}'],
        'proformaInvoice' => ['Proforma Invoice', '_pdfs/proforma-invoice.twig', 'Proforma-{proformaNumberField|default(reference)}'],
        'orderConfirmation' => ['Order Confirmation', '_pdfs/order-confirmation.twig', 'OrderConfirmation-{reference}'],
        'packingList' => ['Packing List', '_pdfs/packing-list.twig', 'PackingList-{reference}'],
        'collectionReceipt' => ['Collection Receipt', '_pdfs/collection-receipt.twig', 'CollectionReceipt-{reference}'],
        'commercialInvoice' => ['Commercial Invoice', '_pdfs/commercial-invoice.twig', 'CommercialInvoice-{reference}'],
        'deliveryNote' => ['Delivery Note', '_pdfs/delivery-note.twig', 'DeliveryNote-{reference}'],
    ];

    public function actionIndex(): int {
        $this->setupCompanyDetails();
        $this->setupPdfs();

        $this->stdout("Invoicing setup done\n");
        return ExitCode::OK;
    }

    private function setupCompanyDetails(): void {
        $globals = Craft::$app->getGlobals();
        $set = $globals->getSetByHandle('companyDetails') ?? new GlobalSet(['handle' => 'companyDetails', 'name' => 'Company details']);

        $fields = [
            $this->instance('companyNameField', 'Company name', '[TODO] WAUW\'s full legal name, as it should appear on invoices.'),
            $this->instance('companyAddressField', 'Address', '[TODO] Registered office address.', multiline: true),
            $this->instance('companyVatNumberField', 'VAT number', '[TODO] e.g. BE0123456789.'),
            $this->instance('companyNumberField', 'Company number', '[TODO] Belgian enterprise number (ondernemingsnummer), if different from the VAT number.'),
            $this->instance('companyIbanField', 'IBAN', '[TODO] Bank account for customer payments/bank transfers.'),
            $this->instance('companyBicField', 'BIC', '[TODO] Optional, next to the IBAN.'),
        ];

        $layout = $set->getFieldLayout();
        if (!$layout->getTabs()) {
            $layout->setTabs([new FieldLayoutTab(['name' => 'Content', 'layout' => $layout, 'elements' => $fields])]);
        }

        $globals->saveSet($set) || $this->fail($set);
    }

    /**
     * A `CustomField` instance of a shared base field, with its own handle/label/
     * instructions - same pattern `lightspeed/setup` uses, so this doesn't duplicate a
     * new field type per property.
     */
    private function instance(string $handle, string $label, string $instructions, bool $multiline = false): CustomField {
        $baseHandle = $multiline ? 'multilineTextField' : 'singleLineTextField';
        $field = Craft::$app->getFields()->getFieldByHandle($baseHandle)
            ?? throw new \Exception("Base field $baseHandle is missing");

        return new CustomField($field, ['handle' => $handle, 'label' => $label, 'instructions' => $instructions]);
    }

    private function setupPdfs(): void {
        $pdfs = CommercePlugin::getInstance()->getPdfs();
        $storeId = CommercePlugin::getInstance()->getStores()->getPrimaryStore()->id;

        $sortOrder = 0;
        foreach (self::PDFS as $handle => [$name, $templatePath, $fileNameFormat]) {
            $pdf = $pdfs->getPdfByHandle($handle, $storeId) ?? new Pdf(['storeId' => $storeId, 'handle' => $handle]);
            $pdf->name = $name;
            $pdf->templatePath = $templatePath;
            $pdf->fileNameFormat = $fileNameFormat;
            $pdf->paperSize = 'a4';
            $pdf->paperOrientation = 'portrait';
            $pdf->enabled = true;
            $pdf->sortOrder = ++$sortOrder;
            $pdfs->savePdf($pdf) || $this->fail($pdf);
        }
    }

    private function fail(object $model): never {
        $errors = method_exists($model, 'getErrorSummary') ? implode(', ', $model->getErrorSummary(true)) : '';
        throw new \Exception('Could not save ' . $model::class . ": $errors");
    }
}
