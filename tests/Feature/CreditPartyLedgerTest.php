<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CreditParty;
use App\Models\CreditPartyTransaction;
use App\Models\DailyCashReconciliation;
use App\Models\Employee;
use App\Models\FinancialAccount;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CashReconciliationService;
use App\Services\CreditPartyService;
use App\Services\ProfitLossService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreditPartyLedgerTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected FinancialAccount $cashAccount;

    protected function setUp(): void
    {
        parent::setUp();

        $branch = Branch::create([
            'code' => 'MAIN-CP',
            'name' => 'Royal Nest',
            'currency' => 'BDT',
            'currency_symbol' => '৳',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);

        $this->user = User::create([
            'branch_id' => $branch->id,
            'name' => 'Owner',
            'email' => 'owner-cp@royalnest.com',
            'password' => bcrypt('password'),
            'primary_role' => 'owner',
            'is_super_admin' => true,
            'is_active' => true,
        ]);

        $this->cashAccount = FinancialAccount::create([
            'name' => 'Cash Drawer',
            'type' => 'cash',
            'opening_balance' => 5000,
            'current_balance' => 5000,
            'is_active' => true,
        ]);
    }

    public function test_due_bill_adds_to_today_sales_and_later_collection_does_not_double_count(): void
    {
        $service = app(CreditPartyService::class);
        $recService = app(CashReconciliationService::class);
        $pnlService = app(ProfitLossService::class);

        // 1. Create nearby shopkeeper party
        $this->actingAs($this->user)
            ->post('/credit-parties', [
                'name' => 'রফিক ভাই',
                'shop_name' => 'রফিক স্টোর',
                'phone' => '01711223344',
                'party_type' => 'shopkeeper',
                'opening_balance' => 200,
            ])
            ->assertRedirect();

        $party = CreditParty::firstOrFail();
        $this->assertEquals(200.0, (float) $party->current_balance);

        // 2. Day 1 (2026-12-20): Party takes ৳500 food on credit
        $this->actingAs($this->user)
            ->post("/credit-parties/{$party->id}/due", [
                'amount' => 500,
                'transaction_date' => '2026-12-20',
                'notes' => 'দুপুরের খাবার ও চা',
            ])
            ->assertRedirect();

        $party->refresh();
        $this->assertEquals(700.0, (float) $party->current_balance);

        // Day 1 cash drawer: yesterday=5000, closing=8000, no expenses -> cash sales=3000 + credit sales=500 => total sales=3500
        DailyCashReconciliation::create([
            'reconciliation_date' => '2026-12-19',
            'yesterday_closing_cash' => 5000,
            'opening_cash' => 5000,
            'counted_closing_cash' => 5000,
            'status' => 'confirmed',
            'created_by' => $this->user->id,
        ]);
        DailyCashReconciliation::create([
            'reconciliation_date' => '2026-12-20',
            'yesterday_closing_cash' => 5000,
            'opening_cash' => 5000,
            'counted_closing_cash' => 8000,
            'status' => 'confirmed',
            'created_by' => $this->user->id,
        ]);

        $day1Rec = $recService->getReconciliationData('2026-12-20');
        $this->assertEquals(3000.0, $day1Rec['estimated_cash_sales']);
        $this->assertEquals(500.0, $day1Rec['today_credit_sales']);
        $this->assertEquals(3500.0, $day1Rec['estimated_total_sales']);

        $day1Pnl = $pnlService->getDailySummary('2026-12-20');
        $this->assertEquals(500.0, $day1Pnl['sales']['credit_sales']);
        $this->assertEquals(500.0, $day1Pnl['sales']['total_sales']);

        // 3. Day 2 (2026-12-21): Party pays ৳400 into Cash Drawer
        $this->actingAs($this->user)
            ->post("/credit-parties/{$party->id}/collect", [
                'amount' => 400,
                'transaction_date' => '2026-12-21',
                'financial_account_id' => $this->cashAccount->id,
                'notes' => 'আংশিক পরিশোধ',
            ])
            ->assertRedirect();

        $party->refresh();
        $this->cashAccount->refresh();
        $this->assertEquals(300.0, (float) $party->current_balance);
        $this->assertEquals(5400.0, (float) $this->cashAccount->current_balance);

        // Day 2 cash drawer: opening=8000, closing=8400 (only the ৳400 collection came in, 0 new sales!)
        DailyCashReconciliation::create([
            'reconciliation_date' => '2026-12-21',
            'yesterday_closing_cash' => 8000,
            'opening_cash' => 8000,
            'counted_closing_cash' => 8400,
            'status' => 'confirmed',
            'created_by' => $this->user->id,
        ]);

        $day2Rec = $recService->getReconciliationData('2026-12-21');
        $this->assertEquals(400.0, $day2Rec['other_cash_receipts']);
        $this->assertEquals(400.0, $day2Rec['today_due_collections']);
        // 8400 - 8000 - 400 = 0 new sales (ZERO double-counting!)
        $this->assertEquals(0.0, $day2Rec['estimated_cash_sales']);
        $this->assertEquals(0.0, $day2Rec['estimated_total_sales']);

        // 4. Void the collection -> balance & cash drawer restore immutably
        $collectionTxn = CreditPartyTransaction::where('type', 'collection')->firstOrFail();
        $this->actingAs($this->user)
            ->post("/credit-parties/transactions/{$collectionTxn->id}/void", [
                'reason' => 'ভুল এন্ট্রি',
            ])
            ->assertRedirect();

        $party->refresh();
        $this->cashAccount->refresh();
        $this->assertEquals(700.0, (float) $party->current_balance);
        $this->assertEquals(5000.0, (float) $this->cashAccount->current_balance);
        $this->assertEquals('voided', $collectionTxn->fresh()->reversal_status);

        // 5. Index page renders cleanly
        $this->actingAs($this->user)
            ->get('/credit-parties?date=2026-12-20')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('CreditParties/Index')
                ->where('summary.total_receivable', 700)
                ->where('summary.today_credit_sales', 500)
            );
    }

    public function test_universal_voice_search_disambiguates_staff_roles_tabs_and_parties(): void
    {
        $fahimGlass = Employee::create([
            'employee_id' => 'EMP-101',
            'name' => 'ফাহিম',
            'role' => 'গ্লাস বয়',
            'department' => 'service',
            'joining_date' => '2026-12-01',
            'salary_type' => 'daily',
            'agreed_salary' => 400,
            'status' => 'active',
            'is_active' => true,
        ]);
        $fahimWaiter = Employee::create([
            'employee_id' => 'EMP-102',
            'name' => 'ফাহিম',
            'role' => 'ওয়েটার',
            'department' => 'service',
            'joining_date' => '2026-12-01',
            'salary_type' => 'daily',
            'agreed_salary' => 450,
            'status' => 'active',
            'is_active' => true,
        ]);
        $sup = Supplier::create([
            'name' => 'রহমান মুদি স্টোর',
            'company_name' => 'রহমান মুদি স্টোর',
            'category' => 'মুদি বাজার',
            'status' => 'active',
            'current_balance' => 10000,
            'is_active' => true,
        ]);

        // 1. "ফাহিম গ্লাস বয় স্যালারি" -> Fahim Glass Boy's salary tab first!
        $res1 = $this->actingAs($this->user)
            ->getJson('/api/universal-search?q='.urlencode('ফাহিম গ্লাস বয় স্যালারি'))
            ->assertOk()
            ->json('results');
        $this->assertSame("/employees/{$fahimGlass->id}/profile?tab=salary", $res1[0]['url']);

        // 2. "ফাহিম ওয়েটার হাজিরা" -> Fahim Waiter's attendance tab first!
        $res2 = $this->actingAs($this->user)
            ->getJson('/api/universal-search?q='.urlencode('ফাহিম ওয়েটার হাজিরা'))
            ->assertOk()
            ->json('results');
        $this->assertSame("/employees/{$fahimWaiter->id}/profile?tab=attendance", $res2[0]['url']);

        // 3. "মুদি" -> matches Rahman Mudi Store supplier profile
        $res3 = $this->actingAs($this->user)
            ->getJson('/api/universal-search?q='.urlencode('মুদি'))
            ->assertOk()
            ->json('results');
        $urls = array_column($res3, 'url');
        $this->assertContains("/suppliers/{$sup->id}/profile", $urls);

        // 4. Party dining due + contra offset against supplier payable
        $this->actingAs($this->user)
            ->post("/suppliers/{$sup->id}/dining-due", [
                'amount' => 1200,
                'transaction_date' => '2026-12-21',
                'notes' => 'দুপুরের খাবার ও চা',
            ])
            ->assertRedirect();

        $linkedParty = CreditParty::where('supplier_id', $sup->id)->firstOrFail();
        $this->assertEquals(1200.0, (float) $linkedParty->current_balance);

        // Settle: offset ৳1,200 dining due + pay ৳3,000 cash -> total payable reduced by ৳4,200, cash only reduced by ৳3,000!
        $this->actingAs($this->user)
            ->post("/suppliers/{$sup->id}/pay-due", [
                'amount' => 3000,
                'offset_dining_due' => true,
                'offset_amount' => 1200,
                'payment_date' => '2026-12-21',
                'payment_account_id' => $this->cashAccount->id,
                'payment_method' => 'cash',
                'notes' => 'সাপ্তাহিক বিল হিসাব',
            ])
            ->assertRedirect();

        $sup->refresh();
        $linkedParty->refresh();
        $this->cashAccount->refresh();

        $this->assertEquals(5800.0, (float) $sup->current_balance); // 10000 - 1200 - 3000
        $this->assertEquals(0.0, (float) $linkedParty->current_balance); // 1200 - 1200
        $this->assertEquals(2000.0, (float) $this->cashAccount->current_balance); // 5000 - 3000 (offset did NOT touch cash!)
    }

    public function test_suppliers_and_credit_parties_soft_delete_and_restore_in_recycle_bin(): void
    {
        // Two suppliers with null phone to verify null-phone restore bug is fixed
        $activeSup = Supplier::create([
            'name' => 'আলী মসলা ঘর',
            'category' => 'হলুদ-মরিচ ও মসলা',
            'status' => 'active',
            'is_active' => true,
        ]);
        $demoSup = Supplier::create([
            'name' => 'ডেমো পার্টি ১',
            'category' => 'মুদি বাজার',
            'status' => 'active',
            'is_active' => true,
        ]);
        $demoCreditParty = CreditParty::create([
            'name' => 'ডেমো বাকি দোকানদার',
            'party_type' => 'shopkeeper',
            'opening_balance' => 300,
            'current_balance' => 300,
            'is_active' => true,
        ]);

        // Soft delete supplier from profile -> redirects cleanly to /suppliers/active (not 404)
        $this->actingAs($this->user)
            ->from("/suppliers/{$demoSup->id}/profile")
            ->delete("/suppliers/{$demoSup->id}")
            ->assertRedirect(route('suppliers.active'));
        $this->assertSoftDeleted('suppliers', ['id' => $demoSup->id]);

        // Soft delete credit party -> moves to Recycle Bin
        $this->actingAs($this->user)
            ->delete("/credit-parties/{$demoCreditParty->id}")
            ->assertRedirect();
        $this->assertSoftDeleted('credit_parties', ['id' => $demoCreditParty->id]);

        // Recycle bin lists both soft-deleted counts
        $this->actingAs($this->user)
            ->get('/recycle-bin?tab=credit_parties')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('RecycleBin/Index')
                ->where('counts.suppliers', 1)
                ->where('counts.credit_parties', 1)
            );

        // Restore supplier even though both activeSup and demoSup have null phone
        $this->actingAs($this->user)
            ->post('/recycle-bin/restore', ['type' => 'supplier', 'id' => $demoSup->id])
            ->assertRedirect();
        $this->assertNotSoftDeleted('suppliers', ['id' => $demoSup->id]);
        $this->assertNotSoftDeleted('suppliers', ['id' => $activeSup->id]);

        // Restore credit party -> returns with its exact balance intact
        $this->actingAs($this->user)
            ->post('/recycle-bin/restore', ['type' => 'credit_party', 'id' => $demoCreditParty->id])
            ->assertRedirect();
        $this->assertNotSoftDeleted('credit_parties', ['id' => $demoCreditParty->id]);
        $this->assertEquals(300.0, (float) $demoCreditParty->fresh()->current_balance);
    }
}
