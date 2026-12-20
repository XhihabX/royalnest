<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CreditPartyTransaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'credit_party_id',
        'type',
        'transaction_date',
        'amount',
        'financial_account_id',
        'payment_method',
        'notes',
        'created_by',
        'reversal_status',
        'reversed_at',
        'reversed_by',
        'reversal_reason',
        'compensating_transaction_id',
    ];

    protected $casts = [
        'transaction_date' => 'date:Y-m-d',
        'amount' => 'decimal:2',
        'reversed_at' => 'datetime',
    ];

    public function party(): BelongsTo
    {
        return $this->belongsTo(CreditParty::class, 'credit_party_id');
    }

    public function financialAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
