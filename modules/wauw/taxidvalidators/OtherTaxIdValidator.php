<?php

namespace modules\wauw\taxidvalidators;

use Craft;
use craft\commerce\base\TaxIdValidatorInterface;

/**
 * Accepts any tax ID not claimed by an EU member state's VAT number format, so a non-EU
 * business tax ID (US EIN, UK VAT, Swiss UID, Australian ABN, ...) never gets rejected by
 * VIES-only validation. Craft Commerce's Vat::isValidVatId() tries every enabled validator
 * in turn, so a genuine EU-prefixed number still falls through to EuVatIdValidator's real
 * VIES check: this one only ever accepts what that one can't own.
 */
class OtherTaxIdValidator implements TaxIdValidatorInterface {
    private const EU_COUNTRY_CODES = [
        'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'EL', 'ES', 'FI', 'FR', 'HR', 'HU', 'IE',
        'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK', 'XI',
    ];

    public static function displayName(): string {
        return Craft::t('app', 'Other tax ID');
    }

    public function validateFormat(string $idNumber): bool {
        $countryCode = strtoupper(substr(trim($idNumber), 0, 2));

        return !\in_array($countryCode, self::EU_COUNTRY_CODES, true);
    }

    public function validateExistence(string $idNumber): bool {
        return true;
    }

    public function validate(string $idNumber): bool {
        return $this->validateFormat($idNumber);
    }

    public static function isEnabled(): bool {
        return true;
    }
}
