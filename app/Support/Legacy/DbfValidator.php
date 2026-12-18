<?php

declare(strict_types=1);

namespace App\Support\Legacy;

/**
 * Independent structural check for Visual FoxPro (0x30) DBF files.
 *
 * Shares no encoding code with DbfWriter. It re-reads the bytes a writer
 * produced and checks them against the expected field specification, so a
 * mistake in the writer cannot also hide inside the check meant to catch it.
 */
final class DbfValidator
{
    private const BACKLINK_LEN = 263;

    private const MAX_ERRORS = 25;

    /**
     * @param  array<int,array{0:string,1:string,2:int,3:int}>  $fields  expected name, type, width, decimals
     * @return array{passed:bool, errors:array<int,string>, rows:array<int,array<string,string>>}
     *                                                                                            rows hold the stored values: C right-trimmed (Windows-1252 bytes), N trimmed,
     *                                                                                            D as YYYYMMDD or '' when blank, L as stored.
     */
    public static function check(string $bin, array $fields, int $expectedRecords): array
    {
        $errors = [];
        $add = static function (string $msg) use (&$errors): void {
            if (count($errors) < self::MAX_ERRORS) {
                $errors[] = $msg;
            }
        };

        $len = strlen($bin);
        $nFields = count($fields);
        $expHdr = 32 + $nFields * 32 + 1 + self::BACKLINK_LEN;
        $expRec = 1;
        foreach ($fields as $f) {
            $expRec += $f[2];
        }

        if ($len < $expHdr) {
            return ['passed' => false, 'rows' => [],
                'errors' => ["The file is too short to hold a valid header ({$len} bytes)."]];
        }

        // ── Table header ────────────────────────────────────────────────────
        if (ord($bin[0]) !== 0x30) {
            $add(sprintf('The version byte is 0x%02X; Visual FoxPro (0x30) was expected.', ord($bin[0])));
        }
        $count = unpack('V', substr($bin, 4, 4))[1];
        $hl = unpack('v', substr($bin, 8, 2))[1];
        $rl = unpack('v', substr($bin, 10, 2))[1];
        if ($hl !== $expHdr) {
            $add("The header length is {$hl}; {$expHdr} was expected.");
        }
        if ($rl !== $expRec) {
            $add("The record length is {$rl}; {$expRec} was expected.");
        }
        if ($count !== $expectedRecords) {
            $add("The header records {$count} records; {$expectedRecords} were expected.");
        }
        if (ord($bin[29]) !== 0x03) {
            $add(sprintf('The code page mark is 0x%02X; Windows-1252 (0x03) was expected.', ord($bin[29])));
        }
        $mm = ord($bin[2]);
        $dd = ord($bin[3]);
        if ($mm < 1 || $mm > 12 || $dd < 1 || $dd > 31) {
            $add('The last-update date in the header is not a valid date.');
        }

        // ── Field descriptors, in order ─────────────────────────────────────
        $displacement = 1;
        foreach ($fields as $i => [$name, $type, $width, $dec]) {
            $o = 32 + $i * 32;
            $gotName = rtrim(substr($bin, $o, 11), "\0");
            if ($gotName !== $name) {
                $add('Field '.($i + 1)." is named '{$gotName}'; '{$name}' was expected.");
            }
            if ($bin[$o + 11] !== $type) {
                $add("Field {$name} has type '{$bin[$o + 11]}'; '{$type}' was expected.");
            }
            if (ord($bin[$o + 16]) !== $width) {
                $add("Field {$name} is ".ord($bin[$o + 16])." wide; {$width} was expected.");
            }
            if (ord($bin[$o + 17]) !== $dec) {
                $add("Field {$name} has ".ord($bin[$o + 17])." decimals; {$dec} were expected.");
            }
            if (unpack('V', substr($bin, $o + 12, 4))[1] !== $displacement) {
                $add("Field {$name} starts at the wrong position in the record.");
            }
            $displacement += $width;
        }
        if (ord($bin[32 + $nFields * 32]) !== 0x0D) {
            $add('The field-descriptor terminator (0x0D) is missing.');
        }
        if (trim(substr($bin, 32 + $nFields * 32 + 1, self::BACKLINK_LEN), "\0") !== '') {
            $add('The Visual FoxPro backlink area is not empty.');
        }

        // Records cannot be read reliably against a header that is wrong.
        if ($errors !== []) {
            return ['passed' => false, 'errors' => $errors, 'rows' => []];
        }

        // ── File size: header + records, optionally one 0x1A after records ──
        $body = $hl + $count * $rl;
        $sizeOk = $len === $body
            || ($count > 0 && $len === $body + 1 && ord($bin[$len - 1]) === 0x1A);
        if (! $sizeOk) {
            return ['passed' => false, 'rows' => [],
                'errors' => ["The file size ({$len} bytes) does not match {$count} records of {$rl} bytes."]];
        }

        // ── Records ─────────────────────────────────────────────────────────
        $rows = [];
        for ($r = 0; $r < $count; $r++) {
            $rec = substr($bin, $hl + $r * $rl, $rl);
            $recNo = $r + 1;
            if ($rec[0] !== ' ') {
                $add("Record {$recNo} is marked deleted or has an invalid status flag.");
            }
            $p = 1;
            $row = [];
            foreach ($fields as [$name, $type, $width, $dec]) {
                $raw = substr($rec, $p, $width);
                $p += $width;
                switch ($type) {
                    case 'C':
                        if (preg_match('/[\x00-\x1F\x7F]/', $raw)) {
                            $add("Record {$recNo}, {$name}: contains control characters.");
                        }
                        $row[$name] = rtrim($raw, ' ');
                        break;

                    case 'N':
                        $t = trim($raw);
                        $pat = $dec > 0 ? '/^-?\d+\.\d{'.$dec.'}$/' : '/^-?\d+$/';
                        if ($t !== '' && (! preg_match($pat, $t) || ltrim($raw, ' ') !== $t)) {
                            $add("Record {$recNo}, {$name}: '{$raw}' is not a valid N({$width},{$dec}) value.");
                        }
                        $row[$name] = $t;
                        break;

                    case 'D':
                        if (trim($raw) === '') {
                            $row[$name] = '';
                            break;
                        }
                        if (! preg_match('/^\d{8}$/', $raw)
                            || ! checkdate((int) substr($raw, 4, 2), (int) substr($raw, 6, 2), (int) substr($raw, 0, 4))) {
                            $add("Record {$recNo}, {$name}: '{$raw}' is not a valid date.");
                        }
                        $row[$name] = $raw;
                        break;

                    case 'L':
                        if (! in_array($raw, ['T', 'F', '?', ' '], true)) {
                            $add("Record {$recNo}, {$name}: '{$raw}' is not a valid logical value.");
                        }
                        $row[$name] = $raw;
                        break;

                    default:
                        $add("Field {$name}: type '{$type}' is not supported by this check.");
                }
            }
            $rows[] = $row;
        }

        return ['passed' => $errors === [], 'errors' => $errors, 'rows' => $rows];
    }
}
