<?php

namespace App\Handlers;

/** Country names for the checkout. A code that is not here is shown as the code itself; add it here. */
class Countries {
    public const NAMES = [
        'AT' => 'Austria', 'BE' => 'Belgium', 'BG' => 'Bulgaria', 'CA' => 'Canada', 'CH' => 'Switzerland', 'CY' => 'Cyprus',
        'CZ' => 'Czechia', 'DE' => 'Germany', 'DK' => 'Denmark', 'EE' => 'Estonia', 'ES' => 'Spain', 'FI' => 'Finland',
        'FR' => 'France', 'GB' => 'United Kingdom', 'GR' => 'Greece', 'HR' => 'Croatia', 'HU' => 'Hungary', 'IE' => 'Ireland',
        'IT' => 'Italy', 'LT' => 'Lithuania', 'LU' => 'Luxembourg', 'LV' => 'Latvia', 'MD' => 'Moldova', 'MT' => 'Malta',
        'NL' => 'Netherlands', 'NO' => 'Norway', 'PL' => 'Poland', 'PT' => 'Portugal', 'RO' => 'Romania', 'SE' => 'Sweden',
        'SI' => 'Slovenia', 'SK' => 'Slovakia', 'UA' => 'Ukraine', 'US' => 'United States',
    ];

    /** code => name for the given codes, in the given order. */
    public static function names(array $codes): array
    {
        $out = [];
        foreach ($codes as $c) {
            $out[$c] = self::NAMES[$c] ?? $c;
        }
        return $out;
    }
    public static function name(string $code): string
    {
        return self::NAMES[$code] ?? $code;
    }
}
