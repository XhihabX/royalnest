<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DailyCostPreset extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'category',
        'default_amount',
        'is_required_daily',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'default_amount' => 'decimal:2',
        'is_required_daily' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];
}
