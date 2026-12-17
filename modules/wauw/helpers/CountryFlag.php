<?php

namespace modules\wauw\helpers;

/**
 * Epic F1: converts a 2-letter ISO country code into its flag emoji, via Unicode's
 * regional-indicator symbols (each letter A-Z maps to U+1F1E6..U+1F1FF) - no image
 * assets needed, renders in every modern browser. The CP's own flag-icon coverage
 * (_components/localization.twig) is only the 3 languages this site ships in, nowhere
 * near full ISO-3166 coverage, and an admin-only grid doesn't need brand-matched SVGs.
 */
class CountryFlag {
    public static function emoji(?string $countryCode): string {
        $countryCode = strtoupper((string)$countryCode);

        if (!preg_match('/^[A-Z]{2}$/', $countryCode)) {
            return '';
        }

        $codePoints = array_map(fn(string $letter) => 0x1F1E6 + (ord($letter) - 65), str_split($countryCode));

        return implode('', array_map('mb_chr', $codePoints));
    }
}
