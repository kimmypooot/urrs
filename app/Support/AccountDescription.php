<?php

namespace App\Support;

/**
 * The description a report prints for a receipt line: what was typed on the
 * line, else the name saved with it, else the one in the account catalogue.
 * Reports pass the catalogue name in as `catalogue`, so this needs no database.
 */
final class AccountDescription
{
    /** @param array{descript?:?string,nature?:?string,catalogue?:?string} $item */
    public static function forItem(array $item): string
    {
        foreach (['descript', 'nature', 'catalogue'] as $key) {
            if (($text = self::flatten((string) ($item[$key] ?? ''))) !== '') {
                return $text;
            }
        }

        return '';
    }

    private static function flatten(string $s): string
    {
        return trim(preg_replace('/ {2,}/', ' ', str_replace(["\r\n", "\r", "\n", "\t"], ' ', $s)) ?? '');
    }
}
