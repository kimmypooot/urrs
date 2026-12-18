<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Marks a receipt as brought in from the legacy OR system: such a receipt is read-only. */
class LegacyImportRecord extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['imported_at' => 'datetime'];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(LegacyImportBatch::class, 'batch_id');
    }
}
