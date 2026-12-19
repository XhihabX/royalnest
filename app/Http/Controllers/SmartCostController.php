<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Consumption;
use App\Models\DailySale;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\EmployeeAttendance;
use App\Models\FinancialAccount;
use App\Models\OperatingExpense;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\SalaryPayment;
use App\Models\SavedCostTemplate;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Services\CashReconciliationService;
use App\Services\SmartCostService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SmartCostController extends Controller
{
    public function __construct(
        protected SmartCostService $smartCostService,
        protected CashReconciliationService $cashReconciliationService
    ) {}

    public function index(Request $request): Response
    {
        $search = $request->query('search');
        $date = $request->query('date', now()->toDateString());

        $templates = $this->smartCostService->getTemplates($search);

        $products = Product::where('is_active', true)
            ->with(['unitConversions', 'category'])
            ->orderBy('name')
            ->get();

        $categories = Category::where('is_active', true)->orderBy('name')->get();
        $suppliers = Supplier::where(fn ($q) => $q->where('is_active', true)->orWhere('status', 'active'))
            ->with([
                'products',
                'purchases' => fn ($q) => $q->where(fn ($sq) => $sq->whereNull('reversal_status')->orWhere('reversal_status', '!=', 'voided'))
                    ->where('status', '!=', 'cancelled')
                    ->whereRaw('paid_amount < total_amount')
                    ->with('paymentAllocations')
                    ->orderBy('purchase_date', 'asc'),
            ])
            ->orderBy('name')
            ->get()
            ->map(function ($supplier) {
                $supplier->setRelation(
                    'purchases',
                    $supplier->purchases->filter(fn ($p) => $p->due_amount > 0)->values()
                );

                return $supplier;
            });

        $employees = Employee::where(fn ($q) => $q->where('is_active', true)->orWhere('status', 'active'))
            ->with(['salaryPayments', 'attendances', 'advances'])
            ->orderBy('name')
            ->get()
            ->map(function ($emp) {
                $monthlyAgreed = (float) $emp->agreed_salary;
                $currentMonth = now()->format('Y-m');
                $paidThisMonth = $emp->salaryPayments
                    ->filter(fn ($p): bool => $p->reversal_status === null || $p->reversal_status !== 'voided')
                    ->where('month_year', $currentMonth)
                    ->sum('amount');
                $heldDeposit = 0.00;
                if ((float) $emp->held_salary_amount > 0) {
                    $heldDeposit = (float) $emp->held_salary_amount;
                } elseif ((int) $emp->held_salary_days > 0) {
                    $dailyRate = $emp->salary_type === 'daily' ? $monthlyAgreed : round($monthlyAgreed / 30, 2);
                    $heldDeposit = round($dailyRate * (int) $emp->held_salary_days, 2);
                }
                $accrued = $monthlyAgreed;
                if ($emp->salary_type === 'daily') {
                    $monthAttendances = $emp->attendances->filter(
                        fn ($a): bool => str_starts_with($a->attendance_date->toDateString(), $currentMonth)
                    );
                    $datesGrouped = $monthAttendances->groupBy(fn ($a): string => $a->attendance_date->toDateString());
                    $dailyEarned = 0.0;
                    foreach ($datesGrouped as $dayRecords) {
                        $dailyEarned += EmployeeAttendance::resolveDailyWage($dayRecords, $monthlyAgreed);
                    }
                    $accrued = round($dailyEarned, 2);
                }
                $unpaidPayable = max(0, round($accrued - $paidThisMonth - $heldDeposit, 2));
                $outstandingAdvance = $emp->advances
                    ->filter(fn ($a): bool => $a->reversal_status === null || $a->reversal_status !== 'voided')
                    ->sum('remaining_balance');

                return [
                    'id' => $emp->id,
                    'name' => $emp->name,
                    'employee_id' => $emp->employee_id,
                    'role' => $emp->role,
                    'department' => $emp->department,
                    'salary_type' => $emp->salary_type,
                    'agreed_salary' => $emp->agreed_salary,
                    'unpaid_payable' => $unpaidPayable,
                    'outstanding_advance' => round((float) $outstandingAdvance, 2),
                ];
            });

        $accounts = FinancialAccount::where('is_active', true)->get();

        // Recent costs recorded for the selected date
        $recentPurchases = Purchase::whereDate('purchase_date', $date)
            ->with(['supplier', 'items.product'])
            ->withSum('paymentAllocations', 'allocated_amount')
            ->latest('id')
            ->limit(10)
            ->get();

        $recentExpenses = OperatingExpense::whereDate('expense_date', $date)
            ->with('financialAccount')
            ->latest('id')
            ->limit(15)
            ->get();

        $recentSalaryPayments = SalaryPayment::whereDate('payment_date', $date)
            ->with(['employee', 'account'])
            ->latest('id')
            ->limit(15)
            ->get();

        $recentAdvances = EmployeeAdvance::whereDate('advance_date', $date)
            ->with(['employee', 'account'])
            ->latest('id')
            ->limit(15)
            ->get();

        $recentSupplierPayments = SupplierPayment::whereDate('payment_date', $date)
            ->with(['supplier', 'account'])
            ->latest('id')
            ->limit(15)
            ->get();

        // Instant Daily Summary Calculation for the Selected Date
        $activePurchases = Purchase::whereDate('purchase_date', $date)
            ->where(fn ($q) => $q->whereNull('reversal_status')->orWhere('reversal_status', '!=', 'voided'))
            ->with(['items.product'])
            ->get();

        $rawMaterialPurchases = 0;
        $packagingPurchases = 0;
        $cashPurchasesTotal = 0;
        $duePurchasesTotal = 0;
        foreach ($activePurchases as $p) {
            $paid = (float) $p->paid_amount;
            $due = max(0.0, (float) $p->total_amount - $paid);
            $cashPurchasesTotal += $paid;
            $duePurchasesTotal += $due;
            foreach ($p->items as $item) {
                $itemSubtotal = (float) ($item->subtotal ?? ($item->purchase_quantity * $item->unit_price));
                if ($item->product?->product_type === 'packaging') {
                    $packagingPurchases += $itemSubtotal;
                } else {
                    $rawMaterialPurchases += $itemSubtotal;
                }
            }
        }

        $operatingExpenses = (float) OperatingExpense::whereDate('expense_date', $date)
            ->where(fn ($q) => $q->whereNull('reversal_status')->orWhere('reversal_status', '!=', 'voided'))
            ->sum('amount');

        $supplierPayouts = (float) SupplierPayment::whereDate('payment_date', $date)
            ->where(fn ($q) => $q->whereNull('reversal_status')->orWhere('reversal_status', '!=', 'voided'))
            ->sum('amount');

        $salaryPayouts = (float) SalaryPayment::whereDate('payment_date', $date)
            ->where(fn ($q) => $q->whereNull('reversal_status')->orWhere('reversal_status', '!=', 'voided'))
            ->sum('amount');

        $advancePayouts = (float) EmployeeAdvance::whereDate('advance_date', $date)
            ->where(fn ($q) => $q->whereNull('reversal_status')->orWhere('reversal_status', '!=', 'voided'))
            ->sum('amount');

        $dailySale = DailySale::whereDate('sales_date', $date)
            ->where(fn ($q) => $q->whereNull('reversal_status')->orWhere('reversal_status', '!=', 'voided'))
            ->first();

        $dailyCogs = (float) Consumption::whereDate('consumption_date', $date)->sum('total_cost');

        $dailySummary = [
            'date' => $date,
            'raw_material_purchases' => round($rawMaterialPurchases, 2),
            'packaging_purchases' => round($packagingPurchases, 2),
            'total_purchases' => round($rawMaterialPurchases + $packagingPurchases, 2),
            'cash_purchases_paid' => round($cashPurchasesTotal, 2),
            'due_purchases_unpaid' => round($duePurchasesTotal, 2),
            'operating_expenses' => round($operatingExpenses, 2),
            'supplier_payments' => round($supplierPayouts, 2),
            'salary_payments' => round($salaryPayouts, 2),
            'staff_advances' => round($advancePayouts, 2),
            'total_liability_outflows' => round($supplierPayouts + $salaryPayouts + $advancePayouts, 2),
            'gross_sales' => $dailySale ? (float) $dailySale->total_sales : 0.00,
            'cash_sales' => $dailySale ? (float) $dailySale->cash_sales : 0.00,
            'cogs' => round($dailyCogs, 2),
        ];

        return Inertia::render('Costs/Index', [
            'templates' => $templates,
            'products' => $products,
            'categories' => $categories,
            'suppliers' => $suppliers,
            'employees' => $employees,
            'accounts' => $accounts,
            'recentPurchases' => $recentPurchases,
            'recentExpenses' => $recentExpenses,
            'recentSalaryPayments' => $recentSalaryPayments,
            'recentAdvances' => $recentAdvances,
            'recentSupplierPayments' => $recentSupplierPayments,
            'cashOutflows' => (function () use ($date): array {
                $rec = $this->cashReconciliationService->getReconciliationData($date);

                return [
                    'yesterday_cash' => round((float) $rec['yesterday_closing_cash'], 2),
                    'total' => round((float) $rec['today_cash_payments'], 2),
                    'items' => collect($rec['payments_breakdown'] ?? [])
                        ->map(fn ($txn) => [
                            'id' => $txn->id,
                            'label' => $txn->notes ?: 'ক্যাশ প্রদান',
                            'amount' => round((float) $txn->amount, 2),
                            'reference_type' => $txn->reference_type ? class_basename($txn->reference_type) : null,
                        ])
                        ->values()
                        ->all(),
                ];
            })(),
            'dailySummary' => $dailySummary,
            'selectedDate' => $date,
            'filters' => [
                'search' => $search ?? '',
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'transaction_type' => 'required|in:purchase,consumption,expense,salary_payment,salary_advance,supplier_payment,other',
            'transaction_date' => 'required|date',
            'name' => 'nullable|string|max:255',
            'payee' => 'nullable|string|max:255',
            'product_id' => 'nullable|exists:products,id',
            'category_id' => 'nullable|exists:categories,id',
            'supplier_id' => 'nullable|exists:suppliers,id',
            'employee_id' => 'nullable|exists:employees,id',
            'expense_category' => 'nullable|string|max:50',
            'quantity' => 'nullable|numeric|min:0.0001',
            'unit' => 'nullable|string|max:20',
            'unit_price' => 'nullable|numeric|min:0',
            'amount' => 'nullable|numeric|min:0',
            'paid_amount' => 'nullable|numeric|min:0',
            'payment_account_id' => 'nullable|exists:financial_accounts,id',
            'is_purchase_and_consume' => 'nullable|boolean',
            'recover_advances' => 'nullable|boolean',
            'salary_month' => 'nullable|string|max:7',
            'notes' => 'nullable|string|max:1000',
            'save_as_template' => 'nullable|boolean',
            'template_id' => 'nullable|exists:saved_cost_templates,id',
            'is_favorite' => 'nullable|boolean',
            'idempotency_key' => 'nullable|string|max:64',
            'allocations' => 'nullable|array',
            'allocations.*.purchase_id' => 'required_with:allocations|exists:purchases,id',
            'allocations.*.amount' => 'required_with:allocations|numeric|min:0.01',
        ]);

        $type = $validated['transaction_type'];
        if ($type === 'purchase' && empty($validated['product_id'])) {
            throw ValidationException::withMessages([
                'product_id' => 'বাজার এন্ট্রির জন্য পণ্য নির্বাচন করা আবশ্যক।',
            ]);
        }
        if (in_array($type, ['salary_payment', 'salary_advance'], true) && empty($validated['employee_id'])) {
            throw ValidationException::withMessages([
                'employee_id' => 'স্টাফ পেমেন্ট বা অগ্রিমের জন্য স্টাফের নাম নির্বাচন করা আবশ্যক।',
            ]);
        }
        if ($type === 'supplier_payment' && empty($validated['supplier_id'])) {
            throw ValidationException::withMessages([
                'supplier_id' => 'পুরানো বিল শোধের জন্য মহাজনের নাম নির্বাচন করা আবশ্যক।',
            ]);
        }

        $userId = auth()->id() ?: 1;
        $idempotencyKey = $request->input('idempotency_key')
            ?: md5($userId.json_encode($request->only([
                'transaction_type',
                'transaction_date',
                'product_id',
                'supplier_id',
                'employee_id',
                'amount',
                'paid_amount',
                'quantity',
                'unit_price',
                'payment_account_id',
            ])));

        $lockKey = 'cost_entry_lock_'.$idempotencyKey;
        if (Cache::has($lockKey)) {
            return redirect()->back()->with('warning', 'This transaction was just submitted. Duplicate processing blocked.');
        }

        Cache::put($lockKey, true, now()->addSeconds(3));

        $result = $this->smartCostService->recordCost($validated, $userId);

        return redirect()->back()->with('success', $result['message']);
    }

    /**
     * Atomically record multiple cost/purchase/staff entries from the Bulk Queue or Bulk Voice Import.
     */
    public function storeBulk(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'transaction_date' => 'required|date',
            'entries' => 'required|array|min:1|max:100',
            'entries.*.transaction_type' => 'required|in:purchase,expense,salary_payment,salary_advance,supplier_payment,other',
            'entries.*.name' => 'nullable|string|max:255',
            'entries.*.payee' => 'nullable|string|max:255',
            'entries.*.product_id' => 'nullable|exists:products,id',
            'entries.*.supplier_id' => 'nullable|exists:suppliers,id',
            'entries.*.employee_id' => 'nullable|exists:employees,id',
            'entries.*.expense_category' => 'nullable|string|max:50',
            'entries.*.quantity' => 'nullable|numeric|min:0.0001',
            'entries.*.unit' => 'nullable|string|max:20',
            'entries.*.unit_price' => 'nullable|numeric|min:0',
            'entries.*.amount' => 'nullable|numeric|min:0',
            'entries.*.paid_amount' => 'nullable|numeric|min:0',
            'entries.*.payment_account_id' => 'nullable|exists:financial_accounts,id',
            'entries.*.is_purchase_and_consume' => 'nullable|boolean',
            'entries.*.notes' => 'nullable|string|max:500',
        ]);

        $date = $validated['transaction_date'];
        $userId = auth()->id() ?: 1;
        $entries = $validated['entries'];
        $defaultCash = FinancialAccount::where('type', 'cash')->where('is_active', true)->first();
        $defaultCashId = $defaultCash ? $defaultCash->id : null;

        DB::transaction(function () use ($entries, $date, $userId, $defaultCashId) {
            foreach ($entries as $entry) {
                $type = $entry['transaction_type'];

                // If a bulk/voice row has no matched inventory product, record cleanly as an operating expense
                if ($type === 'purchase' && empty($entry['product_id'])) {
                    $type = 'expense';
                    $entry['expense_category'] = $entry['expense_category'] ?: 'other';
                    $qty = (float) ($entry['quantity'] ?? 1);
                    $unitPrice = (float) ($entry['unit_price'] ?? 0);
                    $entry['amount'] = ! empty($entry['amount']) ? (float) $entry['amount'] : round($qty * $unitPrice, 2);
                    $entry['payee'] = $entry['name'] ?? ($entry['notes'] ?? 'খুচরা বাজার');
                }

                // Skip zero-amount expense rows safely
                if ($type === 'expense' && (float) ($entry['amount'] ?? 0) <= 0) {
                    continue;
                }

                // Guard required foreign keys so missing selections return clean 422 instead of 404
                if (in_array($type, ['salary_payment', 'salary_advance'], true) && empty($entry['employee_id'])) {
                    throw ValidationException::withMessages([
                        'entries' => 'স্টাফ পেমেন্ট বা অগ্রিমের জন্য স্টাফের নাম নির্বাচন করা আবশ্যক।',
                    ]);
                }
                if ($type === 'supplier_payment' && empty($entry['supplier_id'])) {
                    throw ValidationException::withMessages([
                        'entries' => 'পুরানো বিল শোধের জন্য মহাজনের নাম নির্বাচন করা আবশ্যক।',
                    ]);
                }

                $payload = array_merge($entry, [
                    'transaction_type' => $type,
                    'transaction_date' => $date,
                    'salary_month' => substr($date, 0, 7),
                    'payment_account_id' => ! empty($entry['payment_account_id']) ? (int) $entry['payment_account_id'] : $defaultCashId,
                ]);

                $this->smartCostService->recordCost($payload, $userId);
            }
        });

        $count = count($entries);

        return redirect()->back()->with('success', "{$count}টি এন্ট্রি একসাথে সেভ ও সিঙ্ক হয়েছে।");
    }

    public function toggleFavorite(SavedCostTemplate $template): RedirectResponse
    {
        $template->is_favorite = ! $template->is_favorite;
        $template->save();

        return redirect()->back()->with('success', 'Favorite shortcut updated.');
    }

    public function destroyTemplate(SavedCostTemplate $template): RedirectResponse
    {
        $template->update(['is_active' => false]);

        return redirect()->back()->with('success', 'Cost template removed.');
    }
}
