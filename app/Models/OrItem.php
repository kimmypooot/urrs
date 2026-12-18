<?php

namespace App\Models;

use App\Models\Scopes\OfficeOwned;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a receipt. The OR number, date and fund are copied from the header
 * when the line is written, so a receipt stays as issued: keep them in one place.
 */
#[ScopedBy(OfficeOwned::class)]
class OrItem extends Model
{
    // Written only by server code that has already validated the input.
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'is_cancelled' => 'boolean', 'is_deleted' => 'boolean'];
    }

    public function header(): BelongsTo
    {
        return $this->belongsTo(OrHeader::class, 'header_id');
    }
}
