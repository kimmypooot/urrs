<?php

namespace App\Support;

use RuntimeException;

/**
 * What a collection category / subcategory / shared subtotal name may be, and
 * where an entry may be placed. Copied from the legacy CollectionClassificationRules:
 * these names are printed on the Fund Remittance report, so they are checked hard.
 */
final class ClassificationRules
{
    public const MAX_NAME = 80;

    /** The heading the report uses for account codes with no category. */
    public const RESERVED = 'UNCLASSIFIED';

    /** A name as it will be stored: one line, upper case, printable on the report. */
    public static function name(string $raw, string $what): string
    {
        if (! mb_check_encoding($raw, 'UTF-8')) {
            throw new RuntimeException("The {$what} has characters that cannot be read. Type it again.");
        }
        $name = trim((string) preg_replace('/[\p{Z}\s]+/u', ' ', $raw));
        if ($name === '') {
            throw new RuntimeException("Enter the {$what}.");
        }
        if (preg_match('/[\p{Cc}\p{Cf}]/u', $name)) {
            throw new RuntimeException("The {$what} has hidden characters. Type it instead of pasting it.");
        }
        $name = mb_strtoupper($name, 'UTF-8');
        if (mb_strlen($name, 'UTF-8') > self::MAX_NAME) {
            throw new RuntimeException("The {$what} can have up to ".self::MAX_NAME.' characters. This one has '.mb_strlen($name, 'UTF-8').'.');
        }
        if (! preg_match('/\p{L}/u', $name)) {
            throw new RuntimeException("The {$what} must have at least one letter.");
        }
        if (! self::printable($name)) {
            throw new RuntimeException("The {$what} has a character that cannot be printed on the report. Use letters, numbers and ordinary punctuation.");
        }
        if ($name === self::RESERVED) {
            throw new RuntimeException('UNCLASSIFIED is the heading the report uses for account codes without a category. Use another name.');
        }

        return $name;
    }

    /** The report PDF is Windows-1252: a name must survive the round trip. */
    public static function printable(string $name): bool
    {
        $there = mb_convert_encoding($name, 'Windows-1252', 'UTF-8');

        return mb_convert_encoding($there, 'UTF-8', 'Windows-1252') === $name;
    }

    /**
     * Names that would be ambiguous on the report: a subcategory or shared
     * subtotal named like its category, or a name used as both.
     *
     * @param  list<array{name:string,subtotal:?string}>  $subs
     * @return list<string>
     */
    public static function clashes(string $category, array $subs): array
    {
        $key = fn (?string $s): string => mb_strtoupper(trim((string) $s), 'UTF-8');
        $names = [];
        foreach ($subs as $s) {
            $names[$key($s['name'])] = true;
        }
        $out = [];
        foreach ($subs as $s) {
            if ($key($s['name']) === $key($category)) {
                $out[] = "\"{$s['name']}\" is already the name of the category. A subcategory needs its own name.";
            }
            $g = $key($s['subtotal']);
            if ($g === '') {
                continue;
            }
            if ($g === $key($category)) {
                $out[] = "\"{$s['subtotal']}\" is already the name of the category. The shared subtotal needs its own name.";
            }
            if (isset($names[$g])) {
                $out[] = "\"{$s['subtotal']}\" is used both as a subcategory and as a shared subtotal. Each needs its own name.";
            }
        }

        return array_values(array_unique($out));
    }

    /** Refuses only clashes this change introduces; ones already there stay editable. */
    public static function refuseNewClash(string $catBefore, array $subsBefore, string $catAfter, array $subsAfter): void
    {
        $new = array_values(array_diff(self::clashes($catAfter, $subsAfter), self::clashes($catBefore, $subsBefore)));
        if ($new) {
            throw new RuntimeException($new[0]);
        }
    }

    /**
     * The ids in their new order with $id placed after $after (0 = first).
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    public static function place(array $ids, int $id, int $after): array
    {
        $rest = array_values(array_filter($ids, fn (int $x): bool => $x !== $id));
        if ($after === 0) {
            return array_merge([$id], $rest);
        }
        $at = array_search($after, $rest, true);
        if ($at === false) {
            throw new RuntimeException('The chosen position no longer exists. Open the window again and choose another.');
        }
        array_splice($rest, $at + 1, 0, [$id]);

        return $rest;
    }
}
