<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Employee;
use App\Models\FinancialAccount;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DynamicOptionsAndPayrollReportTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;

    protected FinancialAccount $cashAccount;

    protected function setUp(): void
    {
        parent::setUp();

        $ownerRole = Role::firstOrCreate(['name' => 'owner'], ['display_name' => 'Owner']);
        $this->owner = User::factory()->create(['is_super_admin' => true]);
        $this->owner->roles()->attach($ownerRole->id);

        $this->cashAccount = FinancialAccount::create([
            'name' => 'Cash Drawer',
            'type' => 'cash',
            'opening_balance' => 50000,
            'current_balance' => 50000,
            'is_active' => true,
        ]);
    }

    public function test_owner_can_customize_dynamic_staff_roles_departments_shifts_and_categories(): void
    {
        $this->actingAs($this->owner)
            ->get('/settings')
            ->assertOk();

        // Add custom staff role
        $this->actingAs($this->owner)
            ->post('/settings/options/add', [
                'group' => 'staff_roles',
                'label' => 'তন্দুরি মাস্টার',
            ])
            ->assertRedirect();

        // Add custom department
        $this->actingAs($this->owner)
            ->post('/settings/options/add', [
                'group' => 'staff_departments',
                'label' => 'বেকারি',
                'extra' => '🥐',
            ])
            ->assertRedirect();

        // Add custom shift
        $this->actingAs($this->owner)
            ->post('/settings/options/add', [
                'group' => 'staff_shifts',
                'label' => 'দুপুর শিফট',
                'extra' => '12:00 - 20:00',
            ])
            ->assertRedirect();

        // Add custom expense category
        $this->actingAs($this->owner)
            ->post('/settings/options/add', [
                'group' => 'expense_categories',
                'label' => 'ওয়াইফাই বিল',
                'value' => 'wifi_bill',
            ])
            ->assertRedirect();

        // Create employee with custom role, department & shift (no user login account needed)
        $this->actingAs($this->owner)
            ->post('/employees', [
                'name' => 'জাহিদুল ইসলাম',
                'phone' => '01711000001',
                'role' => 'তন্দুরি মাস্টার',
                'department' => 'bakery',
                'assigned_shift' => 'afternoon',
                'joining_date' => '2026-12-01',
                'salary_type' => 'daily',
                'agreed_salary' => 600,
                'status' => 'active',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('employees', [
            'name' => 'জাহিদুল ইসলাম',
            'role' => 'তন্দুরি মাস্টার',
            'department' => 'bakery',
            'assigned_shift' => 'afternoon',
        ]);

        // Record expense with custom category (verifying dynamic string column)
        $this->actingAs($this->owner)
            ->post('/expenses', [
                'expense_date' => '2026-12-01',
                'category' => 'wifi_bill',
                'amount' => 1200,
                'payment_account_id' => $this->cashAccount->id,
                'payee' => 'ISP Provider',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('operating_expenses', [
            'category' => 'wifi_bill',
            'amount' => 1200,
        ]);

        // Record wastage with custom reason
        $category = Category::create(['name' => 'Vegetables', 'slug' => 'vegetables', 'type' => 'raw_material', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Tomato',
            'base_unit' => 'kg',
            'purchase_unit' => 'kg',
            'cost_price' => 80,
            'current_stock' => 10,
            'min_reorder_level' => 2,
            'is_active' => true,
        ]);

        $this->actingAs($this->owner)
            ->post('/wastage', [
                'product_id' => $product->id,
                'wastage_date' => '2026-12-01',
                'quantity' => 2,
                'reason' => 'power_outage',
                'notes' => 'Fridge off',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('wastages', [
            'product_id' => $product->id,
            'reason' => 'power_outage',
        ]);
    }

    public function test_monthly_payroll_report_tracks_worked_days_paid_advances_and_due(): void
    {
        $worker = Employee::create([
            'employee_id' => 'EMP-101',
            'name' => 'রহিম মিয়া',
            'phone' => '01712345678',
            'role' => 'হেড কুক',
            'department' => 'kitchen',
            'assigned_shift' => 'morning',
            'joining_date' => '2026-12-01',
            'salary_type' => 'daily',
            'agreed_salary' => 500,
            'status' => 'active',
            'is_active' => true,
        ]);

        // 2 full days present + 1 half day = 2.5 worked days => 1250 earned
        $this->actingAs($this->owner)->post('/employees/attendance', [
            'employee_id' => $worker->id,
            'attendance_date' => '2026-12-01',
            'status' => 'present',
            'shift' => 'morning',
        ])->assertRedirect();

        $this->actingAs($this->owner)->post('/employees/attendance', [
            'employee_id' => $worker->id,
            'attendance_date' => '2026-12-02',
            'status' => 'present',
            'shift' => 'morning',
        ])->assertRedirect();

        $this->actingAs($this->owner)->post('/employees/attendance', [
            'employee_id' => $worker->id,
            'attendance_date' => '2026-12-03',
            'status' => 'half_day',
            'shift' => 'morning',
        ])->assertRedirect();

        // Give 300 advance and 500 salary payment
        $this->actingAs($this->owner)->post('/employees/advance', [
            'employee_id' => $worker->id,
            'advance_date' => '2026-12-02',
            'amount' => 300,
            'payment_account_id' => $this->cashAccount->id,
            'payment_method' => 'cash',
            'reason' => 'Personal need',
        ])->assertRedirect();

        $this->actingAs($this->owner)->post('/employees/pay-salary', [
            'employee_id' => $worker->id,
            'payment_date' => '2026-12-03',
            'payment_type' => 'salary_payment',
            'amount' => 500,
            'advance_deduction' => 0,
            'payment_account_id' => $this->cashAccount->id,
            'month_year' => '2026-12',
        ])->assertRedirect();

        $response = $this->actingAs($this->owner)->get('/employees/payroll?month=2026-12');
        $response->assertOk();

        $payroll = $response->original->getData()['page']['props']['payroll'];
        $row = collect($payroll['rows'])->firstWhere('id', $worker->id);

        $this->assertNotNull($row);
        $this->assertEquals(2, $row['present_days']);
        $this->assertEquals(1, $row['half_days']);
        $this->assertEquals(2.5, $row['effective_days']);
        $this->assertEquals(1250.0, $row['earned_salary']);
        $this->assertEquals(500.0, $row['paid_this_month']);
        $this->assertEquals(300.0, $row['outstanding_advances']);
        $this->assertEquals(750.0, $row['remaining_due']);
    }
}
