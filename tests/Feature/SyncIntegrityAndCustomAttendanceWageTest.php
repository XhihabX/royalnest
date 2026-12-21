<?php

namespace Tests\Feature;

use App\Models\AccountTransaction;
use App\Models\Branch;
use App\Models\Category;
use App\Models\DailyCashReconciliation;
use App\Models\DailySale;
use App\Models\EmployeeAdvance;
use App\Models\FinancialAccount;
use App\Models\OperatingExpense;
use App\Models\Product;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CashReconciliationService;
use App\Services\ConsumptionService;
use App\Services\DailySalesService;
use App\Services\EmployeeService;
use App\Services\ProfitLossService;
use App\Services\PurchaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SyncIntegrityAndCustomAttendanceWageTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected FinancialAccount $cashAccount;

    protected function setUp(): void
    {
        parent::setUp();

        Branch::firstOrCreate(['id' => 1], [
            'name' => 'Main Branch',
            'code' => 'MAIN',
            'currency' => 'BDT',
            'is_active' => true,
        ]);

        $this->user = User::factory()->create([
            'primary_role' => 'owner',
            'is_active' => true,
            'branch_id' => 1,
        ]);

        $this->cashAccount = FinancialAccount::create([
            'name' => 'Main Cash Drawer',
            'type' => 'cash',
            'opening_balance' => 10000.00,
            'current_balance' => 10000.00,
            'is_active' => true,
        ]);
    }

    public function test_custom_attendance_wage_syncs_across_pnl_profile_and_payroll(): void
    {
        $employeeService = app(EmployeeService::class);
        $pnlService = app(ProfitLossService::class);

        $emp = $employeeService->createEmployee([
            'name' => 'Karim',
            'role' => 'Helper',
            'agreed_salary' => 500.00,
            'joining_date' => '2026-12-01',
            'assigned_shift' => 'both',
        ]);

        $this->assertSame('daily', $emp->salary_type);

        // Day 1: Present in both morning & evening shifts (no custom wage) -> counts once = 500
        $employeeService->markAttendance($emp->id, '2026-12-10', 'present', null, 'morning');
        $employeeService->markAttendance($emp->id, '2026-12-10', 'present', null, 'evening');

        // Day 2: Left early -> custom wage 200 (instead of default 500 or 250)
        $employeeService->markAttendance($emp->id, '2026-12-11', 'half_day', 'Left early', 'morning', 200.00);

        // Day 3: Half day (no custom wage) -> 250
        $employeeService->markAttendance($emp->id, '2026-12-12', 'half_day', null, 'morning');

        // Day 4: Absent -> 0
        $employeeService->markAttendance($emp->id, '2026-12-13', 'absent', null, 'morning');

        $this->assertEquals(500.00, $pnlService->getDailySummary('2026-12-10')['operating_costs']['salary_cost']);
        $this->assertEquals(200.00, $pnlService->getDailySummary('2026-12-11')['operating_costs']['salary_cost']);
        $this->assertEquals(250.00, $pnlService->getDailySummary('2026-12-12')['operating_costs']['salary_cost']);
        $this->assertEquals(0.00, $pnlService->getDailySummary('2026-12-13')['operating_costs']['salary_cost']);

        // Range total: 500 + 200 + 250 = 950
        $range = $pnlService->getRangeSummary('2026-12-10', '2026-12-13');
        $this->assertEquals(950.00, $range['salary_cost']);

        // Disburse 400 and void a second mistaken 300 payment
        $employeeService->disburseSalary($emp->id, 400.00, '2026-12-12', $this->cashAccount->id, 'salary_payment', '2026-12', 0, 'Partial', $this->user->id);
        $voidedPayment = $employeeService->disburseSalary($emp->id, 300.00, '2026-12-12', $this->cashAccount->id, 'salary_payment', '2026-12', 0, 'Mistake', $this->user->id);
        $voidedPayment->update(['reversal_status' => 'voided']);

        $profile = $employeeService->getEmployeeProfile($emp->id, '2026-12');
        $this->assertEquals(950.00, $profile['accrued_salary']);
        $this->assertEquals(400.00, $profile['paid_this_month']);
        $this->assertEquals(550.00, $profile['remaining_payable']);

        $payroll = $employeeService->getMonthlyPayrollReport('2026-12');
        $row = collect($payroll['rows'])->firstWhere('id', $emp->id);
        $this->assertNotNull($row);
        $this->assertEquals(950.00, $row['earned_salary']);
        $this->assertEquals(400.00, $row['paid_this_month']);
        $this->assertEquals(550.00, $row['remaining_due']);
    }

    public function test_cash_reconciliation_excludes_reversed_and_compensating_transactions_and_carries_forward_last_closed_cash(): void
    {
        $cashRecService = app(CashReconciliationService::class);
        $dailySalesService = app(DailySalesService::class);

        // Closed on Dec 15 with 5,000; Dec 16 skipped (shop closed)
        DailyCashReconciliation::create([
            'reconciliation_date' => '2026-12-15',
            'yesterday_closing_cash' => 4000.00,
            'opening_cash' => 4000.00,
            'counted_closing_cash' => 5000.00,
            'status' => 'confirmed',
            'created_by' => $this->user->id,
        ]);

        // On Dec 17, record active cash withdrawal of 1,200
        AccountTransaction::create([
            'financial_account_id' => $this->cashAccount->id,
            'transaction_date' => '2026-12-17',
            'type' => 'withdrawal',
            'amount' => 1200.00,
            'balance_before' => 10000.00,
            'balance_after' => 8800.00,
            'reversal_status' => 'active',
            'notes' => 'Real bazaar expense',
            'created_by' => $this->user->id,
        ]);

        // Also record a reversed withdrawal and a compensating withdrawal (e.g. from editing a DailySale)
        $dailySalesService->recordDailySale([
            'sales_date' => '2026-12-17',
            'total_sales' => 3000.00,
            'cash_sales' => 3000.00,
        ], $this->user->id);
        $dailySalesService->recordDailySale([
            'sales_date' => '2026-12-17',
            'total_sales' => 4000.00,
            'cash_sales' => 4000.00,
        ], $this->user->id);

        AccountTransaction::create([
            'financial_account_id' => $this->cashAccount->id,
            'transaction_date' => '2026-12-17',
            'type' => 'withdrawal',
            'amount' => 999.00,
            'balance_before' => 8800.00,
            'balance_after' => 7801.00,
            'reversal_status' => 'reversed',
            'notes' => 'Voided expense',
            'created_by' => $this->user->id,
        ]);

        $data = $cashRecService->getReconciliationData('2026-12-17');

        // Carried forward from Dec 15 across skipped Dec 16
        $this->assertEquals(5000.00, $data['yesterday_closing_cash']);
        $this->assertEquals(5000.00, $data['opening_cash']);
        // Only the real 1,200 withdrawal is counted (not 3,000 compensating sale reversal or 999 reversed)
        $this->assertEquals(1200.00, $data['today_cash_payments']);
        $this->assertEquals(4000.00, $data['today_recorded_cash_sales']);
    }

    public function test_fifo_rice_batch_costing_splits_old_and_new_rates_accurately(): void
    {
        $purchaseService = app(PurchaseService::class);
        $consumptionService = app(ConsumptionService::class);

        $category = Category::create([
            'name' => 'Raw Materials',
            'slug' => 'raw-materials',
            'type' => 'raw_material',
            'is_active' => true,
        ]);

        $supplier = Supplier::create([
            'name' => 'Rice Supplier',
            'company_name' => 'Rice Supplier Ltd',
            'status' => 'active',
            'is_active' => true,
        ]);

        $rice = Product::create([
            'name' => 'Miniket Rice',
            'code' => 'RICE-01',
            'category_id' => $category->id,
            'product_type' => 'raw_material',
            'base_unit' => 'kg',
            'purchase_unit' => 'kg',
            'conversion_factor' => 1,
            'cost_price' => 100.00,
            'current_stock' => 0,
            'is_active' => true,
        ]);

        // Yesterday: buy 10 kg @ 100
        $purchaseService->confirmPurchase([
            'supplier_id' => $supplier->id,
            'invoice_no' => 'INV-R1',
            'purchase_date' => '2026-12-16',
            'paid_amount' => 1000.00,
            'payment_account_id' => $this->cashAccount->id,
        ], [[
            'product_id' => $rice->id,
            'purchase_quantity' => 10,
            'purchase_unit' => 'kg',
            'unit_price' => 100.00,
        ]], $this->user->id);

        // Yesterday: consume 5 kg -> 500, leaving 5 kg @ 100
        $c1 = $consumptionService->recordConsumption('2026-12-16', [[
            'product_id' => $rice->id,
            'quantity_used' => 5,
        ]], $this->user->id, 'Yesterday cooking');
        $this->assertEquals(500.00, (float) $c1->total_cost);

        // Today: buy 10 kg @ 120
        $purchaseService->confirmPurchase([
            'supplier_id' => $supplier->id,
            'invoice_no' => 'INV-R2',
            'purchase_date' => '2026-12-17',
            'paid_amount' => 1200.00,
            'payment_account_id' => $this->cashAccount->id,
        ], [[
            'product_id' => $rice->id,
            'purchase_quantity' => 10,
            'purchase_unit' => 'kg',
            'unit_price' => 120.00,
        ]], $this->user->id);

        // Today: consume 10 kg -> 5 * 100 (500) + 5 * 120 (600) = 1,100
        $c2 = $consumptionService->recordConsumption('2026-12-17', [[
            'product_id' => $rice->id,
            'quantity_used' => 10,
        ]], $this->user->id, 'Today cooking');
        $this->assertEquals(1100.00, (float) $c2->total_cost);

        // Remaining stock: 5 kg @ 120
        $rice->refresh();
        $this->assertEquals(5.0, (float) $rice->current_stock);
        $activeBatches = StockBatch::where('product_id', $rice->id)
            ->where('remaining_quantity', '>', 0)
            ->get();
        $this->assertCount(1, $activeBatches);
        $this->assertEquals(5.0, (float) $activeBatches->first()->remaining_quantity);
        $this->assertEquals(120.00, (float) $activeBatches->first()->unit_cost);
    }

    public function test_profit_calculator_excludes_voided_sales_and_expenses(): void
    {
        DailySale::create([
            'sales_date' => '2026-12-17',
            'total_sales' => 9000.00,
            'cash_sales' => 9000.00,
            'reversal_status' => 'voided',
            'created_by' => $this->user->id,
        ]);

        OperatingExpense::create([
            'expense_date' => '2026-12-17',
            'category' => 'gas',
            'amount' => 500.00,
            'financial_account_id' => $this->cashAccount->id,
            'reversal_status' => 'active',
            'created_by' => $this->user->id,
        ]);

        OperatingExpense::create([
            'expense_date' => '2026-12-17',
            'category' => 'gas',
            'amount' => 700.00,
            'financial_account_id' => $this->cashAccount->id,
            'reversal_status' => 'voided',
            'created_by' => $this->user->id,
        ]);

        $response = $this->actingAs($this->user)->get('/calculator?date=2026-12-17');
        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->where('salesData.total_sales', 0)
            ->where('operatingExpensesTotal', 500)
        );
    }

    public function test_daily_presets_closing_sheet_and_four_bucket_daily_summary_report(): void
    {
        // 1. Create a reusable daily preset
        $this->actingAs($this->user)
            ->post('/calculator/presets', [
                'name' => 'দৈনিক ভাড়া',
                'default_amount' => 1500,
                'is_required_daily' => true,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('daily_cost_presets', [
            'name' => 'দৈনিক ভাড়া',
            'default_amount' => 1500.00,
            'is_active' => true,
        ]);

        // 2. Save closing sheet (also updates DailyCashReconciliation)
        $this->actingAs($this->user)
            ->post('/calculator/closing', [
                'closing_date' => '2026-12-17',
                'yesterday_cash' => 5000,
                'closing_cash' => 8000,
                'cash_outflows' => 2000,
                'total_sales' => 5000,
                'selected_expense_ids' => [],
                'selected_presets' => [
                    ['id' => 1, 'name' => 'দৈনিক ভাড়া', 'amount' => 1500],
                ],
                'extra_items' => [
                    ['name' => 'বরফ', 'amount' => 100],
                ],
                'include_staff_salary' => true,
                'include_consumptions' => true,
                'total_pnl_cost' => 1600,
                'net_profit' => 3400,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('daily_closings', [
            'closing_date' => '2026-12-17',
            'calculated_cash_sales' => 5000.00,
            'net_profit' => 3400.00,
        ]);

        // 3. Record 1 cash purchase & 1 due purchase and check Daily Summary 4 buckets
        $category = Category::create([
            'name' => 'কাঁচামাল',
            'slug' => 'raw-bn',
            'type' => 'raw_material',
            'is_active' => true,
        ]);
        $supplier = Supplier::create([
            'name' => 'আলী এন্টারপ্রাইজ',
            'company_name' => 'আলী এন্টারপ্রাইজ',
            'status' => 'active',
            'is_active' => true,
        ]);
        $oil = Product::create([
            'name' => 'তেল',
            'code' => 'OIL-01',
            'category_id' => $category->id,
            'product_type' => 'raw_material',
            'base_unit' => 'L',
            'purchase_unit' => 'L',
            'conversion_factor' => 1,
            'cost_price' => 180,
            'current_stock' => 0,
            'is_active' => true,
        ]);

        $purchaseService = app(PurchaseService::class);
        $purchaseService->confirmPurchase([
            'supplier_id' => $supplier->id,
            'invoice_no' => 'INV-C1',
            'purchase_date' => '2026-12-17',
            'paid_amount' => 360,
            'payment_account_id' => $this->cashAccount->id,
        ], [[
            'product_id' => $oil->id,
            'purchase_quantity' => 2,
            'purchase_unit' => 'L',
            'unit_price' => 180,
        ]], $this->user->id);

        $purchaseService->confirmPurchase([
            'supplier_id' => $supplier->id,
            'invoice_no' => 'INV-D1',
            'purchase_date' => '2026-12-17',
            'paid_amount' => 0,
            'payment_account_id' => null,
        ], [[
            'product_id' => $oil->id,
            'purchase_quantity' => 5,
            'purchase_unit' => 'L',
            'unit_price' => 180,
        ]], $this->user->id);

        $this->actingAs($this->user)
            ->get('/reports/daily-summary?date=2026-12-17')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Reports/DailySummary')
                ->where('summary.yesterday_cash', 5000)
                ->where('summary.current_cash', 8000)
                ->where('summary.net_profit', 3400)
                ->where('totals.cash_purchases', 360)
                ->where('totals.due_purchases_remaining', 900)
                ->has('buckets.cash_purchases', 1)
                ->has('buckets.due_purchases', 1)
            );
    }

    public function test_bulk_cost_entry_and_calculator_one_tap_importable_entries(): void
    {
        $category = Category::create([
            'name' => 'কাঁচামাল',
            'slug' => 'raw-bulk',
            'type' => 'raw_material',
            'is_active' => true,
        ]);
        $supplier = Supplier::create([
            'name' => 'রহমান ট্রেডার্স',
            'company_name' => 'রহমান ট্রেডার্স',
            'status' => 'active',
            'is_active' => true,
        ]);
        $rice = Product::create([
            'name' => 'চাল',
            'code' => 'RICE-B',
            'category_id' => $category->id,
            'product_type' => 'raw_material',
            'base_unit' => 'kg',
            'purchase_unit' => 'kg',
            'conversion_factor' => 1,
            'cost_price' => 100,
            'current_stock' => 0,
            'is_active' => true,
        ]);
        $emp = app(EmployeeService::class)->createEmployee([
            'name' => 'করিম',
            'role' => 'হেল্পার',
            'agreed_salary' => 500,
            'joining_date' => '2026-12-01',
        ]);

        // Bulk import 4 mixed entries in one atomic request
        $this->actingAs($this->user)
            ->post('/daily-costs/bulk', [
                'transaction_date' => '2026-12-18',
                'entries' => [
                    [
                        'transaction_type' => 'purchase',
                        'product_id' => $rice->id,
                        'supplier_id' => $supplier->id,
                        'quantity' => 5,
                        'unit' => 'kg',
                        'unit_price' => 120,
                        'amount' => 600,
                        'paid_amount' => 600,
                    ],
                    [
                        'transaction_type' => 'purchase',
                        'product_id' => $rice->id,
                        'supplier_id' => $supplier->id,
                        'quantity' => 5,
                        'unit' => 'kg',
                        'unit_price' => 120,
                        'amount' => 600,
                        'paid_amount' => 0,
                    ],
                    [
                        'transaction_type' => 'expense',
                        'name' => 'রিকশা ভাড়া',
                        'expense_category' => 'transport',
                        'amount' => 50,
                    ],
                    [
                        'transaction_type' => 'salary_payment',
                        'employee_id' => $emp->id,
                        'amount' => 500,
                    ],
                ],
            ])
            ->assertRedirect();

        $rice->refresh();
        $this->assertEquals(10.0, (float) $rice->current_stock);

        $supplier->refresh();
        $this->assertEquals(600.0, (float) $supplier->current_balance);

        // Calculator exposes all 4 entries for 1-tap import into P&L List 2
        $this->actingAs($this->user)
            ->get('/calculator?date=2026-12-18')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('importableEntries', 4)
            );
    }

    public function test_audit_regression_bulk_validation_payee_void_and_dashboard_advances(): void
    {
        // 1. Bulk entry returns clean 422 when salary_payment lacks employee_id (not 404)
        $this->actingAs($this->user)
            ->postJson('/daily-costs/bulk', [
                'transaction_date' => '2026-12-18',
                'entries' => [
                    [
                        'transaction_type' => 'salary_payment',
                        'amount' => 500,
                    ],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['entries']);

        // 2. Bulk entry returns clean 422 when supplier_payment lacks supplier_id (not 404)
        $this->actingAs($this->user)
            ->postJson('/daily-costs/bulk', [
                'transaction_date' => '2026-12-18',
                'entries' => [
                    [
                        'transaction_type' => 'supplier_payment',
                        'amount' => 1000,
                    ],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['entries']);

        // 3. Single expense persists payee and voids cleanly via POST /expenses/{expense}/void
        $this->actingAs($this->user)
            ->post('/daily-costs', [
                'transaction_type' => 'expense',
                'transaction_date' => '2026-12-18',
                'name' => 'বিদ্যুৎ বিল',
                'payee' => 'ডেসকো অফিস',
                'expense_category' => 'utilities',
                'amount' => 750,
                'payment_account_id' => $this->cashAccount->id,
            ])
            ->assertRedirect();

        $expense = OperatingExpense::latest('id')->first();
        $this->assertNotNull($expense);
        $this->assertSame('ডেসকো অফিস', $expense->payee);

        $this->actingAs($this->user)
            ->post("/expenses/{$expense->id}/void", [
                'reason' => 'ভুল এন্ট্রি',
            ])
            ->assertRedirect();

        $expense->refresh();
        $this->assertSame('voided', $expense->reversal_status);

        // 4. Dashboard excludes voided EmployeeAdvance from staffStats.outstanding_advances
        $emp = app(EmployeeService::class)->createEmployee([
            'name' => 'রহিম',
            'role' => 'শেফ',
            'agreed_salary' => 600,
            'joining_date' => '2026-12-01',
        ]);

        EmployeeAdvance::create([
            'employee_id' => $emp->id,
            'advance_date' => '2026-12-18',
            'amount' => 400,
            'payment_account_id' => $this->cashAccount->id,
            'payment_method' => 'cash',
            'voucher_no' => 'ADV-ACTIVE-1',
            'reason' => 'সক্রিয় অগ্রিম',
            'remaining_balance' => 400,
            'status' => 'active',
            'created_by' => $this->user->id,
        ]);

        EmployeeAdvance::create([
            'employee_id' => $emp->id,
            'advance_date' => '2026-12-18',
            'amount' => 900,
            'payment_account_id' => $this->cashAccount->id,
            'payment_method' => 'cash',
            'voucher_no' => 'ADV-VOID-1',
            'reason' => 'বাতিল অগ্রিম',
            'remaining_balance' => 900,
            'status' => 'active',
            'created_by' => $this->user->id,
            'reversal_status' => 'voided',
        ]);

        $this->actingAs($this->user)
            ->get('/?date=2026-12-18')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('staffStats.outstanding_advances', 400)
            );
    }

    public function test_employee_creation_succeeds_after_soft_deleting_previous_employee(): void
    {
        $service = app(EmployeeService::class);
        $first = $service->createEmployee([
            'name' => 'ডেমো স্টাফ',
            'role' => 'বাবুর্চি',
            'agreed_salary' => 600,
            'joining_date' => '2026-12-18',
        ]);
        $firstId = $first->employee_id;
        $first->delete(); // Soft-delete into Recycle Bin

        $nextId = $service->generateNextEmployeeId();
        $this->assertNotSame($firstId, $nextId);

        $this->actingAs($this->user)
            ->post('/employees', [
                'employee_id' => $nextId,
                'name' => 'নতুন বাবুর্চি',
                'role' => 'বাবুর্চি',
                'department' => 'kitchen',
                'assigned_shift' => 'morning',
                'joining_date' => '2026-12-19',
                'salary_type' => 'daily',
                'agreed_salary' => 700,
                'status' => 'active',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('employees', [
            'employee_id' => $nextId,
            'name' => 'নতুন বাবুর্চি',
        ]);
    }

    public function test_per_day_shift_selection_full_day_vs_one_day_double_duty_wage(): void
    {
        $service = app(EmployeeService::class);
        $emp = $service->createEmployee([
            'name' => 'জামাল',
            'role' => 'রুটির কারিগর',
            'assigned_shift' => 'flexible',
            'agreed_salary' => 500,
            'joining_date' => '2026-12-01',
        ]);

        // Day 1: worked full_day (1x = ৳500)
        $service->recordBulkAttendance('2026-12-20', [[
            'employee_id' => $emp->id,
            'shift' => 'full_day',
            'status' => 'present',
        ]]);
        $this->assertCount(0, $service->getMissingAttendanceAlerts('2026-12-20'));
        $day1Pnl = app(ProfitLossService::class)->getDailySummary('2026-12-20');
        $this->assertEquals(500.0, $day1Pnl['operating_costs']['salary_cost']);

        // Day 2: worked double duty (2x = ৳1000) — only for that day!
        $service->recordBulkAttendance('2026-12-21', [[
            'employee_id' => $emp->id,
            'shift' => 'double',
            'status' => 'present',
        ]]);
        $day2Pnl = app(ProfitLossService::class)->getDailySummary('2026-12-21');
        $this->assertEquals(1000.0, $day2Pnl['operating_costs']['salary_cost']);

        // Day 3: back to single morning shift (1x = ৳500)
        $service->recordBulkAttendance('2026-12-22', [[
            'employee_id' => $emp->id,
            'shift' => 'morning',
            'status' => 'present',
        ]]);
        $day3Pnl = app(ProfitLossService::class)->getDailySummary('2026-12-22');
        $this->assertEquals(500.0, $day3Pnl['operating_costs']['salary_cost']);
    }
}
