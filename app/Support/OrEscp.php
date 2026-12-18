<?php

namespace App\Support;

use App\Models\OrHeader;

/**
 * The receipt as an ESC/P byte stream for the Epson LX-300 dot-matrix printer,
 * printed on the pre-printed form. Text goes where it falls on a 10 CPI grid
 * (one column = 2.54 mm); vertical position is a forward feed in 1/180 inch.
 * Like the PDF, the positions were measured off the real form.
 */
final class OrEscp
{
    private const ESC = "\x1B";

    private const CR = "\r";

    private const FF = "\x0C";

    private const END_COLUMN = 37;   // right edge of the amount column, ~95 mm

    private const Y_ITEM = 84.8;

    private const Y_TOTAL = 137.2;

    private const Y_STEP = 5.10;

    private const X_DESC = 2.15;

    private const X_CODE = 36.0;

    /** Feed position, in 1/180 inch from the top of the form. */
    private int $y = 0;

    private string $out;

    private function __construct()
    {
        $this->out = self::ESC.'@'          // initialise
            .self::ESC.'P'                  // 10 CPI (pica)
            .self::ESC.'U'.chr(1)           // unidirectional: more accurate
            .self::ESC.'l'.chr(0);          // left margin 0
    }

    public static function render(OrHeader $or): string
    {
        $p = new self;
        $col = fn (float $mm): int => (int) round($mm / 2.54);

        $p->at(30.3, $col(67.89), 'OR Number: '.preg_replace('/-\d+$/', '', $or->or_no));
        $p->at(51.4, $col(53.46), $or->or_date->format('F d, Y (l)'));
        $p->at(61.8, $col(88.64), $or->fund_no);
        $p->at(68.8, $col(14.58), mb_strtoupper($or->payor));

        // Rows are used by line: a description can take several, the code and amount sit on its first.
        $rowLimit = OrDescription::availableRows(self::Y_ITEM, self::Y_TOTAL, self::Y_STEP);
        $row = 0;
        foreach ($or->items()->orderBy('id')->get() as $item) {
            $amount = number_format((float) $item->amount, 2);
            foreach (OrDescription::wrapChars(OrDescription::forPrint($item)) as $i => $text) {
                if ($row >= $rowLimit) {
                    break 2;
                }
                $p->feedTo(self::Y_ITEM + $row * self::Y_STEP);
                $line = self::CR.str_repeat(' ', $col(self::X_DESC)).$text;
                if ($i === 0) {
                    $line .= str_repeat(' ', max(0, $col(self::X_CODE) - $col(self::X_DESC) - strlen($text)))
                        .str_pad(trim($item->code), 6)
                        .str_repeat(' ', max(0, self::END_COLUMN - $col(self::X_CODE) - 6 - strlen($amount)))
                        .$amount;
                }
                $p->out .= $line;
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
            $p->feedTo(self::Y_ITEM + $row * self::Y_STEP);
            $p->out .= self::CR.str_repeat(' ', $col(self::X_DESC)).substr(($i + 1).'. '.mb_strtoupper(trim($name)), 0, 22);
            $row++;
        }

        $total = number_format((float) $or->total, 2);
        $p->feedTo(self::Y_TOTAL);
        $p->out .= self::CR.str_repeat(' ', max(0, self::END_COLUMN - strlen($total))).$total;

        $p->at(144.2, $col(38.54), AmountInWords::of((float) $or->total));

        // Cash, LDDAP and EFT all mark the Cash row: the form has no boxes of their own.
        $mode = $or->trans_type->value;
        $p->at(match ($mode) {
            2 => 161.9, 3 => 167.0, default => 156.8
        }, $col(5.27), 'X');

        if ($mode !== 1) {
            [$bank, $number, $date] = OrPdf::paymentDetails($or);
            $p->feedTo(156.8);
            $bank && $p->out .= self::column($col(35.0), $bank);
            $number && $p->out .= self::column($col(58.0), $number);
            $date && $p->out .= self::column($col(76.0), $date->format('m/d/Y'));
        }

        $p->at(183.2, $col(51.36), mb_strtoupper($or->col_off));

        return $p->out.self::CR.self::FF;
    }

    /** A line of text starting at a column, after feeding down to a position. */
    private function at(float $mm, int $col, string $text): void
    {
        $this->feedTo($mm);
        $this->out .= self::column($col, $text);
    }

    private static function column(int $col, string $text): string
    {
        return self::CR.str_repeat(' ', max(0, $col)).$text;
    }

    /** Feed forward to a position (the printer cannot feed backward). ESC J moves at most 255 units a time. */
    private function feedTo(float $mm): void
    {
        $delta = (int) round($mm / 25.4 * 180) - $this->y;
        for ($left = $delta; $left > 0; $left -= 255) {
            $this->out .= self::ESC.'J'.chr(min($left, 255));
        }
        $this->y += max(0, $delta);
    }
}
