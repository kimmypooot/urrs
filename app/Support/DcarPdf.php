<?php

namespace App\Support;

use App\Services\Reports\Dcar;

/** The DCAR as an A4 portrait PDF. The layout is the previous system's, coordinate for coordinate. */
final class DcarPdf
{
    /**
     * @param  array  $d  Render context supplied by ReportController.
     */
    public function render(array $d): string
    {
        extract($d, EXTR_SKIP);

        $pdf = new SimplePdf;
        $pdf->SetMargins($lm, $tm, $lm);

        // ── TrueType font for full Unicode support (fixes ₱ → ? in WinAnsi PDFs) ──
        // DejaVu Sans is bundled at public/fonts/ and contains the peso sign
        // (U+20B1, GID 2953) and all characters used in this report.
        $fontDir = resource_path('fonts');
        $fontR = $fontDir.'/DejaVuSans.ttf';
        $fontB = $fontDir.'/DejaVuSans-Bold.ttf';
        if (is_file($fontR)) {
            $pdf->setTTFont($fontR, is_file($fontB) ? $fontB : $fontR);
        }

        $pdf->AddPage('P');

        $drawHeader = function () use ($pdf, $W, $agencyName, $date) {
            $pdf->SetFont('I', 8);
            $pdf->Cell($W, 4, 'REPUBLIC OF THE PHILIPPINES', 0, 1, 'C');
            $pdf->SetFont('B', 13);
            $pdf->Cell($W, 6.5, 'DAILY COLLECTION ACCOUNTABILITY REPORT (DCAR)', 0, 1, 'C');
            $pdf->SetFont('', 9);
            $pdf->Cell($W, 4.5, 'Collection Date: '.date('F d, Y (l)', strtotime($date)), 0, 1, 'C');
            $pdf->FitFont('', 9, $W, 'Agency : '.$agencyName);
            $pdf->Cell($W, 4, 'Agency : '.$agencyName, 0, 1, 'C');
            $pdf->Ln(1.5);
        };
        // Manual page-break: SimplePdf has no auto-break. Start a fresh page +
        // re-draw the header when the next block would overrun the bottom margin.
        $ensure = function (float $needed) use ($pdf, $drawHeader) {
            if ($pdf->GetY() + $needed > ($pdf->pageH - 22)) {
                $pdf->AddPage('P');
                $drawHeader();
            }
        };

        $drawHeader();

        $statusColours = [
            'BALANCED' => [[25, 135, 84],  [233, 247, 239]],
            'OVER' => [[180, 120, 10], [255, 248, 230]],
            'SHORT' => [[176, 42, 42],  [253, 235, 235]],
        ];

        // ══ OVERALL ACCOUNTABILITY STATUS — prominent band at the very top ══════
        [$ofg, $obg] = $statusColours[$rep['grand_status']] ?? $statusColours['BALANCED'];
        $pdf->SetFillColor($obg[0], $obg[1], $obg[2]);
        $pdf->SetDrawColor($ofg[0], $ofg[1], $ofg[2]);
        $pdf->SetTextColor($ofg[0], $ofg[1], $ofg[2]);
        $pdf->SetLineWidth(0.5);
        $pdf->SetFont('B', 9);
        $pdf->Cell($W, 5, 'OVERALL ACCOUNTABILITY STATUS', 'LTR', 1, 'C', true);
        $pdf->SetFont('B', 18);
        $diffTxt = $rep['grand_variance'] == 0.0 ? ''
                 : '   ('.($rep['grand_variance'] > 0 ? '+' : '-').'₱'
                   .number_format(abs($rep['grand_variance']), 2).')';
        $pdf->Cell($W, 11, $rep['grand_status'].$diffTxt, 'LR', 1, 'C', true);
        $pdf->SetFont('', 8);
        $pdf->Cell($W / 3, 5, 'Recorded: ₱'.number_format($rep['grand_recorded'], 2), 'LB', 0, 'C', true);
        $pdf->Cell($W / 3, 5, 'Counted: ₱'.number_format($rep['grand_counted'], 2), 'B', 0, 'C', true);
        $pdf->Cell($W - 2 * ($W / 3), 5, 'Difference: ₱'.number_format(abs($rep['grand_variance']), 2), 'BR', 1, 'C', true);
        $pdf->SetLineWidth(0.2);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->Ln(4);

        if (empty($funds)) {
            $pdf->SetFont('', 10);
            $pdf->Cell($W, 8, 'No collections were recorded for this date.', 1, 1, 'C');
        }

        // ══ Per-fund blocks ════════════════════════════════════════════════════
        foreach ($funds as $i => $f) {
            $ensure(70);   // keep a fund's header + summary together where possible

            // Fund title bar with its status badge
            [$ffg, $fbg] = $statusColours[$f['status']] ?? $statusColours['BALANCED'];
            $pdf->SetFont('B', 11);
            $pdf->SetFillColor(40, 55, 110);
            $pdf->SetTextColor(255, 255, 255);
            $label = 'FUND '.$f['fund_no'].' — '.strtoupper($f['fund_desc'] ?: 'FUND');
            $pdf->Cell($W * 0.62, 7, $label, 0, 0, 'L', true);
            $pdf->SetFillColor($fbg[0], $fbg[1], $fbg[2]);
            $pdf->SetTextColor($ffg[0], $ffg[1], $ffg[2]);
            $badge = $f['status'];
            if ($f['variance'] != 0.0) {
                $badge .= ' ('.($f['variance'] > 0 ? '+' : '-').'₱'.number_format(abs($f['variance']), 2).')';
            }
            $pdf->Cell($W - $W * 0.62, 7, $badge, 0, 1, 'C', true);
            $pdf->SetTextColor(0, 0, 0);
            $pdf->Ln(1);

            // Accountability (Sections 1 & 2 condensed) + reconciliation figures
            $this->dcarPdfKv($pdf, $col1, $col2, $h, 'OR Number From / To',
                ($f['sys_or_from'] ?: '—').'   to   '.($f['sys_or_to'] ?: '—'));
            $this->dcarPdfKv($pdf, $col1, $col2, $h, 'Total ORs Issued', number_format($f['sys_or_count']));
            $this->dcarPdfKv($pdf, $col1, $col2, $h, 'System Collections Recorded',
                '₱ '.number_format($f['sys_recorded'], 2), true);

            // Cash denomination breakdown
            $ensure(20 + 9 * $h);
            $this->dcarPdfSectionTitle($pdf, $W, 'CASH DENOMINATION BREAKDOWN');
            $wDen = 70;
            $wQty = 45;
            $wAmt = $W - $wDen - $wQty;
            $pdf->SetFont('B', 9);
            $pdf->SetFillColor(220, 220, 220);
            $pdf->SetDrawColor(80, 80, 80);
            $pdf->Cell($wDen, $h, 'Denomination', 1, 0, 'C', true);
            $pdf->Cell($wQty, $h, 'Quantity', 1, 0, 'C', true);
            $pdf->Cell($wAmt, $h, 'Amount', 1, 1, 'C', true);
            $pdf->SetFont('', 9);
            $pdf->SetFillColor(255, 255, 255);
            $pdf->SetDrawColor(160, 160, 160);
            foreach (Dcar::DENOMS as $col => $value) {
                $q = (int) $f[$col];
                $pdf->Cell($wDen, $h, number_format($value, 2), 1, 0, 'L');
                $pdf->Cell($wQty, $h, number_format($q), 1, 0, 'C');
                $pdf->Cell($wAmt, $h, number_format($q * $value, 2), 1, 1, 'R');
            }
            $pdf->SetFont('B', 9);
            $pdf->SetFillColor(235, 235, 235);
            $pdf->Cell($wDen + $wQty, $h, 'Total Cash on Hand', 1, 0, 'R', true);
            $pdf->Cell($wAmt, $h, '₱ '.number_format($f['total_cash'], 2), 1, 1, 'R', true);
            $pdf->Ln(2);

            // Non-cash
            $ensure(20 + 4 * $h);
            $this->dcarPdfSectionTitle($pdf, $W, 'NON-CASH COLLECTIONS');
            $wType = 80;
            $wCnt = 45;
            $wNcAmt = $W - $wType - $wCnt;
            $pdf->SetFont('B', 9);
            $pdf->SetFillColor(220, 220, 220);
            $pdf->SetDrawColor(80, 80, 80);
            $pdf->Cell($wType, $h, 'Type', 1, 0, 'C', true);
            $pdf->Cell($wCnt, $h, 'Count', 1, 0, 'C', true);
            $pdf->Cell($wNcAmt, $h, 'Amount', 1, 1, 'C', true);
            $pdf->SetFont('', 9);
            $pdf->SetFillColor(255, 255, 255);
            $pdf->SetDrawColor(160, 160, 160);
            $nc = [
                ['Checks', $f['check_count'], $f['check_amount']],
                ['Money Orders', $f['mo_count'], $f['mo_amount']],
                ['Electronic Fund Transfers', $f['eft_count'], $f['eft_amount']],
                ['LDDAP', $f['lddap_count'] ?? 0, $f['lddap_amount'] ?? 0],
            ];
            foreach ($nc as [$lab, $cnt, $amt]) {
                $pdf->Cell($wType, $h, $lab, 1, 0, 'L');
                $pdf->Cell($wCnt, $h, number_format($cnt), 1, 0, 'C');
                $pdf->Cell($wNcAmt, $h, number_format($amt, 2), 1, 1, 'R');
            }
            $pdf->SetFont('B', 9);
            $pdf->SetFillColor(235, 235, 235);
            $pdf->Cell($wType + $wCnt, $h, 'Total Non-Cash Collections', 1, 0, 'R', true);
            $pdf->Cell($wNcAmt, $h, '₱ '.number_format($f['total_noncash'], 2), 1, 1, 'R', true);
            $pdf->Ln(2);

            // Fund reconciliation line
            $ensure(3 * $h);
            $this->dcarPdfKv($pdf, $col1, $col2, $h, 'Total Counted (Cash + Non-Cash)', '₱ '.number_format($f['total_counted'], 2));
            $this->dcarPdfKv($pdf, $col1, $col2, $h, 'System Collections Recorded', '₱ '.number_format($f['sys_recorded'], 2));
            $pdf->SetFont('B', 9);
            [$ffg, $fbg] = $statusColours[$f['status']] ?? $statusColours['BALANCED'];
            $pdf->SetFillColor($fbg[0], $fbg[1], $fbg[2]);
            $pdf->SetDrawColor($ffg[0], $ffg[1], $ffg[2]);
            $pdf->SetTextColor($ffg[0], $ffg[1], $ffg[2]);
            $vtxt = $f['status'].'   Difference: ₱'.number_format(abs($f['variance']), 2);
            $pdf->Cell($W, $h + 1, $vtxt, 1, 1, 'C', true);
            $pdf->SetTextColor(0, 0, 0);
            $pdf->SetDrawColor(160, 160, 160);
            $pdf->Ln(5);
        }

        // ══ GRAND RECONCILIATION summary table ═════════════════════════════════
        $ensure(8 + 5 * $h);
        $this->dcarPdfSectionTitle($pdf, $W, 'GRAND RECONCILIATION  (All Funds)');
        $wc = ($W - 60) / 3;
        $pdf->SetFont('B', 9);
        $pdf->SetFillColor(220, 220, 220);
        $pdf->SetDrawColor(80, 80, 80);
        $pdf->Cell(60, $h, 'Fund', 1, 0, 'L', true);
        $pdf->Cell($wc, $h, 'Recorded', 1, 0, 'R', true);
        $pdf->Cell($wc, $h, 'Counted', 1, 0, 'R', true);
        $pdf->Cell($W - 60 - 2 * $wc, $h, 'Status', 1, 1, 'C', true);
        $pdf->SetFont('', 9);
        $pdf->SetFillColor(255, 255, 255);
        $pdf->SetDrawColor(160, 160, 160);
        foreach ($funds as $f) {
            $pdf->Cell(60, $h, $f['fund_no'].' '.($f['fund_desc'] ?: ''), 1, 0, 'L');
            $pdf->Cell($wc, $h, number_format($f['sys_recorded'], 2), 1, 0, 'R');
            $pdf->Cell($wc, $h, number_format($f['total_counted'], 2), 1, 0, 'R');
            $st = $f['status'];
            if ($f['variance'] != 0.0) {
                $st .= ' '.($f['variance'] > 0 ? '+' : '-').number_format(abs($f['variance']), 2);
            }
            $pdf->Cell($W - 60 - 2 * $wc, $h, $st, 1, 1, 'C');
        }
        $pdf->SetFont('B', 9);
        $pdf->SetFillColor(210, 215, 235);
        $pdf->Cell(60, $h + 1, 'GRAND TOTAL', 1, 0, 'L', true);
        $pdf->Cell($wc, $h + 1, number_format($rep['grand_recorded'], 2), 1, 0, 'R', true);
        $pdf->Cell($wc, $h + 1, number_format($rep['grand_counted'], 2), 1, 0, 'R', true);
        $gst = $rep['grand_status'];
        if ($rep['grand_variance'] != 0.0) {
            $gst .= ' '.($rep['grand_variance'] > 0 ? '+' : '-').number_format(abs($rep['grand_variance']), 2);
        }
        $pdf->Cell($W - 60 - 2 * $wc, $h + 1, $gst, 1, 1, 'C', true);
        $pdf->Ln(3);

        // ══ REMARKS ════════════════════════════════════════════════════════════
        // The report's own remark and the remarks recorded in Collections &
        // Deposits for this date. The section is omitted when there are none,
        // rather than printed empty.
        //
        // The report remark used to be drawn with MultiCell, which splits on
        // line breaks but cannot wrap: a long remark ran off the right edge of
        // the page. Every paragraph is now wrapped to the page width, line by
        // line, and the section carries on to a further page when it must.
        $cdRemarks = $cdRemarks ?? [];
        $repRemark = trim((string) ($rep['remarks'] ?? ''));

        if ($repRemark !== '' || $cdRemarks !== []) {
            $remLine = 4.6;   // 9pt text
            $remEnsure = function (float $needed) use ($pdf, $ensure, $W): void {
                $page = $pdf->getPageCount();
                $ensure($needed);
                if ($pdf->getPageCount() !== $page) {
                    $this->dcarPdfSectionTitle($pdf, $W, 'REMARKS (continued)');
                }
            };
            // A bold label kept with the first line of its text, then the text
            // wrapped inside the page, indented under it.
            $remEntry = function (string $label, array $paragraphs) use ($pdf, $W, $lm, $remLine, $remEnsure): void {
                $remEnsure($remLine * 2 + 1);
                $pdf->SetFont('B', 9);
                $pdf->Cell($W, $remLine, $label, 0, 1, 'L');
                $pdf->SetFont('', 9);
                foreach ($paragraphs as $para) {
                    foreach ($pdf->wrapParagraphs($para, $W - 8) as $line) {
                        $remEnsure($remLine);
                        $pdf->SetFont('', 9);
                        $pdf->SetX($lm + 4);
                        $pdf->Cell($W - 4, $remLine, $line, 0, 1, 'L');
                    }
                }
                $pdf->Ln(1.5);
            };

            $remEnsure(14);
            $this->dcarPdfSectionTitle($pdf, $W, 'REMARKS');

            if ($repRemark !== '') {
                $remEntry('Report remarks:', [$repRemark]);
            }
            foreach ($cdRemarks as $c) {
                $label = 'Collections and Deposits - Fund '.$c['fund_no']
                       .($c['fund_desc'] !== '' ? ' '.$c['fund_desc'] : '').':';
                $paras = [];
                if ($c['remark'] !== '') {
                    $paras[] = $c['remark'];
                }
                foreach ($c['deposit_notes'] as $note) {
                    $paras[] = 'Deposit note: '.$note;
                }
                $remEntry($label, $paras);
            }
            $pdf->Ln(1);
        }

        // ══ Signatories ════════════════════════════════════════════════════════
        $ensure(30);
        $wSig = $W / 2;
        $pdf->SetFont('', 9);
        $pdf->Cell($wSig, 5, 'Prepared by:', 0, 0, 'C');
        $pdf->Cell($wSig, 5, 'Approved by:', 0, 1, 'C');
        $pdf->Ln(8);
        $pdf->SetFont('B', 9);
        $pdf->Cell($wSig, 5, $preparedName, 0, 0, 'C');
        $pdf->Cell($wSig, 5, $approvedName, 0, 1, 'C');
        $pdf->SetFont('', 8.5);
        $pdf->DesignationRow([[$wSig, $preparedDesig], [$wSig, $approvedDesig]], 5);

        // Footer
        $pdf->SetY(-16);
        $pdf->SetDrawColor(190, 190, 190);
        $pdf->Line($lm, $pdf->GetY(), $rm, $pdf->GetY());
        $pdf->Ln(1.5);
        $pdf->SetFont('', 7);
        $pdf->SetDrawColor(0, 0, 0);
        $pdf->Cell($W, 4, 'Generated by: '.$generatedBy.'   |   Date & Time: '.$generatedAt, 0, 1, 'R');

        $pdf->SetTitle('Daily Collection Accountability Report (DCAR)');

        return $pdf->toString();
    }

    private function dcarPdfSectionTitle(SimplePdf $pdf, float $W, string $title): void
    {
        $pdf->SetFont('B', 10);
        $pdf->SetFillColor(40, 55, 110);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->Cell($W, 6, $title, 0, 1, 'L', true);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->Ln(1);
    }

    private function dcarPdfKv(SimplePdf $pdf, float $w1, float $w2, float $h,
        string $label, string $value, bool $bold = false): void
    {
        $pdf->SetFont($bold ? 'B' : '', 9);
        $pdf->SetFillColor(248, 248, 248);
        $pdf->SetDrawColor(160, 160, 160);
        $pdf->Cell($w1, $h, $label, 1, 0, 'L', true);
        $pdf->SetFont('B', 9);
        $pdf->SetFillColor(255, 255, 255);
        $pdf->Cell($w2, $h, $value, 1, 1, 'R');
    }
}
