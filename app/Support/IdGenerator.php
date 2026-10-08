<?php

namespace App\Support;

use Illuminate\Support\Str;

class IdGenerator
{
    private const BASE62_ALPHABET = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';

    public static function generate(): string
    {
        $hexadecimal = str_replace('-', '', (string) Str::uuid7());
        $digits = array_map(hexdec(...), str_split($hexadecimal));
        $base62 = '';

        while ($digits !== []) {
            $quotient = [];
            $remainder = 0;

            foreach ($digits as $digit) {
                $value = ($remainder * 16) + $digit;
                $quotientDigit = intdiv($value, 62);
                $remainder = $value % 62;

                if ($quotient !== [] || $quotientDigit !== 0) {
                    $quotient[] = $quotientDigit;
                }
            }

            $base62 = self::BASE62_ALPHABET[$remainder].$base62;
            $digits = $quotient;
        }

        return str_pad($base62, 22, '0', STR_PAD_LEFT);
    }
}
