<?php

namespace App\Http\Controllers;

use App\Models\Consumption;
use App\Models\DailyClosing;
use App\Models\DailyCostPreset;
use App\Models\DailySale;
use App\Models\EmployeeAdvance;
use App\Models\FinancialAccount;
use App\Models\OperatingExpense;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\SalaryPayment;
use App\Models\StockBatch;
use App\Models\SupplierPayment;
use App\Services\CashReconciliationService;
use App\Services\ConsumptionRevisionService;
use App\Services\ConsumptionService;
use App\Services\DailySalesService;
use App\Services\ProfitLossService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ProfitCalculatorController extends Controller
{
    public function __construct(
        protected ConsumptionService $consumptionService,
        protected ConsumptionRevisionService $consumptionRevisionService,
        protected ProfitLossService $profitLossService,
        protected DailySalesService $dailySalesService,
        protected CashReconciliationService $cashReconciliationService
    ) {}

    /**
     * Display the Interactive Daily Profit & Loss Calculator.
     */
    public function index(Request $request): Response
    {
        $date = $request->query('date', now()->toDateString());

        // 1. Fetch products with active FIFO batch pricing in 1 single batch query (eliminates N+1)
        $oldestBatchesByProduct = StockBatch::where('is_exhausted', false)
            ->where('remaining_quantity', '>', 0)
            ->orderBy('received_date', 'asc')
            ->orderBy('id', 'asc')
            ->get()
            ->groupBy('product_id')
            ->map(fn ($batches) => $batches->first());

        $products = Product::where('is_active', true)
            ->with('category')
            ->orderBy('name')
            ->get()
            ->map(function ($product) use ($oldestBatchesByProduct) {
                $oldestBatch = $oldestBatchesByProduct->get($product->id);
                $fifoCost = $oldestBatch ? (float) $oldestBatch->unit_cost : (float) $product->cost_price;

                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'code' => $product->code,
                    'base_unit' => $product->base_unit,
                    'current_stock' => (float) $product->current_stock,
                    'fifo_unit_cost' => round($fifoCost, 2),
                    'category_name' => $product->category?->name ?? 'Raw Materials',
                    'available_batch_no' => $oldestBatch?->batch_no ?? 'Default',
                ];
            });

        // 2. Fetch recorded active sales for this date (excluding voided)
        $sale = DailySale::whereDate('sales_date', $date)
            ->where(function ($q) {
                $q->whereNull('reversal_status')->orWhere('reversal_status', '!=', 'voided');
            })
            ->first();
        $salesData = [
            'total_sales' => $sale ? (float) $sale->total_sales : 0.00,
            'cash_sales' => $sale ? (float) $sale->cash_sales : 0.00,
            'bkash_sales' => $sale ? (float) $sale->bkash_sales : 0.00,
            'nagad_sales' => $sale ? (float) $sale->nagad_sales : 0.00,
            'card_bank_sales' => $sale ? (float) $sale->card_bank_sales : 0.00,
            'other_sales' => $sale ? (float) $sale->other_sales : 0.00,
            'is_recorded' => (bool) $sale,
        ];

        // 3. Fetch already recorded kitchen usage/consumptions for this date
        $recordedConsumptions = Consumption::whereDate('consumption_date', $date)
            ->with(['items.product', 'creator'])
            ->latest('id')
            ->get();

        $alreadyConsumedTotal = (float) $recordedConsumptions->sum('total_cost');

        // 4. Active Operating Expenses for this date (excluding voided)
        $operatingExpenses = OperatingExpense::whereDate('expense_date', $date)
            ->where(function ($q) {
                $q->whereNull('reversal_status')->orWhere('reversal_status', '!=', 'voided');
            })
            ->with('financialAccount')
            ->get();
        $operatingExpensesTotal = (float) $operatingExpenses->sum('amount');

        // 5. Daily Staff Salary Cost Accrual from ProfitLossService
        $dailySummary = $this->profitLossService->getDailySummary($date);
        $staffSalaryCost = (float) ($dailySummary['operating_costs']['salary_cost'] ?? 0.00);
        $consumablesAllocated = (float) ($dailySummary['cost_of_materials']['consumables_allocated'] ?? 0.00);
        $wastageCost = (float) ($dailySummary['operating_costs']['wastage_cost'] ?? 0.00);

        // 6. Accounts, Cash Context, Daily Presets & Saved Closing Sheet
        $accounts = FinancialAccount::where('is_active', true)->get();
        $cashRec = $this->cashReconciliationService->getReconciliationData($date);
        $presets = DailyCostPreset::where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
        $closing = DailyClosing::whereDate('closing_date', $date)->first();

        // Unified List 1 entries (all active today's transactions) ready for 1-tap import into P&L List 2
        $importableEntries = [];

        $todayPurchases = Purchase::whereDate('purchase_date', $date)
            ->where(fn ($q) => $q->whereNull('reversal_status')->orWhere('reversal_status', '!=', 'voided'))
            ->with(['supplier', 'items.product'])
            ->withSum('paymentAllocations', 'allocated_amount')
            ->orderBy('id')
            ->get();

        foreach ($todayPurchases as $p) {
            $total = round((float) $p->total_amount, 2);
            $paid = round((float) $p->paid_amount, 2);
            $due = max(0.0, round($total - $paid, 2));
            $isDue = $due > 0.01;
            $itemsText = $p->items->map(fn ($it) => ($it->product?->name ?? 'পণ্য').' ('.((float) $it->purchase_quantity).' '.$it->purchase_unit.')')->implode(', ');
            $importableEntries[] = [
                'key' => "purchase-{$p->id}",
                'source_type' => 'purchase',
                'source_id' => $p->id,
                'label' => $itemsText ?: ($p->supplier?->name ?? 'বাজার'),
                'sublabel' => $isDue
                    ? ($p->supplier?->name ? "{$p->supplier->name} • বাকি ৳".number_format($due, 0) : 'বাকি ৳'.number_format($due, 0))
                    : ($p->supplier?->name ?: 'নগদ বাজার'),
                'badge' => $isDue ? 'due_purchase' : 'cash_purchase',
                'badge_label' => $isDue ? 'বাকি বাজার' : 'নগদ বাজার',
                'amount' => $total,
                'paid_amount' => $paid,
                'is_cash_out' => $paid > 0,
                'recommended' => false,
                'dimmed' => (bool) $p->is_purchase_and_consume,
                'hint' => $p->is_purchase_and_consume ? 'আজই শেষ — স্টক খরচে যোগ আছে' : 'স্টকে যুক্ত — চাইলে নিন',
            ];
        }

        foreach ($operatingExpenses as $e) {
            $importableEntries[] = [
                'key' => "expense-{$e->id}",
                'source_type' => 'expense',
                'source_id' => $e->id,
                'label' => $e->payee ?: ($e->notes ?: $e->category),
                'sublabel' => $e->financialAccount?->name ?? 'ক্যাশ',
                'badge' => 'expense',
                'badge_label' => 'সাধারণ খরচ',
                'amount' => round((float) $e->amount, 2),
                'paid_amount' => round((float) $e->amount, 2),
                'is_cash_out' => ($e->financialAccount?->type ?? 'cash') === 'cash',
                'recommended' => true,
                'dimmed' => false,
                'hint' => 'সুপারিশকৃত',
            ];
        }

        $todaySupplierPayments = SupplierPayment::whereDate('payment_date', $date)
            ->where(fn ($q) => $q->whereNull('reversal_status')->orWhere('reversal_status', '!=', 'voided'))
            ->with(['supplier', 'account'])
            ->orderBy('id')
            ->get();

        foreach ($todaySupplierPayments as $sp) {
            $importableEntries[] = [
                'key' => "supplier_payment-{$sp->id}",
                'source_type' => 'supplier_payment',
                'source_id' => $sp->id,
                'label' => ($sp->supplier?->name ?? 'মহাজন').' — পুরানো বিল',
                'sublabel' => $sp->account?->name ?? 'ক্যাশ',
                'badge' => 'old_due',
                'badge_label' => 'পুরানো বিল',
                'amount' => round((float) $sp->amount, 2),
                'paid_amount' => round((float) $sp->amount, 2),
                'is_cash_out' => ($sp->account?->type ?? 'cash') === 'cash',
                'recommended' => false,
                'dimmed' => true,
                'hint' => 'আগের বিল (সাধারণত বাদ)',
            ];
        }

        $todaySalaries = SalaryPayment::whereDate('payment_date', $date)
            ->where(fn ($q) => $q->whereNull('reversal_status')->orWhere('reversal_status', '!=', 'voided'))
            ->with(['employee', 'account'])
            ->orderBy('id')
            ->get();

        foreach ($todaySalaries as $s) {
            $importableEntries[] = [
                'key' => "salary-{$s->id}",
                'source_type' => 'salary_payment',
                'source_id' => $s->id,
                'label' => 'বেতন: '.($s->employee?->name ?? 'স্টাফ'),
                'sublabel' => $s->account?->name ?? 'ক্যাশ',
                'badge' => 'staff',
                'badge_label' => 'স্টাফ পেমেন্ট',
                'amount' => round((float) $s->amount, 2),
                'paid_amount' => round((float) $s->amount, 2),
                'is_cash_out' => ($s->account?->type ?? 'cash') === 'cash',
                'recommended' => false,
                'dimmed' => true,
                'hint' => 'হাজিরা বিল অটো যোগ আছে',
            ];
        }

        $todayAdvances = EmployeeAdvance::whereDate('advance_date', $date)
            ->where(fn ($q) => $q->whereNull('reversal_status')->orWhere('reversal_status', '!=', 'voided'))
            ->with(['employee', 'account'])
            ->orderBy('id')
            ->get();

        foreach ($todayAdvances as $a) {
            $importableEntries[] = [
                'key' => "advance-{$a->id}",
                'source_type' => 'salary_advance',
                'source_id' => $a->id,
                'label' => 'অগ্রিম: '.($a->employee?->name ?? 'স্টাফ'),
                'sublabel' => $a->account?->name ?? 'ক্যাশ',
                'badge' => 'staff',
                'badge_label' => 'স্টাফ অগ্রিম',
                'amount' => round((float) $a->amount, 2),
                'paid_amount' => round((float) $a->amount, 2),
                'is_cash_out' => ($a->account?->type ?? 'cash') === 'cash',
                'recommended' => false,
                'dimmed' => true,
                'hint' => 'হাজিরা বিল অটো যোগ আছে',
            ];
        }

        return Inertia::render('Calculator/Daily', [
            'date' => $date,
            'products' => $products,
            'salesData' => $salesData,
            'recordedConsumptions' => $recordedConsumptions,
            'alreadyConsumedTotal' => round($alreadyConsumedTotal, 2),
            'operatingExpenses' => $operatingExpenses,
            'operatingExpensesTotal' => round($operatingExpensesTotal, 2),
            'staffSalaryCost' => round($staffSalaryCost, 2),
            'consumablesAllocated' => round($consumablesAllocated, 2),
            'wastageCost' => round($wastageCost, 2),
            'accounts' => $accounts,
            'cashContext' => [
                'yesterday_cash' => round((float) $cashRec['yesterday_closing_cash'], 2),
                'opening_cash' => round((float) $cashRec['opening_cash'], 2),
                'today_cash_outflows' => round((float) $cashRec['today_cash_payments'], 2),
                'other_cash_receipts' => round((float) $cashRec['other_cash_receipts'], 2),
                'today_credit_sales' => round((float) ($cashRec['today_credit_sales'] ?? 0), 2),
                'today_due_collections' => round((float) ($cashRec['today_due_collections'] ?? 0), 2),
                'counted_closing_cash' => $cashRec['counted_closing_cash'],
                'cash_outflow_items' => collect($cashRec['payments_breakdown'] ?? [])
                    ->map(fn ($txn) => [
                        'id' => $txn->id,
                        'label' => $txn->notes ?: 'ক্যাশ প্রদান',
                        'amount' => round((float) $txn->amount, 2),
                    ])
                    ->values()
                    ->all(),
            ],
            'presets' => $presets,
            'closing' => $closing,
            'importableEntries' => $importableEntries,
        ]);
    }

    /**
     * Save daily raw material usage and synchronize sales and profits.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'date' => 'required|date',
            'consumption_id' => 'nullable|exists:consumptions,id',
            'sales' => 'nullable|array',
            'sales.total_sales' => 'nullable|numeric|min:0',
            'sales.cash_sales' => 'nullable|numeric|min:0',
            'sales.bkash_sales' => 'nullable|numeric|min:0',
            'sales.nagad_sales' => 'nullable|numeric|min:0',
            'sales.card_bank_sales' => 'nullable|numeric|min:0',
            'sales.other_sales' => 'nullable|numeric|min:0',
            'items' => 'nullable|array',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity_used' => 'required|numeric|min:0.0001',
            'notes' => 'nullable|string|max:500',
        ]);

        $userId = auth()->id() ?: 1;
        $date = $validated['date'];

        DB::transaction(function () use ($date, $validated, $userId) {
            // 1. Record or Revise Ingredient Consumption via FIFO if any items provided
            if (! empty($validated['items'])) {
                $normalizedItems = collect($validated['items'])
                    ->map(fn ($it) => [
                        'product_id' => (int) $it['product_id'],
                        'quantity_used' => round((float) $it['quantity_used'], 4),
                    ])
                    ->sortBy('product_id')
                    ->values()
                    ->toArray();

                $itemsHash = md5(json_encode($normalizedItems));
                $expectedNoteTag = "[Payload:{$itemsHash}]";
                $notePrefix = ! empty($validated['notes']) ? $validated['notes'].' ' : 'Daily P&L Calculator Usage ';
                $finalNote = $notePrefix.$expectedNoteTag;

                if (! empty($validated['consumption_id'])) {
                    // Corrective revision: restore old batches and re-consume with new quantities
                    $existingConsumption = Consumption::findOrFail($validated['consumption_id']);
                    $this->consumptionRevisionService->reviseConsumption(
                        existing: $existingConsumption,
                        newItems: $validated['items'],
                        userId: $userId,
                        notes: $finalNote
                    );
                } else {
                    // Additive / new consumption: check payload hash to prevent duplicate submission
                    $alreadyExecuted = Consumption::whereDate('consumption_date', $date)
                        ->where(function ($q) use ($expectedNoteTag, $itemsHash) {
                            $q->where('notes', 'like', "%{$expectedNoteTag}%")
                                ->orWhere('payload_hash', $itemsHash);
                        })
                        ->exists();

                    if (! $alreadyExecuted) {
                        $this->consumptionService->recordConsumption(
                            date: $date,
                            items: $validated['items'],
                            userId: $userId,
                            notes: $finalNote
                        );
                    }
                }
            }

            // 2. Authoritative Daily Sale persistence and account synchronization via DailySalesService
            if (! empty($validated['sales'])) {
                $salesData = $validated['sales'];
                $totalSales = (float) ($salesData['total_sales'] ?? 0);
                $cashSales = (float) ($salesData['cash_sales'] ?? 0);
                $bkashSales = (float) ($salesData['bkash_sales'] ?? 0);
                $nagadSales = (float) ($salesData['nagad_sales'] ?? 0);
                $cardSales = (float) ($salesData['card_bank_sales'] ?? 0);
                $otherSales = (float) ($salesData['other_sales'] ?? 0);

                $this->dailySalesService->recordDailySale([
                    'sales_date' => $date,
                    'total_sales' => $totalSales,
                    'cash_sales' => $cashSales,
                    'bkash_sales' => $bkashSales,
                    'nagad_sales' => $nagadSales,
                    'card_bank_sales' => $cardSales,
                    'other_sales' => $otherSales,
                    'notes' => 'Saved via Daily P&L Calculator',
                    'source' => 'calculator',
                ], $userId);
            }
        });

        return redirect()->back()->with('success', "Daily raw material usage & sales for {$date} saved and synchronized successfully.");
    }

    /**
     * Save a reusable daily fixed-cost preset (e.g. rent, gas, electricity).
     */
    public function storePreset(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'category' => 'nullable|string|max:60',
            'default_amount' => 'required|numeric|min:0',
            'is_required_daily' => 'nullable|boolean',
        ]);

        DailyCostPreset::create([
            'name' => trim($validated['name']),
            'category' => $validated['category'] ?? 'preset',
            'default_amount' => round((float) $validated['default_amount'], 2),
            'is_required_daily' => (bool) ($validated['is_required_daily'] ?? true),
            'is_active' => true,
        ]);

        return redirect()->back()->with('success', 'দৈনিক প্রিসেট সেভ হয়েছে।');
    }

    /**
     * Deactivate a daily fixed-cost preset.
     */
    public function destroyPreset(DailyCostPreset $preset): RedirectResponse
    {
        $preset->update(['is_active' => false]);

        return redirect()->back()->with('success', 'প্রিসেট মুছে ফেলা হয়েছে।');
    }

    /**
     * Save the user's daily P&L closing sheet (selected expenses, presets, extra items, cash count).
     */
    public function saveClosing(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'closing_date' => 'required|date',
            'yesterday_cash' => 'required|numeric|min:0',
            'closing_cash' => 'nullable|numeric|min:0',
            'cash_outflows' => 'required|numeric|min:0',
            'total_sales' => 'required|numeric|min:0',
            'selected_expense_ids' => 'nullable|array',
            'selected_expense_ids.*' => 'integer',
            'selected_presets' => 'nullable|array',
            'selected_presets.*.id' => 'nullable|integer',
            'selected_presets.*.name' => 'required|string|max:120',
            'selected_presets.*.amount' => 'required|numeric|min:0',
            'extra_items' => 'nullable|array',
            'extra_items.*.name' => 'required|string|max:120',
            'extra_items.*.amount' => 'required|numeric|min:0',
            'extra_items.*.source_key' => 'nullable|string|max:80',
            'include_staff_salary' => 'nullable|boolean',
            'include_consumptions' => 'nullable|boolean',
            'total_pnl_cost' => 'required|numeric|min:0',
            'net_profit' => 'required|numeric',
            'notes' => 'nullable|string|max:1000',
        ]);

        $date = $validated['closing_date'];
        $userId = auth()->id() ?: 1;
        $yesterdayCash = round((float) $validated['yesterday_cash'], 2);
        $closingCash = isset($validated['closing_cash']) && $validated['closing_cash'] !== '' && $validated['closing_cash'] !== null
            ? round((float) $validated['closing_cash'], 2)
            : null;
        $cashOutflows = round((float) $validated['cash_outflows'], 2);
        $calculatedCashSales = $closingCash !== null
            ? round(max(0, $closingCash + $cashOutflows - $yesterdayCash), 2)
            : 0.00;

        DailyClosing::updateOrCreate(
            ['closing_date' => $date],
            [
                'yesterday_cash' => $yesterdayCash,
                'closing_cash' => $closingCash,
                'cash_outflows' => $cashOutflows,
                'calculated_cash_sales' => $calculatedCashSales,
                'total_sales' => round((float) $validated['total_sales'], 2),
                'selected_expense_ids' => $validated['selected_expense_ids'] ?? [],
                'selected_presets' => $validated['selected_presets'] ?? [],
                'extra_items' => $validated['extra_items'] ?? [],
                'include_staff_salary' => (bool) ($validated['include_staff_salary'] ?? true),
                'include_consumptions' => (bool) ($validated['include_consumptions'] ?? true),
                'total_pnl_cost' => round((float) $validated['total_pnl_cost'], 2),
                'net_profit' => round((float) $validated['net_profit'], 2),
                'notes' => $validated['notes'] ?? null,
                'created_by' => $userId,
            ]
        );

        // Keep DailyCashReconciliation in sync when user counted today's drawer cash
        if ($closingCash !== null) {
            $this->cashReconciliationService->saveReconciliation([
                'reconciliation_date' => $date,
                'yesterday_closing_cash' => $yesterdayCash,
                'opening_cash' => $yesterdayCash,
                'counted_closing_cash' => $closingCash,
                'today_cash_payments' => $cashOutflows,
                'status' => 'confirmed',
                'notes' => $validated['notes'] ?? 'Saved from Daily Closing Sheet',
            ], $userId);
        }

        return redirect()->back()->with('success', 'আজকের লাভ-লস ক্লোজিং শিট সংরক্ষিত হয়েছে।');
    }
}
