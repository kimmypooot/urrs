<?php

namespace App\Support;

/** The Report of Collection as a landscape A4 PDF. The layout is the previous system's, coordinate for coordinate. */
final class CollectionPdf
{
    /** Bold size of the column headings. */
    public const HEADER_FONT_SIZE = 7.5;

    /**
     * Height of the column-heading row. The fund headings are fund names from
     * the database: a long one wraps onto more lines, and the row grows to
     * hold them instead of letting the text run into the next column. The
     * controller calls this too, so the rows it puts on each page leave room
     * for the taller row.
     */
    public static function headerRowHeight(array $funds, float $wFund, float $minH): float
    {
        $pdf = new SimplePdf;
        $pdf->SetFont('B', self::HEADER_FONT_SIZE);
        $hh = $minH;
        foreach ($funds as $f) {
            $hh = max($hh, $pdf->headerHeight($f['fund_desc'], $wFund, $minH));
        }

        return $hh;
    }

    /** Page geometry from the funds (columns) and rows: widths in mm, and the rows each page carries. */
    private static function layout(array $funds, array $rows): array
    {
        $lm = 12.7;
        $tm = 25.4;
        $W = 271.6;   // 0.5in sides, 1in top
        $wDate = 22;
        $wOrno = 20;
        $wTotal = 22;
        $wCode = 16;
        $wFund = $funds ? 24 : 30;
        $wPayee = $W - ($wDate + $wOrno + $wTotal + $wCode) - $wFund * count($funds);
        $h = 4.5;
        $hh = self::headerRowHeight($funds, $wFund, 9);
        $perPage = 28 - (int) ceil(($hh - 9) / $h);

        return [$W, $lm, $tm, $lm + $W, $h, $hh, $wDate, $wOrno, $wTotal, $wCode, $wFund, $wPayee, array_chunk($rows, $perPage)];
    }

    /**
     * @param  array  $d  Render context supplied by ReportController.
     */
    public function render(array $d): string
    {
        extract($d, EXTR_SKIP);

        [$W, $lm, $tm, $rm, $h, $hh, $wDate, $wOrno, $wTotal, $wCode, $wFund, $wPayee, $pages] = self::layout($funds, $rows);
        $numPages = count($pages);

        $pdf = new SimplePdf;
        $pdf->SetMargins($lm, $tm, $lm);
        $pdf->SetFont('', 8);

        foreach ($pages as $pageIdx => $pageRows) {
            $pageNum = $pageIdx + 1;
            $isLastPage = ($pageNum === $numPages);

            $pdf->AddPage('L');  // landscape

            // ── Page header ────────────────────────────────────────────────
            $pdf->SetFont('I', 8);
            $pdf->Cell($W, 4, 'REPUBLIC OF THE PHILIPPINES', 0, 1, 'C');
            $pdf->SetFont('B', 12);
            // Official report title (independent of the sidebar label). Rendered
            // in caps to match the all-caps header convention; see config/reports.php.
            $pdf->Cell($W, 6, 'REPORT OF COLLECTION', 0, 1, 'C');
            $pdf->SetFont('', 8);
            $pdf->Cell($W, 4.5, 'From '.date('F d, Y (l)', strtotime($from)).' to '.date('F d, Y (l)', strtotime($to)), 0, 1, 'C');
            $pdf->FitFont('', 8, $W, 'Agency : '.$agencyName);
            $pdf->Cell($W, 4, 'Agency : '.$agencyName, 0, 1, 'C');
            $pdf->SetFont('B', 8);
            $pdf->Cell($W, 4, 'Page '.$pageNum.' of '.$numPages, 0, 1, 'R');
            $pdf->Ln(1);

            // ── Table header ───────────────────────────────────────────────
            $pdf->SetFont('B', self::HEADER_FONT_SIZE);
            $pdf->SetFillColor(220, 220, 220);
            $pdf->SetDrawColor(80, 80, 80);
            $pdf->HeaderCell($wDate, $hh, 'OR
Date', 1, 'C', true);
            $pdf->HeaderCell($wOrno, $hh, 'OR
Number', 1, 'C', true);
            $pdf->HeaderCell($wPayee, $hh, 'Payee', 1, 'C', true);
            $pdf->HeaderCell($wTotal, $hh, 'Total
Amount', 1, 'C', true);
            $pdf->HeaderCell($wCode, $hh, 'Account
Code', 1, 'C', true);
            foreach ($funds as $f) {
                $pdf->HeaderCell($wFund, $hh, $f['fund_desc'], 1, 'C', true);
            }
            $pdf->Ln($hh);

            // ── Table rows ─────────────────────────────────────────────────
            $pdf->SetFont('', 7.5);
            $pdf->SetFillColor(248, 248, 248);
            $pdf->SetDrawColor(160, 160, 160);
            $pageTotals = [];
            foreach ($funds as $f) {
                $pageTotals[$f['fund_no']] = 0;
            }

            foreach ($pageRows as $row) {
                $rh = max($h,
                    $pdf->cellHeight($row['date'], $wDate, $h),
                    $pdf->cellHeight($row['payor'], $wPayee, $h)
                );
                $pdf->WrapCell($wDate, $rh, $row['date'], true, 'L');
                $pdf->WrapCell($wOrno, $rh, $row['or_no'], true, 'L');
                $pdf->WrapCell($wPayee, $rh, $row['payor'], true, 'L');
                $pdf->WrapCell($wTotal, $rh,
                    $row['total'] !== null ? number_format($row['total'], 2) : '',
                    true, 'R');
                $pdf->WrapCell($wCode, $rh, $row['code'], true, 'C');
                foreach ($funds as $f) {
                    $amt = ($row['fund_no'] === $f['fund_no'] && $row['amount'] > 0)
                        ? number_format($row['amount'], 2) : '';
                    $pdf->WrapCell($wFund, $rh, $amt, true, 'R');
                    if ($row['fund_no'] === $f['fund_no']) {
                        $pageTotals[$f['fund_no']] += $row['amount'];
                    }
                }
                $pdf->Ln($rh);
            }

            // Page subtotal
            $pdf->SetFont('BI', 7.5);
            $pdf->SetFillColor(235, 235, 235);
            $colW = $wDate + $wOrno + $wPayee + $wTotal;
            $pdf->WrapCell($colW, $h, 'Total for this page', true, 'R', true);
            $pdf->WrapCell($wCode, $h, '', true, 'L', true);
            foreach ($funds as $f) {
                $pdf->WrapCell($wFund, $h,
                    $pageTotals[$f['fund_no']] > 0 ? number_format($pageTotals[$f['fund_no']], 2) : '',
                    true, 'R', true);
            }
            $pdf->Ln($h);

            // Grand total + certification on last page
            if ($isLastPage) {
                $pdf->SetFillColor(210, 215, 230);
                $pdf->SetFont('B', 7.5);
                $pdf->WrapCell($colW, $h, 'Grand Total', true, 'R', true);
                $pdf->WrapCell($wCode, $h, '', true, 'L', true);
                foreach ($funds as $f) {
                    $pdf->WrapCell($wFund, $h,
                        ($grandByFund[$f['fund_no']] ?? 0) > 0
                            ? number_format($grandByFund[$f['fund_no']], 2) : '',
                        true, 'R', true);
                }
                $pdf->Ln($h + 4);

                // ── Certification block ───────────────────────────────────
                // Coordinates measured directly from sample PDF
                // Page: 297x210mm landscape, lm=12.7, rm=284.3, W=271.6mm
                $lineH = 4.5;
                $certX = 81.37;  // block left (continuation lines)
                $indX = 94.41;  // first-line indent (certX + 13.04mm)
                $certW = 284.3 - $certX;   // 202.93mm
                $indW = 284.3 - $indX;    // 189.89mm

                // ── OR numbers certified ──────────────────────────────────
                // The OR numbers actually on this report, as runs of
                // consecutive numbers (OrNumberRanges), never the period's
                // lowest-to-highest number. One run prints exactly as before;
                // several runs wrap over as many lines as they need.
                $pdf->SetFont('', 8);
                $orLines = OrNumberRanges::wrap(
                    OrNumberRanges::clauseWords($orRanges['ranges']),
                    $certW,
                    fn (string $s): float => $pdf->getStringWidth($s)
                );

                // ── Overflow detection ─────────────────────────────────────
                // Total cert+sig block height = 66.15mm with one line of OR
                // numbers; each further line adds a line height.
                // Footer line at y=196mm, so block must start before y=129.85mm
                $certBlockH = 66.15 + max(0, count($orLines) - 1) * $lineH;  // mm — full cert+sig block
                $footerY = 196.0;  // footer line Y position
                $certStartMax = $footerY - $certBlockH;  // 129.85mm
                $certMinY = 79.48;  // minimum Y from sample (don't start too high)

                // Decide where to place cert block
                $neededY = max($pdf->GetY() + 8.08, $certMinY);

                if ($neededY + $certBlockH > $footerY) {
                    // Not enough space — move entire block to a new page
                    $pdf->AddPage('L');
                    $neededY = $tm + 10.0;  // top of new page with small margin
                }
                $pdf->SetY($neededY);

                // ── CERTIFICATION title — centered ────────────────────────
                $pdf->SetFont('B', 9);
                $pdf->SetX($lm);
                $pdf->Cell($W, $lineH, 'C E R T I F I C A T I O N', 0, 1, 'C');

                // ── Paragraph 1 ──────────────────────────────────────────
                $pdf->SetFont('', 8);

                if ($orLines === []) {
                    // No OR number on the report: say so; never print a range.
                    $pdf->SetX($indX);
                    $pdf->Cell($indW, $lineH,
                        'I certify on my official oath that no Official Receipt was issued by me during the period',
                        0, 1, 'L');
                    $pdf->SetX($certX);
                    $pdf->Cell($certW, $lineH, 'covered by this report.', 0, 1, 'L');
                } else {
                    // Line 1 — indented first line (x=94.41mm)
                    $pdf->SetX($indX);
                    $pdf->Cell($indW, $lineH,
                        'I certify on my official oath that the above is a true statement of all collections received by me for',
                        0, 1, 'L');

                    // Line 2 onwards — flush at certX (x=81.37mm): the OR
                    // numbers, then "THEREOF." on a line of its own. A list
                    // longer than the page continues on the next one, and the
                    // signatures never stand alone: the last lines of the list
                    // (at most 3 with THEREOF.) go with paragraph 2 and the
                    // signatures (4.5 + 43.65mm) when they do not all fit here.
                    $paraLines = array_merge($orLines, ['THEREOF.']);
                    foreach ($paraLines as $k => $orLine) {
                        $left = count($paraLines) - $k;
                        if ($pdf->GetY() + $lineH > $footerY + 0.01
                            || ($left <= 3 && $pdf->GetY() + $left * $lineH + 4.5 + 43.65 > $footerY + 0.01)) {
                            $pdf->AddPage('L');
                            $pdf->SetY($tm + 10.0);
                        }
                        $pdf->SetX($certX);
                        $pdf->Cell($certW, $lineH, $orLine, 0, 1, 'L');
                    }
                }

                // Gap para1 → para2: 4.5mm (matches sample y=102.40-93.40=9mm total, 2×lineH already done)
                $pdf->Ln(4.5);

                // Paragraph 2 and the signatures (43.65mm) stay together, on a
                // new page if a very long list of OR numbers left too little room.
                if ($pdf->GetY() + 43.65 > $footerY + 0.01) {
                    $pdf->AddPage('L');
                    $pdf->SetY($tm + 10.0);
                }

                // ── Paragraph 2 ──────────────────────────────────────────
                // Line 1 — indented
                $pdf->SetX($indX);
                $pdf->Cell($indW, $lineH,
                    'I also certify that I have not received money from whatever source without having issued the',
                    0, 1, 'L');

                // Line 2 — flush
                $pdf->SetX($certX);
                $pdf->Cell($certW, $lineH,
                    'necessary Official Receipts in acknowledgement thereof.',
                    0, 1, 'L');

                // Gap cert → Sig1: 8.99mm
                $pdf->Ln(8.99);

                // ── Signatories — shifted 15mm left from cert block ──────
                // sigX = certX - 15mm = 81.37 - 15 = 66.37mm
                // Each half = certW/2 = 101.465mm
                // Sig1 (Prepared By) → right half, centered, shifted extra 10mm left
                // Sig2 (Approved By) → left half, centered
                $sigX = $certX - 15.0;   // 66.37mm (base for Sig2)
                $sig1X = $sigX - 35.0;   // 31.37mm (shifted 35mm total from sigX)
                $wHalf = $certW / 2;       // 101.465mm

                // Sig1 — right half, centered (shifted 10mm left)
                $pdf->SetFont('B', 8.5);
                $pdf->SetX($sig1X);
                $pdf->Cell($wHalf, $lineH, '', 0, 0);
                $pdf->Cell($wHalf, $lineH, $preparedName, 0, 1, 'C');

                $pdf->SetFont('', 8);
                $pdf->SetX($sig1X);
                $pdf->Cell($wHalf, $lineH, '', 0, 0);
                [$preparedPost, $preparedTitle] = SimplePdf::splitDesignation($preparedDesig);
                $pdf->Cell($wHalf, $preparedTitle ? $pdf->TightLine() : $lineH, $preparedPost, 0, 1, 'C');
                if ($preparedTitle) {
                    $pdf->SetX($sig1X);
                    $pdf->Cell($wHalf, $pdf->TightLine(), '', 0, 0);
                    $pdf->Cell($wHalf, $pdf->TightLine(), $preparedTitle, 0, 1, 'C');
                }

                // Gap Sig1 → Sig2: 7.66mm
                $pdf->Ln(7.66);

                // Sig2 — left half, centered
                $pdf->SetFont('B', 8.5);
                $pdf->SetX($sigX);
                $pdf->Cell($wHalf, $lineH, $approvedName, 0, 0, 'C');
                $pdf->Cell($wHalf, $lineH, '', 0, 1);

                $pdf->SetFont('', 8);
                $pdf->SetX($sigX);
                [$approvedPost, $approvedTitle] = SimplePdf::splitDesignation($approvedDesig);
                $tight = $approvedTitle ? $pdf->TightLine() : $lineH;
                $pdf->Cell($wHalf, $tight, $approvedPost, 0, 0, 'C');
                $pdf->Cell($wHalf, $tight, '', 0, 1);
                if ($approvedTitle) {
                    $pdf->SetX($sigX);
                    $pdf->Cell($wHalf, $tight, $approvedTitle, 0, 0, 'C');
                    $pdf->Cell($wHalf, $tight, '', 0, 1);
                }
            }

            // Footer
            $pdf->SetY(-14);
            $pdf->SetDrawColor(190, 190, 190);
            $pdf->SetLineWidth(0.2);
            $pdf->Line($lm, $pdf->GetY(), $rm, $pdf->GetY());
            $pdf->Ln(1.5);
            $pdf->SetFont('', 6.5);
            $pdf->SetDrawColor(0, 0, 0);
            $pdf->Cell($W, 4, 'Generated by: '.$generatedBy.'   |   Date & Time: '.$generatedAt, 0, 1, 'R');
        }

        $pdf->SetTitle('Report of Collection');

        return $pdf->toString();
    }
}
