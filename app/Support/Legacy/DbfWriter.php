<?php

declare(strict_types=1);

namespace App\Support\Legacy;

use InvalidArgumentException;

/**
 * Minimal Visual FoxPro (0x30) DBF writer.
 *
 * Zero-dependency by design, matching core/SimplePdf.php. Emits the 263-byte
 * VFP backlink block that dBase-era writers omit; without it Visual FoxPro
 * reads a malformed header.
 */
final class DbfWriter
{
    public const VERSION_VFP = 0x30;

    public const CODEPAGE_CP1252 = 0x03;

    public const FLAG_STRUCTURAL_CDX = 0x01;

    private const BACKLINK_LEN = 263;

    /** @var array<int,array{0:string,1:string,2:int,3:int}> name,type,width,decimals */
    private array $fields;

    private bool $structuralCdx;

    /**
     * @param  bool  $structuralCdx  Set header byte 28 to claim a structural .CDX.
     *                               True matches the legacy templates, which ship with one. Pass false for
     *                               a file distributed WITHOUT its .CDX: Visual FoxPro raises error 1707
     *                               ("Structural .CDX file is not found") when it opens a table whose
     *                               header claims an index file that is not beside it, and APPEND FROM
     *                               opens its source table.
     */
    public function __construct(array $fields, bool $structuralCdx = true)
    {
        $this->fields = $fields;
        $this->structuralCdx = $structuralCdx;
        $this->validateFields();
    }

    /**
     * Reject field definitions that would silently corrupt the binary output.
     * chr() wraps mod 256 and pack('v') wraps mod 65536 without warning, so an
     * out-of-range width would produce a valid-looking but wrong DBF.
     */
    private function validateFields(): void
    {
        foreach ($this->fields as $i => $f) {
            [$name, $type, $width, $dec] = $f;
            if (strlen($name) > 10) {
                throw new InvalidArgumentException(
                    "DBF field name '$name' exceeds 10 characters (field $i)."
                );
            }
            if ($name === '') {
                throw new InvalidArgumentException("DBF field $i has an empty name.");
            }
            if ($width < 1 || $width > 255) {
                throw new InvalidArgumentException(
                    "DBF field '$name' width $width is outside 1-255."
                );
            }
            if ($dec < 0 || $dec > 255) {
                throw new InvalidArgumentException(
                    "DBF field '$name' decimal count $dec is outside 0-255."
                );
            }
        }
    }

    /** Record length = 1 delete flag + sum of field widths. */
    public function recordLength(): int
    {
        $len = 1;
        foreach ($this->fields as $f) {
            $len += $f[2];
        }

        return $len;
    }

    /**
     * 32-byte file header + 32 bytes per field descriptor, then the
     * "+ 1 + 263": 1 byte for the 0x0D field-descriptor-array terminator,
     * plus the 263-byte VFP backlink block described in the class docblock.
     */
    public function headerLength(): int
    {
        return 32 + (count($this->fields) * 32) + 1 + self::BACKLINK_LEN;
    }

    /**
     * @param  array<int,array<string,mixed>>  $rows  Field-name-keyed rows.
     * @param  string|null  $stamp  3 raw bytes YY,MM,DD; defaults to today.
     */
    public function build(array $rows, ?string $stamp = null): string
    {
        $out = chr(self::VERSION_VFP);
        // The legacy Visual FoxPro system stores the last-update year MOD 100,
        // not year-1900: C:/OR/BlankDBF/orrec.dbf (last written 2002-11-13) has
        // byte 1 == 2, not 102. date('y') matches that legacy convention, which
        // is the source of truth for this project — do not "correct" this to
        // date('Y') - 1900 to match the generic dBase spec.
        $out .= ($stamp !== null && strlen($stamp) === 3)
            ? $stamp
            : chr((int) date('y')).chr((int) date('n')).chr((int) date('j'));
        $out .= pack('V', count($rows));

        if ($this->headerLength() > 65535 || $this->recordLength() > 65535) {
            throw new LengthException(sprintf(
                'DBF header (%d) or record (%d) length exceeds the 65535 the format can express.',
                $this->headerLength(), $this->recordLength()
            ));
        }
        $out .= pack('v', $this->headerLength());
        $out .= pack('v', $this->recordLength());
        $out .= str_repeat("\0", 16);              // bytes 12-27 reserved
        $out .= chr($this->structuralCdx ? self::FLAG_STRUCTURAL_CDX : 0x00); // byte 28
        $out .= chr(self::CODEPAGE_CP1252);        // byte 29
        $out .= "\0\0";                            // bytes 30-31 reserved

        $displacement = 1;
        foreach ($this->fields as $f) {
            [$name, $type, $width, $dec] = $f;
            $out .= str_pad(substr($name, 0, 10), 11, "\0");
            $out .= $type;
            $out .= pack('V', $displacement);
            $out .= chr($width);
            $out .= chr($dec);
            $out .= str_repeat("\0", 14);          // bytes 18-31: flags + autoincrement + reserved
            $displacement += $width;
        }

        $out .= chr(0x0D);
        $out .= str_repeat("\0", self::BACKLINK_LEN);

        foreach ($rows as $row) {
            $out .= $this->encodeRecord($row);
        }

        // Trailing 0x1A end-of-file marker, only when records were written. The
        // live production tables in C:\OR\Data end in 0x1A while the zero-record
        // templates in C:\OR\BlankDBF end at the header, so this matches both.
        // It is convention, not a requirement: after its own PACK, Visual FoxPro
        // rewrote the production tables without it and read them normally.
        // Emitting it unconditionally would make an empty table one byte longer
        // than the template it must match.
        if ($rows !== []) {
            $out .= chr(0x1A);
        }

        return $out;
    }

    private function encodeRecord(array $row): string
    {
        $rec = ' ';   // not deleted
        foreach ($this->fields as $f) {
            [$name, $type, $width, $dec] = $f;
            $rec .= $this->encodeField($row[$name] ?? null, $type, $width, $dec);
        }

        return $rec;
    }

    private function encodeField($v, string $type, int $width, int $dec): string
    {
        switch ($type) {
            case 'C':
                $s = self::toCp1252(self::flatten((string) ($v ?? '')));

                return substr(str_pad($s, $width, ' '), 0, $width);

            case 'N':
                if ($v === null || $v === '') {
                    return str_repeat(' ', $width);
                }
                // (float)"1,234.56" silently evaluates to 1.0 in PHP, and this
                // codebase's amount() helper in core/helpers.php produces exactly
                // that comma format, so an accidental call here would turn a
                // P1,234.56 receipt into P1.00 with no error. Reject anything
                // that isn't already a plain numeric value/string.
                if (! is_numeric($v)) {
                    throw new InvalidArgumentException(sprintf(
                        'DBF numeric field received a non-numeric value: %s. '
                        .'Formatted currency strings (e.g. "1,234.56") must never reach the writer.',
                        var_export($v, true)
                    ));
                }
                $s = number_format((float) $v, $dec, '.', '');
                if (strlen($s) > $width) {
                    throw new LengthException(sprintf(
                        'DBF numeric value %s does not fit N(%d,%d); the export must '
                        .'pre-validate with LegacyExportService::exceedsNumeric().',
                        $s, $width, $dec
                    ));
                }

                return str_pad($s, $width, ' ', STR_PAD_LEFT);

            case 'D':
                if ($v === null || $v === '' || str_starts_with((string) $v, '0000')) {
                    return str_repeat(' ', $width);
                }
                if (! preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $v)) {
                    throw new InvalidArgumentException(sprintf(
                        'DBF date field expects Y-m-d, received: %s', var_export($v, true)
                    ));
                }

                // Format straight off the Y-m-d string: no DateTime, no timezone.
                return str_replace('-', '', substr((string) $v, 0, 10));

            case 'L':
                return ((int) $v === 1 || $v === true || $v === 'T') ? 'T' : 'F';
        }

        return str_repeat(' ', $width);
    }

    /** Collapse CR/LF/TAB runs to a single space so VFP reports render. */
    public static function flatten(string $s): string
    {
        return trim(preg_replace('/[\r\n\t]+/', ' ', $s) ?? '');
    }

    /**
     * UTF-8 to Windows-1252, the code page declared in the legacy header.
     *
     * Note: //TRANSLIT approximates characters with no cp1252 equivalent and
     * still returns a string, so the false-branch below catches only MALFORMED
     * UTF-8 input, not lossy conversion. Latin-script names used by this system
     * (N-tilde, accented vowels) map exactly; there is no cp1252-safe
     * alternative to offer for anything outside Latin-1.
     */
    public static function toCp1252(string $s): string
    {
        $c = @iconv('UTF-8', 'CP1252//TRANSLIT', $s);

        return $c === false ? preg_replace('/[^\x20-\x7E]/', '?', $s) : $c;
    }
}
