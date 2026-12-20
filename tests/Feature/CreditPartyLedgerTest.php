<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CreditParty;
use App\Models\CreditPartyTransaction;
use App\Models\DailyCashReconciliation;
use App\Models\FinancialAccount;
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
}
