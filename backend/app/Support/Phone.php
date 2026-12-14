<?php

namespace App\Support;

/** Numéros de téléphone : Sénégal (9 chiffres, 7x / 3x) ou international. */
final class Phone
{
    /** Forme normalisée (+221771234567) ou null si invalide. */
    public static function normalize(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone) ?? '';
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (strlen($digits) === 9 && preg_match('/^[37]/', $digits)) {
            return '+221'.$digits;
        }
        if (strlen($digits) >= 11 && strlen($digits) <= 15) {
            return '+'.$digits;
        }

        return null;
    }

    /** Les 9 derniers chiffres (comparaison tolérante aux formats). */
    public static function tail(?string $phone): string
    {
        return substr(preg_replace('/\D/', '', (string) $phone) ?? '', -9);
    }
}
