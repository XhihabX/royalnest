<?php

namespace App\Http\Controllers;

use App\Models\CreditParty;
use App\Models\CreditPartyTransaction;
use App\Models\FinancialAccount;
use App\Services\AuditLogger;
use App\Services\CreditPartyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CreditPartyController extends Controller
{
    public function __construct(
        protected CreditPartyService $creditPartyService
    ) {}

    public function index(Request $request): Response
    {
        $date = $request->query('date', now()->toDateString());
        $search = trim((string) $request->query('search', ''));
        $filter = $request->query('filter', 'all'); // all | due_only

        $query = CreditParty::query()
            ->with(['transactions' => fn ($q) => $q->with('financialAccount')->limit(25)])
            ->orderByDesc('current_balance')
            ->orderBy('name');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('shop_name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if ($filter === 'due_only') {
            $query->where('current_balance', '>', 0);
        }

        $parties = $query->get();

        $totalReceivable = round((float) CreditParty::where('current_balance', '>', 0)->sum('current_balance'), 2);
        $partiesWithDueCount = CreditParty::where('current_balance', '>', 0)->count();
        $todayCreditSales = $this->creditPartyService->getDailyCreditSales($date);
        $todayCollections = $this->creditPartyService->getDailyCollections($date);

        $todayTransactions = CreditPartyTransaction::whereDate('transaction_date', $date)
            ->with(['party', 'financialAccount'])
            ->orderByDesc('id')
            ->get();

        $accounts = FinancialAccount::where('is_active', true)->orderBy('id')->get();

        return Inertia::render('CreditParties/Index', [
            'parties' => $parties,
            'accounts' => $accounts,
            'todayTransactions' => $todayTransactions,
            'summary' => [
                'total_receivable' => $totalReceivable,
                'parties_with_due' => $partiesWithDueCount,
                'total_parties' => CreditParty::count(),
                'today_credit_sales' => $todayCreditSales,
                'today_collections' => $todayCollections,
            ],
            'selectedDate' => $date,
            'filters' => [
                'search' => $search,
                'filter' => $filter,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'shop_name' => 'nullable|string|max:150',
            'phone' => 'nullable|string|max:50',
            'address' => 'nullable|string|max:500',
            'party_type' => 'nullable|in:shopkeeper,party,regular',
            'opening_balance' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:500',
        ]);

        $party = $this->creditPartyService->createParty($validated);

        return redirect()->back()->with('success', "পার্টি '{$party->name}' সফলভাবে যোগ হয়েছে।");
    }

    public function update(Request $request, CreditParty $creditParty): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'shop_name' => 'nullable|string|max:150',
            'phone' => 'nullable|string|max:50',
            'address' => 'nullable|string|max:500',
            'party_type' => 'nullable|in:shopkeeper,party,regular',
            'notes' => 'nullable|string|max:500',
        ]);

        $this->creditPartyService->updateParty($creditParty, $validated);

        return redirect()->back()->with('success', 'পার্টির তথ্য আপডেট হয়েছে।');
    }

    public function recordDue(Request $request, CreditParty $creditParty): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:1',
            'transaction_date' => 'required|date',
            'notes' => 'nullable|string|max:500',
        ]);

        $this->creditPartyService->recordDueBill(
            partyId: $creditParty->id,
            amount: (float) $validated['amount'],
            date: $validated['transaction_date'],
            notes: $validated['notes'] ?? null,
            userId: auth()->id() ?: 1
        );

        return redirect()->back()->with('success', "{$creditParty->name}-এর নামে ৳{$validated['amount']} বাকি বিল লেখা হয়েছে (আজকের সেলে যোগ হয়েছে)।");
    }

    public function recordCollection(Request $request, CreditParty $creditParty): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:1',
            'transaction_date' => 'required|date',
            'financial_account_id' => 'required|exists:financial_accounts,id',
            'notes' => 'nullable|string|max:500',
        ]);

        $this->creditPartyService->recordCollection(
            partyId: $creditParty->id,
            amount: (float) $validated['amount'],
            date: $validated['transaction_date'],
            financialAccountId: (int) $validated['financial_account_id'],
            notes: $validated['notes'] ?? null,
            userId: auth()->id() ?: 1
        );

        return redirect()->back()->with('success', "{$creditParty->name} থেকে ৳{$validated['amount']} বাকি আদায় হয়েছে।");
    }

    public function voidTransaction(Request $request, CreditPartyTransaction $transaction): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        $this->creditPartyService->voidTransaction(
            transaction: $transaction,
            reason: $validated['reason'],
            userId: auth()->id() ?: 1
        );

        return redirect()->back()->with('success', 'এন্ট্রিটি বাতিল করা হয়েছে এবং হিসাব আগের অবস্থায় ফিরেছে।');
    }

    public function destroy(CreditParty $creditParty): RedirectResponse
    {
        $name = $creditParty->name;
        $creditParty->delete();

        AuditLogger::log(
            action: 'deleted',
            description: "Soft deleted credit party '{$name}' to Recycle Bin",
            entity: $creditParty,
            module: 'recycle_bin'
        );

        return redirect()->back()->with('success', "পার্টি '{$name}' রিসাইকেল বিনে পাঠানো হয়েছে।");
    }
}
