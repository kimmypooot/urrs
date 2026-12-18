<?php

namespace App\Support;

/** "One Thousand Two Hundred Pesos and 50/100 only", as printed on the receipt. */
final class AmountInWords
{
    private const ONES = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];

    private const TENS = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

    public static function of(float $amount): string
    {
        $pesos = (int) $amount;
        $centavos = (int) round(($amount - $pesos) * 100);

        return (trim(self::convert($pesos)) ?: 'Zero').' Pesos and '.($centavos > 0 ? trim(self::convert($centavos)).'/100' : '0/100').' only';
    }

    private static function convert(int $n): string
    {
        $out = '';
        foreach ([1000000 => 'Million', 1000 => 'Thousand'] as $size => $name) {
            if ($n >= $size) {
                $out .= self::convert(intdiv($n, $size))." {$name} ";
                $n %= $size;
            }
        }
        if ($n >= 100) {
            $out .= self::ONES[intdiv($n, 100)].' Hundred ';
            $n %= 100;
        }
        if ($n >= 20) {
            $out .= self::TENS[intdiv($n, 10)].' ';
            $n %= 10;
        }

        return $n > 0 ? $out.self::ONES[$n].' ' : $out;
    }
}
