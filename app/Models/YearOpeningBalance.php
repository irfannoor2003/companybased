<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An entity's opening balance within a specific fiscal year. When a new year
 * is created by copying the previous year's closing balances, one row is
 * inserted per customer / supplier / bank account so the new year starts
 * standing but without any historical documents crossing over.
 */
class YearOpeningBalance extends Model
{
    protected $fillable = [
        'fiscal_year_id', 'entity_type', 'entity_id', 'amount', 'currency',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
        ];
    }

    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class, 'fiscal_year_id');
    }

    public static function for(int $yearId, string $entityType, int $entityId): float
    {
        return (float) static::where('fiscal_year_id', $yearId)
            ->where('entity_type', $entityType)
            ->where('entity_id', $entityId)
            ->value('amount') ?? 0.0;
    }
}
