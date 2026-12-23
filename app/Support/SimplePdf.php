<?php

namespace App\Support;

/**
 * SimplePdf — Pure PHP PDF generator with accurate Helvetica metrics.
 * Uses exact character width tables for reliable text layout.
 * Supports: text cells, borders, fills, lines, multi-line, page management.
 */
class SimplePdf
{
    // ── State ────────────────────────────────────────────────────────────────
    public float $pageW = 210;   // mm  A4 (can override for other sizes)

    public float $pageH = 297;   // mm  A4

    private float $marginL = 15;

    private float $marginR = 15;

    private float $marginT = 15;

    private float $marginB = 15;

    private float $x = 15;

    private float $y = 15;

    private float $fontSize = 10;    // pt

    private string $fontStyle = '';   // '', 'B', 'I', 'BI'

    private float $lineH = 5;     // default line height mm

    private float $lineW = 0.2;   // line width mm

    // Colors (0–255)
    private array $fillColor = [255, 255, 255];

    private array $drawColor = [0,   0,   0];

    private array $textColor = [0,   0,   0];

    // Document internals
    private array $pages = [];   // [page_idx => stream_string]

    private array $orientations = [];   // [page_idx => 'P'|'L']

    private int $current = 0;    // 1-based page counter

    private string $buf = '';   // current page stream buffer

    private string $title = '';   // PDF /Title metadata (shown in browser tab)

    // ── TrueType font support ────────────────────────────────────────────────
    // When a TrueType font is loaded (setTTFont), all text output switches from
    // Type1/WinAnsi to Type0/CIDFontType2/Identity-H encoding.  This allows
    // full Unicode rendering including the peso sign ₱ (U+20B1) which has no
    // Windows-1252 equivalent and therefore cannot be represented in Helvetica.
    private bool $ttfActive = false;          // true while TTF mode is on

    private array $ttfFonts = [];             // ['R' => [...], 'B' => [...]]

    private string $ttfStyle = '';             // current active style ('R' or 'B')

    // Points per mm
    const MM2PT = 2.8346;

    // ── Helvetica character widths (1/1000 of point size) ────────────────────
    // Regular
    private const CW_R = [
        32 => 278, 33 => 278, 34 => 355, 35 => 556, 36 => 556, 37 => 889, 38 => 667, 39 => 191,
        40 => 333, 41 => 333, 42 => 389, 43 => 584, 44 => 278, 45 => 333, 46 => 278, 47 => 278,
        48 => 556, 49 => 556, 50 => 556, 51 => 556, 52 => 556, 53 => 556, 54 => 556, 55 => 556,
        56 => 556, 57 => 556, 58 => 278, 59 => 278, 60 => 584, 61 => 584, 62 => 584, 63 => 556,
        64 => 1015, 65 => 667, 66 => 667, 67 => 722, 68 => 722, 69 => 667, 70 => 611, 71 => 778,
        72 => 722, 73 => 278, 74 => 500, 75 => 667, 76 => 556, 77 => 833, 78 => 722, 79 => 778,
        80 => 667, 81 => 778, 82 => 722, 83 => 667, 84 => 611, 85 => 722, 86 => 667, 87 => 944,
        88 => 667, 89 => 667, 90 => 611, 91 => 278, 92 => 278, 93 => 278, 94 => 469, 95 => 556,
        96 => 333, 97 => 556, 98 => 556, 99 => 500, 100 => 556, 101 => 556, 102 => 278, 103 => 556,
        104 => 556, 105 => 222, 106 => 222, 107 => 500, 108 => 222, 109 => 833, 110 => 556,
        111 => 556, 112 => 556, 113 => 556, 114 => 333, 115 => 500, 116 => 278, 117 => 556,
        118 => 500, 119 => 722, 120 => 500, 121 => 500, 122 => 500, 123 => 334, 124 => 260,
        125 => 334, 126 => 584,
    ];

    // Bold
    private const CW_B = [
        32 => 278, 33 => 333, 34 => 474, 35 => 556, 36 => 556, 37 => 889, 38 => 722, 39 => 238,
        40 => 333, 41 => 333, 42 => 389, 43 => 584, 44 => 278, 45 => 333, 46 => 278, 47 => 278,
        48 => 556, 49 => 556, 50 => 556, 51 => 556, 52 => 556, 53 => 556, 54 => 556, 55 => 556,
        56 => 556, 57 => 556, 58 => 333, 59 => 333, 60 => 584, 61 => 584, 62 => 584, 63 => 611,
        64 => 975, 65 => 722, 66 => 722, 67 => 722, 68 => 722, 69 => 667, 70 => 611, 71 => 778,
        72 => 722, 73 => 278, 74 => 556, 75 => 722, 76 => 611, 77 => 833, 78 => 722, 79 => 778,
        80 => 667, 81 => 778, 82 => 722, 83 => 667, 84 => 611, 85 => 722, 86 => 667, 87 => 944,
        88 => 667, 89 => 667, 90 => 611, 91 => 333, 92 => 278, 93 => 333, 94 => 584, 95 => 556,
        96 => 333, 97 => 556, 98 => 611, 99 => 556, 100 => 611, 101 => 556, 102 => 333, 103 => 611,
        104 => 611, 105 => 278, 106 => 278, 107 => 556, 108 => 278, 109 => 889, 110 => 611,
        111 => 611, 112 => 611, 113 => 611, 114 => 389, 115 => 556, 116 => 333, 117 => 611,
        118 => 556, 119 => 778, 120 => 556, 121 => 556, 122 => 500, 123 => 389, 124 => 280,
        125 => 389, 126 => 584,
    ];

    private function charWidth(string $ch): float
    {
        if ($this->ttfActive) {
            // Use TTF advance width for the Unicode codepoint
            $b = ord($ch);
            $cp = $b; // works for ASCII; multi-byte codepoints handled in getStringWidth
            $bold = str_contains($this->fontStyle, 'B');
            $font = $this->ttfFonts[$bold ? 'B' : 'R'] ?? $this->ttfFonts['R'];
            $gid = $font['cmap'][$cp] ?? 0;

            return $this->_ttfGidWidth($gid, $bold) * $this->fontSize / 1000;
        }
        $ord = ord($ch);
        $table = (str_contains($this->fontStyle, 'B')) ? self::CW_B : self::CW_R;
        $w1000 = $table[$ord] ?? 556;

        return $w1000 * $this->fontSize / 1000;  // pt
    }

    public function getStringWidth(string $s): float
    {
        if ($this->ttfActive) {
            // Iterate over actual Unicode codepoints (handle multi-byte UTF-8)
            $w = 0.0;
            $bold = str_contains($this->fontStyle, 'B');
            $font = $this->ttfFonts[$bold ? 'B' : 'R'] ?? $this->ttfFonts['R'];
            $len = strlen($s);
            for ($i = 0; $i < $len;) {
                $b = ord($s[$i]);
                if ($b < 0x80) {
                    $cp = $b;
                    $i += 1;
                } elseif ($b < 0xE0) {
                    $cp = (($b & 0x1F) << 6) | (ord($s[$i + 1] ?? "\0") & 0x3F);
                    $i += 2;
                } elseif ($b < 0xF0) {
                    $cp = (($b & 0x0F) << 12) | ((ord($s[$i + 1] ?? "\0") & 0x3F) << 6) | (ord($s[$i + 2] ?? "\0") & 0x3F);
                    $i += 3;
                } else {
                    $cp = (($b & 0x07) << 18) | ((ord($s[$i + 1] ?? "\0") & 0x3F) << 12) | ((ord($s[$i + 2] ?? "\0") & 0x3F) << 6) | (ord($s[$i + 3] ?? "\0") & 0x3F);
                    $i += 4;
                }
                $gid = $font['cmap'][$cp] ?? 0;
                $w += $this->_ttfGidWidth($gid, $bold) * $this->fontSize / 1000;
            }

            return $w / self::MM2PT;
        }
        $w = 0;
        for ($i = 0; $i < strlen($s); $i++) {
            $w += $this->charWidth($s[$i]);
        }

        return $w / self::MM2PT;   // mm
    }

    // Wrap text into lines that fit within $maxW mm (no truncation)
    public function wrapText(string $s, float $maxW): array
    {
        if ($this->getStringWidth($s) <= $maxW) {
            return [$s];
        }
        // Try word-wrap first
        $words = explode(' ', $s);
        $lines = [];
        $cur = '';
        foreach ($words as $word) {
            $test = $cur === '' ? $word : $cur.' '.$word;
            if ($this->getStringWidth($test) <= $maxW) {
                $cur = $test;
            } else {
                if ($cur !== '') {
                    $lines[] = $cur;
                }
                // If single word wider than maxW, hard-wrap by character.
                // Characters, not bytes: indexing the string split a multibyte
                // character (a peso sign, an accented letter) across two lines
                // and left both halves as invalid UTF-8.
                if ($this->getStringWidth($word) > $maxW) {
                    $charLine = '';
                    $chars = preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY);
                    if ($chars === false) {
                        $chars = str_split($word);
                    }
                    foreach ($chars as $ch) {
                        if ($charLine !== '' && $this->getStringWidth($charLine.$ch) > $maxW) {
                            $lines[] = $charLine;
                            $charLine = $ch;
                        } else {
                            $charLine .= $ch;
                        }
                    }
                    $cur = $charLine;
                } else {
                    $cur = $word;
                }
            }
        }
        if ($cur !== '') {
            $lines[] = $cur;
        }

        return $lines ?: [$s];
    }

    /**
     * Wrap text that may contain several paragraphs.
     *
     * wrapText() splits on spaces only, so a "\n" inside the text was passed
     * through as a character and either vanished or ran two paragraphs
     * together. Here each line break starts a new line, a blank line stays a
     * blank line, and each paragraph is wrapped to $maxW separately. The result
     * always has at least one element, so callers need no empty-text case.
     *
     * @return string[]
     */
    public function wrapParagraphs(string $s, float $maxW): array
    {
        $s = str_replace(["\r\n", "\r"], "\n", $s);
        $out = [];
        foreach (explode("\n", $s) as $para) {
            $para = rtrim($para);
            if ($para === '') {
                $out[] = '';

                continue;
            }
            foreach ($this->wrapText($para, $maxW) as $line) {
                $out[] = $line;
            }
        }

        return $out ?: [''];
    }

    // Keep for HeaderCell compatibility — no longer truncates, just wraps
    private function fitString(string $s, float $maxW): string
    {
        return $s;  // No truncation — let HeaderCell use wrapText instead
    }

    // ── Page management ───────────────────────────────────────────────────────
    public function AddPage(string $orient = 'P'): void
    {
        if ($this->current > 0) {
            $this->pages[$this->current] = $this->buf;
        }
        // Set page dimensions based on orientation
        if (strtoupper($orient) === 'L') {
            $this->pageW = 297;   // landscape: swap A4 dimensions
            $this->pageH = 210;
        } else {
            $this->pageW = 210;
            $this->pageH = 297;
        }
        $this->orientations[$this->current + 1] = $orient;
        $this->current++;
        $this->buf = '';
        $this->x = $this->marginL;
        $this->y = $this->marginT;
        $this->_out(sprintf('%.3F w', $this->lineW * self::MM2PT));
        $this->_setDrawColor();
        $this->_setFillColor();
        $this->_setTextColor();
    }

    public function getPageCount(): int
    {
        return $this->current;
    }

    // ── Margins and positioning ───────────────────────────────────────────────
    public function SetMargins(float $l, float $t, float $r = -1): void
    {
        $this->marginL = $l;
        $this->marginT = $t;
        $this->marginR = ($r < 0) ? $l : $r;
    }

    public function SetLineWidth(float $w): void
    {
        $this->lineW = $w;
    }

    public function GetX(): float
    {
        return $this->x;
    }

    public function GetY(): float
    {
        return $this->y;
    }

    public function SetX(float $x): void
    {
        $this->x = $x;
    }

    public function SetY(float $y): void
    {
        $this->y = ($y < 0) ? ($this->pageH + $y) : $y;
        $this->x = $this->marginL;
    }

    public function SetXY(float $x, float $y): void
    {
        $this->x = $x;
        $this->y = $y;
    }

    /**
     * "Senior Personnel Specialist (Senior Human Resource Specialist)" as ["Senior Personnel Specialist", "(Senior Human Resource Specialist)"]:
     * the parenthetical title goes on its own line under the position. Without one, the second part is null.
     *
     * @return array{0: string, 1: ?string}
     */
    public static function splitDesignation(string $text): array
    {
        $text = trim($text);

        return preg_match('/^(.+?)\s*(\([^()]+\))$/u', $text, $m) ? [$m[1], $m[2]] : [$text, null];
    }

    /**
     * Designations side by side under their names, each centred in its own width: the position on one row and, when
     * someone has a parenthetical title, that title on the row below. Leaves the pen at the start of the next line.
     *
     * @param  list<array{0: float, 1: string}>  $cells  width and text of each
     */
    /** The height of one line of the current font with no extra leading, for lines that belong together. */
    public function TightLine(): float
    {
        return $this->fontSize / self::MM2PT;
    }

    public function DesignationRow(array $cells, float $h): void
    {
        $parts = array_map(fn (array $c) => self::splitDesignation($c[1]), $cells);
        $last = count($cells) - 1;
        // The two lines of one title sit together, with no gap between them.
        if (array_filter(array_column($parts, 1))) {
            $h = $this->TightLine();
        }
        foreach ($cells as $i => [$w]) {
            $this->Cell($w, $h, $parts[$i][0], 0, $i === $last ? 1 : 0, 'C');
        }
        if (array_filter(array_column($parts, 1))) {
            foreach ($cells as $i => [$w]) {
                $this->Cell($w, $h, $parts[$i][1] ?? '', 0, $i === $last ? 1 : 0, 'C');
            }
        }
    }

    public function Ln(float $h = 0): void
    {
        $this->y += ($h > 0) ? $h : ($this->fontSize / self::MM2PT * 1.2);
        $this->x = $this->marginL;
    }

    // ── Font ──────────────────────────────────────────────────────────────────
    /**
     * Set font style and size.
     *
     * If TrueType fonts have already been loaded via setTTFont(), TTF mode stays
     * active — SetFont() changes the weight ('', 'B', 'I', 'BI') and size but
     * keeps the DejaVu Sans engine.  In TTF mode, 'I' and 'BI' silently fall back
     * to the regular or bold weight (no italic variant is bundled).
     *
     * To explicitly switch back to Helvetica on a document that loaded TTF fonts,
     * call SetFont() with the optional $forceHelvetica = true parameter.
     */
    /** Sets the font at $size, or smaller when $text would not fit in $w: a long office name must not run off the line. */
    public function FitFont(string $style, float $size, float $w, string $text): void
    {
        do {
            $this->SetFont($style, $size);
            $size -= 0.5;
        } while ($size >= 5 && $this->getStringWidth($text) > $w);
    }

    public function SetFont(string $style = '', float $size = 0, bool $forceHelvetica = false): void
    {
        $this->fontStyle = strtoupper(trim($style));
        if ($size > 0) {
            $this->fontSize = $size;
        }
        // Keep TTF active when fonts are already loaded (unless caller opts out).
        if (! $forceHelvetica && ! empty($this->ttfFonts)) {
            $this->ttfActive = true;
            $this->ttfStyle = str_contains($this->fontStyle, 'B') ? 'B' : 'R';
        } else {
            $this->ttfActive = false;
        }
    }

    /**
     * Load a TrueType font and switch to full-Unicode PDF rendering.
     *
     * When active, ALL text goes through the Type0/CIDFontType2/Identity-H
     * pipeline instead of Type1/WinAnsiEncoding.  This corrects the peso
     * sign ₱ (U+20B1) — and any other Unicode character — that
     * mb_convert_encoding silently replaces with '?' in WinAnsi mode.
     *
     * @param  string  $regularPath  Path to the regular-weight TTF file.
     * @param  string  $boldPath  Path to the bold-weight TTF file (may be '' to
     *                            reuse the regular file for bold cells).
     * @param  string  $style  '' (regular) or 'B' (bold) as starting weight.
     * @param  float  $size  Font size in pt (0 = keep current).
     */
    public function setTTFont(
        string $regularPath,
        string $boldPath = '',
        string $style = '',
        float $size = 0
    ): void {
        if (! isset($this->ttfFonts['R']) && is_file($regularPath)) {
            $this->ttfFonts['R'] = $this->_parseTTF(file_get_contents($regularPath), $regularPath);
        }
        $bPath = ($boldPath !== '' && is_file($boldPath)) ? $boldPath : $regularPath;
        if (! isset($this->ttfFonts['B']) && is_file($bPath)) {
            $key = ($bPath === $regularPath) ? 'R' : 'B';
            $this->ttfFonts['B'] = ($key === 'R')
                ? $this->ttfFonts['R']              // reuse parsed data
                : $this->_parseTTF(file_get_contents($bPath), $bPath);
        }
        $this->ttfActive = isset($this->ttfFonts['R']);
        $this->ttfStyle = (strtoupper(trim($style)) === 'B') ? 'B' : 'R';
        $this->fontStyle = $this->ttfStyle;
        if ($size > 0) {
            $this->fontSize = $size;
        }
    }

    // ── TrueType parser ──────────────────────────────────────────────────────

    /**
     * Parse the tables we need from a TTF/OTF binary and return a compact
     * data array used by the PDF builder and width calculator.
     */
    private function _parseTTF(string $raw, string $path): array
    {
        // Uint16/Int16/Uint32 readers
        $r16 = fn (int $o) => unpack('n', substr($raw, $o, 2))[1];
        $r16s = fn (int $o) => (($v = $r16($o)) >= 0x8000) ? $v - 0x10000 : $v;
        $r32 = fn (int $o) => unpack('N', substr($raw, $o, 4))[1];

        // Table directory
        $numTables = $r16(4);
        $tbl = [];
        for ($i = 0; $i < $numTables; $i++) {
            $off = 12 + $i * 16;
            $tag = substr($raw, $off, 4);
            $tbl[$tag] = ['off' => $r32($off + 8), 'len' => $r32($off + 12)];
        }

        // head — unitsPerEm, bounding box
        $ho = $tbl['head']['off'];
        $upm = $r16($ho + 18);
        $scale = fn (int $v): int => (int) round($v * 1000 / $upm);
        $bbox = [$scale($r16s($ho + 36)), $scale($r16s($ho + 38)),
            $scale($r16s($ho + 40)), $scale($r16s($ho + 42))];

        // hhea — ascent, descent, number of long hor metrics
        $hho = $tbl['hhea']['off'];
        $ascent = $scale($r16s($hho + 4));
        $descent = $scale($r16s($hho + 6));
        $numHMtx = $r16($hho + 34);

        // maxp — number of glyphs
        $numGlyphs = $r16($tbl['maxp']['off'] + 4);

        // hmtx — advance widths
        $moff = $tbl['hmtx']['off'];
        $widths = [];
        for ($i = 0; $i < $numHMtx; $i++) {
            $widths[$i] = $r16($moff + $i * 4);
        }
        $last = $widths[$numHMtx - 1] ?? 0;
        for ($i = $numHMtx; $i < $numGlyphs; $i++) {
            $widths[$i] = $last;
        }

        // cmap — Unicode BMP → GID (platform 3, encoding 1, format 4)
        $cmapBase = $tbl['cmap']['off'];
        $nSub = $r16($cmapBase + 2);
        $fmt4off = null;
        for ($i = 0; $i < $nSub; $i++) {
            $b = $cmapBase + 4 + $i * 8;
            $pid = $r16($b);
            $eid = $r16($b + 2);
            $sub = $r32($b + 4);
            if ($pid === 3 && $eid === 1 && $r16($cmapBase + $sub) === 4) {
                $fmt4off = $cmapBase + $sub;
                break;
            }
        }

        $cmap = [];
        if ($fmt4off !== null) {
            $segCount = $r16($fmt4off + 6) >> 1;
            $eOff = $fmt4off + 14;          // endCount[]
            $sOff = $fmt4off + 16 + 2 * $segCount;  // startCount[]
            $dOff = $fmt4off + 16 + 4 * $segCount;  // idDelta[]
            $rOff = $fmt4off + 16 + 6 * $segCount;  // idRangeOffset[]

            for ($i = 0; $i < $segCount; $i++) {
                $endC = $r16($eOff + $i * 2);
                $startC = $r16($sOff + $i * 2);
                $delta = $r16s($dOff + $i * 2);
                $ro = $r16($rOff + $i * 2);
                if ($startC === 0xFFFF) {
                    break;
                }
                for ($cp = $startC; $cp <= $endC; $cp++) {
                    if ($ro === 0) {
                        $gid = ($cp + $delta) & 0xFFFF;
                    } else {
                        $ptr = $rOff + $i * 2 + $ro + ($cp - $startC) * 2;
                        $g0 = $r16($ptr);
                        $gid = $g0 === 0 ? 0 : ($g0 + $delta) & 0xFFFF;
                    }
                    if ($gid) {
                        $cmap[$cp] = $gid;
                    }
                }
            }
        }

        return [
            'path' => $path,
            'raw' => $raw,
            'upm' => $upm,
            'bbox' => $bbox,
            'ascent' => $ascent,
            'descent' => $descent,
            'numGlyphs' => $numGlyphs,
            'widths' => $widths,   // GID → raw advance width
            'cmap' => $cmap,     // Unicode codepoint → GID
        ];
    }

    /** GID → advance width in PDF 1/1000-of-point units for the active TTF. */
    private function _ttfGidWidth(int $gid, bool $bold = false): int
    {
        $font = $this->ttfFonts[$bold ? 'B' : 'R'] ?? $this->ttfFonts['R'];
        $raw = $font['widths'][$gid] ?? ($font['widths'][0] ?? 500);

        return (int) round($raw * 1000 / $font['upm']);
    }

    /**
     * UTF-8 string → PDF hex string using Identity-H GID encoding.
     * Each Unicode codepoint is looked up in the cmap; unmapped glyphs use GID 0
     * (.notdef / blank), which is rendered as a blank space in all PDF viewers.
     */
    private function _escapeGID(string $utf8, bool $bold = false): string
    {
        $font = $this->ttfFonts[$bold ? 'B' : 'R'] ?? $this->ttfFonts['R'];
        $hex = '';
        $len = strlen($utf8);
        for ($i = 0; $i < $len;) {
            $b = ord($utf8[$i]);
            if ($b < 0x80) {
                $cp = $b;
                $i += 1;
            } elseif ($b < 0xE0) {
                $cp = (($b & 0x1F) << 6) | (ord($utf8[$i + 1] ?? "\0") & 0x3F);
                $i += 2;
            } elseif ($b < 0xF0) {
                $cp = (($b & 0x0F) << 12) | ((ord($utf8[$i + 1] ?? "\0") & 0x3F) << 6) | (ord($utf8[$i + 2] ?? "\0") & 0x3F);
                $i += 3;
            } else {
                $cp = (($b & 0x07) << 18) | ((ord($utf8[$i + 1] ?? "\0") & 0x3F) << 12) | ((ord($utf8[$i + 2] ?? "\0") & 0x3F) << 6) | (ord($utf8[$i + 3] ?? "\0") & 0x3F);
                $i += 4;
            }
            $gid = $font['cmap'][$cp] ?? 0;
            $hex .= sprintf('%04X', $gid);
        }

        return '<'.$hex.'>';
    }

    // ── Colors ────────────────────────────────────────────────────────────────
    public function SetFillColor(int $r, int $g, int $b): void
    {
        $this->fillColor = [$r, $g, $b];
    }

    public function SetDrawColor(int $r, int $g, int $b): void
    {
        $this->drawColor = [$r, $g, $b];
    }

    public function SetTextColor(int $r, int $g, int $b): void
    {
        $this->textColor = [$r, $g, $b];
    }

    /**
     * Set the PDF document title embedded in the /Info metadata object.
     * Most browsers display this as the browser-tab title when rendering
     * the PDF inline.  Call this before toString().
     */
    public function SetTitle(string $title): void
    {
        $this->title = $title;
    }

    private function _setFillColor(): void
    {
        [$r,$g,$b] = $this->fillColor;
        $this->_out(sprintf('%.3F %.3F %.3F rg', $r / 255, $g / 255, $b / 255));
    }

    private function _setDrawColor(): void
    {
        [$r,$g,$b] = $this->drawColor;
        $this->_out(sprintf('%.3F %.3F %.3F RG', $r / 255, $g / 255, $b / 255));
    }

    private function _setTextColor(): void
    {
        [$r,$g,$b] = $this->textColor;
        $this->_out(sprintf('%.3F %.3F %.3F rg', $r / 255, $g / 255, $b / 255));
    }

    // ── Drawing primitives ────────────────────────────────────────────────────
    public function Rect(float $x, float $y, float $w, float $h, string $style = 'D'): void
    {
        $this->_setFillColor();
        $this->_setDrawColor();
        $op = match ($style) {
            'F' => 'f', 'FD','DF' => 'B', default => 'S'
        };
        $this->_out(sprintf('%.3F %.3F %.3F %.3F re %s',
            $x * self::MM2PT,
            ($this->pageH - $y - $h) * self::MM2PT,
            $w * self::MM2PT,
            $h * self::MM2PT,
            $op));
    }

    public function Line(float $x1, float $y1, float $x2, float $y2): void
    {
        $this->_setDrawColor();
        $this->_out(sprintf('%.3F w %.3F %.3F m %.3F %.3F l S',
            $this->lineW * self::MM2PT,
            $x1 * self::MM2PT, ($this->pageH - $y1) * self::MM2PT,
            $x2 * self::MM2PT, ($this->pageH - $y2) * self::MM2PT));
    }

    // ── Cell ─────────────────────────────────────────────────────────────────
    /**
     * @param  float  $w  cell width mm (0 = to right margin)
     * @param  float  $h  cell height mm
     * @param  string  $txt  text
     * @param  int|string  $border  0=none 1=all 'LRTB'=sides
     * @param  int  $ln  0=right 1=newline 2=below
     * @param  string  $align  L C R
     * @param  bool  $fill  fill background
     */
    public function Cell(
        float $w,
        float $h,
        string $txt = '',
        int|string $border = 0,
        int $ln = 0,
        string $align = 'L',
        bool $fill = false
    ): void {
        if ($w == 0) {
            $w = $this->pageW - $this->marginR - $this->x;
        }

        $x = $this->x;
        $y = $this->y;
        $xp = $x * self::MM2PT;
        $yp = ($this->pageH - $y) * self::MM2PT;
        $wp = $w * self::MM2PT;
        $hp = $h * self::MM2PT;

        // Fill
        if ($fill) {
            $this->_setFillColor();
            $this->_out(sprintf('%.3F %.3F %.3F %.3F re f', $xp, $yp - $hp, $wp, $hp));
        }

        // Border
        if ($border) {
            $this->_setDrawColor();
            $this->_out(sprintf('%.3F w', $this->lineW * self::MM2PT));
            $sides = ($border === 1) ? 'LRTB' : (string) $border;
            $x2 = $xp + $wp;
            $y2 = $yp - $hp;
            if (str_contains($sides, 'T')) {
                $this->_out(sprintf('%.3F %.3F m %.3F %.3F l S', $xp, $yp, $x2, $yp));
            }
            if (str_contains($sides, 'B')) {
                $this->_out(sprintf('%.3F %.3F m %.3F %.3F l S', $xp, $y2, $x2, $y2));
            }
            if (str_contains($sides, 'L')) {
                $this->_out(sprintf('%.3F %.3F m %.3F %.3F l S', $xp, $yp, $xp, $y2));
            }
            if (str_contains($sides, 'R')) {
                $this->_out(sprintf('%.3F %.3F m %.3F %.3F l S', $x2, $yp, $x2, $y2));
            }
        }

        // Text — fit to cell, then align
        if ($txt !== '') {
            $pad = 1.0;  // mm padding each side
            $inner = $w - 2 * $pad;
            $txt = $this->fitString($txt, $inner);
            $sw = $this->getStringWidth($txt);  // mm
            $tx = match ($align) {
                'C' => $x + ($w - $sw) / 2,
                'R' => $x + $w - $sw - $pad,
                default => $x + $pad,
            };
            // Vertical center
            $fsPt = $this->fontSize * self::MM2PT;   // font size in mm
            $ty = $y + ($h + $this->fontSize / self::MM2PT * 0.7) / 2;

            $this->_setTextColor();
            $fn = $this->_fontRef();
            $this->_out(sprintf(
                'BT /%s %.3F Tf %.3F %.3F Td %s Tj ET',
                $fn,
                $this->fontSize,
                $tx * self::MM2PT,
                ($this->pageH - $ty) * self::MM2PT,
                $this->_textToken($txt)
            ));
        }

        // Advance
        if ($ln === 1) {
            $this->y += $h;
            $this->x = $this->marginL;
        } elseif ($ln === 2) {
            $this->y += $h;
        } else {
            $this->x += $w;
        }
    }

    // Multi-line cell — wraps on \n
    public function MultiCell(
        float $w, float $h, string $txt,
        int|string $border = 0, string $align = 'L',
        bool $fill = false, int $ln = 1
    ): void {
        $lines = explode("\n", $txt);
        foreach ($lines as $i => $line) {
            $isLast = ($i === count($lines) - 1);
            $this->Cell($w, $h, trim($line), $border,
                ($isLast && $ln === 1) ? 1 : 2, $align, $fill);
        }
    }

    /**
     * Write() — output text inline at current X/Y, advancing X as text is written.
     * Wraps to next line at right margin. No box, no alignment options.
     */
    public function Write(float $h, string $txt): void
    {
        $txt = $this->_toWinAnsi($txt);
        if ($txt === '') {
            return;
        }

        $charW = function (string $s): float {
            return $this->getStringWidth($s);
        };

        $outputStr = function (string $s) use ($h, $charW): void {
            if ($s === '') {
                return;
            }
            $ty = $this->y + ($h + $this->fontSize / self::MM2PT * 0.7) / 2;
            $this->_setTextColor();
            $fn = $this->_fontRef();
            $this->_out(sprintf(
                'BT /%s %.3F Tf %.3F %.3F Td %s Tj ET',
                $fn,
                $this->fontSize,
                $this->x * self::MM2PT,
                ($this->pageH - $ty) * self::MM2PT,
                $this->_textToken($s)
            ));
            $this->x += $charW($s);
        };

        // Split on spaces, output word by word, wrapping at right margin
        $rightEdge = $this->pageW - $this->marginR;
        $words = preg_split('/(\s+)/', $txt, -1, PREG_SPLIT_DELIM_CAPTURE);
        $buf = '';

        foreach ($words as $word) {
            $testW = $charW($buf.$word);
            if ($buf !== '' && $this->x + $testW > $rightEdge) {
                $outputStr($buf);
                $this->x = $this->marginL;
                $this->y += $h;
                $buf = ltrim($word);
            } else {
                $buf .= $word;
            }
        }
        $outputStr($buf);
    }

    // ── WrapCell — cell that wraps text and returns actual height used ─────────
    /**
     * Renders a cell wrapping text to fit width. Returns the actual height used.
     * Use this for data cells where text must never be truncated.
     * All WrapCells in the same row should use the same $h (pre-calculated max).
     *
     * @param  float  $w  cell width mm
     * @param  float  $h  cell height mm (should be >= required lines × lineH)
     * @param  string  $txt  text content
     * @param  bool  $border  draw all borders
     * @param  string  $align  L C R
     * @param  bool  $fill  fill background
     */
    public function WrapCell(
        float $w, float $h, string $txt,
        bool $border = true, string $align = 'L', bool $fill = false
    ): void {
        $x = $this->x;
        $y = $this->y;
        $xp = $x * self::MM2PT;
        $yp = ($this->pageH - $y) * self::MM2PT;
        $wp = $w * self::MM2PT;
        $hp = $h * self::MM2PT;
        $pad = 1.0;

        // Fill
        if ($fill) {
            $this->_setFillColor();
            $this->_out(sprintf('%.3F %.3F %.3F %.3F re f', $xp, $yp - $hp, $wp, $hp));
        }

        // Border
        if ($border) {
            $this->_setDrawColor();
            $this->_out(sprintf('%.3F w', $this->lineW * self::MM2PT));
            $x2 = $xp + $wp;
            $y2 = $yp - $hp;
            $this->_out(sprintf('%.3F %.3F m %.3F %.3F l S', $xp, $yp, $x2, $yp)); // T
            $this->_out(sprintf('%.3F %.3F m %.3F %.3F l S', $xp, $y2, $x2, $y2)); // B
            $this->_out(sprintf('%.3F %.3F m %.3F %.3F l S', $xp, $yp, $xp, $y2)); // L
            $this->_out(sprintf('%.3F %.3F m %.3F %.3F l S', $x2, $yp, $x2, $y2)); // R
        }

        // Wrap and render text lines
        if ($txt !== '') {
            $lines = $this->wrapText($txt, $w - 2 * $pad);
            $lineH = $this->fontSize / self::MM2PT * 1.25;
            $totalH = count($lines) * $lineH;
            $startY = $y + ($h - $totalH) / 2 + $this->fontSize / self::MM2PT * 0.75;
            $fn = $this->_fontRef();
            $this->_setTextColor();
            foreach ($lines as $i => $line) {
                $sw = $this->getStringWidth($line);
                $tx = match ($align) {
                    'C' => $x + ($w - $sw) / 2,
                    'R' => $x + $w - $sw - $pad,
                    default => $x + $pad,
                };
                $ty = $startY + $i * $lineH;
                $this->_out(sprintf(
                    'BT /%s %.3F Tf %.3F %.3F Td %s Tj ET',
                    $fn, $this->fontSize,
                    $tx * self::MM2PT,
                    ($this->pageH - $ty) * self::MM2PT,
                    $this->_textToken($line)
                ));
            }
        }

        $this->x += $w;  // advance right (caller does Ln after full row)
    }

    // Calculate the height needed to wrap $txt in $w mm width
    public function cellHeight(string $txt, float $w, float $minH = 5): float
    {
        $pad = 1.0;
        $lines = $this->wrapText($txt, $w - 2 * $pad);
        $lineH = $this->fontSize / self::MM2PT * 1.25;

        return max($minH, count($lines) * $lineH + 1.0);
    }

    // ── HeaderCell — multi-line cell with text wrapping ─────────────────────────
    /**
     * The lines a column heading is drawn on: each "\n" starts a new line, and
     * any line still wider than the cell is word-wrapped inside it. Headings
     * that came from data (a fund name, an account description) carry no "\n"
     * of their own, so without this they ran across the neighbouring columns.
     * HeaderCell() and headerHeight() both use it, so a row is always measured
     * on exactly the lines it is drawn with.
     *
     * @return string[]
     */
    private function headerLines(string $txt, float $w): array
    {
        $inner = $w - 2 * 1.0;   // 1 mm padding each side, as in HeaderCell
        $lines = [];
        foreach (explode("\n", $txt) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            foreach ($this->wrapText($line, $inner) as $part) {
                $lines[] = $part;
            }
        }

        return $lines;
    }

    /**
     * Height a HeaderCell needs to show $txt in a $w mm column at the current
     * font, never less than $minH. Size the header row with the tallest column:
     *   $hh = max($pdf->headerHeight($a, $wA, 9), $pdf->headerHeight($b, $wB, 9));
     */
    public function headerHeight(string $txt, float $w, float $minH = 0): float
    {
        $n = count($this->headerLines($txt, $w));

        return max($minH, $n * $this->fontSize / self::MM2PT * 1.2 + 1.0);
    }

    /**
     * Renders a cell with multi-line text, all lines vertically centred within $h.
     * Lines are split by \n in $txt and wrapped to the cell width (headerLines).
     * Background fill and border drawn first, then all lines of text.
     */
    public function HeaderCell(
        float $w, float $h, string $txt,
        int|string $border = 1,
        string $align = 'C',
        bool $fill = true
    ): void {
        $x = $this->x;
        $y = $this->y;
        $xp = $x * self::MM2PT;
        $yp = ($this->pageH - $y) * self::MM2PT;
        $wp = $w * self::MM2PT;
        $hp = $h * self::MM2PT;

        // Fill
        if ($fill) {
            $this->_setFillColor();
            $this->_out(sprintf('%.3F %.3F %.3F %.3F re f', $xp, $yp - $hp, $wp, $hp));
        }

        // Border
        if ($border) {
            $this->_setDrawColor();
            $this->_out(sprintf('%.3F w', $this->lineW * self::MM2PT));
            $sides = ($border === 1) ? 'LRTB' : (string) $border;
            $x2 = $xp + $wp;
            $y2 = $yp - $hp;
            if (str_contains($sides, 'T')) {
                $this->_out(sprintf('%.3F %.3F m %.3F %.3F l S', $xp, $yp, $x2, $yp));
            }
            if (str_contains($sides, 'B')) {
                $this->_out(sprintf('%.3F %.3F m %.3F %.3F l S', $xp, $y2, $x2, $y2));
            }
            if (str_contains($sides, 'L')) {
                $this->_out(sprintf('%.3F %.3F m %.3F %.3F l S', $xp, $yp, $xp, $y2));
            }
            if (str_contains($sides, 'R')) {
                $this->_out(sprintf('%.3F %.3F m %.3F %.3F l S', $x2, $yp, $x2, $y2));
            }
        }

        // Text — wrapped to the cell, all lines vertically centred within it
        $lines = $this->headerLines($txt, $w);
        $n = count($lines);
        if ($n > 0) {
            $lineH = $this->fontSize / self::MM2PT * 1.2;  // mm per line
            $totalH = $lineH * $n;
            $startY = $y + ($h - $totalH) / 2 + $this->fontSize / self::MM2PT * 0.75;
            $pad = 1.0;
            $fn = $this->_fontRef();
            $this->_setTextColor();
            foreach ($lines as $i => $line) {
                $sw = $this->getStringWidth($line);
                $tx = match ($align) {
                    'C' => $x + ($w - $sw) / 2,
                    'R' => $x + $w - $sw - $pad,
                    default => $x + $pad,
                };
                $ty = $startY + $i * $lineH;
                $this->_out(sprintf(
                    'BT /%s %.3F Tf %.3F %.3F Td %s Tj ET',
                    $fn, $this->fontSize,
                    $tx * self::MM2PT,
                    ($this->pageH - $ty) * self::MM2PT,
                    $this->_textToken($line)
                ));
            }
        }

        // Advance x (same as Cell with ln=0)
        $this->x += $w;
    }

    // ── Output ────────────────────────────────────────────────────────────────
    /** The finished document as bytes: the caller decides how it is sent. */
    public function toString(): string
    {
        if ($this->current > 0) {
            $this->pages[$this->current] = $this->buf;
        }

        return $this->_build();
    }

    // ── Internal ──────────────────────────────────────────────────────────────
    private function _out(string $s): void
    {
        $this->buf .= $s."\n";
    }

    private function _fontRef(): string
    {
        if ($this->ttfActive) {
            return str_contains($this->fontStyle, 'B') ? 'F6' : 'F5';
        }

        return match ($this->fontStyle) {
            'B' => 'F2',
            'I' => 'F3',
            'BI','IB' => 'F4',
            default => 'F1',
        };
    }

    private function _escape(string $s): string
    {
        if ($this->ttfActive) {
            // Identity-H: return a hex string; no paren escaping needed.
            return $this->_escapeGID($s, str_contains($this->fontStyle, 'B'));
        }
        // For /WinAnsiEncoding: bytes 32-255 render directly (Ñ=0xD1, etc.)
        // Only escape PDF special chars: backslash, open/close paren.
        // Convert UTF-8 multibyte chars to their Windows-1252 equivalents first.
        $s = $this->_toWinAnsi($s);
        $out = '';
        for ($i = 0; $i < strlen($s); $i++) {
            $c = $s[$i];
            if ($c === '\\' || $c === '(' || $c === ')') {
                $out .= '\\'.$c;
            } else {
                $out .= $c;
            }
        }

        return $out;
    }

    /**
     * Return a complete PDF text token ready to place before `Tj`:
     *  - WinAnsi / Type1:  (escaped string)
     *  - TrueType / Type0: <GGGGGGGG…>   (GID hex string, no parens)
     */
    private function _textToken(string $s): string
    {
        if ($this->ttfActive) {
            return $this->_escapeGID($s, str_contains($this->fontStyle, 'B'));
        }

        return '('.$this->_escape($s).')';
    }

    /** Convert a UTF-8 string to Windows-1252 for PDF rendering with /WinAnsiEncoding */
    private function _toWinAnsi(string $s): string
    {
        // mb_convert_encoding handles ALL UTF-8 → Windows-1252 conversions correctly,
        // including Ñ (U+00D1), ñ (U+00F1), and all other accented/special characters.
        // Characters with no Windows-1252 equivalent are replaced with '?'.
        if (function_exists('mb_convert_encoding')) {
            return mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
        }
        // Fallback: iconv
        if (function_exists('iconv')) {
            $converted = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s);

            return $converted !== false ? $converted : $s;
        }

        // Last resort: strip non-ASCII
        return preg_replace('/[\x80-\xFF]/u', '?', $s);
    }

    private function _build(): string
    {
        $objs = [];
        $offsets = [];
        $n = 1;

        // Font dictionary objects
        $fontDefs = [
            'F1' => '/Helvetica',
            'F2' => '/Helvetica-Bold',
            'F3' => '/Helvetica-Oblique',
            'F4' => '/Helvetica-BoldOblique',
        ];
        $fontIds = [];
        foreach ($fontDefs as $key => $base) {
            $objs[$n] = "<</Type /Font /Subtype /Type1 /BaseFont {$base} /Encoding /WinAnsiEncoding>>";
            $fontIds[$key] = $n++;
        }

        // ── TrueType CIDFont objects (F5 = regular, F6 = bold) ──────────────
        // Built when setTTFont() was called during document generation.
        // Type0 / CIDFontType2 / Identity-H gives full Unicode support,
        // including the peso sign ₱ (U+20B1) that WinAnsi cannot represent.
        if (! empty($this->ttfFonts)) {
            foreach (['R' => 'F5', 'B' => 'F6'] as $wt => $fkey) {
                $font = $this->ttfFonts[$wt] ?? $this->ttfFonts['R'];
                $raw = $font['raw'];

                // 1. Embedded font stream (the raw TTF bytes, zlib-compressed)
                $compressed = gzcompress($raw, 6);
                $objs[$n] = '<</Length '.strlen($compressed)
                    .' /Length1 '.strlen($raw)
                    ." /Filter /FlateDecode>>\nstream\n"
                    .$compressed."\nendstream";
                $fsId = $n++;

                // 2. Font descriptor
                [$bx1, $by1, $bx2, $by2] = $font['bbox'];
                $capH = (int) round($font['ascent'] * 0.73); // approx cap height
                $fontName = ($wt === 'B') ? '/DejaVuSans-Bold' : '/DejaVuSans';
                $flags = ($wt === 'B') ? 32 | 262144 : 32;   // Nonsymbolic; Bold bit
                $objs[$n] = "<</Type /FontDescriptor /FontName {$fontName}"
                    ." /Flags {$flags}"
                    ." /FontBBox [{$bx1} {$by1} {$bx2} {$by2}]"
                    .' /ItalicAngle 0'
                    ." /Ascent {$font['ascent']} /Descent {$font['descent']}"
                    ." /CapHeight {$capH} /StemV 80"
                    ." /FontFile2 {$fsId} 0 R>>";
                $fdId = $n++;

                // 3. CIDFont (Type2 = TrueType glyph outlines).
                //    DW = 556  (approx Helvetica average; accurate layout uses
                //    PHP-side TTF widths computed in getStringWidth).
                //    We omit the W array to keep PDF size manageable; the fixed-
                //    width table cells in DCAR / other reports are insensitive to
                //    minor viewer-side width differences for non-default glyphs.
                $objs[$n] = '<</Type /Font /Subtype /CIDFontType2'
                    ." /BaseFont {$fontName}"
                    .' /CIDSystemInfo <</Registry (Adobe) /Ordering (Identity) /Supplement 0>>'
                    .' /DW 556'
                    ." /FontDescriptor {$fdId} 0 R>>";
                $cidId = $n++;

                // 4. ToUnicode CMap — enables text selection / copy in PDF viewers.
                //    Include Basic Latin (U+0020-U+007E), Latin-1 Supplement
                //    (U+00A0-U+00FF), and the peso sign (U+20B1) explicitly.
                $cmapRanges = [];
                $ranges = [[0x0020, 0x007E], [0x00A0, 0x00FF]];
                foreach ($ranges as [$lo, $hi]) {
                    for ($cp = $lo; $cp <= $hi; $cp++) {
                        if (isset($font['cmap'][$cp])) {
                            $cmapRanges[] = sprintf(
                                '<%04X> <%04X>', $font['cmap'][$cp], $cp
                            );
                        }
                    }
                }
                // Peso sign specifically
                if (isset($font['cmap'][0x20B1])) {
                    $cmapRanges[] = sprintf(
                        '<%04X> <%04X>', $font['cmap'][0x20B1], 0x20B1
                    );
                }
                $cmapBody = "/CIDInit /ProcSet findresource begin\n"
                    ."12 dict begin\nbegincmap\n"
                    ."/CIDSystemInfo << /Registry (Adobe) /Ordering (UCS) /Supplement 0 >> def\n"
                    ."/CMapName /Adobe-Identity-UCS def\n"
                    ."/CMapType 2 def\n"
                    ."1 begincodespacerange\n<0000> <FFFF>\nendcodespacerange\n";
                $chunks = array_chunk($cmapRanges, 100);
                foreach ($chunks as $chunk) {
                    $cmapBody .= count($chunk)." beginbfchar\n"
                        .implode("\n", $chunk)."\n"
                        ."endbfchar\n";
                }
                $cmapBody .= "endcmap\nCMapName currentdict /CMap defineresource pop\nend\nend";
                $objs[$n] = '<</Length '.strlen($cmapBody).">>\nstream\n{$cmapBody}\nendstream";
                $tuId = $n++;

                // 5. Top-level Type0 font (composite font wrapper)
                $objs[$n] = '<</Type /Font /Subtype /Type0'
                    ." /BaseFont {$fontName}"
                    .' /Encoding /Identity-H'
                    ." /DescendantFonts [{$cidId} 0 R]"
                    ." /ToUnicode {$tuId} 0 R>>";
                $fontIds[$fkey] = $n++;
            }
        }

        $fontRes = '/Font <<';
        foreach ($fontIds as $k => $id) {
            $fontRes .= " /{$k} {$id} 0 R";
        }
        $fontRes .= ' >>';

        // Content streams
        $streamIds = [];
        foreach ($this->pages as $pg => $stream) {
            $objs[$n] = '<</Length '.strlen($stream).">>\nstream\n{$stream}\nendstream";
            $streamIds[$pg] = $n++;
        }

        // Page objects
        $pagesId = $n++;
        $pageIds = [];
        foreach ($streamIds as $pg => $sid) {
            // Use per-page dimensions based on orientation
            $orient = $this->orientations[$pg] ?? 'P';
            $pw = $orient === 'L' ? round(297 * self::MM2PT, 2) : round(210 * self::MM2PT, 2);
            $ph = $orient === 'L' ? round(210 * self::MM2PT, 2) : round(297 * self::MM2PT, 2);
            $objs[$n] = "<</Type /Page /Parent {$pagesId} 0 R"
                ." /MediaBox [0 0 {$pw} {$ph}]"
                ." /Contents {$sid} 0 R"
                ." /Resources <<{$fontRes}>> >>";
            $pageIds[] = $n++;
        }

        // Pages dict
        $kids = implode(' 0 R ', $pageIds).' 0 R';
        $objs[$pagesId] = "<</Type /Pages /Kids [{$kids}] /Count ".count($pageIds).'>>';

        // Catalog
        $catId = $n;
        $objs[$n] = "<</Type /Catalog /Pages {$pagesId} 0 R>>";

        // Info dictionary — embeds /Title so the browser tab shows the report name.
        // Always encode the title as WinAnsi literal string (not GID hex) regardless
        // of TTF mode, since /Title in the Info dict uses direct PDF string syntax.
        if ($this->title !== '') {
            $n++;
            $ttfWas = $this->ttfActive;
            $this->ttfActive = false;           // force WinAnsi for title string
            $safeTitle = $this->_escape($this->title);
            $this->ttfActive = $ttfWas;
            $objs[$n] = "<</Title ({$safeTitle})>>";
            $infoId = $n;
        } else {
            $infoId = null;
        }

        // Build byte stream
        $out = "%PDF-1.4\n%\xe2\xe3\xcf\xd3\n";  // header + binary hint
        foreach ($objs as $id => $content) {
            $offsets[$id] = strlen($out);
            $out .= "{$id} 0 obj\n{$content}\nendobj\n";
        }

        $xref = strlen($out);
        $total = $n + 1;
        $out .= "xref\n0 {$total}\n0000000000 65535 f \n";
        for ($i = 1; $i < $total; $i++) {
            $out .= isset($offsets[$i])
                ? sprintf("%010d 00000 n \n", $offsets[$i])
                : "0000000000 65535 f \n";
        }
        $trailerInfo = $infoId !== null ? " /Info {$infoId} 0 R" : '';
        $out .= "trailer\n<</Size {$total} /Root {$catId} 0 R{$trailerInfo}>>\nstartxref\n{$xref}\n%%EOF";

        return $out;
    }
}
