<?php

namespace App\Support;

use App\Models\OrHeader;
use Carbon\CarbonInterface;

/**
 * The receipt as a PDF overlay: only the data, placed in millimetres on the
 * pre-printed form (A4, no margins). The coordinates were measured off the real
 * form, so change one only against a printed sample.
 */
final class OrPdf
{
    // x, mm from the left edge
    private const X_OR_NO = 55.89;

    private const X_DATE = 53.46;

    private const X_FUND = 87.64;

    private const X_PAYOR = 14.58;

    private const X_DESC = 2.15;

    private const X_AMOUNT = 80.0;   // right edge of the amount column

    private const X_WORDS = 37.54;

    private const X_PAYMENT_MARK = 4.27;

    private const X_BANK = 35.0;

    private const X_NUMBER = 58.0;

    private const X_DETAIL_DATE = 76.0;

    private const X_COLLECTING_OFFICER = 51.36;

    // y, mm from the top edge
    private const Y_OR_NO = 29.27;

    private const Y_DATE = 50.42;

    private const Y_FUND = 59.77;

    private const Y_PAYOR = 66.78;

    private const Y_ITEM = 83.07;

    private const Y_AMOUNT = 82.83;   // a slightly higher baseline than the description

    private const Y_STEP = 5.10;

    private const Y_TOTAL = 135.48;

    private const Y_WORDS = 142.54;

    private const Y_CASH = 155.09;

    private const Y_CHECK = 160.19;

    private const Y_MONEY_ORDER = 165.29;

    private const Y_COLLECTING_OFFICER = 183.54;

    private const FONT_SIZE = 8.0;

    private const LINE_HEIGHT = 4.5;

    private const AMOUNT_WIDTH = 12.0;

    public static function render(OrHeader $or): string
    {
        $pdf = new SimplePdf;
        $pdf->SetMargins(0, 0, 0);
        $pdf->AddPage('P');

        // Text at an exact position: no border, no fill.
        $put = function (float $x, float $y, string $text, float $w, string $align = 'L') use ($pdf): void {
            $pdf->SetFont('', self::FONT_SIZE);
            $pdf->SetXY($x, $y);
            $pdf->Cell($w, self::LINE_HEIGHT, $text, 0, 0, $align);
        };

        $put(self::X_OR_NO, self::Y_OR_NO, 'OR Number: '.preg_replace('/-\d+$/', '', $or->or_no), 60);
        $put(self::X_DATE, self::Y_DATE, $or->or_date->format('F d, Y (l)'), 60);
        $put(self::X_FUND, self::Y_FUND, $or->fund_no, 15);
        $put(self::X_PAYOR, self::Y_PAYOR, mb_strtoupper($or->payor), 72);

        // A description may take several ruled rows (manual breaks honoured, long text wrapped
        // by measured width), so rows are used by LINE and the names follow the last one used.
        $rowLimit = OrDescription::availableRows(self::Y_ITEM, self::Y_TOTAL, self::Y_STEP);
        $row = 0;
        $pdf->SetFont('', self::FONT_SIZE); // the wrapper measures with the font that prints

        foreach ($or->items()->orderBy('id')->get() as $item) {
            $put(self::X_AMOUNT, self::Y_AMOUNT + $row * self::Y_STEP, number_format((float) $item->amount, 2), self::AMOUNT_WIDTH, 'R');
            foreach (OrDescription::wrapPdf(OrDescription::forPrint($item), $pdf) as $line) {
                if ($row >= $rowLimit) {
                    break 2; // never print over the total
                }
                $put(self::X_DESC, self::Y_ITEM + $row * self::Y_STEP, $line, OrDescription::PDF_WIDTH_MM);
                $row++;
            }
        }

        foreach ($or->payees()->orderBy('seq')->pluck('payee_name') as $i => $name) {
            if (trim($name) === '') {
                continue;
            }
            if ($row >= $rowLimit) {
                break;
            }
            $put(self::X_DESC, self::Y_ITEM + $row * self::Y_STEP, ($i + 1).'. '.mb_strtoupper(trim($name)), 70);
            $row++;
        }

        $put(self::X_AMOUNT, self::Y_TOTAL, number_format((float) $or->total, 2), self::AMOUNT_WIDTH, 'R');

        foreach ($pdf->wrapText(AmountInWords::of((float) $or->total), 58) as $i => $line) {
            $pdf->SetFont('', self::FONT_SIZE);
            $pdf->SetXY(self::X_WORDS, self::Y_WORDS + $i * self::LINE_HEIGHT);
            $pdf->Cell(58, self::LINE_HEIGHT, $line, 0, 0, 'L');
        }

        // Cash, LDDAP and EFT share the Cash box: the form has no boxes of their own.
        $mode = $or->trans_type->value;
        $put(self::X_PAYMENT_MARK, match ($mode) {
            2 => self::Y_CHECK, 3 => self::Y_MONEY_ORDER, default => self::Y_CASH,
        }, 'X', 5);

        [$bank, $number, $date] = self::paymentDetails($or);
        if ($bank) {
            $put(self::X_BANK, self::Y_CASH, $bank, 22);
        }
        if ($number) {
            $put(self::X_NUMBER, self::Y_CASH, $number, 17);
        }
        if ($date) {
            $put(self::X_DETAIL_DATE, self::Y_CASH, $date->format('m/d/Y'), 20);
        }

        $put(self::X_COLLECTING_OFFICER, self::Y_COLLECTING_OFFICER, mb_strtoupper($or->col_off), 45);

        if ($or->is_cancelled) {
            $pdf->SetFont('B', 38);
            $pdf->SetTextColor(200, 0, 0);
            $pdf->SetXY(20, 90);
            $pdf->Cell(175, 20, 'CANCELLED', 0, 0, 'C');
            $pdf->SetTextColor(0, 0, 0);
        }

        $pdf->SetTitle('OR Number: '.$or->or_no);

        return $pdf->toString();
    }

    /**
     * What the form's payment row carries: a check shows bank, number and date; a money order
     * and LDDAP show number and date; an EFT shows source, reference and date. Cash shows none.
     *
     * @return array{0:?string,1:?string,2:?CarbonInterface}
     */
    public static function paymentDetails(OrHeader $or): array
    {
        return match ($or->trans_type->value) {
            2 => [$or->chk_bank, $or->chk_no, $or->chk_date],
            3 => [null, $or->mo_no, $or->mo_date],
            4 => [null, $or->lddap_no, $or->lddap_date],
            5 => [$or->eft_source, $or->eft_ref_no, $or->eft_date],
            default => [null, null, null],
        };
    }
}
