<?php

namespace App\Http\Controllers;

use App\Models\CreditParty;
use App\Models\FinancialAccount;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierProduct;
use App\Services\AuditLogger;
use App\Services\CreditPartyService;
use App\Services\SupplierService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SupplierController extends Controller
{
    public function __construct(
        protected SupplierService $supplierService,
        protected CreditPartyService $creditPartyService
    ) {}

    /**
     * Section A: Supplier Directory (Master catalog of all vendors).
     */
    public function directory(Request $request): Response
    {
        $search = $request->query('search');
        $category = $request->query('category');
        $status = $request->query('status');

        $result = $this->supplierService->getDirectorySuppliers($search, $category, $status);
        $products = Product::where('is_active', true)->orderBy('name')->get();

        return Inertia::render('Suppliers/Directory', [
            'suppliers' => $result['suppliers'],
            'stats' => $result['stats'],
            'products' => $products,
            'filters' => [
                'search' => $search ?? '',
                'category' => $category ?? 'all',
                'status' => $status ?? 'all',
            ],
        ]);
    }

    /**
     * Section B: Active Supplier Management (Live vendors providing goods).
     */
    public function active(Request $request): Response
    {
        $search = $request->query('search');
        $result = $this->supplierService->getActiveSuppliers($search);
        $accounts = FinancialAccount::where('is_active', true)->orderBy('name')->get();

        return Inertia::render('Suppliers/Active', [
            'suppliers' => $result['suppliers'],
            'stats' => $result['stats'],
            'accounts' => $accounts,
            'filters' => [
                'search' => $search ?? '',
            ],
        ]);
    }

    /**
     * Redirect default /suppliers to active management or directory.
     */
    public function index(): RedirectResponse
    {
        return redirect()->route('suppliers.active');
    }

    /**
     * Detailed Supplier Profile with statement, bills, vouchers, and product catalog.
     */
    public function profile(Request $request, Supplier $supplier): Response
    {
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');

        $statementData = $this->supplierService->getSupplierStatement($supplier->id, $startDate, $endDate);
        $accounts = FinancialAccount::where('is_active', true)->orderBy('name')->get();
        $products = Product::where('is_active', true)->orderBy('name')->get();
        $diningParty = CreditParty::where('supplier_id', $supplier->id)
            ->with(['transactions' => fn ($q) => $q->limit(15)])
            ->first();

        return Inertia::render('Suppliers/Profile', [
            'statement' => $statementData,
            'accounts' => $accounts,
            'products' => $products,
            'diningParty' => $diningParty,
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
        ]);
    }

    /**
     * Add new supplier to the master directory.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'company_name' => 'nullable|string|max:150',
            'contact_person' => 'nullable|string|max:100',
            'phone' => 'nullable|string|max:50',
            'alternative_phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:100',
            'address' => 'nullable|string|max:500',
            'business_location' => 'nullable|string|max:255',
            'category' => 'nullable|string|max:100',
            'status' => 'required|in:potential,active,inactive,archived',
            'preferred_payment_terms' => 'nullable|string|max:100',
            'notes' => 'nullable|string',
            'opening_balance' => 'nullable|numeric|min:0',
            'products' => 'nullable|array',
        ]);

        $this->supplierService->createDirectorySupplier($validated);

        return redirect()->back()->with('success', 'Supplier profile registered in Directory.');
    }

    /**
     * Update supplier details.
     */
    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'company_name' => 'nullable|string|max:150',
            'contact_person' => 'nullable|string|max:100',
            'phone' => 'nullable|string|max:50',
            'alternative_phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:100',
            'address' => 'nullable|string|max:500',
            'business_location' => 'nullable|string|max:255',
            'category' => 'nullable|string|max:100',
            'status' => 'nullable|in:potential,active,inactive,archived',
            'preferred_payment_terms' => 'nullable|string|max:100',
            'notes' => 'nullable|string',
        ]);

        $this->supplierService->updateDirectorySupplier($supplier, $validated);

        return redirect()->back()->with('success', 'Supplier details updated.');
    }

    /**
     * Change status: Activate, Deactivate, Archive.
     */
    public function setStatus(Request $request, Supplier $supplier): RedirectResponse
    {
        $validated = $request->validate([
            'status' => 'required|in:potential,active,inactive,archived',
        ]);

        $this->supplierService->setStatus($supplier, $validated['status']);

        return redirect()->back()->with('success', "Supplier status updated to {$validated['status']}.");
    }

    /**
     * Add a product to supplier's supply catalog.
     */
    public function addProduct(Request $request, Supplier $supplier): RedirectResponse
    {
        $validated = $request->validate([
            'product_id' => 'nullable|exists:products,id',
            'product_name' => 'required|string|max:150',
            'product_category' => 'nullable|string|max:100',
            'purchase_unit' => 'required|string|max:50',
            'unit_price' => 'required|numeric|min:0',
            'min_order_quantity' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string',
        ]);

        $this->supplierService->addSupplierProduct($supplier, $validated);

        return redirect()->back()->with('success', 'Product added to supplier catalog.');
    }

    /**
     * Delete product from supplier catalog.
     */
    public function deleteProduct(SupplierProduct $supplierProduct): RedirectResponse
    {
        $this->supplierService->deleteSupplierProduct($supplierProduct->id);

        return redirect()->back()->with('success', 'Product removed from supplier catalog.');
    }

    /**
     * Record payment voucher against supplier due balance.
     */
    /**
     * Record a dining due bill (দোকানে খাওয়ার বাকি) for a Supplier/Party.
     */
    public function recordDiningDue(Request $request, Supplier $supplier): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:1',
            'transaction_date' => 'required|date',
            'notes' => 'nullable|string|max:500',
        ]);

        $party = $this->creditPartyService->findOrCreateForSupplier($supplier);
        $this->creditPartyService->recordDueBill(
            partyId: $party->id,
            amount: (float) $validated['amount'],
            date: $validated['transaction_date'],
            notes: $validated['notes'] ?? 'পার্টির দোকানে খাওয়ার বাকি',
            userId: auth()->id() ?: 1
        );

        return redirect()->back()->with('success', "{$supplier->name}-এর নামে ৳{$validated['amount']} খাওয়ার বাকি লেখা হয়েছে (বাকি খাতা ও আজকের সেলে যুক্ত হয়েছে)।");
    }

    public function payDue(Request $request, Supplier $supplier): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => 'nullable|numeric|min:0',
            'offset_dining_due' => 'nullable|boolean',
            'offset_amount' => 'nullable|numeric|min:0',
            'payment_date' => 'required|date',
            'payment_account_id' => 'nullable|exists:financial_accounts,id',
            'payment_method' => 'required|string|in:cash,bank,mfs,cheque,other',
            'notes' => 'nullable|string|max:500',
            'allocations' => 'nullable|array',
            'allocations.*.purchase_id' => 'required|exists:purchases,id',
            'allocations.*.amount' => 'required|numeric|min:0.01',
        ]);

        $userId = auth()->id() ?? 1;
        $cashAmount = round((float) ($validated['amount'] ?? 0), 2);
        $doOffset = ! empty($validated['offset_dining_due']);
        $offsetAmount = $doOffset ? round((float) ($validated['offset_amount'] ?? 0), 2) : 0.0;

        if ($cashAmount <= 0 && $offsetAmount <= 0) {
            return redirect()->back()->withErrors([
                'amount' => 'পরিশোধ বা খাওয়ার বাকি কাটাকাটির পরিমাণ ০ টাকার বেশি হতে হবে।',
            ]);
        }

        $voucherNumbers = [];

        DB::transaction(function () use ($supplier, $validated, $cashAmount, $offsetAmount, $userId, &$voucherNumbers) {
            if ($offsetAmount > 0) {
                $party = CreditParty::where('supplier_id', $supplier->id)->first();
                if (! $party || (float) $party->current_balance < $offsetAmount) {
                    throw ValidationException::withMessages([
                        'offset_amount' => 'পার্টির পর্যাপ্ত খাওয়ার বাকি নেই।',
                    ]);
                }

                $this->creditPartyService->recordContraOffset(
                    partyId: $party->id,
                    amount: $offsetAmount,
                    date: $validated['payment_date'],
                    notes: 'পার্টির বিল থেকে খাওয়ার বাকি মাইনাস'.(! empty($validated['notes']) ? " — {$validated['notes']}" : ''),
                    userId: $userId
                );

                $offsetPayment = $this->supplierService->paySupplierDue(
                    supplierId: $supplier->id,
                    amount: $offsetAmount,
                    paymentDate: $validated['payment_date'],
                    paymentAccountId: null,
                    paymentMethod: 'contra_offset',
                    notes: 'খাওয়ার বাকি কাটাকাটি (বাকি খাতা)'.(! empty($validated['notes']) ? " — {$validated['notes']}" : ''),
                    userId: $userId
                );
                $voucherNumbers[] = $offsetPayment->voucher_no;
            }

            if ($cashAmount > 0) {
                $payment = $this->supplierService->paySupplierDue(
                    supplierId: $supplier->id,
                    amount: $cashAmount,
                    paymentDate: $validated['payment_date'],
                    paymentAccountId: ! empty($validated['payment_account_id']) ? (int) $validated['payment_account_id'] : null,
                    paymentMethod: $validated['payment_method'],
                    notes: $validated['notes'] ?? null,
                    userId: $userId,
                    billAllocations: $validated['allocations'] ?? []
                );
                $voucherNumbers[] = $payment->voucher_no;
            }
        });

        $msg = $offsetAmount > 0 && $cashAmount > 0
            ? "খাওয়ার বাকি ৳{$offsetAmount} মাইনাস এবং নগদ ৳{$cashAmount} পরিশোধ সম্পন্ন হয়েছে।"
            : ($offsetAmount > 0
                ? "খাওয়ার বাকি ৳{$offsetAmount} পার্টি বিল থেকে মাইনাস (কাটাকাটি) হয়েছে।"
                : 'Payment voucher #'.implode(', #', $voucherNumbers).' recorded successfully. Due updated.');

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Record advance payment to a supplier.
     */
    public function advance(Request $request, Supplier $supplier): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'advance_date' => 'required|date',
            'payment_account_id' => 'nullable|exists:financial_accounts,id',
            'payment_method' => 'required|string|in:cash,bank,mfs,cheque,other',
            'reason' => 'nullable|string|max:255',
        ]);

        $userId = auth()->id() ?? 1;

        $advance = $this->supplierService->recordAdvance(
            supplierId: $supplier->id,
            amount: (float) $validated['amount'],
            advanceDate: $validated['advance_date'],
            paymentAccountId: ! empty($validated['payment_account_id']) ? (int) $validated['payment_account_id'] : null,
            paymentMethod: $validated['payment_method'],
            reason: $validated['reason'] ?? null,
            userId: $userId
        );

        return redirect()->back()->with('success', "Supplier advance voucher #{$advance->voucher_no} recorded.");
    }

    /**
     * Soft delete a supplier to Recycle Bin.
     */
    public function destroy(Request $request, Supplier $supplier): RedirectResponse
    {
        $name = $supplier->name ?: ($supplier->company_name ?: "Supplier #{$supplier->id}");
        $supplier->delete();

        AuditLogger::log(
            action: 'deleted',
            description: "Soft deleted supplier '{$name}' to Recycle Bin",
            entity: $supplier,
            module: 'recycle_bin'
        );

        $referer = (string) $request->headers->get('referer', '');
        if (str_contains($referer, "/suppliers/{$supplier->id}/profile")) {
            return redirect()->route('suppliers.active')->with('success', "পার্টি '{$name}' রিসাইকেল বিনে পাঠানো হয়েছে।");
        }

        return redirect()->back()->with('success', "পার্টি '{$name}' রিসাইকেল বিনে পাঠানো হয়েছে।");
    }
}
