<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A fiscal year groups twelve (or fewer) fiscal periods into a named year,
 * e.g. "2026" or "2027". Only one year is current at a time -- the year whose
 * data the user is viewing -- and switching years re-scopes every balance,
 * ledger and statement to that year's periods plus that year's opening
 * balances.
 *
 * Closing a year copies each entity's closing balance into the next year as
 * its opening balance, so the new year starts standing but without history.
 */
class FiscalYear extends Model
{
    use Auditable;

    protected $fillable = [
        'name', 'start_date', 'end_date', 'is_current', 'is_closed',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'is_current' => 'boolean',
            'is_closed' => 'boolean',
        ];
    }

    public function periods(): HasMany
    {
        return $this->hasMany(FiscalPeriod::class, 'fiscal_year_id')->orderBy('start_date');
    }

    /**
     * The year whose data is currently being viewed, resolved from the session.
     */
    public static function current(): ?self
    {
        $id = session('active_fiscal_year_id');

        if (! $id) {
            // Fall back to the year marked current, or the latest closed/open year.
            return self::where('is_current', true)->first()
                ?? self::query()->orderByDesc('end_date')->first();
        }

        return self::find($id);
    }

    /**
     * Whether this year contains the given date.
     */
    public function contains(mixed $date): bool
    {
        $date = $date instanceof \DateTimeInterface
            ? Carbon::instance($date)
            : Carbon::parse((string) $date);

        return $date->betweenIncluded(
            $this->start_date->startOfDay(),
            $this->end_date->endOfDay(),
        );
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('is_closed', false);
    }

    public function scopeClosed(Builder $query): Builder
    {
        return $query->where('is_closed', true);
    }

    public function label(): string
    {
        return $this->name;
    }
}
