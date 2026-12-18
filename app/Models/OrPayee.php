<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A participant named on a receipt (searched from the OR list). */
class OrPayee extends Model
{
    // Written only by server code that has already validated the input.
    protected $guarded = ['id'];
}
