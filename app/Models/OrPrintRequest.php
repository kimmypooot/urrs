<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One recorded print request. or_header_id is nulled if the receipt is deleted for good. */
class OrPrintRequest extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['requested_at' => 'datetime'];
    }
}
