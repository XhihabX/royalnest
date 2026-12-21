<?php

namespace App\Http\Controllers;

use App\Models\CreditParty;
use App\Models\Employee;
use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UniversalSearchController extends Controller
{
    public function search(Request $request): JsonResponse
    {
        $raw = trim((string) $request->query('q', ''));
        $norm = $this->normalize($raw);

        if ($norm === '') {
            return response()->json([
                'query' => '',
                'results' => $this->defaultShortcuts(),
            ]);
        }

        // Detect employee sub-tab intent (salary / attendance / advances)
        $staffTab = null;
        $staffTabLabel = null;
        if (preg_match('/(স্যালারি|বেতন|salary|payroll|পেমেন্ট)/iu', $norm)) {
            $staffTab = 'salary';
            $staffTabLabel = 'বেতন / স্যালারি';
        } elseif (preg_match('/(হাজিরা|উপস্থিতি|attendance|ডিউটি|শিফট)/iu', $norm)) {
            $staffTab = 'attendance';
            $staffTabLabel = 'হাজিরা';
        } elseif (preg_match('/(অগ্রিম|অ্যাডভান্স|advance)/iu', $norm)) {
            $staffTab = 'advances';
            $staffTabLabel = 'অগ্রিম';
        }

        // Strip intent words for entity name+role token matching
        $entityQuery = trim(preg_replace('/(স্যালারি|বেতন|salary|payroll|পেমেন্ট|হাজিরা|উপস্থিতি|attendance|ডিউটি|শিফট|অগ্রিম|অ্যাডভান্স|advance|দেখাও|খোলো|ওপেন|করো|এর)/iu', ' ', $norm));
        $tokens = array_values(array_filter(preg_split('/\s+/u', $entityQuery !== '' ? $entityQuery : $norm)));
        $fullTokens = array_values(array_filter(preg_split('/\s+/u', $norm)));

        $results = [];

        // 1. Page / Section Shortcuts
        foreach ($this->pageShortcuts() as $page) {
            $score = $this->scoreText($page['keywords'].' '.$page['title'], $fullTokens, $norm);
            if ($score > 0) {
                $results[] = [
                    'type' => 'page',
                    'badge' => 'পেজ',
                    'title' => $page['title'],
                    'subtitle' => $page['subtitle'],
                    'meta' => '',
                    'url' => $page['url'],
                    'score' => $score + ($entityQuery === '' ? 30 : 0),
                ];
            }
        }

        // 2. Staff (matches Name + Role + Department + ID, e.g. "ফাহিম গ্লাস বয় স্যালারি")
        if ($entityQuery !== '' && count($tokens) > 0) {
            $employees = Employee::where('status', 'active')
                ->select(['id', 'employee_id', 'name', 'role', 'department', 'phone', 'agreed_salary', 'salary_type'])
                ->get();

            foreach ($employees as $emp) {
                $haystack = $this->normalize("{$emp->name} {$emp->role} {$emp->department} {$emp->employee_id} {$emp->phone}");
                $score = $this->scoreText($haystack, $tokens, $entityQuery);
                if ($score > 0) {
                    $url = "/employees/{$emp->id}/profile".($staffTab ? "?tab={$staffTab}" : '');
                    $results[] = [
                        'type' => 'employee',
                        'badge' => $staffTabLabel ? "স্টাফ • {$staffTabLabel}" : 'স্টাফ',
                        'title' => "{$emp->name} ({$emp->role})",
                        'subtitle' => $staffTabLabel ? "{$emp->name}-এর {$staffTabLabel} দেখুন" : "স্টাফ প্রোফাইল • {$emp->employee_id}",
                        'meta' => '৳'.number_format((float) $emp->agreed_salary, 0).($emp->salary_type === 'daily' ? '/দিন' : '/মাস'),
                        'url' => $url,
                        'score' => $score + ($staffTab ? 25 : 15),
                    ];
                }
            }
        }

        // 3. Suppliers / Parties (মুদি, হলুদ-মরিচ, কাঁচাবাজার, মহাজন)
        $suppliers = Supplier::select(['id', 'name', 'company_name', 'category', 'phone', 'current_balance', 'status'])
            ->get();

        foreach ($suppliers as $sup) {
            $haystack = $this->normalize("{$sup->name} {$sup->company_name} {$sup->category} {$sup->phone}");
            $score = $this->scoreText($haystack, $tokens, $entityQuery !== '' ? $entityQuery : $norm);
            if ($score > 0) {
                $results[] = [
                    'type' => 'supplier',
                    'badge' => $sup->category ?: 'পার্টি / মহাজন',
                    'title' => $sup->name,
                    'subtitle' => trim(($sup->company_name && $sup->company_name !== $sup->name ? $sup->company_name.' • ' : '').'পার্টি প্রোফাইল ও মাল/বিল হিসাব'),
                    'meta' => 'পাবে: ৳'.number_format((float) $sup->current_balance, 0),
                    'url' => "/suppliers/{$sup->id}/profile",
                    'score' => $score + 12,
                ];
            }
        }

        // 4. Credit Parties (বাকি খাতা — দোকানদার ও পার্টি)
        $creditParties = CreditParty::select(['id', 'name', 'shop_name', 'phone', 'current_balance'])
            ->get();

        foreach ($creditParties as $cp) {
            $haystack = $this->normalize("{$cp->name} {$cp->shop_name} {$cp->phone}");
            $score = $this->scoreText($haystack, $tokens, $entityQuery !== '' ? $entityQuery : $norm);
            if ($score > 0) {
                $results[] = [
                    'type' => 'credit_party',
                    'badge' => 'বাকি খাতা',
                    'title' => $cp->name.($cp->shop_name ? " ({$cp->shop_name})" : ''),
                    'subtitle' => 'কাস্টমার / দোকানদারের বাকি খাতা',
                    'meta' => 'বাকি: ৳'.number_format((float) $cp->current_balance, 0),
                    'url' => '/credit-parties?search='.urlencode($cp->name),
                    'score' => $score + 10,
                ];
            }
        }

        // 5. Products (পণ্য ও স্টক)
        $products = Product::where('is_active', true)
            ->select(['id', 'name', 'code', 'base_unit', 'current_stock', 'cost_price'])
            ->get();

        foreach ($products as $prod) {
            $haystack = $this->normalize("{$prod->name} {$prod->code}");
            $score = $this->scoreText($haystack, $tokens, $entityQuery !== '' ? $entityQuery : $norm);
            if ($score > 0) {
                $results[] = [
                    'type' => 'product',
                    'badge' => 'স্টক / পণ্য',
                    'title' => $prod->name,
                    'subtitle' => 'মজুত: '.(float) $prod->current_stock." {$prod->base_unit} • দর ৳".(float) $prod->cost_price,
                    'meta' => (float) $prod->current_stock." {$prod->base_unit}",
                    'url' => '/products?search='.urlencode($prod->name),
                    'score' => $score + 5,
                ];
            }
        }

        usort($results, fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return response()->json([
            'query' => $raw,
            'results' => array_slice($results, 0, 12),
        ]);
    }

    protected function normalize(string $text): string
    {
        $text = mb_strtolower(trim($text), 'UTF-8');
        $text = str_replace(['য়', 'ড়', 'ঢ়', "\u{200C}", "\u{200D}"], ['য়', 'ড়', 'ঢ়', '', ''], $text);

        return preg_replace('/\s+/u', ' ', $text) ?? $text;
    }

    /**
     * @param  array<int, string>  $tokens
     */
    protected function scoreText(string $haystack, array $tokens, string $fullQuery): int
    {
        if ($haystack === '' || count($tokens) === 0) {
            return 0;
        }

        $haystack = $this->normalize($haystack);
        if (str_contains($haystack, $fullQuery)) {
            return 100 + mb_strlen($fullQuery);
        }

        $matched = 0;
        foreach ($tokens as $tok) {
            if (mb_strlen($tok) < 2) {
                continue;
            }
            if (str_contains($haystack, $tok)) {
                $matched++;
            }
        }

        $effectiveTotal = count(array_filter($tokens, fn (string $t): bool => mb_strlen($t) >= 2));
        if ($effectiveTotal === 0 || $matched === 0) {
            return 0;
        }

        if ($matched === $effectiveTotal) {
            return 80 + ($matched * 10);
        }

        // Allow partial match only when at least half of tokens match
        return ($matched / $effectiveTotal) >= 0.5 ? ($matched * 25) : 0;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function defaultShortcuts(): array
    {
        return array_slice($this->pageShortcuts(), 0, 8);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function pageShortcuts(): array
    {
        return [
            ['type' => 'page', 'badge' => 'পেজ', 'title' => 'বাকি খাতা (দোকানদার ও পার্টি)', 'subtitle' => 'আশেপাশের দোকানদার ও পার্টিদের বাকি বিল ও আদায়', 'meta' => '', 'url' => '/credit-parties', 'keywords' => 'বাকি বাকি খাতা baki khata credit party customer due কাস্টমার দোকানদার'],
            ['type' => 'page', 'badge' => 'পেজ', 'title' => 'পার্টি / মহাজন (মুদি, মসলা, কাঁচাবাজার)', 'subtitle' => 'সকল সাপ্লায়ার, মাল ঢোকার হিসাব ও বিল পরিশোধ', 'meta' => '', 'url' => '/suppliers/active', 'keywords' => 'পার্টি মহাজন সাপ্লায়ার মুদি হলুদ মরিচ কাঁচাবাজার supplier party mahajan'],
            ['type' => 'page', 'badge' => 'পেজ', 'title' => 'নতুন পার্টি যোগ / সব পার্টি তালিকা', 'subtitle' => 'ক্যাটাগরি অনুযায়ী নতুন পার্টি রেজিস্টার করুন', 'meta' => '', 'url' => '/suppliers/directory', 'keywords' => 'নতুন পার্টি অ্যাড ডিরেক্টরি directory add supplier party'],
            ['type' => 'page', 'badge' => 'পেজ', 'title' => 'নতুন এন্ট্রি (বাজার, খরচ, বিল)', 'subtitle' => 'দৈনিক বাজার, খরচ, স্টাফ পেমেন্ট ও বাল্ক ভয়েস', 'meta' => '', 'url' => '/daily-costs', 'keywords' => 'এন্ট্রি বাজার খরচ entry cost purchase daily'],
            ['type' => 'page', 'badge' => 'পেজ', 'title' => 'আজকের স্টাফ হাজিরা', 'subtitle' => 'সকাল, বিকাল/রাত, পুরো দিন ও ডাবল ডিউটি হাজিরা', 'meta' => '', 'url' => '/employees/attendance/bulk', 'keywords' => 'হাজিরা উপস্থিতি attendance shift duty'],
            ['type' => 'page', 'badge' => 'পেজ', 'title' => 'স্টাফ তালিকা ও বেতন', 'subtitle' => 'সব স্টাফ, পদবি, শর্টকাট হাজিরা ও পাওনা', 'meta' => '', 'url' => '/employees', 'keywords' => 'স্টাফ কর্মচারী employee staff'],
            ['type' => 'page', 'badge' => 'পেজ', 'title' => 'বেতন ও কাজের রিপোর্ট (স্যালারি)', 'subtitle' => 'মাসিক বেতন, কাজ, পরিশোধ ও বাকি', 'meta' => '', 'url' => '/employees/payroll', 'keywords' => 'বেতন স্যালারি payroll salary report'],
            ['type' => 'page', 'badge' => 'পেজ', 'title' => 'হিসাব ও লাভ-লস ক্যালকুলেটর', 'subtitle' => 'দৈনিক সেল, খরচ বাছাই, প্রিসেট ও ক্লোজিং', 'meta' => '', 'url' => '/calculator', 'keywords' => 'হিসাব লাভ লস ক্যালকুলেটর profit loss calculator'],
            ['type' => 'page', 'badge' => 'পেজ', 'title' => 'দৈনিক রিপোর্ট (ইমেজ ডাউনলোড)', 'subtitle' => '৪ ভাগের সম্পূর্ণ রিপোর্ট ও হোয়াটসঅ্যাপ ইমেজ', 'meta' => '', 'url' => '/reports/daily-summary', 'keywords' => 'রিপোর্ট ইমেজ daily summary report'],
            ['type' => 'page', 'badge' => 'পেজ', 'title' => 'স্টক ও মালপত্র', 'subtitle' => 'রান্নাঘরের বর্তমান স্টক, দর ও নতুন পণ্য', 'meta' => '', 'url' => '/products', 'keywords' => 'স্টক মাল পণ্য stock product inventory'],
            ['type' => 'page', 'badge' => 'পেজ', 'title' => 'ক্যাশ ও ব্যাংক অ্যাকাউন্ট', 'subtitle' => 'ক্যাশ ড্রয়ার, বিকাশ, নগদ ও ব্যাংক ব্যালেন্স', 'meta' => '', 'url' => '/accounts', 'keywords' => 'ক্যাশ ব্যাংক বিকাশ নগদ cash bank account'],
        ];
    }
}
