<?php

namespace modules\wauw\helpers;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use craft\commerce\elements\Order;
use craft\elements\Entry;
use InvalidArgumentException;
use LogicException;
use SepaQr\SepaQrData;

/**
 * Builds the EPC069-12 "SEPA Credit Transfer" QR payload (banking apps call this a
 * GiroCode) for a reserved order's bank transfer, via `smhg/sepa-qr-data` - the same
 * package the earlier qr-payments project uses for this, instead of hand-rolling the
 * payload's field order/formatting ourselves. Mollie has no QR support for a plain bank
 * transfer like this (it only generates one for a `banktransfer`-method Payment it
 * creates itself via a live API call, which this phone-sale flow deliberately doesn't
 * use - see ModuleTrait::registerManualOrderStatus()), and the EPC payload is a
 * fixed-format text block any EU banking app already understands on its own, so no
 * API/credentials needed. `bacon/bacon-qr-code` (the renderer, as opposed to the payload
 * builder) is already a dependency of craftcms/cms itself - the CP's own 2FA setup QR
 * code uses it, see craft\auth\methods\TOTP::generateQrCode().
 */
class SepaQrCode {
    /**
     * Null when `businessInfo` is missing the minimum fields a transfer needs -
     * beneficiary name and IBAN - or when SepaQrData rejects one of them (e.g. a
     * beneficiary name over 70 characters, or a malformed BIC).
     */
    public static function svgFor(Order $order, ?Entry $businessInfo): ?string {
        $beneficiary = $businessInfo?->beneficiaryField;
        $iban = $businessInfo?->ibanField;

        if (!$beneficiary || !$iban) {
            return null;
        }

        try {
            $data = (new SepaQrData())
                ->setName($beneficiary)
                ->setIban(str_replace(' ', '', $iban))
                ->setAmount($order->getTotal())
                ->setRemittanceText($order->reference);

            $bic = trim((string)$businessInfo->bicField);
            if ($bic !== '') {
                $data->setBic($bic);
            }

            $payload = (string)$data;
        } catch (InvalidArgumentException|LogicException) {
            return null;
        }

        $renderer = new ImageRenderer(new RendererStyle(220), new SvgImageBackEnd());

        return (new Writer($renderer))->writeString($payload, 'UTF-8', ErrorCorrectionLevel::M());
    }
}
