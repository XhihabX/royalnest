# Changelog — Royal Nest Restaurant ERP

All notable changes to this project will be documented in this file.

## [2026-12-21] — Production Hardening: Credit Party RBAC & Full 143/143 Test Suite Pass

**What:**
- Restricted `/credit-parties` read/create/due/collect routes to `role:cashier,manager` and restricted `void` & `destroy` routes to `role:manager` in `routes/web.php` to match all other financial reversal/deletion routes.
- Updated `ShiftAttendanceReportsAndAccountsTest` to align with the per-day single-shift (`পুরো দিন`) attendance alert model — bringing the entire test suite to **143/143 passing**.

---

## [2026-12-21] — Clear Bangla Page Purpose, Navigation Labels & Guidance

**What:**
- Renamed vague navigation labels (`এন্ট্রি` → `বাজার ও খরচ`, `হিসাব` → `লাভ-লস`, Dashboard CTA `বাজার ও খরচ এন্ট্রি`) in `AppLayout.vue` and `Dashboard.vue`.
- Replaced half-English / ambiguous headings, subtitles, form labels, and table headers with crystal-clear Bangla purpose guidance across all 10 core operational pages (`Costs/Index.vue`, `Calculator/Daily.vue`, `Expenses/Index.vue`, `Purchases/Index.vue`, `Consumption/Index.vue`, `Products/Index.vue`, `Sales/Daily.vue`, `Cash/Reconciliation.vue`, `Suppliers/Active.vue`, `Suppliers/Directory.vue`).

---

## [2026-12-21] — Party Soft-Delete to Recycle Bin (Suppliers & Credit Parties)

**What:**
- Added confirmed **Soft-Delete (রিসাইকেল বিনে পাঠান)** buttons across `Suppliers/Active.vue`, `Suppliers/Directory.vue`, and `Suppliers/Profile.vue`, and fixed `SupplierController::destroy()` to use `$supplier->name ?: $supplier->company_name` and redirect safely to `/suppliers/active` when deleting from a profile page.
- Updated `Suppliers/Directory.vue` default category to Bangla (`মুদি বাজার`).
- Integrated `CreditParty` (`বাকি খাতা (পার্টি)`) into `RecycleBinController.php` and `RecycleBin/Index.vue` with a dedicated tab, Restore, and transaction-guarded Super Admin Purge, plus fixed the null-phone restore conflict bug for `Supplier` in `RecycleBinController::restore()`.
- Added regression test `test_suppliers_and_credit_parties_soft_delete_and_restore_in_recycle_bin` in `tests/Feature/CreditPartyLedgerTest.php`.

---

## [2026-12-21] — Header Quick Sidebar & Mobile Top Shortcut Bar

**What:**
- Added a top-left **Quick Sidebar (`PanelLeft`)** trigger next to the Royal Nest logo in `resources/js/Layouts/AppLayout.vue` opening a left slide-over drawer with key shortcuts (হোম, আজকের বাজার ও এন্ট্রি, স্টাফ তালিকা, আজকের হাজিরা, বাকি খাতা, দৈনিক সেল, দোকান খরচ, লাভ-ক্ষতি হিসাব, মালপত্র ও স্টক, মহাজন ও বাকি হিসাব, দৈনিক রিপোর্ট).
- Added a slim, horizontally scrollable **Mobile Top Quick-Shortcut Bar** (`md:hidden`) directly under the top header for 1-tap access without needing the bottom menu drawer, plus `animate-slide-in-left` and `no-scrollbar` utilities in `resources/css/app.css`.

---

## [2026-12-21] — Universal Voice Search Command Bar, Bangla Party Categories & Party Dining-Due Offset

**What:**
1. **Universal Instant Voice & Text Search** (`app/Http/Controllers/UniversalSearchController.php`, `resources/js/Components/UniversalSearchModal.vue`, `resources/js/Layouts/AppLayout.vue`, `resources/js/Pages/Employees/Profile.vue`):
   - Added header `খুঁজুন...` (`Ctrl+K`) and `ভয়েস` (`🎤`) command bar supporting instant navigation across pages (`বাকি খাতা`, `পার্টি`, `হাজিরা`, `স্যালারি`, `স্টক`), staff disambiguated by name + role + sub-tab (`"ফাহিম গ্লাস বয় স্যালারি"`, `"ফাহিম ওয়েটার হাজিরা"`), suppliers/parties by name/category, credit parties, and products — auto-opening on single clear voice matches.
2. **Bangla Party Categories & Supplier Dining-Due Contra Offset** (`2026_12_21_000001_add_supplier_id_to_credit_parties_table.php`, `app/Services/AppOptionsService.php`, `app/Services/CreditPartyService.php`, `app/Http/Controllers/SupplierController.php`, `resources/js/Pages/Suppliers/Profile.vue`):
   - Replaced default supplier categories with natural Bangla restaurant categories (`মুদি বাজার`, `হলুদ-মরিচ ও মসলা`, `কাঁচাবাজার`, `মাংস ও মুরগি`, `মাছ`, `দুধ ও বেকারি`, `গ্যাস ও জ্বালানি`, `প্যাকেজিং ও টিস্যু`, `অন্যান্য`).
   - Linked supplier profiles to their dining credit ledger (`credit_parties.supplier_id`), allowing `+ খাওয়ার বাকি লিখুন` directly from a supplier's profile and an optional **`খাওয়ার বাকি বিল থেকে মাইনাস (কাটাকাটি) করুন`** contra-offset checkbox during bill settlement without touching the Cash Drawer.
3. **Regression Tests** (`tests/Feature/CreditPartyLedgerTest.php`):
   - Added `test_universal_voice_search_disambiguates_staff_roles_tabs_and_parties` covering role/tab voice search and supplier dining-due contra-offset math.

---

## [2026-12-21] — Confirmed Staff Attendance Shortcut (Present, Half, Double, Absent + Custom Amount)

**What:**
- Replaced accidental 1-click attendance shortcuts on `Employees/Index.vue` with a compact **Confirm Attendance** modal supporting **`আছে` | `হাফ` | `ডাবল (২x)` | `আসেনি`**, per-day shift selection (`সকাল` | `বিকাল / রাত` | `পুরো দিন (১২ ঘ.)`), and an optional custom daily wage amount override.
- Updated `EmployeeService::markAttendance()` to cleanly update a single per-day attendance record without creating duplicate rows when switching shifts on the same date.

---

## [2026-12-21] — Per-Day Shift Confirmation (Morning, Evening, Full Day & One-Day Double Duty)

**What:**
- Separated `পুরো দিন` (`full_day`, 1× daily wage) from one-day `ডাবল (২x)` (`double`, 2× daily wage) so regular full-day staff are tracked in their own category and double duty is marked per-day inside attendance rather than permanently on the staff profile.
- Made shift optional (`প্রতিদিন হাজিরায় ঠিক হবে`) when adding/editing staff in `Employees/Index.vue`, and added 1-tap shift pills (`সকাল` | `বিকাল/রাত` | `পুরো দিন` | `ডাবল (২x)`) per row in `Employees/BulkAttendance.vue`.
- Updated `EmployeeAttendance::resolveDailyWage()` (2× for `double` + `present`, 1× for `morning`/`evening`/`full_day`) and `EmployeeService::recordBulkAttendance()` / `getMissingAttendanceAlerts()` to cleanly update per-day shifts without duplicate rows or stale alerts.
- Added regression test `test_per_day_shift_selection_full_day_vs_one_day_double_duty_wage`.

---

## [2026-12-20] — Fix All Invisible Hover States & Number Input Mic Overlap

**What:**
- Fixed `.hover:text-white:hover` across 59 UI locations in `warm-paper` and `soft-neutral` light themes (which previously turned text pure white on light backgrounds, making hovered links/tabs/buttons invisible).
- Guaranteed crisp `#ffffff` text and icons whenever hovering onto any solid accent fill (`hover:bg-amber-*`, `hover:bg-emerald-*`, `hover:bg-rose-*`, `hover:bg-blue-*`, `hover:bg-indigo-*`) across all 3 themes.
- Hid native `<input type="number">` spin arrows so the universal inline voice mic buttons sit cleanly without overlapping browser controls.

---

## [2026-12-20] — Royal Emerald Theme Overhaul & Universal Instant Field Voice Input

**What:**
1. **Royal Emerald Calm Theme System** (`resources/css/app.css`, `resources/js/Composables/useTheme.js`):
   - Redesigned all 3 themes into a clutter-free 2-color editorial palette: **Cream + Dark Emerald Green** (`warm-paper`), **Soft White + Dark Emerald Green text/accents** (`soft-neutral`), and **Calm Charcoal + Soft Emerald** (`soft-charcoal`), harmonizing all secondary accents and keeping soft muted rose solely for due/loss/void states.
2. **Universal Instant Field Voice Input** (`resources/js/Composables/useUniversalFieldVoice.js`, `resources/js/Layouts/AppLayout.vue`, `resources/js/Components/Voice/VoiceField.vue`):
   - Automatically attaches a crisp, zero-reparenting inline mic icon inside the right edge of every eligible text, number, search, phone, and textarea field across all 33 pages and modals (skipping password/date/readonly/existing `VoiceField`).
   - Supports instant live interim Bangla/English speech, automatic Bangla spoken word-number parsing (`পাঁচশো` → `500`, `বারোশো` → `1200`, `সাড়ে তিন` → `3.5`) for numeric inputs, clean digit extraction for phone inputs, and seamless single-tap switching between fields.

---

## [2026-12-20] — Customer / Party Credit Ledger (বাকি খাতা — দোকানদার ও পার্টি)

**What:**
- Added `credit_parties` and `credit_party_transactions` tables (`2026_12_20_000001_create_credit_parties_tables.php`), models (`CreditParty`, `CreditPartyTransaction`), service (`CreditPartyService`), controller (`CreditPartyController`), and mobile-first Bangla page (`resources/js/Pages/CreditParties/Index.vue`) accessible at `/credit-parties` and from the `আরও` menu.
- Today's party due bills (`due_bill`) automatically add into today's Total Sales in `CashReconciliationService`, `ProfitLossService`, `DashboardController`, `ProfitCalculatorController`, and `DailySummaryController`.
- Later due collections (`collection`) credit the chosen financial account as `other_cash_receipts` (`reference_type = CreditPartyTransaction::class`), automatically excluded from new cash sales to prevent double-counting.
- Full immutable void/reversal support (`POST /credit-parties/transactions/{transaction}/void`), SW non-cache rule for `/credit-parties`, and regression test suite (`tests/Feature/CreditPartyLedgerTest.php`).

---

## [2026-12-19] — Fix Staff Creation Blocked by Soft-Deleted Employee ID Collision

**What:**
- Updated `EmployeeService::generateNextEmployeeId()` to scan `Employee::withTrashed()` so soft-deleted staff in the Recycle Bin never cause a `unique:employees,employee_id` 422 collision when adding new staff, and cleared `rn_unmarked_staff_{today}` cache on creation.
- Added inline validation error display (`empForm.errors`) inside the Add/Edit Staff modal in `resources/js/Pages/Employees/Index.vue`, cleared stale errors on open, and made `phone` optional to match backend validation.
- Added regression test `test_employee_creation_succeeds_after_soft_deleting_previous_employee` in `tests/Feature/SyncIntegrityAndCustomAttendanceWageTest.php`.

---

## [2026-12-19] — Full-Stack Performance Optimization (SQL N+1, Middleware Caching, GPU & Prefetch)

**What:**
1. **Middleware & Options Caching** (`app/Services/AppOptionsService.php`, `app/Http/Middleware/HandleInertiaRequests.php`, `app/Services/EmployeeService.php`):
   - Consolidated 7 per-request `business_settings` queries into 1 cached query (`rn_app_options_v1`), cached `unmarked_staff_count` (auto-invalidated when attendance is saved), and skipped redundant `user_roles` joins for standard primary roles.
2. **N+1 SQL Query Elimination** (`app/Models/Purchase.php`, `app/Http/Controllers/DashboardController.php`, `app/Http/Controllers/SmartCostController.php`, `app/Http/Controllers/ProfitCalculatorController.php`, `app/Services/ProfitLossService.php`):
   - Added `withSum('paymentAllocations', 'allocated_amount')` support on `Purchase` accessors, batched active FIFO `StockBatch` lookup into 1 query in `/calculator`, and batched `EmployeeAttendance` queries in both `ProfitLossService::getDailySummary()` and `getRangeSummary()`.
3. **Mobile 60fps CSS & Inertia v3 Prefetch** (`resources/css/app.css`, `resources/js/Layouts/AppLayout.vue`):
   - Removed `background-attachment: fixed` and per-card `backdrop-filter: blur()` to eliminate mobile GPU scroll/tap jank while keeping subtle frosted translucent styling and light `blur(8px)` on header/bottom bar.
   - Enabled Inertia v3 `prefetch` on all core desktop and mobile navigation links for near-instant page transitions.

---

## [2026-12-19] — WCAG-AA Color Contrast Overhaul, UI Polish & Universal Bengali Numerals

**What:**
1. **Color Contrast & Theme Harmonization** (`resources/css/app.css`, `resources/js/Layouts/AppLayout.vue`):
   - Recalibrated all 3 themes (`warm-paper`, `soft-neutral`, `soft-charcoal`) to WCAG-AA contrast levels and harmonized secondary accents (`purple`, `cyan`, `orange`, `blue`, `indigo`, `gray`) so no garish or dark-on-dark/yellow-on-white text appears in any mode.
   - Extended light-theme white-text protection to all descendants inside colored buttons and gradient containers, fixed `hover:bg-amber-400` in light mode, styled native `<select> option` tags, softened light-mode modal backdrops, and excluded `<input>`/`<select>`/`<textarea>`/`<button>` from card glassmorphism shadows/borders.
   - Added responsive `max-w-[calc(100vw-2rem)]` to the desktop `আরও` dropdown and active amber highlight + `safe-area-inset-bottom` padding to the mobile bottom bar.
2. **Global Bengali Numerals (Excluding Phone Numbers & Dates)** (`resources/js/Utils/bnDigits.js`, `resources/js/app.js`, `resources/js/Composables/useI18n.js`, 22 Vue pages/components):
   - Added global Vue helpers (`$bn`, `$bnNum`, `$tk`) and exported `formatCurrency` / `formatNumber` from `useI18n.js` (fixing missing import in `Cash/Reconciliation.vue`).
   - Converted 120+ numeric/currency/salary/stock/count formatters across all Vue screens to Bengali digits (`০১২৩৪৫৬৭৮৯`), strictly keeping phone numbers and dates in English digits.

---

## [2026-12-19] — Restaurant-Specific Bangla Staff Roles

**What:**
- Updated default ordered `staff_roles` in `app/Services/AppOptionsService.php`, `resources/js/Pages/Employees/Index.vue`, and voice role recognition in `resources/js/Composables/useVoiceCostParser.js`: `বাবুর্চি`, `বাবুর্চির হেল্পার`, `রুটির কারিগর`, `রুটির হেল্পার`, `পরোটার কারিগর`, `পরোটার হেল্পার`, `হান্ডিওয়ালা`, `গ্লাস বয়`, `প্লেট বয়`, `পার্সেল বয়`, `ওয়েটার`, `ক্লিনার`, `কারিগর`, `হেল্পার`, `ক্যাশিয়ার`, `ম্যানেজার`.

---

## [2026-12-18] — Full A-to-Z Production Readiness Audit & Fixes

**What:**
1. **Fixed 404 on Expense Void & Added Missing Void Controls** (`resources/js/Pages/Costs/Index.vue`):
   - Corrected `voidExpense` route from `/operating-expenses/{id}/void` to `/expenses/{id}/void`.
   - Added `বাতিল` (Void) actions and `বাতিলকৃত` badges across all 4 entry buckets (`duePurchases`, `recentSupplierPayments`, `recentSalaryPayments`, `recentAdvances`) matching `cashPurchases` and `recentExpenses`.
2. **Bulk Validation Guards & Due Supplier Selector** (`app/Http/Controllers/SmartCostController.php`, `resources/js/Components/Voice/BulkVoiceEntryModal.vue`):
   - Added clean HTTP 422 `ValidationException` guards in `storeBulk()` when `salary_payment`/`salary_advance` lacks `employee_id` or `supplier_payment` lacks `supplier_id` (preventing 404 via `findOrFail`).
   - Added inline `মহাজন` (`supplier_id`) dropdown inside `BulkVoiceEntryModal.vue` whenever a purchase row is set to `বাকি` (`due`).
3. **Global Validation Error Banner** (`resources/js/Layouts/AppLayout.vue`):
   - Displays the first Inertia `page.props.errors` message alongside flash alerts (when `flash.error` is absent) so 422 validation errors are never silently swallowed.
4. **Accounting & Data Integrity Fixes** (`app/Http/Controllers/SmartCostController.php`, `app/Services/SmartCostService.php`, `app/Http/Controllers/DashboardController.php`, `app/Services/SupplierService.php`):
   - Persisted `payee` in `SmartCostController::store()` validation.
   - Derived `paymentMethod` dynamically from the selected account's `type` (`cash`/`bank`/`mfs`/`other`) in `handleSalaryAdvance()` and `handleSupplierPayment()` instead of hardcoding `'cash'`.
   - Excluded `reversal_status = 'voided'` records from `DashboardController` (`totalStaffAdvances`) and `SupplierService` (`paidAtDelivery`, `allPaymentsTotal`).
5. **PWA Service Worker Cache Hardening** (`public/sw.js`):
   - Bumped `CACHE_NAME` to `royalnest-static-v2` and explicitly excluded `/products`, `/consumables`, `/categories`, `/settings`, `/audit-logs`, `/recycle-bin`, and `/users` from caching.
6. **Regression Tests** (`tests/Feature/SyncIntegrityAndCustomAttendanceWageTest.php`):
   - Added coverage for bulk missing-FK 422 guards, `payee` persistence + expense voiding, and voided `EmployeeAdvance` exclusion on the dashboard.

---

## [2026-12-18] — One-by-One Voice Entry Mode (Separate Auto-Appended Cards)

**What:**
- Upgraded `BulkVoiceEntryModal.vue` with **`একটা করে বলুন`** as the default mode alongside **`সব একসাথে / পেস্ট`**.
- Speaking 1 item (single-shot recognition) and pausing automatically appends it as its own numbered editable card (`1, 2, 3...`) with a quote of the raw spoken text, clears the input box, and flips the mic label to **`পরেরটা বলুন`** — never merging with or overwriting earlier items.
- Added `parseSingleVoiceItem()` to `resources/js/Composables/parseBulkVoiceText.js` so single-item voice dictation stays cleanly isolated as one entry, and preserved `সব একসাথে / পেস্ট` for multi-line pasting.

---

## [2026-12-18] — Reliable Continuous Voice Engine & Zero-Comma Bangla Bulk Parser

**What:**
1. **Cross-Browser Web Speech API Engine** (`resources/js/Composables/useVoiceCostParser.js`):
   - Fixed premature stop (`continuous: true` with automatic seamless 180ms restart on Android Chrome), transcript overwriting (now appends finalized chunks), dropped trailing words on stop (flushes `interimTranscript`), and stale `InvalidStateError` (creates a fresh `SpeechRecognition` instance per session).
   - Added explicit HTTPS/secure-context check, `getUserMedia` mic permission pre-check, live `statusText`, and clear Bangla error messages.
2. **Smart Bangla & English Bulk Parser** (`resources/js/Composables/parseBulkVoiceText.js`, `resources/js/Components/Voice/BulkVoiceEntryModal.vue`):
   - Added full Bengali & English spoken word-number normalization (`দশ`, `পাঁচশো`, `বারোশো`, `আড়াইশো`, `সাড়ে তিন`, `এক হাজার পাঁচশো`, `দুই হাজার`, etc.) with Unicode-safe boundaries.
   - Added zero-comma continuous speech auto-segmentation (splits after `টাকা` + trailing qualifiers like `বেতন`, `বাকি`, `অগ্রিম`, `বিল শোধ`, `করে`), per-unit pricing (`৫ কেজি আড়াইশো টাকা করে` → `৳1,250`), and Unicode-normalized Bangla/English fuzzy aliases (`চাউল`/`rice` → `চাল`, `মুরগী`/`chicken` → `মুরগি`, `তেল`/`oil` → `তেল`, etc.).
   - Added live debounced re-parsing as you speak/type, glowing listening indicator, and an explicit fallback hint for browsers without Web Speech API (keyboard mic).

---

## [2026-12-18] — Effortless Bulk Voice Entry, 1-Tap List-to-P&L Import & Glassmorphism Polish

**What:**
1. **Atomic Bulk Entry Endpoint** (`routes/web.php`, `app/Http/Controllers/SmartCostController.php`):
   - Added `POST /daily-costs/bulk` executing up to 100 mixed entries (`purchase`, `expense`, `salary_payment`, `salary_advance`, `supplier_payment`) inside a single `DB::transaction`, cleanly routing unmatched purchase names as operating expenses.
2. **Bulk Voice / Text Entry Modal** (`resources/js/Components/Voice/BulkVoiceEntryModal.vue`):
   - Reuses `useVoiceCostParser` (`bn-BD` / `en-US`) plus paste/type fallback to split continuous speech (commas, `।`, newlines, `এবং`/`আর`/`তারপর`), convert Bengali digits, fuzzy-match products/employees/suppliers, and render editable preview cards before saving (never auto-submits).
3. **Effortless Entry & Bulk Queue** (`resources/js/Pages/Costs/Index.vue`):
   - Streamlined the default Purchase form to 3 essential fields (`পণ্য`, `পরিমাণ`, `দর`) + `নগদ / বাকি / আংশিক` pills (tucking optional fields inside `+ আরও অপশন`), added a manual/voice **Bulk Queue**, and wired the prominent `বাল্ক ভয়েস` button.
4. **1-Tap List 1 → List 2 P&L Import** (`app/Http/Controllers/ProfitCalculatorController.php`, `resources/js/Pages/Calculator/Daily.vue`):
   - Added unified `importableEntries` covering all active today's purchases (cash/due), operating expenses, old supplier due payments, and staff payouts with smart tags (`সুপারিশকৃত`, `আগের বিল (সাধারণত বাদ)`, `হাজিরা বিল অটো যোগ আছে`).
   - Replaced the read-only list with interactive side-by-side glass cards (2 tabs on mobile) where tapping any item toggles `+ নিন` / `✓ নেওয়া হয়েছে` directly into List 2, persisting non-expense imports via `extra_items.*.source_key` with zero new migrations.
5. **Glassmorphism & Soft Ambient Glow** (`resources/css/app.css`):
   - Added subtle radial-gradient ambient glow meshes, frosted `backdrop-filter: blur` glass surfaces, specular borders, and diffused button/focus glows tailored to all 3 themes (`warm-paper`, `soft-neutral`, `soft-charcoal`), automatically disabled when printing.

---

## [2026-12-18] — Professional Calm UI Redesign (4 Core Mobile-First Bangla Screens & Two-List Architecture)

**What:**
1. **Two-List Controller Data** (`app/Http/Controllers/DashboardController.php`, `app/Http/Controllers/SmartCostController.php`, `app/Http/Controllers/ProfitCalculatorController.php`):
   - Added unified `overview`, `cashOutflows`, and itemized `cash_outflow_items` props (preserving all existing props) so the two core lists — **List 1: সেল বের করার লিস্ট (Cash Outflows)** and **List 2: লাভ-লসের খরচের লিস্ট (P&L Costs)** — stay strictly synchronized across Home, Entry, and Calculator.
2. **Calm Single-Row Navigation** (`resources/js/Layouts/AppLayout.vue`):
   - Replaced the double-row header, 3 dropdown menus, glowing voice pill, and floating 3D mobile button with a flat, calm single-row header (6 core links + 1 single `আরও` dropdown) and a 5-item flat mobile bottom bar (`হোম`, `এন্ট্রি`, `হিসাব`, `রিপোর্ট`, `মেনু`). All existing 25+ modules remain accessible inside `আরও` and the mobile drawer.
3. **Redesigned Home Screen** (`resources/js/Pages/Dashboard.vue`):
   - Removed all decorative blur glows and rainbow gradients; replaced with 4 calm `tabular-nums` KPI cards (`গতকালকের ক্যাশ`, `সেল`, `লাভ/লস`, `নগদ`), 2 primary actions (`নতুন এন্ট্রি`, `দৈনিক রিপোর্ট`), both dedicated lists side-by-side, gentle attendance reminder, and a 3-tile operations footer.
4. **Simplified Universal Entry** (`resources/js/Pages/Costs/Index.vue`):
   - Replaced the 1,064-line form (6 accounting tiles + 7 English tabs) with a calm 4-tab Bangla form (`মাল/বাজার কেনা`, `সাধারণ খরচ`, `পুরানো বিল শোধ`, `স্টাফ পেমেন্ট`) with 1-tap `নগদ / বাকি / আংশিক` pills, live staff payable display, compact voice trigger, and a 2-tab side/bottom list (`সেল বের করার লিস্ট` and `সব এন্ট্রি (৪ ভাগ)`).
5. **3-Step Sales & P&L Workspace** (`resources/js/Pages/Calculator/Daily.vue`):
   - Rebuilt into 3 clean steps (**ধাপ ১: সেল বের করুন**, **ধাপ ২: লাভ-লসের খরচ**, **ধাপ ৩: ফাইনাল ও একটাই `সব সেভ করুন` বাটন**) with collapsible List 1 cash drawer items, collapsible digital sales, `খরচ / বাকি` stock toggle, checkboxes for expenses/presets/reminders, and one unified save button.

---

## [2026-12-18] — Calm 3-Theme UI, Sync Integrity Fixes, Custom Attendance Wages, Daily Closing Sheet & Bangla Report Image Export

**What:**
1. **Synchronization Integrity & Custom Daily Attendance Wage** (`database/migrations/2026_12_18_020732_add_wage_amount_to_employee_attendances_table.php`, `app/Models/EmployeeAttendance.php`, `app/Services/EmployeeService.php`, `app/Services/ProfitLossService.php`, `app/Services/CashReconciliationService.php`, `app/Http/Controllers/SmartCostController.php`, `app/Http/Controllers/ProfitCalculatorController.php`, `app/Http/Controllers/EmployeeController.php`, `app/Services/SmartCostService.php`, `resources/js/Pages/Employees/BulkAttendance.vue`, `resources/js/Pages/Employees/Index.vue`):
   - Added nullable `wage_amount` to `employee_attendances` and centralized daily wage calculation in `EmployeeAttendance::resolveDailyWage()` so custom per-day wages (e.g. early leave ৳200) immediately sync across P&L, staff profile, monthly payroll, and Daily Costs without double-counting multi-shift days.
   - Defaulted new staff `salary_type` to `daily` (while preserving existing `monthly`/`hourly` records).
   - Fixed `CashReconciliationService` to exclude `reversed`, `compensating`, and `voided` `AccountTransaction` rows and voided `DailySale` records, and to carry forward the most recent prior `counted_closing_cash` across skipped/closed days.
   - Fixed `EmployeeService::getEmployeeProfile`, `SmartCostController`, and `ProfitCalculatorController` to exclude voided payments, advances, sales, and operating expenses.
   - Added `recentSalaryPayments`, `recentAdvances`, and `recentSupplierPayments` to `SmartCostController` so payouts immediately appear on the Daily Costs screen.
   - Safely defaulted `SmartCostService::handlePurchase` cash account to the active cash drawer when `paid_amount > 0` and no account ID is supplied.
2. **Calm 3-Theme UI & Mobile-First Navigation** (`resources/css/app.css`, `resources/js/Composables/useTheme.js`, `resources/views/app.blade.php`, `resources/js/Layouts/AppLayout.vue`):
   - Added 3 curated, eye-friendly themes via Tailwind v4 CSS variables with `localStorage` persistence and zero-flash inline `<head>` initialization: **Warm Paper** (default light cream), **Soft Neutral** (clean soft white/gray), and **Soft Charcoal** (gentle dark charcoal).
   - Added 1-tap theme switcher in the top bar and 3-card selector inside the mobile drawer, removed harsh pulsing/glow effects, and streamlined top navigation to 6 core links (`হোম`, `এন্ট্রি`, `স্টক`, `স্টাফ`, `লাভ-লস`, `দৈনিক রিপোর্ট`) while keeping all existing pages inside grouped menus/drawer.
3. **Simplified Universal Entry & 4 Separate Lists** (`resources/js/Pages/Costs/Index.vue`):
   - Added 1-tap `নগদ` / `বাকি` / `আংশিক` payment mode pills on Purchase entry (auto-syncing `paid_amount` while respecting due/partial choices).
   - Grouped the "আজকের রেকর্ড" panel into 4 clearly separated, filterable lists: **নগদে কেনা**, **বাকিতে কেনা / বিল বাকি**, **আগের পুরানো বিল শোধ**, and **অন্যান্য খরচ ও স্টাফ**.
4. **Daily P&L Closing Sheet, Presets, Reminders & Used/Remaining Stock Toggle** (`database/migrations/2026_12_18_021437_create_daily_cost_presets_and_closings_tables.php`, `app/Models/DailyCostPreset.php`, `app/Models/DailyClosing.php`, `app/Http/Controllers/ProfitCalculatorController.php`, `resources/js/Pages/Calculator/Daily.vue`):
   - Added `খরচ` / `বাকি` (`used` / `remaining`) toggle per stock usage row (auto-computing used quantity from remaining shelf stock for FIFO deduction).
   - Added Cash Drawer Auto-Sales helper (`নগদ + আজকের ক্যাশ খরচ − গতকালকের ক্যাশ`).
   - Added reusable `daily_cost_presets` with gentle reminders for unchecked daily items, selectable expense checkboxes, ad-hoc extra items, and persistent `daily_closings` snapshots synced with `DailyCashReconciliation`.
5. **Unified Bangla Daily Summary Report & Compact Image Export** (`app/Http/Controllers/DailySummaryController.php`, `resources/js/Pages/Reports/DailySummary.vue`, `resources/js/Composables/useDailyReportImage.js`, `routes/web.php`):
   - Added `/reports/daily-summary` displaying **গতকালকের ক্যাশ**, **সেল**, **লাভ/লস**, **নগদ**, and the 4 separated transaction lists plus FIFO stock usage.
   - Added zero-dependency HTML5 `<canvas>` exporter producing a crisp, compact Bangla JPEG (~90–220 KB) on a clean white background with dark-slate charcoal text ready for WhatsApp sharing.
6. **Verification**: Added `tests/Feature/SyncIntegrityAndCustomAttendanceWageTest.php` covering custom attendance wage sync, cash reconciliation reversal exclusion & carry-forward, FIFO rice batch split (5×100 + 5×120 = 1,100), voided exclusion in calculator, daily presets/closings, and the 4-bucket daily summary report.

---

## [2026-11-14] — Phase 1.1: Immutable Financial Ledger, Calculator Consumption Revision & Strict Channel Isolation

**What:**
1. **Immutable Financial Ledger (`account_transactions`)** (`database/migrations/2026_11_14_000001_add_reversal_columns_to_account_transactions.php`, `app/Models/AccountTransaction.php`, `app/Services/DailySalesService.php`):
   - Added schema columns `reversal_status`, `reversal_of_id`, `reversed_at`, `reversed_by`, `reversal_reason`, and `compensating_transaction_id` with self-referential foreign keys.
   - Completely eliminated physical hard-deletion (`$txn->delete()`) during DailySale updates.
   - Replaced with explicit compensating reversal transactions (`type` inverse, `reversal_status = 'compensating'`) while marking original transactions as `reversed`.
   - Maintains 100% immutable audit history of all ledger entries with zero account balance drift across repeated edits.
2. **Calculator Consumption Revision Engine** (`database/migrations/2026_11_14_000002_add_revision_columns_to_consumptions.php`, `app/Models/Consumption.php`, `app/Services/ConsumptionRevisionService.php`, `app/Http/Controllers/ProfitCalculatorController.php`):
   - Created `ConsumptionRevisionService::reviseConsumption()` to safely handle corrections to kitchen raw material usage.
   - Restores exact depleted quantities back to historical FIFO `stock_batches` and logs offsetting `adjustment_in` movements to `stock_ledger`.
   - Re-applies FIFO consumption for the corrected quantity, preventing double-deductions (e.g. 10 kg corrected to 12 kg deducts a net 12 kg, not 22 kg).
   - Injected into `ProfitCalculatorController::store` supporting both additive submissions and corrective revisions via `consumption_id`.
3. **Strict Payment Channel Isolation (Zero Fallback)** (`app/Services/DailySalesService.php`, `app/Http/Controllers/ProfitCalculatorController.php`, `app/Http/Controllers/CashReconciliationController.php`):
   - Eliminated all automatic fallback from digital MFS channels (`bkash`, `nagad`) and bank accounts to cash drawer.
   - Any transaction with non-zero bKash, Nagad, or Bank sales strictly requires an active financial account of that type, failing with a `ValidationException` otherwise.
   - Only `other` channel retains fallback to cash if no dedicated `other` account exists.
4. **Comprehensive Automated Regression Suite** (`tests/Feature/Phase1ImmutableLedgerAndConsumptionRevisionTest.php`):
   - Added 8 dedicated feature tests covering:
     - Preservation of original `AccountTransaction` rows without hard deletion.
     - Compensating reversal rows referencing originals via `reversal_of_id`.
     - Repeated successive sales corrections without account balance drift.
     - Consumption quantity increase revision adjusting stock accurately.
     - Consumption quantity reduction revision restoring FIFO batches.
     - Missing bKash account blocking both manual and calculator sales without silent fallback.
     - Zero-value sales channels producing zero empty ledger rows.
   - Entire application test suite: **128/128 tests (667 assertions) passing 100% green**.
   - Production frontend compiled cleanly with Vite 8 (13.92s, 0 errors).

**Why:** Fulfill the Phase 1.1 architectural mandate to guarantee accounting immutability, prevent inventory discrepancies from usage revisions, and enforce strict financial channel segregation.
**How:** Created migrations for reversal metadata, implemented `ConsumptionRevisionService`, refactored `DailySalesService`, updated `ProfitCalculatorController` and `CashReconciliationController`, and wrote comprehensive regression tests.
**Where:** `royal-nest/database/migrations/*`, `royal-nest/app/Models/*`, `royal-nest/app/Services/*`, `royal-nest/app/Http/Controllers/*`, `royal-nest/tests/Feature/*`, `royal-nest/docs/*`.
**Impact:** 100% test pass rate (128/128), zero regressions, permanent financial audit trails, and mathematically sound FIFO batch reversals.

---

## [2026-11-13] — Verification Audit: Credit Settlement Pool in Statements & Refund Idempotency

**What:**
1. **Dynamic Credit Note Pool in Supplier Statements** (`app/Services/SupplierService.php`):
   - Integrated available return credit notes from paid purchases into the FIFO settlement pool in `getSupplierStatement`.
   - Subsequent purchase invoices automatically reflect applied credit in `remaining_bill_due` and `status` (`paid` / `partially_paid`), reconciling invoice-level outstanding dues with `$supplier->current_balance` and statement running dues.
2. **Refund Reference Idempotency & Concurrency Hardening** (`app/Services/ReversalService.php`):
   - Added duplicate reference check in `recordSupplierRefund` preventing accidental resubmissions or duplicate refunds under the same voucher/reference code.
3. **Comprehensive Regression Verification Suite** (`tests/Feature/SupplierCreditNotesAndRefundsTest.php`):
   - Added 5 new automated regression tests (14 total) covering:
     - Recorded payment without actual money movement drawer behavior.
     - Credit note application across multiple subsequent purchase invoices.
     - Invoice-level remaining dues reconciling with supplier balance and statement running balance.
     - Duplicate refund reference prevention and idempotency.
     - FIFO partial return after both kitchen consumption and wastage, confirming 100% preservation of historical COGS and wastage entries.
   - Complete test suite: **108/108 tests (566 assertions) passing 100% green**.
   - Vite 8 production build compiled in 5.17s (0 errors).
   - Deployment bundle repackaged: `dist/royal_nest_production_deployment.zip`.

**Why:** Completely fulfill the user's audit mandate by verifying that credit notes not only reduce balance sheet liabilities but also settle invoice-level remaining dues in statements, while enforcing refund idempotency.
**How:** Enhanced `SupplierService::getSupplierStatement`, added duplicate check in `ReversalService`, and added 5 new tests in `SupplierCreditNotesAndRefundsTest`.
**Where:** `royal-nest/app/Services/SupplierService.php`, `royal-nest/app/Services/ReversalService.php`, `royal-nest/tests/Feature/SupplierCreditNotesAndRefundsTest.php`, `royal-nest/docs/*`.
**Impact:** 100% test pass rate (108/108), mathematical reconciliation across micro (invoice) and macro (supplier balance) levels, zero regressions.

---

## [2026-11-13] — Critical Accounting Integrity: Strict Separation of Purchase Voids vs Supplier Refunds & Persistent Credit Notes

**What:**
1. **Elimination of Fake Account Deposits on Purchase Voids** (`app/Services/ReversalService.php`):
   - Removed automatic deposits to cash/bank accounts upon voiding or returning purchases. Voiding an invoice or returning goods now strictly returns shelf stock via compensating `purchase_return` ledger entries and adjusts supplier accounts without falsely inflating cash drawer or bank balances.
2. **Uncapped Supplier Credit Note Calculation** (`app/Services/ReversalService.php`):
   - Eliminated the defective `min($unpaidDue, $returnedValue)` cap in `voidPurchase`. Replaced with decrementing supplier `current_balance` by the full returned shelf stock value (`$totalReturnedValue`).
   - For fully paid or partially paid purchases, this decrement naturally creates or increases a persistent credit note (negative `current_balance`), guaranteeing credit balances never disappear when unpaid bill dues are zero.
   - Future credit purchases automatically absorb and offset this credit balance without generating duplicate revenue in Profit & Loss statements.
3. **Pessimistic Locking & Validation for Supplier Refunds** (`app/Services/ReversalService.php`):
   - Hardened `recordSupplierRefund` with `Supplier::lockForUpdate()`.
   - Strictly enforced that cash/bank refunds can only be received if the supplier holds an active credit note (`current_balance < 0`) and capped at the available credit balance (`abs($current_balance)`), preventing double-crediting, duplicate refunds, and negative balance drift.
4. **Comprehensive Supplier Statement Alignment** (`app/Services/SupplierService.php`):
   - Updated `getSupplierStatement` to dynamically render:
     - Purchase returns / credit notes (`type = 'credit_note'`, net effect: $-V_{\text{ret}}$).
     - Supplier cash/bank refund vouchers (`type = 'refund_voucher'`, net effect: $+R$).
   - Synchronized historical prior balances (`$priorPurchasesNet - $priorReturns - $priorPayments - $priorAdvances + $priorRefunds`), guaranteeing that cumulative running due matches live `$supplier->current_balance` across every single line.
5. **Comprehensive Automated Test Suite** (`tests/Feature/SupplierCreditNotesAndRefundsTest.php`):
   - Implemented 9 dedicated regression tests covering:
     1. Unpaid purchase void without fake account deposits.
     2. Supplier refund depositing only into selected account.
     3. Purchase return without cash refund not inflating drawer.
     4. Fully paid purchase return generating exact credit balance.
     5. Partially unpaid return reducing payable and preserving excess credit.
     6. Future purchase credit absorption without duplicate P&L income.
     7. Prevention of double-crediting via simultaneous credit note and refund.
     8. FIFO batch integrity and kitchen food cost preservation.
     9. Prevention of duplicate purchase voids and excess refunds.
   - Entire test suite: **103/103 tests (536 assertions) passing 100% green**.
   - Production frontend compiled cleanly with Vite 8 (7.49s, 0 errors).
   - Repackaged production deployment bundle: `dist/royal_nest_production_deployment.zip`.

**Why:** Eliminate fictitious cash deposits, protect supplier credit notes from being erased when bills are paid, enforce mathematical double-entry invariants, and prevent double-crediting.
**How:** Refactored `ReversalService`, enhanced `SupplierService::getSupplierStatement`, updated test assertions in `SystemWideEnhancementAndReadinessTest`, and added 9 new automated regression tests.
**Where:** `royal-nest/app/Services/ReversalService.php`, `royal-nest/app/Services/SupplierService.php`, `royal-nest/app/Services/PurchaseService.php`, `royal-nest/tests/Feature/SupplierCreditNotesAndRefundsTest.php`, `royal-nest/docs/*`.
**Impact:** 100% test pass rate (103/103), mathematically verified accounts payable and credit notes, zero regressions.

---

## [2026-11-13] — Edge-Case Audit: Corrective Schema Migration, Cash vs Digital Outflow Segregation & Purchase Reversal Safeguards

**What:**
1. **Corrective Nullable Migration** (`database/migrations/2026_11_13_000004_make_reversal_status_nullable.php`):
   - Created safe corrective migration modifying `reversal_status` column across `daily_sales`, `operating_expenses`, `purchases`, `supplier_payments`, `salary_payments`, and `employee_advances` to explicitly allow `NULL` values (`varchar(30) NULL DEFAULT 'active'`).
   - Cleanly migrated in batch 9, ensuring zero schema mismatch or runtime SQL exceptions when handling legacy transactions created before reversal tracking.
2. **Strict Financial Account Outflow Classification & Unlinked Account Isolation** (`app/Http/Controllers/ReportController.php`, `resources/js/Pages/Reports/Transactions.vue`):
   - Eliminated silent fallback to `'cash'` when a transaction lacks an associated financial account (`payment_account_id` is null or deleted). Missing accounts are now explicitly classified as `unknown` with display name `Unlinked / Unknown`.
   - Broken down outflows into three transparent buckets:
     - `actual_cash_outflows`: Physical Cash Drawer outflows only (`account_type === 'cash'`).
     - `digital_bank_outflows`: Digital banking and MFS outflows (`account_type IN ['bank', 'bkash', 'nagad']`).
     - `unresolved_account_outflows`: Flagged transactions with unlinked or unknown accounts, preventing silent contamination of physical cash drawer counts.
   - Updated frontend cards with dedicated visual badges showing physical cash vs bank/MFS breakdowns and a warning alert when unlinked outflows exist.
   - Preserved `total_cash_outflows` as a deprecated backward-compatible alias pointing to `total_account_outflows`.
3. **Purchase Reversal Edge Cases & Partial Return with Credit Note** (`app/Services/ReversalService.php`):
   - Hardened `ReversalService::voidPurchase` to properly handle partially consumed purchase batches when partial return is authorized (`$allowPartialReturn = true`).
   - Automatically calculates remaining shelf stock value (`$totalReturnedValue`). Returns remaining shelf stock via compensating `purchase_return` ledger entries, while crediting supplier due payable only up to the returned shelf stock value (`min($unpaidAmount, $totalReturnedValue)`).
   - Preserves legitimate kitchen consumption food costs in P&L for already-consumed stock while strictly blocking full voids on consumed batches.
4. **Automated Verification Suite** (`tests/Feature/FinalProductionRefinementsTest.php`):
   - Added automated tests for unlinked account isolation (Test 12) and partial purchase return with supplier payable recalculation (Test 13).
   - Full test suite: **94/94 tests (499 assertions) passing 100% green**.
   - Frontend compiled cleanly with Vite 8 (5.38s, 0 errors).
   - Repackaged production deployment zip: `dist/royal_nest_production_deployment.zip`.

**Why:** Prevent cash drawer reconciliation errors from unlinked vouchers, eliminate schema constraint failures on legacy records, and ensure mathematically sound purchase reversals when raw materials have been partially consumed.
**How:** Implemented corrective migration, updated `ReportController` grouping logic, added credit note calculation in `ReversalService`, updated `Transactions.vue`, and added comprehensive automated tests.
**Where:** `royal-nest/database/migrations/*`, `royal-nest/app/Http/Controllers/ReportController.php`, `royal-nest/app/Services/ReversalService.php`, `royal-nest/resources/js/Pages/Reports/Transactions.vue`, `royal-nest/tests/Feature/FinalProductionRefinementsTest.php`.
**Impact:** 100% test pass rate (94/94), zero regressions, transparent cash reconciliation, and robust inventory integrity.

---

## [2026-11-13] — Production Refinements: Bangladesh Timezone, Voided P&L Exclusion & Outflow Report Void Flags

**What:**
1. **Bangladesh Standard Timezone Configuration** (`config/app.php`, `.env`, `.env.production.example`):
   - Configured `'timezone' => env('APP_TIMEZONE', 'Asia/Dhaka')` ensuring runtime timestamps and business dates match local restaurant hours in Bangladesh (UTC+6).
   - Verified that late-evening and midnight restaurant transactions (`23:45` to `00:15`) are cleanly recognized and properly partitioned across business dates without shifting or distorting historical records.
2. **P&L Service Voided Transaction Exclusion** (`app/Services/ProfitLossService.php`):
   - Added explicit filtering `->where(fn ($q) => $q->whereNull('reversal_status')->orWhere('reversal_status', '!=', 'voided'))` across `DailySale` and `OperatingExpense` queries in both single-day (`getDailySummary`) and date-range (`getRangeSummary`) calculators.
   - Guaranteed that cancelled/voided mistaken entries never artificially inflate Gross Sales, Operating Costs, or Net Operating Profit.
   - Preserved backward compatibility for pre-enhancement legacy records where `reversal_status` is `NULL`.
3. **Daily Transactions Report Void Flagging & Real Money Totals** (`app/Http/Controllers/ReportController.php`, `resources/js/Pages/Reports/Transactions.vue`):
   - Passed `reversal_status` across all transaction lines: Purchases, Operating Expenses, Supplier Payments, Staff Salary Payouts, and Staff Advances.
   - Filtered active summary metrics (`total_purchases`, `total_raw_materials`, `total_packaging`, `total_operating_expenses`, `total_supplier_payments`, `total_salary_payments`, `total_advances_issued`, and `total_cash_outflows`) to calculate ONLY active non-voided transactions so report totals strictly reflect genuine money movements.
   - Preserved voided vouchers in all 3 tabs (Purchases, Expenses & Outflows, and Combined Stream) rendered with a prominent `[বাতিল / Voided]` badge, strikethrough styling, and dimmed opacity for complete audit visibility.
4. **Automated Verification Suite** (`tests/Feature/FinalProductionRefinementsTest.php`):
   - Created 11 targeted regression tests covering active vs voided sales in P&L, legacy NULL compatibility, active vs voided expenses, voided purchase exclusion from spend totals, voided supplier/salary payouts, audit visibility of voided vouchers, physical refunds vs voids, Bangladesh midnight timezone partitioning, and unchanged FIFO inventory costing.
   - Full test suite: **92/92 tests (482 assertions) passing 100% green**.
   - Frontend compiled cleanly with Vite 8 (5.70s, 0 errors).
   - Packaged updated production deployment zip: `dist/royal_nest_production_deployment.zip` (240 files, 0.59 MB).

**Why:** Ensure 100% accounting fidelity so that cancelled mistaken transactions never distort financial profit or expense reports, while aligning operational dates with Bangladesh restaurant business hours.
**How:** Configured `config/app.php`, updated `ProfitLossService` and `ReportController` Eloquent queries, updated `Transactions.vue` badges, and verified with 11 comprehensive automated tests.
**Where:** `royal-nest/config/app.php`, `royal-nest/app/Services/ProfitLossService.php`, `royal-nest/app/Http/Controllers/ReportController.php`, `royal-nest/resources/js/Pages/Reports/Transactions.vue`, `royal-nest/tests/Feature/FinalProductionRefinementsTest.php`.
**Impact:** Zero regressions across all 92 tests, complete audit trail preservation, accurate P&L margins, and correct local business-day reconciliation.

---

## [2026-11-13] — Universal Voice Typing, Immutable Audit Trail, Recycle Bin Recovery, Reversal vs Refund Accounting, Super Admin Shield & Visitor Mode

**What:**
1. **Universal Voice Typing System** (`resources/js/Components/Voice/UniversalVoiceModal.vue`, `resources/js/Components/Voice/VoiceInputButton.vue`, `app/Http/Controllers/VoiceLookupController.php`):
   - Added native Web Speech API voice typing modal with Bengali (`bn-BD`) as primary default language and 1-tap English (`en-US`) toggle.
   - Built live fuzzy database lookup endpoint `GET /api/voice/lookup` for matching spoken product names, suppliers, employees, expense categories, and accounts with minimum 2-character queries.
   - Integrated touch-friendly (44px) microphone buttons across all 19 transaction entry forms (Daily Costs, Purchases, Consumables, Operating Expenses, Daily Sales, Supplier Management, Staff Directory).
   - Enforced strict user safety: spoken speech is parsed into an editable Review & Confirm Modal before any field is populated, with **zero automatic form submission**. Included manual fallback text input for noisy environments or unsupported browsers.
2. **Comprehensive Immutable Activity Log & Audit Trail** (`app/Services/AuditLogger.php`, `app/Models/AuditLog.php`, `app/Http/Controllers/AuditLogController.php`, `resources/js/Pages/AuditLogs/Index.vue`):
   - Enhanced `audit_logs` schema with `event_uuid`, `module`, `transaction_reference`, `status`, and `error_message`.
   - Prevented tampering by intercepting `updating` and `deleting` Eloquent events on `AuditLog` model with an immediate `AccessDeniedHttpException`.
   - Added dual-layer audit trail logging: automated capture for authentication, financial vouchers, inventory movements, staff management, and system administration, plus explicit `AuditLogger::logFailure()` for failed validation and unauthorized access attempts.
   - Sanitized all sensitive credentials (passwords, pin numbers, session tokens) before saving JSON diffs.
   - Built a mobile-first timeline dashboard (`/audit-logs`) with module filters, date ranges, user search, before/after JSON diff viewer modal, and streaming CSV export (`/audit-logs/export`).
3. **Deleted Record Recovery & Recycle Bin** (`app/Http/Controllers/RecycleBinController.php`, `resources/js/Pages/RecycleBin/Index.vue`, `app/Models/Product.php`, `Supplier.php`, `Employee.php`, `Category.php`):
   - Enabled soft deletes (`SoftDeletes`) on `Product`, `Supplier`, `Employee`, and `Category` models (`deleted_at` timestamp).
   - Created dedicated Recycle Bin interface (`/recycle-bin`) with responsive tabbed views for each entity type, showing deleted date and original details with 1-tap **Restore** action.
   - Enforced Super-Admin-only permanent purge safety guard: permanently destroying a record is strictly blocked whenever historical transaction dependencies exist (e.g. past purchases, stock ledger entries, sales, or attendance).
4. **Separation of Accounting Void from Actual Money Refund** (`app/Services/ReversalService.php`, `app/Http/Controllers/TransactionReversalController.php`, `resources/js/Pages/Purchases/*`, `Costs/*`, `Expenses/*`, `Sales/*`):
   - Eliminated erroneous assumptions regarding payment reversals by providing two distinct workflows:
     - **Void Mistaken Entry**: For bookkeeping/duplicate typos where no money actually moved; unwinds fictitious ledger entries, restores supplier payables/due amounts, and reverses intact inventory batches without physical cash disbursement.
     - **Actual Refund / Recovery**: For real-world cash or digital money returned; records a distinct linked financial inflow into the designated active financial account with receipt date and reference voucher.
   - **FIFO Purchase Reversal Matrix**: Reversing a purchase with 100% intact shelf stock cleanly unwinds FIFO batches and records a `purchase_return` stock ledger movement; partially consumed purchases block full invoice voiding and mandate partial shelf-stock return; fully consumed purchases strictly block voiding.
5. **Verified Super Admin Identity Shield & Visitor Read-Only Mode** (`app/Http/Controllers/UserController.php`, `app/Http/Middleware/EnsureNotVisitor.php`, `resources/js/Pages/Users/Index.vue`, `app/Models/User.php`):
   - Added `is_super_admin` flag to `users` table, securely locking User ID 1 (`admin@royalnest.com`) against deletion, deactivation, or self-demotion even across email changes.
   - Built User Management dashboard (`/users`) allowing Super Admin to invite users and create Visitor accounts.
   - Built `EnsureNotVisitor` security middleware intercepting all state-changing HTTP methods (`POST`, `PUT`, `PATCH`, `DELETE`) with HTTP 403 Forbidden, while explicitly whitelisting `POST /logout`.
   - Masked sensitive data on visitor sessions (masked employee phone numbers, hidden NID card captures, hidden action buttons).
6. **Instant Daily Cost Breakdown Summary Card** (`resources/js/Pages/Costs/Index.vue`, `app/Http/Controllers/SmartCostController.php`):
   - Added real-time financial KPI breakdown card atop Daily Cost Entry with 6 distinct metric tiles: Raw Materials, Packaging, Operating Expenses, Liability Settlements (Supplier & Salary), Gross Sales, and FIFO COGS.
   - Included interactive date selector and print-ready stylesheet for on-demand cost sheet printing.
7. **Custom Financial Account CRUD** (`app/Http/Controllers/FinancialAccountController.php`, `resources/js/Pages/Accounts/Index.vue`):
   - Added "Add Account" modal and backend `store` / `update` endpoints for creating custom financial accounts with initial balances and active/inactive status toggles.
8. **Automated Verification & Release Packaging**:
   - Created `tests/Feature/SystemWideEnhancementAndReadinessTest.php` with 9 comprehensive tests covering all new features.
   - Entire test suite: **81/81 tests (449 assertions) passing 100% green**.
   - Frontend compiled cleanly with Vite 8 (5.51s, 0 errors).
   - Generated production release package: `dist/royal_nest_production_deployment.zip` (0.58 MB, 240 files).

**Why:** Complete the production-readiness roadmap, empowering the restaurant owner with frictionless voice entry in Bengali, bulletproof audit accountability, safe deleted-item recovery, compliant reversal vs refund accounting, and secure multi-user role segregation.
**How:** Built Web Speech API components, implemented domain services (`ReversalService`, `AuditLogger`), added soft-delete recovery controller, configured `EnsureNotVisitor` middleware, and verified with end-to-end tests and automated release packaging.
**Where:** `royal-nest/app/Services/*`, `royal-nest/app/Http/Controllers/*`, `royal-nest/app/Http/Middleware/*`, `royal-nest/resources/js/*`, `royal-nest/tests/Feature/*`, `royal-nest/database/migrations/*`.
**Impact:** Zero regressions across all 81 automated tests, guaranteed ledger and FIFO integrity, full audit compliance, and an effortless mobile user experience.

---

## [2026-11-13] — Staff Shift System, Daily Purchases & Outflows Report, Multi-Bill Supplier Allocation, Configurable Financial Accounts & Secure PWA Service Worker

**What:**
1. **Restaurant Staff Shift Architecture & Shift-Aware Attendance Alerts** (`database/migrations/2026_11_13_000002_add_shifts_packaging_and_payment_allocations.php`, `app/Models/Employee.php`, `app/Models/EmployeeAttendance.php`, `app/Services/EmployeeService.php`, `app/Http/Controllers/EmployeeController.php`, `resources/js/Pages/Employees/*`, `Dashboard.vue`):
   - Added `assigned_shift` (`morning`, `evening`, `both`) to `employees` and nullable `shift` (`morning`, `evening`, `null` for legacy) to `employee_attendances` with composite unique index `(employee_id, attendance_date, shift)`.
   - Built shift-aware attendance alert engine (`EmployeeService::getMissingAttendanceAlerts`) that detects exact employee and unrecorded shift (`Morning Shift` vs `Evening / Night Shift`), surfacing actionable cards on Dashboard and Staff Directory with 1-tap `Present` / `Half-Day` / `Absent` quick buttons. Alerts clear in real-time as soon as the shift is recorded.
   - Preserved salary calculation rules without arbitrary cuts: Daily wage calculation counts distinct calendar dates attended (`$datesGrouped = $monthAttendances->groupBy(...)`), guaranteeing workers assigned to both shifts receive full agreed daily pay without duplicate charges or arbitrary 0.5 cuts.
2. **Dedicated Salary Payout Shortcut in Cost Entry with Designation Display** (`resources/js/Pages/Costs/Index.vue`, `app/Http/Controllers/SmartCostController.php`):
   - Selecting an employee in Cost Entry instantly displays their Designation (`role`), department, and real-time unpaid salary payable.
   - Payout transactions deduct from the selected active Financial Account and record into `SalaryPayment` with **zero duplicate operating expenses in P&L**.
3. **Daily Purchases, Expenses & Cash Outflow Transactions Reporting** (`app/Http/Controllers/ReportController.php`, `resources/js/Pages/Reports/Transactions.vue`, `resources/js/Layouts/AppLayout.vue`):
   - Created `/reports/transactions` route with 3 responsive mobile-first tabs:
     - **Daily Purchases**: Line-by-line item audit (Item, Qty, Unit, Unit Price, Line Total, Supplier, Invoice #, Payment Status, and Category Badge).
     - **Daily Expenses & Outflows**: Strict accounting separation distinguishing True P&L Operating Expenses (utilities, rent, maintenance) from Balance Sheet Liability Settlements (supplier due payouts, salary disbursements) and Advances.
     - **Combined Stream**: Unified chronological transaction ledger with 1-tap category pills (`Raw Materials`, `Packaging`, `Consumables`, `Operating Expenses`, `Supplier Due`, `Salary`).
4. **Strict Category Separation for Packaging Materials** (`categories.type = 'packaging'`, `products.product_type = 'packaging'`):
   - Created first-class `Packaging Materials` category and product type, strictly separated from raw food ingredients and general consumables.
5. **Multi-Bill & Partial-Bill Supplier Payment Allocation** (`app/Models/SupplierPaymentAllocation.php`, `app/Services/SupplierService.php`, `Costs/Index.vue`, `SupplierController.php`):
   - Created `supplier_payment_allocations` table linking payments to individual purchase bills.
   - Enforces bill outstanding limits (cannot allocate more than remaining bill due), updates bill payment statuses (`paid`, `partial`, `due`), and automatically falls back to general FIFO settlement when allocations are unspecified.
6. **Configurable Financial Accounts & Active Guard** (`app/Services/FinancialAccountService.php`, `app/Http/Controllers/FinancialAccountController.php`, `resources/js/Pages/Accounts/Index.vue`):
   - Added `POST /accounts/{account}/toggle-status` enabling Admin to activate/deactivate accounts (`Main Cash`, `Bank`, `bKash`, `Nagad`).
   - Inactive accounts are hidden from transaction dropdowns and strictly rejected by backend transaction methods (`deposit`, `withdraw`, `transfer`), while historical transaction ledgers remain intact.
7. **Secure PWA Service Worker & Compliant Manifest** (`public/sw.js`, `public/manifest.json`, `resources/views/app.blade.php`):
   - Created `public/sw.js` with static cache versioning (`royalnest-static-v1`) for hashed assets and icons.
   - Strictly enforces zero-cache policy for dynamic documents, navigation requests, API responses, and all authenticated ERP routes (`/api/*`, `/reports/*`, `/sales*`, `/employees*`, `/costs*`, `/accounts*`, `/calculator*`, etc.), preventing any exposure of private financial or session data.
   - Updated `manifest.json` with separate `any` and `maskable` icon definitions and standalone app display.
8. **Automated Verification & Production Build**:
   - Created `tests/Feature/ShiftAttendanceReportsAndAccountsTest.php` with 8 comprehensive automated tests.
   - Entire test suite: **72/72 tests (399 assertions) passing 100% green**.
   - Vite 8 compiled all 55 frontend bundles in 14.48 seconds with 0 errors.
   - Regenerated release bundle: `dist/royal_nest_production_deployment.zip` (0.51 MB, 221 files).

**Why:** Satisfy all approved critical requirements for mobile-first usability, staff shift scheduling, attendance accountability, accurate financial separation between P&L and balance sheet outflows, multi-bill supplier settlements, and an installable, secure PWA experience.
**How:** Implemented database migrations, updated Eloquent models, enhanced domain services, created `Transactions.vue`, refined `Costs/Index.vue` and `Accounts/Index.vue`, configured `sw.js`, and verified with PHPUnit and Vite.
**Where:** `royal-nest/app/Http/Controllers/*`, `royal-nest/app/Services/*`, `royal-nest/app/Models/*`, `royal-nest/resources/js/Pages/*`, `royal-nest/public/sw.js`, `royal-nest/public/manifest.json`, `royal-nest/tests/Feature/ShiftAttendanceReportsAndAccountsTest.php`.
**Impact:** Total alignment with business requirements, zero regressions across all 72 tests, rock-solid accounting integrity, and an app-like mobile experience.

---

## [2026-11-13] — Mobile-First PWA UI Overhaul, Interactive Daily P&L Calculator, Held Salary Deposit & 1-Tap Worker Payouts

**What:**
1. **Installable Mobile Progressive Web App (PWA) & Bottom Navigation** (`public/manifest.json`, `resources/views/app.blade.php`, `resources/js/Layouts/AppLayout.vue`):
   - Created `public/manifest.json` (`display: standalone`) and generated home screen icons (`192x192` and `512x512`).
   - Added iOS & Android PWA meta tags (`apple-mobile-web-app-capable`, `viewport-fit=cover, user-scalable=no`).
   - Built a fixed mobile bottom navigation bar (`Home`, `Daily Costs`, `P&L Calculator`, `Staff`, `Menu`) and a slide-up mobile drawer sheet for all secondary modules.
2. **Interactive Daily Profit & Loss Calculator** (`app/Http/Controllers/ProfitCalculatorController.php`, `resources/js/Pages/Calculator/Daily.vue`):
   - Built a dedicated mobile-first calculator screen (`/calculator`) where the owner/manager enters today's sales breakdown and raw materials used today (e.g., 4 kg Beef, 2 L Oil).
   - Automatically fetches each product's active FIFO purchase batch price (`StockBatch::where('is_exhausted', false)`), computes live cost of goods sold (COGS), adds today's accrued staff salary and operating expenses, and displays live Gross Profit, True Net Profit, and Net Margin %.
   - One-click **Save & Sync** atomically deducts FIFO inventory batches (`ConsumptionService::recordConsumption`) and reconciles `DailySale`.
3. **Staff Department Categorization, Attendance Missing Reminder & Held Salary (Security Deposit / জামানত)** (`database/migrations/2026_11_13_000001_enhance_employees_with_held_salary_and_departments.php`, `app/Services/EmployeeService.php`, `Employees/Index.vue`, `Employees/Profile.vue`):
   - Added `department` (`kitchen`, `service`, `cleaning`, `cashier`, `management`), `tags`, `held_salary_days`, and `held_salary_amount` to `employees`.
   - Implemented the held security deposit formula: $\text{Held Deposit} = \text{held\_salary\_amount} > 0 \ ? \ \text{held\_salary\_amount} : \text{round}((\text{agreed\_salary} / 30) \times \text{held\_salary\_days}, 2)$, subtracted from net disbursable salary (`remaining_payable`).
   - Added global and per-page attendance missing alert banner when any active employee's attendance has not been recorded for the current business day.
4. **1-Tap Worker Salary & Cash Advance Shortcut in Daily Costs** (`resources/js/Pages/Costs/Index.vue`):
   - Added 1-tap quick action pills in Daily Cost Entry (`দৈনিক মজুরি প্রদান` & `নগদ অগ্রিম প্রদান`) that auto-populate the selected worker's daily wage rate and default to the Cash Drawer account.
5. **Automated Verification**:
   - Created `tests/Feature/MobileCalculatorAndStaffHoldTest.php` covering employee department & held salary creation, initial advance deduction, security deposit formula, unmarked attendance alerts, Daily P&L Calculator atomic FIFO deduction, and fast worker payouts.
   - All 6 tests (26+ assertions) in `MobileCalculatorAndStaffHoldTest` passed 100% green; Vite production build completed with 0 errors.

**Why:** Transform the system into an effortless, thumb-friendly mobile web app that can be added to the phone's home screen, provide a straightforward daily raw material P&L calculator without arbitrary multi-day amortization, enforce staff attendance reminders, and support restaurant security deposits (held salary) and fast worker cash payouts.
**How:** Implemented PWA manifest and layout shell, created `ProfitCalculatorController` and `Calculator/Daily.vue`, extended `Employee` schema and `EmployeeService`, enhanced `Costs/Index.vue`, and verified with PHPUnit and Vite.
**Where:** `royal-nest/app/Http/Controllers/ProfitCalculatorController.php`, `royal-nest/app/Http/Controllers/EmployeeController.php`, `royal-nest/app/Services/EmployeeService.php`, `royal-nest/resources/js/Layouts/AppLayout.vue`, `royal-nest/resources/js/Pages/Calculator/Daily.vue`, `royal-nest/resources/js/Pages/Employees/*`, `royal-nest/resources/js/Pages/Costs/Index.vue`, `royal-nest/tests/Feature/MobileCalculatorAndStaffHoldTest.php`.
**Impact:** Complete mobile-first experience, instant daily profit calculation from actual meat/oil usage, accurate staff security deposit accounting, and zero interference with parent Saba POS repository.

---

## [2026-11-12] — Complete System Re-Analysis & Logic Perfection: Wastage FIFO, Stock Count Batch Sync, Daily Sales Auto-Deposit & Supplier Bill Status

**What:**
1. **Wastage Multi-Batch FIFO Traversal** (`app/Http/Controllers/WastageController.php`):
   - Implemented sequential FIFO batch traversal algorithm inside a database transaction with `Product::lockForUpdate()`.
   - When wastage quantity spans across multiple purchase batches, each batch's remaining quantity is chronologically depleted, updating `remaining_quantity` and `is_exhausted`.
   - Calculates true weighted average cost across all consumed batches and logs separate immutable `StockLedger` movements linked to each `stockBatchId`.
2. **Physical Stock Count FIFO Batch Synchronization** (`app/Http/Controllers/StockCountController.php`):
   - Surplus items (`counted_quantity > system_quantity`): Generates a dedicated `COUNT-ADJ-YYYYMMDD-product_id` `StockBatch` and logs an `adjustment_in` movement, allowing subsequent kitchen usage to consume from this batch in FIFO order.
   - Deficit items (`counted_quantity < system_quantity`): Sequentially depletes oldest active purchase batches in FIFO order, keeping `StockBatch` remaining quantities strictly identical to on-hand shelf stock.
3. **Daily Sales Multi-Account Financial Cash Intake** (`app/Http/Controllers/DailySalesController.php`):
   - Injected `FinancialAccountService` into `DailySalesController`.
   - Automatically deposits reconciled daily sales into their corresponding active financial accounts:
     - `cash_sales` $\rightarrow$ Account of type `cash` ("Cash Drawer")
     - `bkash_sales` $\rightarrow$ Account of type `bkash` ("bKash Merchant")
     - `nagad_sales` $\rightarrow$ Account of type `nagad` ("Nagad Merchant")
     - `card_bank_sales` $\rightarrow$ Account of type `bank` ("BRAC Bank Current")
   - Enforced idempotent transaction cleanup: Editing or re-submitting daily sales on the same date atomically rolls back and re-deposits funds without double-counting.
4. **Supplier Bill Payment Status & Dynamic FIFO Allocation** (`app/Services/SupplierService.php` & `Profile.vue`):
   - Implemented dynamic FIFO payment allocation in `getSupplierStatement()`, calculating each individual bill's cumulative paid amount, remaining due, and status (`Paid`, `Partially Paid`, `Unpaid`).
   - Statement running due balance remains 100% mathematically consistent at every row ($\text{Due} = \text{Opening} + \sum \text{Bills} - \sum \text{Vouchers}$).
   - Added visual status badges on the Supplier Profile transaction ledger to clearly distinguish between paid and unpaid invoices.
5. **Comprehensive Verification**:
   - Created `tests/Feature/SystemLogicPerfectionTest.php` testing multi-batch wastage traversal, physical count surplus/deficit batch sync, daily sales multi-account deposits with update idempotency, and supplier statement per-bill status allocation.
   - Full test suite: **29/29 tests (158 assertions) passing 100% green**.
   - Vite 8 compiled all 47 frontend bundles in 6.13 seconds with 0 errors.
   - Production archive regenerated: `dist/royal_nest_production_deployment.zip` (0.40 MB).

**Why:** Ensure 100% accuracy and mathematical integrity across all inventory lots, cash accounts, and supplier purchase bills, eliminating any potential discrepancies in live restaurant operations.
**How:** Refactored controller logic with row-level locks, integrated financial account deposits with transaction rollback protection, implemented FIFO batch traversal in wastage and stock counts, and added automated feature tests.
**Where:** `royal-nest/app/Http/Controllers/WastageController.php`, `royal-nest/app/Http/Controllers/StockCountController.php`, `royal-nest/app/Http/Controllers/DailySalesController.php`, `royal-nest/app/Services/SupplierService.php`, `royal-nest/resources/js/Pages/Suppliers/Profile.vue`, `royal-nest/tests/Feature/SystemLogicPerfectionTest.php`.
**Impact:** Cash Drawer balance always reflects actual restaurant revenue; stock batches stay in exact parity with physical inventory; supplier invoices display precise payment statuses; site stability remains rock solid.

---

## [2026-11-12] — Full Supplier Management, Staff Camera Capture, Bulk Attendance & Production Hardening

**What:**
1. **Two Distinct Supplier Modules (Never Mixed)**:
   - Built **Supplier Directory** (`/suppliers/directory`): Central catalog of all vendors (meat, spices, dairy, produce, packaging) with business locations, contacts, status (`potential`, `active`, `inactive`, `archived`), and multi-product agreed supply rates (`supplier_products`). Adding a vendor here does not affect financial balances.
   - Built **Active Supplier Management** (`/suppliers/active`): Strictly active vendors currently supplying the restaurant. Tracks live **Outstanding Payable Due** (`Confirmed Bills - Payments - Advances`), last purchase date, and last payment date.
   - Built **Dedicated Supplier Profile & Statements** (`/suppliers/{id}/profile`): Chronological bill history with item lists, payment vouchers, advance vouchers, running due balance at every row, and print-ready statement vouchers.
   - Implemented `SupplierAdvance` table and workflow: Records vendor advance payments, reducing upcoming payables without entering P&L as a double expense.
2. **Staff Management, Live Camera Photo Snap & NID Verification**:
   - Implemented auto-generated unique Employee IDs (`EMP-001`, `EMP-002`).
   - Built `CameraCapture.vue`: Uses browser `getUserMedia` to stream live webcam or mobile camera, snap photos, compress client-side via HTML5 canvas, with automatic fallback to file picker (`capture="environment"` for mobile cameras).
   - Added separate dedicated capture buttons for **Staff Photo** and **NID Card Photo** with instant previews and modal zoom.
   - Built **Dedicated Employee Profile** (`/employees/{id}/profile`): Tabbed view for Personal Info & ID Docs, Monthly Attendance Calendar, Accrued Salary vs Paid Breakdown, Advances Ledger, and Salary Vouchers.
   - Built **Bulk Attendance Entry Grid** (`/employees/attendance/bulk`): 1-click batch selection (`Present`, `Half-day`, `Leave`, `Absent`) for the entire active staff team on any date with duplicate date prevention.
   - Built **Staff Advance & Deduction Recovery**: Advance payouts outflow from financial accounts into an advance liability; monthly salary payouts can deduct active advances with atomic balance reduction and zero double-counting in P&L.
3. **Cross-Module Dashboard Integration**:
   - Enhanced executive dashboard with live summary cards for Active Suppliers, Total Supplier Payables, Recent Dealer Bills, Today's Staff Attendance Breakdown, and Outstanding Staff Advances.
4. **Production Security & Authentication**:
   - Implemented `/login` authentication wall with rate limiting and secure database session management.
   - Wrapped all operational application routes in `auth` middleware with role checks.
5. **Bilingual Localization (বাংলা & English)**:
   - Comprehensive translation dictionaries (`bn.json` & `en.json`) with natural Bangladeshi restaurant terms.
   - Instant reactive language toggle in navbar persisted across sessions via `localStorage`.
6. **Automated Verification**:
   - Created `tests/Feature/SupplierAndStaffManagementTest.php` testing Directory vs Active separation, due vouchers, Cash Drawer deductions, Employee ID generation, single-date attendance protection, and advance recovery deductions.
   - 25 automated PHPUnit tests with 120 assertions running against native MySQL 8.4 engine (`royalnest_erp_test`), passing 100% green.
   - Vite 8 compiling all production bundles in 4.88 seconds with 0 errors.
   - Created `package_production.py` generating live release archive `dist/royal_nest_production_deployment.zip`.

**Why:** Fulfill user requirements for complete, functional Supplier Management (Directory vs Active), Staff Management with live camera snapshot and NID documentation, authentic native Bengali localization, and production readiness.
**How:** Implemented database migrations, Eloquent models, domain services (`SupplierService`, `EmployeeService`), Vue 3 Inertia pages, Vite bundle compilation, and comprehensive PHPUnit test suite.
**Where:** `royal-nest/app/*`, `royal-nest/database/migrations/*`, `royal-nest/resources/js/*`, `royal-nest/tests/*`, `royal-nest/docs/*`, `royal-nest/package_production.py`.
**Impact:** 100% zero interference with parent Saba POS project; Royal Nest is 100% verified and production-ready for live deployment.

---

## [2026-11-11] — Transition to FIFO (First-In, First-Out) Batch Costing Engine

**What:**
1. **FIFO Batch / Lot Database Schema**:
   - Created `stock_batches` table tracking discrete purchase batches (`product_id`, `purchase_item_id`, `batch_no`, `received_date`, `initial_quantity`, `remaining_quantity`, `unit_cost`, `is_exhausted`).
   - Added foreign key `stock_batch_id` to `stock_ledger` and `consumption_items`.
2. **Batch Generation in Purchases & Opening Stock**:
   - Updated `PurchaseService` and `StockLedgerService` to create a dedicated `StockBatch` for every incoming purchase item and initial opening stock, preserving the exact purchase price per base unit without price blending.
3. **Automatic FIFO Dispatch Engine**:
   - Upgraded `ConsumptionService` with an automatic FIFO traversal algorithm: orders active batches chronologically (`received_date ASC, id ASC`) and deducts from the oldest available batch first until exhausted.
   - Slices multi-batch consumption entries cleanly in `stock_ledger` and `consumption_items` with exact batch cost tracking.
4. **FIFO Wastage Deduction**:
   - Updated `WastageController` to draw from oldest active FIFO batches so spoilage costs reflect the actual historical cost of the oldest batch.
5. **Interactive Frontend Updates**:
   - Updated `Products/Index.vue` with an "Active FIFO Batches (Price by Lot)" breakdown and exact batch inventory valuation.
   - Updated `Ledger/Index.vue` displaying the batch tag on every stock movement line.
   - Recompiled Vite production build (`npm run build`).
6. **Automated Test Suite**:
   - Updated Scenario 3 in `PrdMandatoryScenariosTest.php` to prove that previous stock retains its price (10 kg @ ৳100) and future stock retains its price (10 kg @ ৳120), consuming 5 kg @ ৳100 (৳500), and consuming 7 kg across both batches (৳740).
   - All 20 tests (91 assertions) passing 100% green.

**Why:** Replace moving weighted-average cost blending with First-In, First-Out (FIFO) lot costing as requested by user ("the previous ones will have their price and the future ones will have their price").
**How:** Implemented relational migration `create_stock_batches_table`, `StockBatch` Eloquent model, FIFO traversal in `ConsumptionService`, UI enhancements, and updated PHPUnit test suite.
**Where:** `royal-nest/database/migrations/*`, `royal-nest/app/*`, `royal-nest/resources/js/*`, `royal-nest/tests/*`, `royal-nest/docs/*`.
**Impact:** Exact historical costing for Royal Nest; 100% zero interference with parent Saba POS project.

---

## [2026-11-11] — Implementation of Royal Nest Cost, Inventory, Income & Profit Management System (PRD v1.1)

**What:**
1. **Perpetual Inventory Engine & Unit Conversions**:
   - Implemented relational database schema with `products`, `product_unit_conversions`, `stock_ledger`, `purchases`, `purchase_items`, `consumptions`, `consumption_items`, `consumable_allocations`, `wastages`, `stock_counts`, and `stock_count_items`.
   - Created `StockLedgerService` enforcing atomic row locking (`lockForUpdate`), strict negative stock prevention, and perpetual movement recording on all stock receipts.
   - Built configurable product-specific unit conversions (e.g. 1 sack = 25 kg, 1 kg = 1000 g, 1 box = 1 pcs).
2. **Purchase Receiving & Direct "Purchase & Consume" Workflow**:
   - Built `PurchaseService` supporting standard stock receipts as well as the specialized direct "Purchase & Consume" workflow (PRD Section 6), creating two linked movements (+Q receipt and -Q consumption) resulting in 0 ending stock and single consumption cost recognition with 0 duplicate expense.
   - Integrated supplier payable balance tracking and financial account withdrawals.
3. **Manual Daily Ingredient Consumption & Negative Stock Blocker**:
   - Created `ConsumptionService` and interactive Vue modal (`Consumption/Index.vue`) validating available on-hand stock and blocking negative stock deductions by default.
4. **Multi-Day Consumables Cost Allocation**:
   - Built `ConsumableAllocationService` and UI (`Consumables/Index.vue`) to amortize multi-day consumable purchases (e.g. ৳120 tissue box over 4 days = ৳30/day) directly into daily P&L without upfront cost spikes.
5. **Operating Expenses & Financial Accounts**:
   - Built `ExpenseController` categorizing utility bills, rent, maintenance, cleaning, and marketing.
   - Built `FinancialAccountService` and `Accounts/Index.vue` tracking Cash Drawer, bKash Merchant, Nagad Merchant, and BRAC Bank, with internal account transfers having 0 effect on P&L.
6. **Staff Attendance & Payroll Engine**:
   - Built `EmployeeController` and `Employees/Index.vue` tracking daily attendance, accrued monthly/daily salary costs, and cash salary payments without duplicate expense counting.
7. **Daily Sales & Discrepancy Tracking**:
   - Built `DailySalesController` and `Sales/Daily.vue` recording daily sales with Cash, bKash, Nagad, Card/Bank breakdown, with discrepancy flagging.
8. **True Profit & Loss Reporting**:
   - Built `ProfitLossService` and `Reports/ProfitLoss.vue` generating accurate Daily and Date Range Income & Expenditure statements breakdown (Gross Sales, Cost of Materials/COGS, Gross Profit, Operating Costs, True Net Profit, and Net Margin %).
9. **Interactive Vue 3 Frontend & Production Build**:
   - Built modern dark Tailwind UI matching Royal Nest branding with responsive top navigation and 13 full-featured Vue pages.
   - Vite 8 production build compiled cleanly (`npm run build`).
10. **Automated Verification**:
    - Created `tests/Feature/PrdMandatoryScenariosTest.php` testing all 12 mandatory PRD scenarios against native MySQL 8.4 engine.
    - Verified all 20 tests (85 assertions) passing 100% green.

**Why:** Completely fulfill the user's updated PRD Version 1.1 ("Royal Nest Café & Restaurant Cost, Inventory, Income & Profit Management System") with production-grade accounting, perpetual stock control, and financial reporting.
**How:** Implemented Laravel 12 controllers, Eloquent models, domain services, seeders, Inertia Vue 3 pages, and comprehensive PHPUnit test suites.
**Where:** `royal-nest/app/*`, `royal-nest/database/*`, `royal-nest/resources/js/*`, `royal-nest/routes/web.php`, `royal-nest/tests/*`, `royal-nest/docs/*`.
**Impact:** 100% zero git or code interference with parent Saba POS project; Royal Nest system is fully operational and verified.

---

## [2026-11-11] — Phase 0: Complete Foundation, Double-Entry GL, RBAC & Subfolder Isolation

**What:**
1. **Subfolder & Git Isolation**: Created `royal-nest/` subfolder, added `/royal-nest/` to Saba POS `.gitignore` to guarantee 0% git mixing, and initialized an independent git repository with initial commit.
2. **Laravel 12 + Inertia.js + Vue 3 Scaffold**: Installed and configured Laravel 12 framework, Inertia Vue 3 adapter, Tailwind CSS, Lucide icons, and Vite asset compiler (`npm run build` passing with 0 errors).
3. **Dedicated MySQL 8.4 Database**: Connected to dedicated local MySQL 8.4 database `royalnest_erp` and automated test database `royalnest_erp_test`.
4. **Foundation Restaurant Schema**:
   - `branches` & `business_settings` (multi-branch ready, BDT currency, Asia/Dhaka timezone, business-day boundary).
   - `roles`, `permissions`, `user_roles`, and extended `users` table with branch assignment, 4-digit security PIN, and 2FA TOTP support.
   - `audit_logs` table with actor, before/after JSON payloads, IP, and reason tracking.
5. **Harvested Core Services**: Ported and adapted `AuditLogger` from Saba POS for branch and restaurant entity auditing.

**Why:** Establish a rock-solid, production-grade foundation specifically designed for Royal Nest restaurant operations without carrying any SaaS retail technical debt.
**How:** Implemented migrations, models, seeders, Vite build pipeline, and comprehensive PHPUnit test suites.
**Where:** `royal-nest/`, `royal-nest/database/*`, `royal-nest/app/*`, `royal-nest/tests/*`, `royal-nest/docs/*`.
**Impact:** Zero interference with Saba POS; clean restaurant foundation ready.
