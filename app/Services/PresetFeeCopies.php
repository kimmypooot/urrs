<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * A preset fee set to "one copy only" (Allow Multiple Copies off) may not be
 * issued for more than one. The browser disables the field; this is the rule
 * that holds whatever was sent. A saved line that comes back unchanged keeps
 * what the receipt was issued with, even if the fee was set to one copy later.
 */
final class PresetFeeCopies
{
    /**
     * @param  list<array{code:string,amount:float,descript:string,qty:int}>  $lines  what is being saved
     * @param  list<array{code:string,amount:float}>  $kept  the lines the receipt already has
     */
    public static function refusal(array $lines, int $names, string $fundNo, array $kept = [], ?int $keptNames = null): ?string
    {
        $single = [];
        $needNames = [];
        foreach (DB::table('preset_fees')->where('fund_no', $fundNo)->get(['code', 'amount', 'shrt_desc', 'need_payee', 'allow_multiple_copies']) as $f) {
            if ((int) $f->allow_multiple_copies === 0) {
                $single[$f->code] = ['price' => (float) $f->amount, 'label' => trim($f->code.' '.$f->shrt_desc)];
            }
            if ((int) $f->need_payee === 1) {
                $needNames[$f->code] = true;
            }
        }

        $unused = array_map(fn ($k) => trim($k['code']).'|'.number_format((float) $k['amount'], 2, '.', ''), $kept);
        $participant = $singleParticipant = 0;

        foreach ($lines as $i => $line) {
            $code = $line['code'];
            $takesNames = isset($needNames[$code]) && ! str_starts_with($code, '613');
            $participant += $takesNames;
            if (! isset($single[$code])) {
                continue;
            }
            $singleParticipant += $takesNames;

            $hit = array_search($code.'|'.number_format($line['amount'], 2, '.', ''), $unused, true);
            if ($hit !== false) {
                unset($unused[$hit]);

                continue;
            }

            $fee = $single[$code];
            $what = 'Line '.($i + 1)." ({$fee['label']}): this fee allows one copy only (Maintenance, Preset Fees, Allow Multiple Copies is off)";
            if ($line['qty'] > 1) {
                return "{$what}, but {$line['qty']} copies were entered. Set Copies to 1. Nothing was saved.";
            }
            if ($fee['price'] > 0 && round($line['amount'], 2) > round($fee['price'], 2)) {
                return "{$what}, so its amount cannot be more than one copy, ₱".number_format($fee['price'], 2).'. Nothing was saved.';
            }
            if (preg_match('/\((\d+)\s*cop(?:y|ies)\)\s*$/i', rtrim($line['descript']), $m) && (int) $m[1] > 1) {
                return "{$what}, but its description says {$m[1]} copies. Nothing was saved.";
            }
        }

        if ($participant > 0 && $participant === $singleParticipant && $names > $participant && ! ($keptNames !== null && $names <= $keptNames)) {
            return "This receipt has {$names} participant names, but its fee allows one copy only, so it takes "
                .($participant === 1 ? 'one participant name' : "{$participant} participant names (one per line)").'. Remove the extra names. Nothing was saved.';
        }

        return null;
    }
}
