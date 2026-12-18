<?php

declare(strict_types=1);

namespace App\Support\Legacy;

use Generator;
use RuntimeException;

/**
 * Read-only reader for the legacy Visual FoxPro tables (v2.41.0, Legacy Data
 * Import). Pure PHP: no dBase extension is needed.
 *
 * Streams records one at a time, so an 88 MB ORDET.DBF never sits in memory.
 * Never writes. Reports the record count the header declares and how many
 * complete records the file really holds: a file cut short is read up to its
 * last complete record and reported, never padded.
 *
 * Decodes the field types the legacy OR tables use (C, N, D, L) plus I, Y and
 * F; any other type is reported, not guessed. Text is Windows-1252 (code page
 * mark 0x03, the legacy files' own) and is returned as UTF-8.
 */
final class DbfReader
{
    private const MAX_FIELDS = 255;

    /** @var resource */
    private $fh;

    /** @var array<int,array{name:string,type:string,width:int,dec:int,offset:int}> */
    private array $fields = [];

    private array $info = [];

    public function __construct(string $path)
    {
        $fh = @fopen($path, 'rb');
        if ($fh === false) {
            throw new RuntimeException('The table file could not be opened.');
        }
        $this->fh = $fh;
        $h = (string) fread($fh, 32);
        if (strlen($h) < 32) {
            throw new RuntimeException('The file is too short to be a DBF table.');
        }
        $records = unpack('V', substr($h, 4, 4))[1];
        $headerLen = unpack('v', substr($h, 8, 2))[1];
        $recordLen = unpack('v', substr($h, 10, 2))[1];
        $size = (int) fstat($fh)['size'];       // the open file itself, never the stat cache
        if ($headerLen < 33 || $recordLen < 1 || $headerLen > $size) {
            throw new RuntimeException('The file does not have a valid DBF header.');
        }

        $offset = 1;
        while (ftell($fh) + 32 <= $headerLen) {
            $d = (string) fread($fh, 32);
            if ($d === '' || $d[0] === "\r") {
                break;
            }
            if (strlen($d) < 32 || count($this->fields) >= self::MAX_FIELDS) {
                throw new RuntimeException('The DBF field list is damaged.');
            }
            $width = ord($d[16]);
            $this->fields[] = [
                'name' => strtoupper(rtrim(substr($d, 0, 11), "\0 ")),
                'type' => $d[11],
                'width' => $width,
                'dec' => ord($d[17]),
                'offset' => $offset,
            ];
            $offset += $width;
        }
        if (! $this->fields || $offset !== $recordLen) {
            throw new RuntimeException('The DBF field list does not match its record length.');
        }

        $complete = intdiv(max(0, $size - $headerLen), $recordLen);
        $this->info = [
            'version' => sprintf('0x%02X', ord($h[0])),
            // Visual FoxPro stores the year of last update modulo 100.
            'updated' => sprintf('20%02d-%02d-%02d', ord($h[1]) % 100, ord($h[2]), ord($h[3])),
            'codepage' => sprintf('0x%02X', ord($h[29])),
            'declared' => $records,
            'complete' => min($records, $complete),
            'header_len' => $headerLen,
            'record_len' => $recordLen,
            'size' => $size,
            'truncated' => $complete < $records,
            'memo' => (bool) array_filter($this->fields, fn ($f) => in_array($f['type'], ['M', 'G', 'W'], true)),
        ];
    }

    public function __destruct()
    {
        if (is_resource($this->fh)) {
            fclose($this->fh);
        }
    }

    /** @return array<string,mixed> */
    public function info(): array
    {
        return $this->info;
    }

    /** @return array<int,array{name:string,type:string,width:int,dec:int,offset:int}> */
    public function fields(): array
    {
        return $this->fields;
    }

    /** Name, type, width and decimals, in order: comparable with a layout constant. */
    public function layout(): array
    {
        return array_map(fn ($f) => [$f['name'], $f['type'], $f['width'], $f['dec']], $this->fields);
    }

    /**
     * Each complete record, in file order.
     *
     * @return Generator<int, array{recno:int, deleted:bool, raw:array<string,string>}>
     */
    public function records(): Generator
    {
        fseek($this->fh, $this->info['header_len']);
        $rl = $this->info['record_len'];
        for ($i = 0; $i < $this->info['complete']; $i++) {
            $r = (string) fread($this->fh, $rl);
            if (strlen($r) < $rl) {
                return;
            }
            $raw = [];
            foreach ($this->fields as $f) {
                $raw[$f['name']] = substr($r, $f['offset'], $f['width']);
            }
            yield $i => ['recno' => $i + 1, 'deleted' => $r[0] === '*', 'raw' => $raw];
        }
    }

    /**
     * Decode one stored value. Returns [value, problem]: problem is null when
     * the value is valid (a blank value is valid and decodes to null, or ''
     * for text).
     */
    public static function decode(string $type, string $raw, int $dec = 0): array
    {
        switch ($type) {
            case 'C':
                return [self::text($raw), null];
            case 'N':
            case 'F':
                $t = trim($raw);
                if ($t === '') {
                    return [null, null];
                }

                return is_numeric($t) ? [round((float) $t, max(0, $dec)), null] : [null, 'not a number'];
            case 'D':
                $t = trim($raw);
                if ($t === '' || $t === '00000000') {
                    return [null, null];
                }
                if (! preg_match('/^\d{8}$/', $t) || ! checkdate((int) substr($t, 4, 2), (int) substr($t, 6, 2), (int) substr($t, 0, 4))) {
                    return [null, 'not a date'];
                }

                return [substr($t, 0, 4).'-'.substr($t, 4, 2).'-'.substr($t, 6, 2), null];
            case 'L':
                $t = strtoupper(trim($raw));
                if ($t === '' || $t === '?') {
                    return [false, null];
                }
                if ($t === 'T' || $t === 'Y') {
                    return [true, null];
                }
                if ($t === 'F' || $t === 'N') {
                    return [false, null];
                }

                return [null, 'not true or false'];
            case 'I':
                return [unpack('l', $raw)[1], null];
            case 'Y':
                return [unpack('q', $raw)[1] / 10000, null];
            default:
                return [null, "field type {$type} is not supported"];
        }
    }

    /** Windows-1252 bytes as trimmed UTF-8. */
    public static function text(string $raw): string
    {
        $raw = rtrim($raw, " \0");
        if ($raw === '' || ! preg_match('/[\x80-\xFF]/', $raw)) {
            return trim($raw);
        }
        $u = @iconv('CP1252', 'UTF-8//IGNORE', $raw);

        return trim($u === false ? preg_replace('/[\x80-\xFF]/', '?', $raw) : $u);
    }
}
