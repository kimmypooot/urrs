<?php

namespace App\Support;

use App\Services\DepositVariance;

/**
 * The Summary Report on Collections and Deposits as a landscape A4 PDF. The body is the
 * previous system's code, kept as it was so the printed form is the same: layout, column
 * widths, wrapping, the page count in the footer.
 */
final class DepositsPdf
{
    /**
     * @param  list<array>  $byFund  DepositSummary::byFund()
     * @param  array{prepared: array{name:string,designation:string}, approved: array{name:string,designation:string}}  $sign
     */
    public static function render(array $byFund, array $totals, string $from, string $to, string $agencyName, string $generatedBy, array $sign): string
    {
        $agencyName = strtoupper($agencyName);
        $generatedAt = date('m/d/Y h:i A');
        $preparedName = $sign['prepared']['name'];
        $preparedDesig = $sign['prepared']['designation'];
        $approvedName = $sign['approved']['name'];
        $approvedDesig = $sign['approved']['designation'];

        // ── Page layout (landscape A4, mm) ────────────────────────────────────
        $lm = 14.0;
        $rm = 283.0;
        $tm = 18.0;
        $W = 269.0;

        // Footer height + buffer
        $footerH = 16.0;
        $bodyBottom = 210.0 - $footerH;   // ≈ 194 mm

        // ── Column widths (must sum to W = 269 mm) ────────────────────────────
        $wDate = 22.0;   // Collection Date
        $wOR = 48.0;   // OR Numbers       — may wrap long ranges
        $wCol = 28.0;   // Total Collections
        $wMode = 26.0;   // Deposit Mode
        $wDDate = 22.0;   // Deposit Date
        $wDep = 26.0;   // Amount Deposited
        $wBal = 26.0;   // Daily Deposit Variance
        $wRem = 71.0;   // Remarks / Status  (absorbs remainder)
        // verify: 22+48+28+26+22+26+26+71 = 269 ✓

        $minRowH = 5.0;   // minimum row height (mm)
        $hdrH = 8.0;   // column-header row height
        $subH = 6.0;   // summary row height

        // Approximate height consumed by page header + table column headers
        $pageHeaderH = 38.0;

        // Explanatory note under each fund summary. Declared once here so the
        // renderer and the page-count pre-pass wrap and measure the same string.
        $summaryNote = 'Daily Deposit Variance = amount deposited on that collection date minus '
            .'the collections for that date.   Overall Deposit Variance = total deposits minus '
            .'total collections for the period.   Positive = over-deposit, negative = '
            .'under-deposit/shortage, zero = balanced.';

        // ── Mode label abbreviation ───────────────────────────────────────────
        $modeAbbr = static function (string $label): string {
            return match (strtolower(trim($label))) {
                'electronic fund transfer' => 'EFT',
                default => $label,
            };
        };

        // ── Row-height measurement ─────────────────────────────────────────────
        // Returns the total height (mm) for a logical collection-date block.
        // A block = 1..N deposit sub-rows, each measured for wrapping.
        // All cells in the block share the same sub-row height (the tallest cell
        // in that sub-row), so borders stay aligned.
        $measureBlock = static function (
            SimplePdf $p,
            array $row,
            float $wOR, float $wMode, float $wDDate,
            float $wDep, float $wBal, float $wRem,
            float $minRowH
        ): array {
            // Returns ['total' => float, 'subHeights' => float[]]
            $subHeights = [];
            $depCount = max(1, count($row['deposits']));

            for ($i = 0; $i < $depCount; $i++) {
                $dep = $row['deposits'][$i] ?? null;

                // OR numbers — only on the first sub-row
                $orH = ($i === 0) ? $p->cellHeight($row['or_range_display'], $wOR, $minRowH) : $minRowH;
                // Deposit Mode
                $modeTxt = $dep ? match (strtolower(trim($dep['mode_label']))) {
                    'electronic fund transfer' => 'EFT',
                    default => $dep['mode_label'],
                } : '—';
                $modeH = $p->cellHeight($modeTxt, $wMode, $minRowH);
                // Remarks — only on first sub-row
                $remTxt = ($i === 0) ? match ($row['status']) {
                    'balanced' => 'Balanced',
                    'under' => 'Under Deposit',
                    'over' => 'Over Deposit',
                    default => 'No Deposit Yet',
                } : '';
                $remH = ($i === 0) ? $p->cellHeight($remTxt, $wRem, $minRowH) : $minRowH;

                $subHeights[] = max($minRowH, $orH, $modeH, $remH);
            }

            return ['total' => array_sum($subHeights), 'subHeights' => $subHeights];
        };

        // ── Pre-compute total page count (dry run) ────────────────────────────
        $pdf_probe = new SimplePdf;
        $pdf_probe->SetMargins($lm, $tm, 297.0 - $rm);
        $pdf_probe->SetFont('', 7.5);

        // Fund summary height: Ln(3) + two rows + the emphasised row + the wrapped
        // note + Ln(1). Measured rather than assumed, because the note takes one to
        // three lines depending on width, font and wording.
        $pdf_probe->SetFont('I', 7);
        $summaryH = 3 + $subH + $subH + ($subH + 2)
                  + $pdf_probe->cellHeight($summaryNote, $W, 6) + 1;
        $pdf_probe->SetFont('', 7.5);

        $fundCount = count($byFund);
        $totalPages = 0;
        if ($fundCount > 1) {
            $totalPages++;
        }
        foreach ($byFund as $fund) {
            $totalPages++;
            $y = $tm + $pageHeaderH;
            foreach ($fund['rows'] as $row) {
                $blockInfo = $measureBlock(
                    $pdf_probe, $row,
                    $wOR, $wMode, $wDDate, $wDep, $wBal, $wRem, $minRowH
                );
                $blockH = $blockInfo['total'];
                if ($y + $blockH > $bodyBottom) {
                    $totalPages++;
                    $y = $tm + $pageHeaderH;
                }
                $y += $blockH;
            }
            // Fund summary block, including its wrapped explanatory note
            if ($y + $summaryH > $bodyBottom) {
                $totalPages++;
                $y = $tm + $pageHeaderH;
            }
            $y += $summaryH;

            // REMARKS: heading band plus one measured entry per line. Measured
            // exactly as $drawRemarks draws it, so "Page N of M" stays truthful.
            $pdf_probe->SetFont('', 7.5);
            $remProbe = DepositVariance::remarks($fund['rows'], 'PHP ', '-');
            $probeItems = [];
            foreach ($remProbe['lines'] as $i => $line) {
                $probeItems[] = ($i + 1).'. '.$line;
            }
            $probeItems[] = $remProbe['note'];

            $y += 2;
            if ($y + 6 + $pdf_probe->cellHeight($probeItems[0], $W - 4, 5) > $bodyBottom) {
                $totalPages++;
                $y = $tm + $pageHeaderH;
            }
            $y += 6;
            foreach ($probeItems as $text) {
                $h = $pdf_probe->cellHeight($text, $W - 4, 5);
                if ($y + $h > $bodyBottom) {
                    $totalPages++;
                    $y = $tm + $pageHeaderH + 6;
                }
                $y += $h;
            }
            if (! ($fund['reconciliation']['passed'] ?? true)) {
                $y += 6;
            }
            $y += 1;

            // Signature block (~34 mm)
            if ($y + 34 > $bodyBottom) {
                $totalPages++;
            }
        }
        $totalPages = max(1, $totalPages);

        $pageNo = 0;

        $pdf = new SimplePdf;
        $pdf->SetMargins($lm, $tm, 297.0 - $rm);

        // ── Closure: draw footer ──────────────────────────────────────────────
        $drawFooter = function () use (
            $pdf, $lm, $rm, $W, $generatedBy, $generatedAt, &$pageNo, &$totalPages
        ): void {
            $pdf->SetY(-14);
            $pdf->SetDrawColor(190, 190, 190);
            $pdf->SetLineWidth(0.2);
            $pdf->Line($lm, $pdf->GetY(), $rm, $pdf->GetY());
            $pdf->Ln(1.5);
            $pdf->SetFont('', 6.5);
            $pdf->SetDrawColor(0, 0, 0);
            $pdf->SetTextColor(80, 80, 80);
            $pdf->Cell($W / 2, 4,
                'Date Generated: '.$generatedAt.'   |   Generated By: '.$generatedBy,
                0, 0, 'L');
            $pdf->Cell($W / 2, 4, 'Page '.$pageNo.' of '.$totalPages, 0, 1, 'R');
            $pdf->SetTextColor(0, 0, 0);
        };

        // ── Closure: open a new page ──────────────────────────────────────────
        $newPage = function () use ($pdf, $lm, $tm, $drawFooter, &$pageNo): void {
            $pdf->AddPage('L');
            $pageNo++;
            $drawFooter();
            $pdf->SetXY($lm, $tm);
        };

        // ── Closure: draw page / fund header ─────────────────────────────────
        $drawHeader = function (string $fundLabel, bool $continued = false) use (
            $pdf, $lm, $rm, $W, $agencyName, $from, $to
        ): void {
            $y0 = $pdf->GetY();
            $pdf->SetDrawColor(15, 40, 90);
            $pdf->SetLineWidth(0.8);
            $pdf->Line($lm, $y0, $rm, $y0);
            $pdf->SetLineWidth(0.2);
            $pdf->Ln(2.5);

            $pdf->SetFont('B', 11);
            $pdf->SetTextColor(15, 40, 90);
            $pdf->Cell($W, 6, $agencyName, 0, 1, 'C');

            $pdf->SetFont('B', 9.5);
            $pdf->SetTextColor(0, 0, 0);
            $pdf->Cell($W, 5, 'SUMMARY REPORT ON COLLECTIONS AND DEPOSITS', 0, 1, 'C');

            if ($fundLabel !== '') {
                $pdf->SetFont('B', 9);
                $pdf->SetTextColor(15, 40, 90);
                $pdf->Cell($W, 5, $fundLabel.($continued ? '  (continued)' : ''), 0, 1, 'C');
                $pdf->SetTextColor(0, 0, 0);
            }

            $pdf->SetFont('', 8);
            $pdf->Cell($W, 4,
                'For the Period: '.date('F d, Y', strtotime($from))
                .' — '.date('F d, Y', strtotime($to)),
                0, 1, 'C');

            $pdf->Ln(1);
            $pdf->SetDrawColor(15, 40, 90);
            $pdf->SetLineWidth(0.4);
            $pdf->Line($lm, $pdf->GetY(), $rm, $pdf->GetY());
            $pdf->SetLineWidth(0.2);
            $pdf->SetDrawColor(0, 0, 0);
            $pdf->Ln(3);
        };

        // ── Closure: draw column header row ──────────────────────────────────
        $drawTableHeader = function () use (
            $pdf, $hdrH, $wDate, $wOR, $wCol, $wMode, $wDDate, $wDep, $wBal, $wRem
        ): void {
            $pdf->SetFont('B', 7.5);
            $pdf->SetFillColor(15, 40, 90);
            $pdf->SetTextColor(255, 255, 255);
            $pdf->SetDrawColor(180, 180, 180);
            $pdf->HeaderCell($wDate, $hdrH, "Collection\nDate", 1, 'C', true);
            $pdf->HeaderCell($wOR, $hdrH, 'OR Numbers', 1, 'C', true);
            $pdf->HeaderCell($wCol, $hdrH, "Total\nCollections", 1, 'C', true);
            $pdf->HeaderCell($wMode, $hdrH, "Deposit\nMode", 1, 'C', true);
            $pdf->HeaderCell($wDDate, $hdrH, "Deposit\nDate", 1, 'C', true);
            $pdf->HeaderCell($wDep, $hdrH, "Amount\nDeposited", 1, 'C', true);
            $pdf->HeaderCell($wBal, $hdrH, "Daily Deposit\nVariance", 1, 'C', true);
            $pdf->HeaderCell($wRem, $hdrH, 'Remarks / Status', 1, 'C', true);
            $pdf->Ln($hdrH);
            $pdf->SetTextColor(0, 0, 0);
            $pdf->SetFont('', 7.5);
            $pdf->SetDrawColor(0, 0, 0);
        };

        // ── Closure: draw one logical data block (collection date + deposits) ─
        // A "block" may span several sub-rows when there are multiple deposits.
        // Each sub-row is drawn at its individually-measured height so text
        // never overflows or overlaps the next row.
        $drawBlock = function (
            array $row,
            bool $shade
        ) use (
            $pdf, $lm, $modeAbbr, $measureBlock,
            $wDate, $wOR, $wCol, $wMode, $wDDate, $wDep, $wBal, $wRem, $minRowH
        ): void {
            $depCount = count($row['deposits']);
            $blockInfo = $measureBlock(
                $pdf, $row,
                $wOR, $wMode, $wDDate, $wDep, $wBal, $wRem, $minRowH
            );
            $subHeights = $blockInfo['total'] > 0
                ? $blockInfo['subHeights']
                : [$minRowH];

            $blockH = $blockInfo['total'];
            $statusLabel = DepositVariance::statusLabel(
                (string) $row['status'], (bool) $row['has_deposits']);

            // Fill colour for alternating rows
            if ($shade) {
                $pdf->SetFillColor(237, 243, 251);
            } else {
                $pdf->SetFillColor(255, 255, 255);
            }

            $x0 = $lm;
            $y0 = $pdf->GetY();

            // ── Span cells (Collection Date, OR Numbers, Total Collections,
            //    Running Balance, Remarks) span the entire block height ──────
            $spanH = $blockH;

            // Collection Date — centred, spans block
            $pdf->SetXY($x0, $y0);
            $pdf->WrapCell($wDate, $spanH,
                date('m/d/Y', strtotime($row['collection_date'])),
                true, 'C', $shade);

            // OR Numbers — may wrap, spans block
            $pdf->SetXY($x0 + $wDate, $y0);
            $pdf->WrapCell($wOR, $spanH, $row['or_range_display'], true, 'L', $shade);

            // Total Collections — right-aligned, spans block
            $pdf->SetXY($x0 + $wDate + $wOR, $y0);
            $pdf->WrapCell($wCol, $spanH,
                number_format($row['total_collections'], 2),
                true, 'R', $shade);

            // Daily Deposit Variance — this collection date only, never cumulative
            $xBal = $x0 + $wDate + $wOR + $wCol + $wMode + $wDDate + $wDep;
            $pdf->SetXY($xBal, $y0);
            $pdf->WrapCell($wBal, $spanH,
                DepositVariance::signed((float) $row['daily_variance']),
                true, 'R', $shade);

            // Remarks — spans block
            $xRem = $xBal + $wBal;
            $pdf->SetXY($xRem, $y0);
            $pdf->WrapCell($wRem, $spanH, $statusLabel, true, 'C', $shade);

            // ── Per-deposit sub-rows (Mode, Deposit Date, Deposit Amount) ───
            $xDep = $x0 + $wDate + $wOR + $wCol;
            $ySub = $y0;
            for ($i = 0; $i < max(1, $depCount); $i++) {
                $dep = $row['deposits'][$i] ?? null;
                $subH_i = $subHeights[$i] ?? $minRowH;
                $modeTxt = $dep ? $modeAbbr($dep['mode_label']) : '—';
                $ddTxt = $dep ? date('m/d/Y', strtotime($dep['deposit_date'])) : '';
                $daTxt = $dep ? number_format((float) $dep['amount'], 2) : '';

                $pdf->SetXY($xDep, $ySub);
                $pdf->WrapCell($wMode, $subH_i, $modeTxt, true, 'C', $shade);
                $pdf->SetXY($xDep + $wMode, $ySub);
                $pdf->WrapCell($wDDate, $subH_i, $ddTxt, true, 'C', $shade);
                $pdf->SetXY($xDep + $wMode + $wDDate, $ySub);
                $pdf->WrapCell($wDep, $subH_i, $daTxt, true, 'R', $shade);

                $ySub += $subH_i;
            }

            // Advance Y to end of block
            $pdf->SetXY($lm, $y0 + $blockH);
        };

        // ── Closure: per-fund financial summary ───────────────────────────────
        $drawFundSummary = function (array $sub, string $fundDesc) use (
            $pdf, $W, $subH, $summaryNote
        ): void {
            $pdf->Ln(3);
            $lbl = $W - 65;
            $val = 65;

            $pdf->SetFont('B', 8.5);
            $pdf->SetFillColor(220, 230, 245);
            $pdf->WrapCell($lbl, $subH,
                'Total Collections — '.strtoupper($fundDesc), true, 'R', true);
            $pdf->WrapCell($val, $subH,
                number_format($sub['total_collections'], 2), true, 'R', true);
            $pdf->Ln($subH);

            $pdf->SetFillColor(220, 230, 245);
            $pdf->WrapCell($lbl, $subH,
                'Total Deposits — '.strtoupper($fundDesc), true, 'R', true);
            $pdf->WrapCell($val, $subH,
                number_format($sub['total_deposits'], 2), true, 'R', true);
            $pdf->Ln($subH);

            // Overall = total deposits − total collections: the same subtraction
            // as the daily column, so the daily values sum to this figure.
            $variance = (float) $sub['overall_variance'];
            $pdf->SetFont('B', 9);
            $pdf->SetFillColor(160, 188, 228);
            $pdf->WrapCell($lbl, $subH + 2,
                'Overall Deposit Variance — '.strtoupper($fundDesc), true, 'R', true);
            $pdf->WrapCell($val, $subH + 2,
                DepositVariance::signed($variance), true, 'R', true);
            $pdf->Ln($subH + 2);

            // The note is a full-width row of this same table. Cell() draws one
            // unbroken line and would run past the right border; WrapCell wraps
            // inside the width it is given, and cellHeight() measures how tall
            // that wrapped text will be, so the row grows instead of clipping.
            $pdf->SetFont('I', 7);
            $pdf->SetTextColor(90, 90, 90);
            $pdf->SetFillColor(242, 246, 252);
            $noteH = $pdf->cellHeight($summaryNote, $W, 6);
            $pdf->WrapCell($W, $noteH, $summaryNote, true, 'L', true);
            $pdf->Ln($noteH);
            $pdf->SetTextColor(0, 0, 0);

            $pdf->SetFillColor(255, 255, 255);
            $pdf->Ln(1);
        };

        // ── Closure: REMARKS block ────────────────────────────────────────────
        // Explains, in plain language, each collection date whose deposit did not
        // match its collections. Sits between the fund summary and the signatures,
        // flows onto further pages when long, and never invents a reason: an
        // explanation appears only when a user recorded one against the deposit.
        $drawRemarks = function (array $fund, string $fundLabel) use (
            $pdf, $W, $bodyBottom, $newPage, $drawHeader
        ): void {
            // ASCII currency and dash: this report uses the built-in WinAnsi font,
            // where the peso sign would render as "?".
            $rem = DepositVariance::remarks($fund['rows'], 'PHP ', '-');
            $items = [];
            foreach ($rem['lines'] as $i => $line) {
                $items[] = ($i + 1).'. '.$line;
            }
            $items[] = $rem['note'];

            $band = function (bool $continued) use ($pdf, $W): void {
                $pdf->SetFont('B', 8);
                $pdf->SetFillColor(220, 230, 245);
                $pdf->WrapCell($W, 6, 'REMARKS'.($continued ? ' (continued)' : ''), true, 'L', true);
                $pdf->Ln(6);
                $pdf->SetFont('', 7.5);
                $pdf->SetFillColor(255, 255, 255);
            };

            $pdf->Ln(2);
            $pdf->SetFont('', 7.5);

            // Keep the heading with at least its first line.
            if ($pdf->GetY() + 6 + $pdf->cellHeight($items[0], $W - 4, 5) > $bodyBottom) {
                $newPage();
                $drawHeader($fundLabel, true);
            }
            $band(false);

            foreach ($items as $text) {
                $h = $pdf->cellHeight($text, $W - 4, 5);
                if ($pdf->GetY() + $h > $bodyBottom) {
                    $newPage();
                    $drawHeader($fundLabel, true);
                    $band(true);
                }
                $pdf->WrapCell($W, $h, $text, true, 'L', false);
                $pdf->Ln($h);
            }

            // Guard: the daily column must add up to the overall figure. If it ever
            // does not, the report says so rather than printing two totals that
            // quietly disagree.
            if (! ($fund['reconciliation']['passed'] ?? true)) {
                $pdf->SetFont('B', 7.5);
                $msg = 'NOTE: The daily deposit variances do not sum to the overall deposit '
                     .'variance (difference '
                     .number_format((float) $fund['reconciliation']['difference'], 2)
                     .'). Please report this to the system administrator.';
                $h = $pdf->cellHeight($msg, $W - 4, 5);
                if ($pdf->GetY() + $h > $bodyBottom) {
                    $newPage();
                    $drawHeader($fundLabel, true);
                    $band(true);
                }
                $pdf->WrapCell($W, $h, $msg, true, 'L', false);
                $pdf->Ln($h);
                $pdf->SetFont('', 7.5);
            }
            $pdf->Ln(1);
        };

        // ── Closure: signature block ──────────────────────────────────────────
        $drawSignatures = function () use (
            $pdf, $W, $lm, $preparedName, $preparedDesig, $approvedName, $approvedDesig
        ): void {
            $pdf->Ln(8);
            $half = $W / 2;
            $lineW = $half - 24;

            $pdf->SetFont('', 8);
            $pdf->Cell($half, 5, 'Prepared by:', 0, 0, 'L');
            $pdf->Cell($half, 5, 'Reviewed and Approved by:', 0, 1, 'L');

            $pdf->Ln(10);
            $y = $pdf->GetY();
            $pdf->SetDrawColor(60, 60, 60);
            $pdf->SetLineWidth(0.3);
            $pdf->Line($lm + 10, $y, $lm + 10 + $lineW, $y);
            $pdf->Line($lm + $half + 10, $y, $lm + $half + 10 + $lineW, $y);

            $pdf->Ln(1.5);
            $pdf->SetFont('B', 9);
            $pdf->Cell($half, 5,
                strtoupper($preparedName ?: '____________________________'), 0, 0, 'C');
            $pdf->Cell($half, 5,
                strtoupper($approvedName ?: '____________________________'), 0, 1, 'C');

            $pdf->SetFont('I', 8);
            $pdf->Cell($half, 4.5, $preparedDesig ?: 'Prepared By', 0, 0, 'C');
            $pdf->Cell($half, 4.5, $approvedDesig ?: 'Approving Officer', 0, 1, 'C');

            $pdf->SetDrawColor(0, 0, 0);
            $pdf->SetLineWidth(0.2);
        };

        // ════════════════════════════════════════════════════════════════════
        // INDEX PAGE
        // ════════════════════════════════════════════════════════════════════
        if ($fundCount > 1) {
            $newPage();
            $drawHeader('INDEX OF FUNDS');

            $pdf->SetFont('', 8.5);
            $pdf->Cell($W, 5,
                'This report covers '.$fundCount
                .' fund(s). Each fund is presented on its own page.',
                0, 1, 'L');
            $pdf->Ln(2);

            $iW = [$W - 120, 40, 40, 40];
            $iH = 6.5;

            $pdf->SetFont('B', 8.5);
            $pdf->SetFillColor(15, 40, 90);
            $pdf->SetTextColor(255, 255, 255);
            $pdf->Cell($iW[0], $iH, 'Fund', 1, 0, 'L', true);
            $pdf->Cell($iW[1], $iH, 'Total Collections', 1, 0, 'R', true);
            $pdf->Cell($iW[2], $iH, 'Total Deposits', 1, 0, 'R', true);
            $pdf->Cell($iW[3], $iH, 'Overall Deposit Variance', 1, 1, 'R', true);
            $pdf->SetTextColor(0, 0, 0);

            $alt = false;
            foreach ($byFund as $fund) {
                $pdf->SetFont('', 8.5);
                if ($alt) {
                    $pdf->SetFillColor(237, 243, 251);
                }
                $sub = $fund['subtotals'];
                $fundName = $fund['fund_no'].' — '.strtoupper(trim($fund['fund_desc']));
                $balance = (float) $sub['overall_variance'];
                $pdf->Cell($iW[0], $iH, $fundName, 1, 0, 'L', $alt);
                $pdf->Cell($iW[1], $iH, number_format($sub['total_collections'], 2), 1, 0, 'R', $alt);
                $pdf->Cell($iW[2], $iH, number_format($sub['total_deposits'], 2), 1, 0, 'R', $alt);
                $pdf->Cell($iW[3], $iH, DepositVariance::signed($balance), 1, 1, 'R', $alt);
                $alt = ! $alt;
            }

            $grandBalance = (float) $totals['overall_variance'];
            $pdf->SetFont('B', 9);
            $pdf->SetFillColor(15, 40, 90);
            $pdf->SetTextColor(255, 255, 255);
            $pdf->Cell($iW[0], $iH + 1, 'GRAND TOTAL — ALL FUNDS', 1, 0, 'L', true);
            $pdf->Cell($iW[1], $iH + 1, number_format($totals['total_collections'], 2), 1, 0, 'R', true);
            $pdf->Cell($iW[2], $iH + 1, number_format($totals['total_deposits'], 2), 1, 0, 'R', true);
            $pdf->Cell($iW[3], $iH + 1, DepositVariance::signed($grandBalance), 1, 1, 'R', true);
            $pdf->SetTextColor(0, 0, 0);
            $pdf->SetFillColor(255, 255, 255);

            $pdf->Ln(3);
            $pdf->SetFont('I', 7.5);
            $pdf->SetTextColor(90, 90, 90);
            $indexNote = 'Overall Deposit Variance = Total Deposits - Total Collections.   '
                .'Positive = over-deposit, negative = under-deposit/shortage, zero = balanced.';
            $indexNoteH = $pdf->cellHeight($indexNote, $W, 5);
            $pdf->WrapCell($W, $indexNoteH, $indexNote, false, 'L', false);
            $pdf->Ln($indexNoteH);
            $pdf->SetTextColor(0, 0, 0);
        }

        // ════════════════════════════════════════════════════════════════════
        // NO-DATA PAGE
        // ════════════════════════════════════════════════════════════════════
        if ($fundCount === 0) {
            $newPage();
            $drawHeader('');
            $pdf->Ln(10);
            $pdf->SetFont('I', 9);
            $pdf->SetTextColor(120, 120, 120);
            $pdf->Cell($W, 10, 'No collections or deposits found for the selected period.',
                0, 1, 'C');
            $pdf->SetTextColor(0, 0, 0);
        }

        // ════════════════════════════════════════════════════════════════════
        // PER-FUND PAGES
        // ════════════════════════════════════════════════════════════════════
        foreach ($byFund as $fund) {
            $fundLabel = $fund['fund_no'].' — '.strtoupper(trim($fund['fund_desc']));

            $newPage();
            $drawHeader($fundLabel, false);
            $drawTableHeader();

            $pdf->SetFont('', 7.5);
            $alt = false;

            foreach ($fund['rows'] as $row) {
                // Measure the block height *before* deciding on page breaks
                $blockInfo = $measureBlock(
                    $pdf, $row,
                    $wOR, $wMode, $wDDate, $wDep, $wBal, $wRem, $minRowH
                );
                $blockH = $blockInfo['total'];

                // Page break — keep the whole block together
                if ($pdf->GetY() + $blockH > $bodyBottom) {
                    $newPage();
                    $drawHeader($fundLabel, true);
                    $drawTableHeader();
                    $pdf->SetFont('', 7.5);
                    $alt = false;
                }

                $drawBlock($row, $alt);
                $alt = ! $alt;
            }

            // Empty fund notice
            if (empty($fund['rows'])) {
                $pdf->SetFont('I', 8);
                $pdf->SetTextColor(130, 130, 130);
                $pdf->WrapCell($W, 8,
                    'No collections recorded for this fund in the selected period.',
                    true, 'C', false);
                $pdf->Ln(8);
                $pdf->SetTextColor(0, 0, 0);
            }

            // Financial summary block - keep it together (measured, not assumed)
            if ($pdf->GetY() + $summaryH > $bodyBottom) {
                $newPage();
                $drawHeader($fundLabel, true);
            }

            $drawFundSummary($fund['subtotals'], $fund['fund_desc']);
            $drawRemarks($fund, $fundLabel);

            // Signatures must never be split from their labels (~34 mm)
            if ($pdf->GetY() + 34 > $bodyBottom) {
                $newPage();
                $drawHeader($fundLabel, true);
            }
            $drawSignatures();
        }

        $pdf->SetTitle('Summary of Collections and Deposits');

        return $pdf->toString();
    }
}
