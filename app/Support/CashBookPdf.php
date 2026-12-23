<?php

namespace App\Support;

/**
 * The Official Cash Book as a portrait A4 PDF. Layout and coordinates are the
 * previous system's, including 35 rows per page. The one addition: a page whose rows
 * would run past the footer is ended early and its remaining rows move to the next page.
 * (The previous system drew them off the page.)
 */
final class CashBookPdf
{
    private const PAGE_ROWS = 35;

    private const LIMIT = 281.0;   // the footer rule: no row may end below it

    private const W = 185.0;

    private const COLS = [20, 16, 48, 57, 22, 22];

    /** The same with an office column (W_OFFICE) after the OR number, for a book that lists all offices. */
    private const COLS_BY_OFFICE = [20, 16, 42, 50, 22, 22];

    private const W_OFFICE = 13;

    private bool $byOffice = false;

    private const H = 5.0;

    /** @param array{from:string,to:string,funds:array,agencyName:string,officerName:string,officerDesig:string,officeName:string,byOffice?:bool,fundLabel:string,generatedBy:string,generatedAt:string} $d */
    public function render(array $d): string
    {
        $this->byOffice = $d['byOffice'] ?? false;

        // "Page n of N" is printed on every page, so count first, then print.
        [, $pages] = $this->build($d, 0);

        return $this->build($d, $pages)[0]->toString();
    }

    private function build(array $d, int $totalPages): array
    {
        $pdf = new SimplePdf;
        $pdf->SetMargins(12.7, 25.4, 12.7);
        $pdf->SetFont('', 8);
        $pageNo = 0;

        foreach ($d['funds'] as $fund) {
            $rows = $fund['rows'];
            while ($rows) {
                $rest = $this->page($pdf, $d, $fund, array_splice($rows, 0, self::PAGE_ROWS), ++$pageNo, $totalPages);
                $rows = array_merge($rest, $rows);
            }
        }

        $pdf->SetTitle('Official Cash Book');

        return [$pdf, $pageNo];
    }

    /** @return list<int> */
    private function cols(): array
    {
        return $this->byOffice ? self::COLS_BY_OFFICE : self::COLS;
    }

    /** Row height as drawn, by row type. */
    private function height(SimplePdf $pdf, array $row): float
    {
        [$w0, $w1, $w2, $w3] = $this->cols();
        $wOffice = $this->byOffice ? self::W_OFFICE : 0;
        $sum = $w0 + $w1 + $wOffice + $w2 + $w3;

        if ($row['type'] === 'grandtotal') {
            $pdf->SetFont('B', 8.5);

            return $pdf->cellHeight($row['desc'], $sum, self::H + 1);
        }
        $pdf->SetFont($row['type'] === 'subtotal' ? 'BI' : '', 8);
        if ($row['type'] === 'subtotal') {
            return $pdf->cellHeight($row['desc'], $sum, self::H);
        }

        $date = $row['date'] ? date('M. j, Y', strtotime($row['date'])) : '';

        return max(self::H, $pdf->cellHeight($date, $w0, self::H), $pdf->cellHeight($row['payor'], $w2, self::H), $pdf->cellHeight($row['desc'], $w3, self::H), $wOffice ? $pdf->cellHeight($row['office'], $wOffice, self::H) : 0);
    }

    /** Draws one page; returns the rows that did not fit above the footer. */
    private function page(SimplePdf $pdf, array $d, array $fund, array $rows, int $pageNo, int $totalPages): array
    {
        $rest = null;
        $W = self::W;
        $w = $this->cols();
        $wOffice = $this->byOffice ? self::W_OFFICE : 0;
        $h = self::H;
        $lm = 12.7;
        $rm = 197.3;

        $pdf->AddPage('P');
        $pdf->SetFont('I', 8);
        $pdf->Cell($W, 4.5, 'REPUBLIC OF THE PHILIPPINES', 0, 1, 'C');
        $pdf->SetFont('B', 14);
        $pdf->Cell($W, 7, 'OFFICIAL CASH BOOK', 0, 1, 'C');
        $pdf->SetFont('', 8.5);
        $pdf->Cell($W, 4.5, 'From '.date('F d, Y (l)', strtotime($d['from'])).' to '.date('F d, Y (l)', strtotime($d['to'])), 0, 1, 'C');
        $pdf->Cell($W, 4.5, 'Agency : '.$d['agencyName'], 0, 1, 'C');

        $pdf->Ln(1.5);
        $yOff = $pdf->GetY();
        $wL = 68;
        $wC = 64;
        $wR = $W - $wL - $wC;
        $pdf->SetFont('B', 8.5);
        $pdf->Cell($wL, 4.5, $d['officerName'], 0, 2, 'L');
        $pdf->SetFont('I', 7);
        $pdf->Cell($wL, 3.5, '(Name of officer)', 0, 0, 'L');
        $pdf->SetXY($lm + $wL, $yOff);
        $pdf->SetFont('', 8.5);
        [$post, $title] = SimplePdf::splitDesignation($d['officerDesig']);
        $pdf->Cell($wC, $title ? $pdf->TightLine() : 4.5, $post, 0, 2, 'C');
        if ($title) {
            $pdf->Cell($wC, $pdf->TightLine(), $title, 0, 2, 'C');
        }
        $pdf->SetFont('I', 7);
        $pdf->Cell($wC, 3.5, '(Official designation)', 0, 0, 'C');
        $pdf->SetXY($lm + $wL + $wC, $yOff);
        $pdf->SetFont('', 8.5);
        $pdf->Cell($wR, 4.5, $d['officeName'], 0, 2, 'R');
        $pdf->SetFont('B', 8);
        $pdf->Cell($wR, 3.5, "Page {$pageNo} of {$totalPages}", 0, 2, 'R');
        $pdf->SetFont('I', 7);
        $pdf->Cell($wR, 3.5, 'Printing: '.$d['fundLabel'], 0, 1, 'R');
        $pdf->SetY($pdf->GetY() + 2);
        $pdf->SetDrawColor(130, 130, 130);
        $pdf->Line($lm, $pdf->GetY(), $rm, $pdf->GetY());
        $pdf->SetY($pdf->GetY() + 2);

        $col = $fund['col_label'];
        $pdf->SetFont('B', 8);
        $pdf->SetFillColor(220, 220, 220);
        $pdf->SetDrawColor(60, 60, 60);
        $hh = 9;
        $pdf->HeaderCell($w[0], $hh, "OR\nDate", 1, 'C', true);
        $pdf->HeaderCell($w[1], $hh, "OR\nNumber", 1, 'C', true);
        if ($wOffice) {
            $pdf->HeaderCell($wOffice, $hh, 'Office', 1, 'C', true);
        }
        $pdf->HeaderCell($w[2], $hh, "Name of Debtor\nor Creditor", 1, 'C', true);
        $pdf->HeaderCell($w[3], $hh, "Account\nDescription", 1, 'C', true);
        $pdf->HeaderCell($w[4], $hh, $col."\nFund Debit", 1, 'C', true);
        $pdf->HeaderCell($w[5], $hh, $col."\nFund Credit", 1, 'C', true);
        $pdf->Ln($hh);

        $pdf->SetFont('', 8);
        $pdf->SetFillColor(248, 248, 248);
        $pdf->SetDrawColor(160, 160, 160);
        $sum = $w[0] + $w[1] + $wOffice + $w[2] + $w[3];

        foreach ($rows as $i => $row) {
            $rh = $this->height($pdf, $row);   // also sets the font this row type draws in
            if ($i > 0 && $pdf->GetY() + $rh > self::LIMIT) {
                $rest = array_slice($rows, $i);
                break;
            }
            if ($row['type'] === 'grandtotal') {
                $pdf->SetFillColor(29, 158, 117);
                $pdf->SetDrawColor(15, 110, 86);
                $pdf->SetTextColor(255, 255, 255);
                $pdf->WrapCell($sum, $rh, $row['desc'], true, 'R', true);
                $pdf->WrapCell($w[4], $rh, number_format($row['amount'], 2), true, 'R', true);
                $pdf->WrapCell($w[5], $rh, '', true, 'R', true);
                $pdf->Ln($rh);
                $pdf->SetTextColor(0, 0, 0);
                $pdf->SetFont('', 8);
                $pdf->SetFillColor(248, 248, 248);
                $pdf->SetDrawColor(160, 160, 160);
            } elseif ($row['type'] === 'subtotal') {
                $pdf->SetFillColor(240, 240, 240);
                $pdf->WrapCell($sum, $rh, $row['desc'], true, 'R', true);
                $pdf->WrapCell($w[4], $rh, number_format($row['amount'], 2), true, 'R', true);
                $pdf->WrapCell($w[5], $rh, '', true, 'R', true);
                $pdf->Ln($rh);
                $pdf->SetFont('', 8);
                $pdf->SetFillColor(248, 248, 248);
            } else {
                $pdf->WrapCell($w[0], $rh, $row['date'] ? date('M. j, Y', strtotime($row['date'])) : '', true, 'L');
                $pdf->WrapCell($w[1], $rh, $row['or_no'], true, 'L');
                if ($wOffice) {
                    $pdf->WrapCell($wOffice, $rh, $row['office'], true, 'L');
                }
                $pdf->WrapCell($w[2], $rh, $row['payor'], true, 'L');
                $pdf->WrapCell($w[3], $rh, $row['desc'], true, 'L');
                $pdf->WrapCell($w[4], $rh, $row['amount'] > 0 ? number_format($row['amount'], 2) : '', true, 'R');
                $pdf->WrapCell($w[5], $rh, '', true, 'R');
                $pdf->Ln($rh);
            }
        }

        $rest ??= [];

        $pdf->SetY(-16);
        $pdf->SetDrawColor(190, 190, 190);
        $pdf->SetLineWidth(0.2);
        $pdf->Line($lm, $pdf->GetY(), $rm, $pdf->GetY());
        $pdf->Ln(1.5);
        $pdf->SetFont('', 7);
        $pdf->SetDrawColor(0, 0, 0);
        $pdf->Cell($W, 4, 'Generated by: '.$d['generatedBy'].'   |   Date & Time: '.$d['generatedAt'], 0, 1, 'R');

        return $rest;
    }
}
