<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** funds: keyed on the fund number, which other tables reference and cascade on. */
#[Fillable(['fund_no', 'fund_desc', 'fund_acct'])]
class Fund extends Model
{
    protected $primaryKey = 'fund_no';

    public $incrementing = false;

    protected $keyType = 'string';
}
