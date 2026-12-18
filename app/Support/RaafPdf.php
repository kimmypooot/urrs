<?php

namespace App\Support;

/**
 * The Report of Accountability for Accountable Forms as a landscape A4 PDF:
 * the booklet table, the collections-and-deposits summary, then the remarks
 * and the two signature blocks. Layout and coordinates are the previous system's.
 */
final class RaafPdf
{
    /** @param array{from:string,to:string,booklets:array,summary:array,director:?array,preparer:?array,remarks:string,agency:string} $d */
    public function render(array $d): string
    {
        $pdf = new SimplePdf;
        $pdf->AddPage('L');
        $pdf->SetMargins(10, 10, 10);
        $W = $pdf->pageW - 20;

        $pdf->SetFont('B', 13);
        $pdf->Cell($W, 6, 'REPORT OF ACCOUNTABILITY FOR ACCOUNTABLE FORMS', 0, 1, 'C');
        $pdf->SetFont('BI', 10);
        $pdf->Cell($W, 5, $d['agency'], 0, 1, 'C');
        $pdf->SetFont('', 8);
        $pdf->Cell($W, 4, 'Agency', 0, 1, 'C');
        $pdf->SetFont('B', 10);
        $pdf->Cell($W, 5, 'From '.date('F j', strtotime($d['from'])).' - '.date('F j, Y', strtotime($d['to'])), 0, 1, 'C');
        $pdf->Ln(3);

        $this->booklets($pdf, $d['booklets']);
        $pdf->Ln(4);
        $this->summary($pdf, $d['summary'], $W);
        $pdf->Ln(6);
        $this->signatures($pdf, $d['remarks'], $d['director'], $d['preparer'], $W);

        $pdf->SetTitle('Report of Accountability for Accountable Forms (RAAF)');

        return $pdf->toString();
    }

    private function booklets(SimplePdf $pdf, array $booklets): void
    {
        $wName = 49;
        $wQty = 12;
        $wSer = 21;
        $grp = $wQty + $wSer + $wSer;
        $hh = 5;

        $pdf->SetFont('B', 8);
        $pdf->SetFillColor(225, 225, 225);
        $pdf->HeaderCell($wName, $hh * 3, "Name of Form\n& No.", 1, 'C', true);
        foreach (['Beginning Balance', 'Receipt', 'Issued', 'Ending Balance'] as $label) {
            $pdf->HeaderCell($grp, $hh, $label, 1, 'C', true);
        }
        $pdf->Ln($hh);

        $pdf->SetX(10 + $wName);
        for ($i = 0; $i < 4; $i++) {
            $pdf->HeaderCell($wQty, $hh * 2, 'Qty.', 1, 'C', true);
            $pdf->HeaderCell($wSer + $wSer, $hh, 'Inclusive Serial Nos.', 1, 'C', true);
        }
        $pdf->Ln($hh);

        $pdf->SetX(10 + $wName);
        $pdf->SetFont('B', 7);
        for ($i = 0; $i < 4; $i++) {
            $pdf->SetX($pdf->GetX() + $wQty);
            $pdf->HeaderCell($wSer, $hh, 'From', 1, 'C', true);
            $pdf->HeaderCell($wSer, $hh, 'To', 1, 'C', true);
        }
        $pdf->Ln($hh);

        $pdf->SetFont('', 8);
        $rh = 6;

        if (! $booklets) {
            $pdf->SetTextColor(150, 150, 150);
            $pdf->WrapCell($wName + $grp * 4, $rh, '(no booklet activity in this period)', true, 'C');
            $pdf->SetTextColor(0, 0, 0);
            $pdf->Ln($rh);

            return;
        }

        foreach ($booklets as $b) {
            $pdf->WrapCell($wName, $rh, 'Accountable Form (Official Receipt)', true, 'L');
            foreach (['beg', 'rec', 'iss', 'end'] as $p) {
                $pdf->WrapCell($wQty, $rh, $b["{$p}_qty"] > 0 ? (string) $b["{$p}_qty"] : '', true, 'C');
                $pdf->WrapCell($wSer, $rh, (string) ($b["{$p}_from"] ?? ''), true, 'C');
                $pdf->WrapCell($wSer, $rh, (string) ($b["{$p}_to"] ?? ''), true, 'C');
            }
            $pdf->Ln($rh);
        }
    }

    private function summary(SimplePdf $pdf, array $summary, float $W): void
    {
        $pdf->SetFont('B', 10);
        $pdf->Cell($W, 5, 'Summary: Collections and Deposits by Fund', 0, 1, 'L');

        $wFund = 60;
        $wColl = 37;
        $wDep = 36;
        $hh = 5;

        $pdf->SetFont('B', 9);
        $pdf->SetFillColor(225, 225, 225);
        $pdf->HeaderCell($wFund, $hh * 2, 'Fund', 1, 'C', true);
        $pdf->HeaderCell($wColl, $hh * 2, 'Total Collections', 1, 'C', true);
        $pdf->HeaderCell($wDep * 5, $hh, 'Deposits', 1, 'C', true);
        $pdf->Ln($hh);

        $pdf->SetX(10 + $wFund + $wColl);
        foreach (['Cash', 'Check', 'EFT', 'LDDAP', 'Total'] as $label) {
            $pdf->HeaderCell($wDep, $hh, $label, 1, 'C', true);
        }
        $pdf->Ln($hh);

        $cells = ['total_collections', 'dep_cash', 'dep_check', 'dep_eft', 'dep_lddap', 'dep_total'];

        $pdf->SetFont('', 9);
        foreach ($summary['rows'] as $r) {
            $name = $r['fund_no'].' - '.$r['fund_desc'];
            $rh = $pdf->cellHeight($name, $wFund, 6);   // a long fund name wraps inside its cell
            $pdf->WrapCell($wFund, $rh, $name, true, 'L');
            foreach ($cells as $i => $k) {
                $pdf->WrapCell($i === 0 ? $wColl : $wDep, $rh, $this->fmt($r[$k]), true, 'R');
            }
            $pdf->Ln($rh);
        }

        $pdf->SetFont('B', 9);
        $pdf->SetFillColor(29, 158, 117);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->WrapCell($wFund, 6, 'GRAND TOTAL (all funds)', true, 'L', true);
        foreach ($cells as $i => $k) {
            $pdf->WrapCell($i === 0 ? $wColl : $wDep, 6, $this->fmt($summary['total'][$k]), true, 'R', true);
        }
        $pdf->Ln(6);

        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetFillColor(255, 255, 255);
    }

    /** The remarks box, then the verification (left) and certification (right) blocks, all bordered. */
    private function signatures(SimplePdf $pdf, string $remarks, ?array $director, ?array $preparer, float $W): void
    {
        $x0 = 10;
        $half = $W / 2;
        $labelH = 5.5;

        $pdf->SetFont('', 9);
        $remarksH = max(16, $pdf->cellHeight($remarks, $W - 4, 16));

        $pdf->SetX($x0);
        $pdf->SetFont('B', 9);
        $pdf->WrapCell($W, $labelH, 'REMARKS:', true, 'L');
        $pdf->Ln($labelH);

        $pdf->SetX($x0);
        $pdf->SetFont('', 9);
        $remarksY = $pdf->GetY();
        $pdf->WrapCell($W, $remarksH, '', true, 'L');
        if ($remarks !== '') {
            $pdf->SetXY($x0 + 2, $remarksY + 1.5);
            foreach ($pdf->wrapText($remarks, $W - 6) as $line) {
                $pdf->SetX($x0 + 2);
                $pdf->Cell($W - 4, 4, $line, 0, 1, 'L');
            }
        }
        $pdf->SetXY($x0, $remarksY + $remarksH);

        $certText = '          I hereby certify that the foregoing report of collections and accountability for  accountable forms is true and correct.';
        $verifText = 'I hereby certify that the foregoing report of collections has been verified and I acknowledged receipt of.';

        $pdf->SetFont('I', 9);
        $introH = max($pdf->cellHeight($certText, $half - 4, 12), $pdf->cellHeight($verifText, $half - 4, 12));
        $blockH = $labelH + $introH + 20;
        $blockY = $pdf->GetY();

        $pdf->SetXY($x0, $blockY);
        $pdf->WrapCell($half, $blockH, '', true, 'L');
        $pdf->SetXY($x0 + $half, $blockY);
        $pdf->WrapCell($half, $blockH, '', true, 'L');

        foreach ([[$x0, ' VERIFICATION AND ACKNOWLEDGEMENT:', $verifText], [$x0 + $half, ' CERTIFICATION:', $certText]] as [$x, $label, $text]) {
            $pdf->SetXY($x, $blockY);
            $pdf->SetFont('B', 9);
            $pdf->Cell($half, $labelH, $label, 0, 0, 'L');
            $pdf->SetXY($x + 2, $blockY + $labelH);
            $pdf->SetFont('I', 9);
            foreach ($pdf->wrapText($text, $half - 6) as $line) {
                $pdf->SetX($x + 2);
                $pdf->Cell($half - 4, 4, $line, 0, 1, 'C');
            }
        }

        $sigY = $blockY + $blockH - 13;
        foreach ([[$x0, $preparer, 'Position/Designation'], [$x0 + $half, $director, 'Director II']] as [$x, $who, $fallback]) {
            $pdf->SetXY($x, $sigY);
            $pdf->SetFont('B', 10);
            $pdf->Cell($half * 0.6, 6, $who['signat_name'] ?? '_____________________', 0, 0, 'C');
            $pdf->SetFont('', 9);
            $pdf->Cell($half * 0.4, 6, '_______________', 0, 1, 'C');
            $pdf->SetX($x);
            $pdf->SetFont('', 9);
            [$post, $title] = SimplePdf::splitDesignation($who['designation'] ?? $fallback);
            $line = $title ? $pdf->TightLine() : 5;
            $pdf->Cell($half * 0.6, $line, $post, 0, 0, 'C');
            $pdf->SetFont('I', 9);
            $pdf->Cell($half * 0.4, $line, 'Date', 0, 1, 'C');
            if ($title) {
                $pdf->SetX($x);
                $pdf->SetFont('', 9);
                $pdf->Cell($half * 0.6, $line, $title, 0, 1, 'C');
            }
        }

        $pdf->SetXY($x0, $blockY + $blockH);
    }

    private function fmt(float $n): string
    {
        return abs($n) < 0.005 ? '-' : number_format($n, 2);
    }
}
