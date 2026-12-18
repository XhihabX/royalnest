<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailyClosing extends Model
{
    use HasFactory;

    protected $fillable = [
        'closing_date',
        'yesterday_cash',
        'closing_cash',
        'cash_outflows',
        'calculated_cash_sales',
        'total_sales',
        'selected_expense_ids',
        'selected_presets',
        'extra_items',
        'include_staff_salary',
        'include_consumptions',
        'total_pnl_cost',
        'net_profit',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'closing_date' => 'date:Y-m-d',
        'yesterday_cash' => 'decimal:2',
        'closing_cash' => 'decimal:2',
        'cash_outflows' => 'decimal:2',
        'calculated_cash_sales' => 'decimal:2',
        'total_sales' => 'decimal:2',
        'selected_expense_ids' => 'array',
        'selected_presets' => 'array',
        'extra_items' => 'array',
        'include_staff_salary' => 'boolean',
        'include_consumptions' => 'boolean',
        'total_pnl_cost' => 'decimal:2',
        'net_profit' => 'decimal:2',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
