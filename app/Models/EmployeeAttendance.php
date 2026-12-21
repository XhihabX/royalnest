<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

class EmployeeAttendance extends Model
{
    use HasFactory;

    protected $fillable = [
        'employee_id',
        'attendance_date',
        'shift',
        'status',
        'wage_amount',
        'notes',
    ];

    protected $casts = [
        'attendance_date' => 'date:Y-m-d',
        'wage_amount' => 'decimal:2',
    ];

    /**
     * Resolve the earned daily wage for a single calendar date from one or more attendance rows.
     * Custom wage overrides take precedence over status-based calculation.
     *
     * @param  Collection<int, self>  $dayRecords
     */
    public static function resolveDailyWage(Collection $dayRecords, float $dailyRate): float
    {
        if ($dayRecords->isEmpty()) {
            return 0.00;
        }

        $overrides = $dayRecords->filter(fn (self $row): bool => $row->wage_amount !== null);
        if ($overrides->isNotEmpty()) {
            return round((float) $overrides->sum('wage_amount'), 2);
        }

        if ($dayRecords->contains(fn (self $row): bool => $row->status === 'present' && $row->shift === 'double')) {
            return round($dailyRate * 2, 2);
        }

        if ($dayRecords->contains('status', 'present')) {
            return round($dailyRate, 2);
        }

        if ($dayRecords->contains('status', 'half_day')) {
            return round($dailyRate * 0.5, 2);
        }

        return 0.00;
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
