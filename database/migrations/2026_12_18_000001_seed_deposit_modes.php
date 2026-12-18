<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The four ways a collection is deposited. A fresh install needs them; an existing one keeps its own. */
return new class extends Migration
{
    public function up(): void
    {
        foreach ([['EFT', 'Electronic Fund Transfer'], ['CHECK', 'Check'], ['CASH', 'Cash'], ['LDDAP', 'LDDAP']] as $i => [$code, $label]) {
            DB::table('deposit_modes')->insertOrIgnore(['code' => $code, 'label' => $label, 'sort_order' => $i + 1]);
        }
    }
};
