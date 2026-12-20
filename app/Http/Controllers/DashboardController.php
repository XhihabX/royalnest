<?php

namespace App\Http\Controllers;

use App\Models\CreditParty;
use App\Models\DailyClosing;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\EmployeeAttendance;
use App\Models\FinancialAccount;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\SalaryPayment;
use App\Models\StockLedger;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Services\CashReconciliationService;
use App\Services\EmployeeService;
use App\Services\ProfitLossService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        protected ProfitLossService $profitLossService,
        protected EmployeeService $employeeService,
        protected CashReconciliationService $cashReconciliationService
    ) {}

    public function index(Request $request): Response
    {
        $today = $request->input('date', now()->toDateString());
        $summary = $this->profitLossService->getDailySummary($today);

        // Low stock products
        $lowStockProducts = Product::where('is_active', true)
            ->whereColumn('current_stock', '<=', 'min_reorder_level')
            ->with('category')
            ->get();

        // Accounts
        $accounts = FinancialAccount::where('is_active', true)->get();

        // Recent stock movements
        $recentMovements = StockLedger::with(['product', 'user'])
            ->latest('id')
            ->limit(8)
            ->get();

        // Supplier Cross-Module Stats
        $activeSuppliersCount = Supplier::where('status', 'active')->count();
        $totalSupplierPayable = (float) Supplier::sum('current_balance');
        $recentPurchases = Purchase::with(['supplier', 'creator'])
            ->withSum('paymentAllocations', 'allocated_amount')
            ->latest('purchase_date')
            ->limit(5)
            ->get();
        $recentSupplierPayments = SupplierPayment::with(['supplier', 'account'])->latest('payment_date')->limit(5)->get();

        // Staff & Payroll Cross-Module Stats
        $activeStaffCount = Employee::where('status', 'active')->count();
        $todayAttendances = EmployeeAttendance::where('attendance_date', $today)->get();
        $missingShiftAlerts = $this->employeeService->getMissingAttendanceAlerts($today);
        $attendanceSummary = [
            'present' => $todayAttendances->where('status', 'present')->count(),
            'half_day' => $todayAttendances->where('status', 'half_day')->count(),
            'absent' => $todayAttendances->where('status', 'absent')->count(),
            'leave' => $todayAttendances->where('status', 'leave')->count(),
            'unmarked' => count($missingShiftAlerts),
            'total_active' => $activeStaffCount,
        ];

        $totalStaffAdvances = (float) EmployeeAdvance::where(fn ($q) => $q->whereNull('reversal_status')->orWhere('reversal_status', '!=', 'voided'))
            ->sum('remaining_balance');
        $recentSalaryPayments = SalaryPayment::with(['employee', 'account'])->latest('payment_date')->limit(5)->get();

        // Unified Two-List Overview for the calm home screen
        $cashRec = $this->cashReconciliationService->getReconciliationData($today);
        $closing = DailyClosing::whereDate('closing_date', $today)->first();

        $yesterdayCash = $closing ? (float) $closing->yesterday_cash : (float) $cashRec['yesterday_closing_cash'];
        $currentCash = $closing && $closing->closing_cash !== null
            ? (float) $closing->closing_cash
            : ($cashRec['counted_closing_cash'] !== null
                ? (float) $cashRec['counted_closing_cash']
                : (float) ($cashRec['cash_account']?->current_balance ?? 0.0));

        $recordedSales = (float) ($summary['sales']['total_sales'] ?? 0.0);
        $creditSalesToday = (float) ($cashRec['today_credit_sales'] ?? 0.0);
        $dueCollectionsToday = (float) ($cashRec['today_due_collections'] ?? 0.0);
        $totalPartyReceivable = round((float) CreditParty::where('current_balance', '>', 0)->sum('current_balance'), 2);

        $salesTotal = $closing && (float) $closing->total_sales > 0
            ? (float) $closing->total_sales
            : ($recordedSales > 0 ? $recordedSales : (float) $cashRec['estimated_total_sales']);

        $pnlCostTotal = $closing
            ? (float) $closing->total_pnl_cost
            : round((float) ($summary['cost_of_materials']['total'] ?? 0.0) + (float) ($summary['operating_costs']['total'] ?? 0.0), 2);

        $netProfit = $closing
            ? (float) $closing->net_profit
            : round($salesTotal - $pnlCostTotal, 2);

        $cashOutflowItems = collect($cashRec['payments_breakdown'] ?? [])
            ->map(fn ($txn) => [
                'id' => $txn->id,
                'label' => $txn->notes ?: 'ক্যাশ প্রদান',
                'amount' => round((float) $txn->amount, 2),
                'reference_type' => $txn->reference_type ? class_basename($txn->reference_type) : null,
            ])
            ->values()
            ->all();

        $duePurchasesToday = (float) Purchase::whereDate('purchase_date', $today)
            ->where(fn ($q) => $q->whereNull('reversal_status')->orWhere('reversal_status', '!=', 'voided'))
            ->get()
            ->sum(fn ($p) => max(0.0, (float) $p->total_amount - (float) $p->paid_amount));

        $oldDuePaidToday = (float) SupplierPayment::whereDate('payment_date', $today)
            ->where(fn ($q) => $q->whereNull('reversal_status')->orWhere('reversal_status', '!=', 'voided'))
            ->sum('amount');

        return Inertia::render('Dashboard', [
            'selectedDate' => $today,
            'summary' => $summary,
            'overview' => [
                'yesterday_cash' => round($yesterdayCash, 2),
                'current_cash' => round($currentCash, 2),
                'cash_outflows_total' => round((float) $cashRec['today_cash_payments'], 2),
                'cash_outflow_items' => $cashOutflowItems,
                'sales_total' => round($salesTotal, 2),
                'pnl_cost_total' => round($pnlCostTotal, 2),
                'net_profit' => round($netProfit, 2),
                'stock_consumption_today' => round((float) ($summary['cost_of_materials']['total'] ?? 0.0), 2),
                'staff_salary_today' => round((float) ($summary['operating_costs']['salary_cost'] ?? 0.0), 2),
                'operating_expenses_today' => round((float) ($summary['operating_costs']['operating_expenses'] ?? 0.0), 2),
                'due_purchases_today' => round($duePurchasesToday, 2),
                'old_due_paid_today' => round($oldDuePaidToday, 2),
                'credit_sales_today' => round($creditSalesToday, 2),
                'due_collections_today' => round($dueCollectionsToday, 2),
                'total_party_receivable' => $totalPartyReceivable,
                'has_saved_closing' => (bool) $closing,
            ],
            'lowStockProducts' => $lowStockProducts,
            'accounts' => $accounts,
            'recentMovements' => $recentMovements,
            'supplierStats' => [
                'active_count' => $activeSuppliersCount,
                'total_payable' => round($totalSupplierPayable, 2),
                'recent_purchases' => $recentPurchases,
                'recent_payments' => $recentSupplierPayments,
            ],
            'staffStats' => [
                'active_count' => $activeStaffCount,
                'attendance' => $attendanceSummary,
                'missing_alerts' => $missingShiftAlerts,
                'outstanding_advances' => round($totalStaffAdvances, 2),
                'recent_payments' => $recentSalaryPayments,
            ],
        ]);
    }
}
