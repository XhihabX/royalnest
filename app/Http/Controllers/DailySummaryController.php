<?php

namespace App\Http\Controllers;

use App\Models\Consumption;
use App\Models\DailyClosing;
use App\Models\EmployeeAdvance;
use App\Models\OperatingExpense;
use App\Models\Purchase;
use App\Models\SalaryPayment;
use App\Models\SupplierPayment;
use App\Services\CashReconciliationService;
use App\Services\ProfitLossService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DailySummaryController extends Controller
{
    public function __construct(
        protected CashReconciliationService $cashReconciliationService,
        protected ProfitLossService $profitLossService
    ) {}

    /**
     * Render the unified, printable & image-exportable Bangla Daily Summary Report
     * separated strictly into 4 buckets:
     *   1. Cash Purchases (নগদে কেনা)
     *   2. Credit / Due Purchases (বাকিতে কেনা / বিল বাকি)
     *   3. Old Supplier Due Paid (আগের পুরানো বিল শোধ)
     *   4. Other Expenses & Staff Payouts (অন্যান্য খরচ ও স্টাফ)
     */
    public function index(Request $request): Response
    {
        $date = $request->query('date', now()->toDateString());

        $cashRec = $this->cashReconciliationService->getReconciliationData($date);
        $pnl = $this->profitLossService->getDailySummary($date);
        $closing = DailyClosing::whereDate('closing_date', $date)->first();

        $activePurchases = Purchase::whereDate('purchase_date', $date)
            ->where(fn ($q) => $q->whereNull('reversal_status')->orWhere('reversal_status', '!=', 'voided'))
            ->with(['supplier', 'items.product.category'])
            ->orderBy('id')
            ->get();

        $cashPurchases = [];
        $duePurchases = [];
        $cashPurchasesByCategory = [];
        $duePurchasesByCategory = [];

        foreach ($activePurchases as $purchase) {
            $total = round((float) $purchase->total_amount, 2);
            $paid = round((float) $purchase->paid_amount, 2);
            $due = max(0.0, round($total - $paid, 2));
            $isFullyPaid = $due <= 0.01;

            $firstCategory = $purchase->items->first()?->product?->category?->name ?? 'সাধারণ বাজার';
            $itemsSummary = $purchase->items->map(fn ($it) => [
                'name' => $it->product?->name ?? 'পণ্য',
                'qty' => (float) $it->purchase_quantity,
                'unit' => $it->purchase_unit,
                'unit_price' => (float) $it->unit_price,
                'subtotal' => round((float) ($it->subtotal ?? ($it->purchase_quantity * $it->unit_price)), 2),
                'category' => $it->product?->category?->name ?? 'সাধারণ বাজার',
            ])->values()->all();

            $entry = [
                'id' => $purchase->id,
                'invoice_no' => $purchase->invoice_no,
                'supplier' => $purchase->supplier?->name ?? 'খুচরা বাজার',
                'category' => $firstCategory,
                'total' => $total,
                'paid' => $paid,
                'due' => $due,
                'is_purchase_and_consume' => (bool) $purchase->is_purchase_and_consume,
                'items' => $itemsSummary,
            ];

            if ($isFullyPaid) {
                $cashPurchases[] = $entry;
                foreach ($itemsSummary as $it) {
                    $cat = $it['category'];
                    $cashPurchasesByCategory[$cat] = round(($cashPurchasesByCategory[$cat] ?? 0.0) + $it['subtotal'], 2);
                }
            } else {
                $duePurchases[] = $entry;
                foreach ($itemsSummary as $it) {
                    $cat = $it['category'];
                    $duePurchasesByCategory[$cat] = round(($duePurchasesByCategory[$cat] ?? 0.0) + $it['subtotal'], 2);
                }
            }
        }

        $oldDuePayments = SupplierPayment::whereDate('payment_date', $date)
            ->where(fn ($q) => $q->whereNull('reversal_status')->orWhere('reversal_status', '!=', 'voided'))
            ->with(['supplier', 'account'])
            ->orderBy('id')
            ->get()
            ->map(fn ($sp) => [
                'id' => $sp->id,
                'supplier' => $sp->supplier?->name ?? 'মহাজন',
                'account' => $sp->account?->name ?? 'ক্যাশ',
                'amount' => round((float) $sp->amount, 2),
                'notes' => $sp->notes,
            ])->values()->all();

        $operatingExpenses = OperatingExpense::whereDate('expense_date', $date)
            ->where(fn ($q) => $q->whereNull('reversal_status')->orWhere('reversal_status', '!=', 'voided'))
            ->with('financialAccount')
            ->orderBy('id')
            ->get()
            ->map(fn ($e) => [
                'id' => $e->id,
                'label' => $e->payee ?: ($e->notes ?: $e->category),
                'category' => $e->category,
                'account' => $e->financialAccount?->name ?? 'ক্যাশ',
                'amount' => round((float) $e->amount, 2),
            ])->values()->all();

        $salaryPayments = SalaryPayment::whereDate('payment_date', $date)
            ->where(fn ($q) => $q->whereNull('reversal_status')->orWhere('reversal_status', '!=', 'voided'))
            ->with(['employee', 'account'])
            ->orderBy('id')
            ->get()
            ->map(fn ($s) => [
                'id' => $s->id,
                'employee' => $s->employee?->name ?? 'স্টাফ',
                'account' => $s->account?->name ?? 'ক্যাশ',
                'amount' => round((float) $s->amount, 2),
                'notes' => $s->notes,
            ])->values()->all();

        $staffAdvances = EmployeeAdvance::whereDate('advance_date', $date)
            ->where(fn ($q) => $q->whereNull('reversal_status')->orWhere('reversal_status', '!=', 'voided'))
            ->with(['employee', 'account'])
            ->orderBy('id')
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'employee' => $a->employee?->name ?? 'স্টাফ',
                'account' => $a->account?->name ?? 'ক্যাশ',
                'amount' => round((float) $a->amount, 2),
                'reason' => $a->reason,
            ])->values()->all();

        $consumptions = Consumption::whereDate('consumption_date', $date)
            ->with('items.product')
            ->orderBy('id')
            ->get()
            ->flatMap(fn ($c) => $c->items->map(fn ($it) => [
                'name' => $it->product?->name ?? 'পণ্য',
                'qty' => (float) $it->quantity_used,
                'unit' => $it->unit,
                'cost' => round((float) $it->total_cost, 2),
            ]))
            ->values()
            ->all();

        $totals = [
            'cash_purchases' => round(collect($cashPurchases)->sum('total'), 2),
            'due_purchases_total' => round(collect($duePurchases)->sum('total'), 2),
            'due_purchases_paid' => round(collect($duePurchases)->sum('paid'), 2),
            'due_purchases_remaining' => round(collect($duePurchases)->sum('due'), 2),
            'old_due_payments' => round(collect($oldDuePayments)->sum('amount'), 2),
            'operating_expenses' => round(collect($operatingExpenses)->sum('amount'), 2),
            'salary_payments' => round(collect($salaryPayments)->sum('amount'), 2),
            'staff_advances' => round(collect($staffAdvances)->sum('amount'), 2),
            'stock_consumption_cost' => round(collect($consumptions)->sum('cost'), 2),
            'today_cash_outflows' => round((float) $cashRec['today_cash_payments'], 2),
        ];

        $totals['other_expenses_and_staff'] = round(
            $totals['operating_expenses'] + $totals['salary_payments'] + $totals['staff_advances'],
            2
        );

        // If user saved a DailyClosing sheet for this date, use its confirmed P&L breakdown alongside system P&L
        $yesterdayCash = $closing ? (float) $closing->yesterday_cash : (float) $cashRec['yesterday_closing_cash'];
        $currentCash = $closing && $closing->closing_cash !== null
            ? (float) $closing->closing_cash
            : ($cashRec['counted_closing_cash'] !== null
                ? (float) $cashRec['counted_closing_cash']
                : (float) ($cashRec['cash_account']?->current_balance ?? 0.0));

        $recordedSales = (float) ($pnl['sales']['total_sales'] ?? 0.0);
        $salesTotal = $closing && (float) $closing->total_sales > 0
            ? (float) $closing->total_sales
            : ($recordedSales > 0 ? $recordedSales : (float) $cashRec['estimated_total_sales']);

        $pnlCost = $closing
            ? (float) $closing->total_pnl_cost
            : round((float) ($pnl['cost_of_materials']['total'] ?? 0.0) + (float) ($pnl['operating_costs']['total'] ?? 0.0), 2);

        $netProfit = $closing
            ? (float) $closing->net_profit
            : round($salesTotal - $pnlCost, 2);

        return Inertia::render('Reports/DailySummary', [
            'date' => $date,
            'restaurantName' => config('app.name', 'Royal Nest Café & Restaurant'),
            'summary' => [
                'yesterday_cash' => round($yesterdayCash, 2),
                'current_cash' => round($currentCash, 2),
                'cash_is_counted' => ($closing && $closing->closing_cash !== null) || $cashRec['counted_closing_cash'] !== null,
                'sales_total' => round($salesTotal, 2),
                'cash_sales' => round((float) ($pnl['sales']['cash_sales'] ?? 0.0), 2),
                'bkash_sales' => round((float) ($pnl['sales']['bkash_sales'] ?? 0.0), 2),
                'nagad_sales' => round((float) ($pnl['sales']['nagad_sales'] ?? 0.0), 2),
                'card_bank_sales' => round((float) ($pnl['sales']['card_bank_sales'] ?? 0.0), 2),
                'credit_sales' => round((float) ($cashRec['today_credit_sales'] ?? 0.0), 2),
                'due_collections' => round((float) ($cashRec['today_due_collections'] ?? 0.0), 2),
                'estimated_cash_sales' => round((float) $cashRec['estimated_cash_sales'], 2),
                'staff_salary_accrued' => round((float) ($pnl['operating_costs']['salary_cost'] ?? 0.0), 2),
                'pnl_cost' => round($pnlCost, 2),
                'net_profit' => round($netProfit, 2),
                'has_saved_closing' => (bool) $closing,
                'closing_presets' => $closing?->selected_presets ?? [],
                'closing_extra_items' => $closing?->extra_items ?? [],
                'closing_notes' => $closing?->notes,
            ],
            'buckets' => [
                'cash_purchases' => $cashPurchases,
                'cash_purchases_by_category' => $cashPurchasesByCategory,
                'due_purchases' => $duePurchases,
                'due_purchases_by_category' => $duePurchasesByCategory,
                'old_due_payments' => $oldDuePayments,
                'operating_expenses' => $operatingExpenses,
                'salary_payments' => $salaryPayments,
                'staff_advances' => $staffAdvances,
                'consumptions' => $consumptions,
            ],
            'totals' => $totals,
        ]);
    }
}
