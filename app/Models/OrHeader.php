<?php

namespace App\Models;

use App\Enums\PaymentMode;
use App\Models\Scopes\OfficeOwned;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * An official receipt. Cancelling and deleting are flags, not row removals
 * (is_cancelled, is_deleted), so every read goes through active().
 */
#[ScopedBy(OfficeOwned::class)]
class OrHeader extends Model
{
    protected function casts(): array
    {
        return [
            'or_date' => 'date',
            'or_date_original' => 'date',
            'or_date_modified' => 'boolean',
            'cancelled_at' => 'datetime',
            'deleted_at' => 'datetime',
            'chk_date' => 'date',
            'mo_date' => 'date',
            'lddap_date' => 'date',
            'eft_date' => 'date',
            'total' => 'decimal:2',
            'trans_type' => PaymentMode::class,
            'is_cancelled' => 'boolean',
            'is_deleted' => 'boolean',
        ];
    }

    /** The receipts of one office, whoever is signed in (the office-scoped default is lifted). */
    public static function ofOffice(?int $office): Builder
    {
        return static::withoutGlobalScopes()->where('office_id', $office);
    }

    public function fund(): BelongsTo
    {
        return $this->belongsTo(Fund::class, 'fund_no', 'fund_no');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrItem::class, 'header_id');
    }

    public function legacyImport(): HasOne
    {
        return $this->hasOne(LegacyImportRecord::class, 'header_id');
    }

    public function payees(): HasMany
    {
        return $this->hasMany(OrPayee::class, 'header_id');
    }

    /** Receipts that have not been deleted (cancelled ones still show, marked). */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_deleted', 0);
    }

    /**
     * The OR list's filters: search matches the OR number, payor, a participant's
     * name or a line's fee description (never the nature of collection).
     *
     * @param  array{search?: ?string, fund_no?: ?string, date_from?: ?string, date_to?: ?string}  $filters
     */
    public function scopeFilter(Builder $query, array $filters): void
    {
        $query
            ->when($filters['search'] ?? null, function (Builder $query, string $search) {
                $like = '%'.$search.'%';

                $query->where(fn (Builder $query) => $query
                    ->where('or_no', 'like', $like)
                    ->orWhere('payor', 'like', $like)
                    ->orWhereHas('payees', fn (Builder $q) => $q->where('payee_name', 'like', $like))
                    ->orWhereHas('items', fn (Builder $q) => $q->where('is_deleted', 0)->where('descript', 'like', $like)));
            })
            ->when($filters['fund_no'] ?? null, fn (Builder $query, string $fund) => $query->where('fund_no', $fund))
            ->when($filters['date_from'] ?? null, fn (Builder $query, string $date) => $query->where('or_date', '>=', $date))
            ->when($filters['date_to'] ?? null, fn (Builder $query, string $date) => $query->where('or_date', '<=', $date));
    }

    /**
     * The mode-specific reference lines of the payment (check, money order, LDDAP, EFT).
     *
     * @return list<array{label: string, value: ?string}>
     */
    public function paymentDetails(): array
    {
        $date = fn (?CarbonInterface $d) => $d?->format('m/d/Y');

        return match ($this->trans_type) {
            PaymentMode::Check => [['label' => 'Drawee Bank', 'value' => $this->chk_bank], ['label' => 'Check No.', 'value' => $this->chk_no], ['label' => 'Check Date', 'value' => $date($this->chk_date)]],
            PaymentMode::MoneyOrder => [['label' => 'MO No.', 'value' => $this->mo_no], ['label' => 'MO Date', 'value' => $date($this->mo_date)]],
            PaymentMode::Lddap => [['label' => 'LDDAP No.', 'value' => $this->lddap_no], ['label' => 'LDDAP Date', 'value' => $date($this->lddap_date)]],
            PaymentMode::Eft => [['label' => 'EFT Source', 'value' => $this->eft_source], ['label' => 'Reference No.', 'value' => $this->eft_ref_no], ['label' => 'EFT Date', 'value' => $date($this->eft_date)]],
            default => [],
        };
    }
}
