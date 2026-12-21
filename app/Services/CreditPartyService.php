<?php

namespace App\Services;

use App\Models\AccountTransaction;
use App\Models\CreditParty;
use App\Models\CreditPartyTransaction;
use App\Models\FinancialAccount;
use App\Models\Supplier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreditPartyService
{
    public function __construct(
        protected FinancialAccountService $financialAccountService
    ) {}

    /**
     * Create a new credit party (nearby shopkeeper / regular customer / party).
     *
     * @param  array<string, mixed>  $data
     */
    public function createParty(array $data): CreditParty
    {
        $opening = round(max(0.0, (float) ($data['opening_balance'] ?? 0)), 2);

        return CreditParty::create([
            'name' => trim((string) $data['name']),
            'shop_name' => ! empty($data['shop_name']) ? trim((string) $data['shop_name']) : null,
            'phone' => ! empty($data['phone']) ? trim((string) $data['phone']) : null,
            'address' => ! empty($data['address']) ? trim((string) $data['address']) : null,
            'party_type' => $data['party_type'] ?? 'shopkeeper',
            'opening_balance' => $opening,
            'current_balance' => $opening,
            'notes' => ! empty($data['notes']) ? trim((string) $data['notes']) : null,
            'is_active' => true,
        ]);
    }

    /**
     * Update party profile details (never mutates current_balance directly).
     *
     * @param  array<string, mixed>  $data
     */
    public function updateParty(CreditParty $party, array $data): CreditParty
    {
        $party->update([
            'name' => trim((string) $data['name']),
            'shop_name' => ! empty($data['shop_name']) ? trim((string) $data['shop_name']) : null,
            'phone' => ! empty($data['phone']) ? trim((string) $data['phone']) : null,
            'address' => ! empty($data['address']) ? trim((string) $data['address']) : null,
            'party_type' => $data['party_type'] ?? $party->party_type,
            'notes' => ! empty($data['notes']) ? trim((string) $data['notes']) : null,
        ]);

        return $party->fresh();
    }

    /**
     * Record a credit / due food bill for a party (adds to party receivable & today's credit sales).
     */
    public function recordDueBill(
        int $partyId,
        float $amount,
        string $date,
        ?string $notes = null,
        ?int $userId = null
    ): CreditPartyTransaction {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'বাকির পরিমাণ অবশ্যই ০ টাকার বেশি হতে হবে।',
            ]);
        }

        return DB::transaction(function () use ($partyId, $amount, $date, $notes, $userId) {
            $party = CreditParty::lockForUpdate()->findOrFail($partyId);
            $party->current_balance = round((float) $party->current_balance + $amount, 2);
            $party->save();

            return CreditPartyTransaction::create([
                'credit_party_id' => $party->id,
                'type' => 'due_bill',
                'transaction_date' => $date,
                'amount' => $amount,
                'notes' => $notes ? trim($notes) : 'বাকি বিল',
                'created_by' => $userId ?? (auth()->id() ?: 1),
            ]);
        });
    }

    /**
     * Record a due collection from a party (reduces receivable, deposits to account as non-sale receipt).
     */
    public function recordCollection(
        int $partyId,
        float $amount,
        string $date,
        int $financialAccountId,
        ?string $notes = null,
        ?int $userId = null
    ): CreditPartyTransaction {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'আদায়ের পরিমাণ অবশ্যই ০ টাকার বেশি হতে হবে।',
            ]);
        }

        return DB::transaction(function () use ($partyId, $amount, $date, $financialAccountId, $notes, $userId) {
            $party = CreditParty::lockForUpdate()->findOrFail($partyId);
            $account = FinancialAccount::findOrFail($financialAccountId);
            $paymentMethod = match ($account->type) {
                'cash' => 'cash',
                'bank' => 'bank',
                'bkash', 'nagad' => 'mfs',
                default => 'other',
            };

            $party->current_balance = round((float) $party->current_balance - $amount, 2);
            $party->save();

            $txn = CreditPartyTransaction::create([
                'credit_party_id' => $party->id,
                'type' => 'collection',
                'transaction_date' => $date,
                'amount' => $amount,
                'financial_account_id' => $account->id,
                'payment_method' => $paymentMethod,
                'notes' => $notes ? trim($notes) : 'বাকি আদায়',
                'created_by' => $userId ?? (auth()->id() ?: 1),
            ]);

            $label = $party->shop_name ? "{$party->name} ({$party->shop_name})" : $party->name;
            $this->financialAccountService->deposit(
                accountId: $account->id,
                amount: $amount,
                date: $date,
                referenceType: CreditPartyTransaction::class,
                referenceId: $txn->id,
                userId: $userId ?? (auth()->id() ?: 1),
                notes: "বাকি আদায়: {$label}".($notes ? " — {$notes}" : '')
            );

            return $txn;
        });
    }

    /**
     * Void a due bill or collection immutably, restoring party balance and financial account ledger.
     */
    public function voidTransaction(CreditPartyTransaction $transaction, string $reason, ?int $userId = null): CreditPartyTransaction
    {
        if ($transaction->reversal_status === 'voided') {
            throw ValidationException::withMessages([
                'transaction' => 'এই এন্ট্রিটি আগেই বাতিল করা হয়েছে।',
            ]);
        }

        return DB::transaction(function () use ($transaction, $reason, $userId) {
            $txn = CreditPartyTransaction::lockForUpdate()->findOrFail($transaction->id);
            $party = CreditParty::lockForUpdate()->findOrFail($txn->credit_party_id);
            $actorId = $userId ?? (auth()->id() ?: 1);
            $amount = round((float) $txn->amount, 2);

            $compensatingId = null;

            if ($txn->type === 'due_bill') {
                $party->current_balance = round((float) $party->current_balance - $amount, 2);
                $party->save();
            } elseif ($txn->type === 'collection') {
                $party->current_balance = round((float) $party->current_balance + $amount, 2);
                $party->save();

                if ($txn->financial_account_id) {
                    // Mark original AccountTransaction as reversed
                    AccountTransaction::where('reference_type', CreditPartyTransaction::class)
                        ->where('reference_id', $txn->id)
                        ->update([
                            'reversal_status' => 'reversed',
                            'reversed_at' => now(),
                            'reversed_by' => $actorId,
                            'reversal_reason' => $reason,
                        ]);

                    $compTxn = $this->financialAccountService->withdraw(
                        accountId: (int) $txn->financial_account_id,
                        amount: $amount,
                        date: now()->toDateString(),
                        referenceType: CreditPartyTransaction::class,
                        referenceId: $txn->id,
                        userId: $actorId,
                        notes: "বাতিল (বাকি আদায়): {$party->name} — {$reason}"
                    );
                    $compTxn->update([
                        'reversal_status' => 'compensating',
                        'reversal_reason' => $reason,
                    ]);
                    $compensatingId = $compTxn->id;
                }
            }

            $txn->update([
                'reversal_status' => 'voided',
                'reversed_at' => now(),
                'reversed_by' => $actorId,
                'reversal_reason' => $reason,
                'compensating_transaction_id' => $compensatingId,
            ]);

            return $txn->fresh();
        });
    }

    /**
     * Find or create the linked CreditParty (খাওয়ার বাকি খাতা) for a Supplier/Party.
     */
    public function findOrCreateForSupplier(Supplier $supplier): CreditParty
    {
        $existing = CreditParty::where('supplier_id', $supplier->id)->first();
        if ($existing) {
            return $existing;
        }

        return CreditParty::create([
            'supplier_id' => $supplier->id,
            'name' => $supplier->name,
            'shop_name' => $supplier->company_name ?: $supplier->category,
            'phone' => $supplier->phone,
            'address' => $supplier->address,
            'party_type' => 'party',
            'opening_balance' => 0.00,
            'current_balance' => 0.00,
            'notes' => 'পার্টি/মহাজনের সাথে যুক্ত খাওয়ার বাকি খাতা',
            'is_active' => true,
        ]);
    }

    /**
     * Settle part/all of a party's dining credit via Contra Offset against their Supplier Payable
     * (no cash moves in/out of the Cash Drawer).
     */
    public function recordContraOffset(
        int $partyId,
        float $amount,
        string $date,
        ?string $notes = null,
        ?int $userId = null
    ): CreditPartyTransaction {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'offset_amount' => 'মাইনাস করার পরিমাণ অবশ্যই ০ টাকার বেশি হতে হবে।',
            ]);
        }

        return DB::transaction(function () use ($partyId, $amount, $date, $notes, $userId) {
            $party = CreditParty::lockForUpdate()->findOrFail($partyId);
            if ($amount > round((float) $party->current_balance, 2) + 0.01) {
                throw ValidationException::withMessages([
                    'offset_amount' => "খাওয়ার বাকির (৳{$party->current_balance}) চেয়ে বেশি মাইনাস করা যাবে না।",
                ]);
            }

            $party->current_balance = max(0.0, round((float) $party->current_balance - $amount, 2));
            $party->save();

            return CreditPartyTransaction::create([
                'credit_party_id' => $party->id,
                'type' => 'collection',
                'transaction_date' => $date,
                'amount' => $amount,
                'financial_account_id' => null,
                'payment_method' => 'contra_offset',
                'notes' => $notes ? trim($notes) : 'পার্টির বিল থেকে খাওয়ার বাকি কাটাকাটি',
                'created_by' => $userId ?? (auth()->id() ?: 1),
            ]);
        });
    }

    /**
     * Get total active credit sales (due bills) for a given date.
     */
    public function getDailyCreditSales(string $date): float
    {
        return round((float) CreditPartyTransaction::whereDate('transaction_date', $date)
            ->where('type', 'due_bill')
            ->where(fn ($q) => $q->whereNull('reversal_status')->orWhere('reversal_status', '!=', 'voided'))
            ->sum('amount'), 2);
    }

    /**
     * Get total active credit collections for a given date.
     */
    public function getDailyCollections(string $date): float
    {
        return round((float) CreditPartyTransaction::whereDate('transaction_date', $date)
            ->where('type', 'collection')
            ->where(fn ($q) => $q->whereNull('reversal_status')->orWhere('reversal_status', '!=', 'voided'))
            ->sum('amount'), 2);
    }
}
