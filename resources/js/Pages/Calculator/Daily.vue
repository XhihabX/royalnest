<script setup>
import { ref, computed, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import {
    Calendar,
    FileText,
    Plus,
    Trash2,
    Check,
    X,
    AlertCircle,
    ChevronDown,
} from 'lucide-vue-next';

const props = defineProps({
    date: String,
    products: { type: Array, default: () => [] },
    salesData: { type: Object, default: () => ({}) },
    recordedConsumptions: { type: Array, default: () => [] },
    alreadyConsumedTotal: { type: Number, default: 0 },
    operatingExpenses: { type: Array, default: () => [] },
    operatingExpensesTotal: { type: Number, default: 0 },
    staffSalaryCost: { type: Number, default: 0 },
    consumablesAllocated: { type: Number, default: 0 },
    wastageCost: { type: Number, default: 0 },
    cashContext: {
        type: Object,
        default: () => ({ yesterday_cash: 0, today_cash_outflows: 0, counted_closing_cash: null, cash_outflow_items: [] }),
    },
    presets: { type: Array, default: () => [] },
    closing: { type: Object, default: null },
    importableEntries: { type: Array, default: () => [] },
});

const selectedDate = ref(props.date || new Date().toISOString().split('T')[0]);
const mobileTab = ref('list1'); // list1, list2
const list1Filter = ref('all'); // all, cash, due, purchase, expense
const showStockSection = ref(false);
const showDigitalSales = ref(
    Number(props.salesData?.bkash_sales || 0) +
    Number(props.salesData?.nagad_sales || 0) +
    Number(props.salesData?.card_bank_sales || 0) +
    Number(props.salesData?.other_sales || 0) > 0
);

// Step 1: Sales & Cash Drawer
const yesterdayCash = ref(
    props.closing ? Number(props.closing.yesterday_cash || 0) : Number(props.cashContext?.yesterday_cash || 0)
);
const countedClosingCash = ref(
    props.closing && props.closing.closing_cash !== null
        ? String(props.closing.closing_cash)
        : (props.cashContext?.counted_closing_cash !== null && props.cashContext?.counted_closing_cash !== undefined
            ? String(props.cashContext.counted_closing_cash)
            : '')
);
const todayCashOutflows = computed(() => Number(props.cashContext?.today_cash_outflows || 0));
const otherCashReceipts = computed(() => Number(props.cashContext?.other_cash_receipts || 0));
const todayCreditSales = computed(() => Number(props.cashContext?.today_credit_sales || 0));
const todayDueCollections = computed(() => Number(props.cashContext?.today_due_collections || 0));
const autoCashSales = computed(() => {
    if (countedClosingCash.value === '' || countedClosingCash.value === null) return null;
    return Number(((parseFloat(countedClosingCash.value) || 0) + todayCashOutflows.value - (parseFloat(yesterdayCash.value) || 0) - otherCashReceipts.value).toFixed(2));
});

const sales = ref({
    cash_sales: Number(props.salesData?.cash_sales || 0),
    bkash_sales: Number(props.salesData?.bkash_sales || 0),
    nagad_sales: Number(props.salesData?.nagad_sales || 0),
    card_bank_sales: Number(props.salesData?.card_bank_sales || 0),
    other_sales: Number(props.salesData?.other_sales || 0),
});

const applyAutoCashSales = () => {
    if (autoCashSales.value !== null && autoCashSales.value >= 0) {
        sales.value.cash_sales = autoCashSales.value;
    }
};

const totalSales = computed(() =>
    Number((
        (parseFloat(sales.value.cash_sales) || 0) +
        (parseFloat(sales.value.bkash_sales) || 0) +
        (parseFloat(sales.value.nagad_sales) || 0) +
        (parseFloat(sales.value.card_bank_sales) || 0) +
        (parseFloat(sales.value.other_sales) || 0) +
        todayCreditSales.value
    ).toFixed(2))
);

// Step 2: 1-Tap Imported Entries from List 1 -> List 2
const buildInitialImportedKeys = () => {
    const keys = new Set();
    if (props.closing) {
        for (const id of props.closing.selected_expense_ids || []) {
            keys.add(`expense-${id}`);
        }
        for (const ex of props.closing.extra_items || []) {
            if (ex.source_key) keys.add(ex.source_key);
        }
    } else {
        // Default: select recommended items (today's operating expenses)
        for (const entry of props.importableEntries || []) {
            if (entry.recommended) keys.add(entry.key);
        }
    }
    return [...keys];
};

const importedKeys = ref(buildInitialImportedKeys());
const importedKeySet = computed(() => new Set(importedKeys.value));

const toggleImport = (entry) => {
    if (importedKeySet.value.has(entry.key)) {
        importedKeys.value = importedKeys.value.filter(k => k !== entry.key);
    } else {
        importedKeys.value = [...importedKeys.value, entry.key];
    }
};

const selectRecommended = () => {
    const next = new Set(importedKeys.value);
    for (const entry of props.importableEntries || []) {
        if (entry.recommended) next.add(entry.key);
    }
    importedKeys.value = [...next];
};

const filteredList1 = computed(() => {
    const all = props.importableEntries || [];
    if (list1Filter.value === 'cash') return all.filter(e => e.is_cash_out);
    if (list1Filter.value === 'due') return all.filter(e => e.badge === 'due_purchase');
    if (list1Filter.value === 'purchase') return all.filter(e => e.source_type === 'purchase');
    if (list1Filter.value === 'expense') return all.filter(e => e.source_type === 'expense');
    return all;
});

const importedEntriesList = computed(() =>
    (props.importableEntries || []).filter(e => importedKeySet.value.has(e.key))
);
const importedTotal = computed(() =>
    Number(importedEntriesList.value.reduce((s, e) => s + Number(e.amount || 0), 0).toFixed(2))
);

// Auto toggles (Staff attendance & FIFO stock usage)
const includeStaffSalary = ref(props.closing ? Boolean(props.closing.include_staff_salary) : true);
const includeConsumptions = ref(props.closing ? Boolean(props.closing.include_consumptions) : true);

// Stock Usage (Used / Remaining)
const usageItems = ref([
    { product_id: '', mode: 'used', remaining_stock: '', quantity_used: '', unit_cost: 0, unit: '', available_stock: 0 },
]);
const onSelectProduct = (item) => {
    const prod = (props.products || []).find(p => p.id === item.product_id);
    if (!prod) return;
    item.unit = prod.base_unit;
    item.unit_cost = Number(prod.fifo_unit_cost || 0);
    item.available_stock = Number(prod.current_stock || 0);
};
const onRemainingInput = (item) => {
    if (item.remaining_stock !== '') {
        item.quantity_used = Number(Math.max(0, item.available_stock - (parseFloat(item.remaining_stock) || 0)).toFixed(4));
    }
};
const addUsageRow = () => usageItems.value.push({ product_id: '', mode: 'used', remaining_stock: '', quantity_used: '', unit_cost: 0, unit: '', available_stock: 0 });
const removeUsageRow = (idx) => {
    if (usageItems.value.length > 1) usageItems.value.splice(idx, 1);
    else usageItems.value[0] = { product_id: '', mode: 'used', remaining_stock: '', quantity_used: '', unit_cost: 0, unit: '', available_stock: 0 };
};
const newUsageCost = computed(() =>
    Number(usageItems.value.reduce((s, it) => s + (parseFloat(it.quantity_used) || 0) * (parseFloat(it.unit_cost) || 0), 0).toFixed(2))
);
const stockCostTotal = computed(() =>
    includeConsumptions.value ? Number((newUsageCost.value + (props.alreadyConsumedTotal || 0) + (props.consumablesAllocated || 0)).toFixed(2)) : 0
);

// Presets
const savedPresetMap = new Map((props.closing?.selected_presets || []).map(p => [p.id, Number(p.amount)]));
const presetStates = ref(
    (props.presets || []).map(p => ({
        id: p.id,
        name: p.name,
        is_required_daily: Boolean(p.is_required_daily),
        checked: props.closing ? savedPresetMap.has(p.id) : false,
        amount: savedPresetMap.has(p.id) ? savedPresetMap.get(p.id) : Number(p.default_amount || 0),
    }))
);
watch(() => props.presets, (next) => {
    const map = new Map(presetStates.value.map(p => [p.id, p]));
    presetStates.value = (next || []).map(p => map.get(p.id) || {
        id: p.id,
        name: p.name,
        is_required_daily: Boolean(p.is_required_daily),
        checked: false,
        amount: Number(p.default_amount || 0),
    });
}, { deep: true });

const missingPresets = computed(() => presetStates.value.filter(p => p.is_required_daily && !p.checked));
const newPresetName = ref('');
const newPresetAmount = ref('');
const addPreset = () => {
    if (!newPresetName.value.trim()) return;
    router.post('/calculator/presets', {
        name: newPresetName.value.trim(),
        default_amount: parseFloat(newPresetAmount.value) || 0,
        is_required_daily: true,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            newPresetName.value = '';
            newPresetAmount.value = '';
            router.reload({ only: ['presets'] });
        },
    });
};
const deletePreset = (id) => {
    router.delete(`/calculator/presets/${id}`, {
        preserveScroll: true,
        onSuccess: () => {
            presetStates.value = presetStates.value.filter(p => p.id !== id);
        },
    });
};

// Pure ad-hoc extra items (excluding imported List 1 items which carry source_key)
const manualExtras = ref(
    (props.closing?.extra_items || [])
        .filter(x => !x.source_key)
        .map(x => ({ name: x.name, amount: x.amount }))
);
const addManualExtra = () => manualExtras.value.push({ name: '', amount: '' });
const removeManualExtra = (i) => manualExtras.value.splice(i, 1);

const presetsTotal = computed(() => Number(presetStates.value.filter(p => p.checked).reduce((s, p) => s + (parseFloat(p.amount) || 0), 0).toFixed(2)));
const manualExtrasTotal = computed(() => Number(manualExtras.value.filter(x => x.name && x.name.trim()).reduce((s, x) => s + (parseFloat(x.amount) || 0), 0).toFixed(2)));

const totalPnlCost = computed(() =>
    Number((
        importedTotal.value +
        stockCostTotal.value +
        (includeStaffSalary.value ? Number(props.staffSalaryCost || 0) : 0) +
        Number(props.wastageCost || 0) +
        presetsTotal.value +
        manualExtrasTotal.value
    ).toFixed(2))
);
const netProfit = computed(() => Number((totalSales.value - totalPnlCost.value).toFixed(2)));

const notes = ref(props.closing?.notes || '');
const saving = ref(false);

const fmt = (val) => {
    const n = Math.round(Number(val || 0));
    return (n < 0 ? '-৳' : '৳') + Math.abs(n).toLocaleString('bn-BD');
};

const changeDate = (d) => {
    selectedDate.value = d;
    router.get('/calculator', { date: d }, { preserveState: false });
};

const badgeClass = (badge) => ({
    cash_purchase: 'bg-emerald-950 text-emerald-300 border-emerald-800',
    due_purchase: 'bg-rose-950 text-rose-300 border-rose-800',
    expense: 'bg-amber-950 text-amber-300 border-amber-800',
    old_due: 'bg-blue-950 text-blue-300 border-blue-800',
    staff: 'bg-slate-800 text-slate-300 border-slate-700',
}[badge] || 'bg-slate-800 text-slate-300 border-slate-700');

const saveAll = () => {
    saving.value = true;
    const validItems = usageItems.value
        .filter(it => it.product_id && parseFloat(it.quantity_used) > 0)
        .map(it => ({ product_id: it.product_id, quantity_used: parseFloat(it.quantity_used) }));

    const selectedExpenseIds = importedEntriesList.value
        .filter(e => e.source_type === 'expense')
        .map(e => e.source_id);

    const importedNonExpenseExtras = importedEntriesList.value
        .filter(e => e.source_type !== 'expense')
        .map(e => ({ name: e.label.slice(0, 120), amount: Number(e.amount || 0), source_key: e.key }));

    const adHocExtras = manualExtras.value
        .filter(x => x.name && x.name.trim())
        .map(x => ({ name: x.name.trim().slice(0, 120), amount: parseFloat(x.amount) || 0 }));

    const postClosing = () => {
        router.post('/calculator/closing', {
            closing_date: selectedDate.value,
            yesterday_cash: parseFloat(yesterdayCash.value) || 0,
            closing_cash: countedClosingCash.value === '' ? null : (parseFloat(countedClosingCash.value) || 0),
            cash_outflows: todayCashOutflows.value,
            total_sales: totalSales.value,
            selected_expense_ids: selectedExpenseIds,
            selected_presets: presetStates.value.filter(p => p.checked).map(p => ({ id: p.id, name: p.name, amount: parseFloat(p.amount) || 0 })),
            extra_items: [...importedNonExpenseExtras, ...adHocExtras],
            include_staff_salary: includeStaffSalary.value,
            include_consumptions: includeConsumptions.value,
            total_pnl_cost: totalPnlCost.value,
            net_profit: netProfit.value,
            notes: notes.value,
        }, {
            preserveScroll: true,
            onFinish: () => { saving.value = false; },
        });
    };

    const salesChanged =
        totalSales.value > 0 && (
            Number(sales.value.cash_sales) !== Number(props.salesData?.cash_sales || 0) ||
            Number(sales.value.bkash_sales) !== Number(props.salesData?.bkash_sales || 0) ||
            Number(sales.value.nagad_sales) !== Number(props.salesData?.nagad_sales || 0) ||
            Number(sales.value.card_bank_sales) !== Number(props.salesData?.card_bank_sales || 0) ||
            Number(sales.value.other_sales) !== Number(props.salesData?.other_sales || 0)
        );

    if (validItems.length > 0 || salesChanged) {
        router.post('/calculator', {
            date: selectedDate.value,
            items: validItems,
            sales: {
                total_sales: totalSales.value,
                cash_sales: parseFloat(sales.value.cash_sales) || 0,
                bkash_sales: parseFloat(sales.value.bkash_sales) || 0,
                nagad_sales: parseFloat(sales.value.nagad_sales) || 0,
                card_bank_sales: parseFloat(sales.value.card_bank_sales) || 0,
                other_sales: parseFloat(sales.value.other_sales) || 0,
            },
            notes: notes.value,
        }, {
            preserveScroll: true,
            onSuccess: () => {
                usageItems.value = [{ product_id: '', mode: 'used', remaining_stock: '', quantity_used: '', unit_cost: 0, unit: '', available_stock: 0 }];
                postClosing();
            },
            onError: () => { saving.value = false; },
        });
    } else {
        postClosing();
    }
};
</script>

<template>
    <AppLayout title="দিন শেষের ক্লোজিং: সেল ও লাভ-লস">
        <Head title="দিন শেষের ক্লোজিং: সেল ও লাভ-লস — Royal Nest" />

        <div class="space-y-5">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h1 class="text-xl sm:text-2xl font-bold text-white tracking-tight">দিন শেষের ক্লোজিং: সেল ও লাভ-লস হিসাব</h1>
                    <p class="text-xs sm:text-sm text-slate-400 mt-0.5">ক্যাশ মিলিয়ে আজকের মোট সেল বের করুন, বাম পাশ থেকে আজকের খরচ বেছে নিন এবং স্টক ও স্টাফ বিল মিলিয়ে নিট লাভ-লস সেভ করুন</p>
                </div>
                <div class="flex items-center gap-2 self-start sm:self-auto">
                    <label class="flex items-center gap-2 px-3 py-2 rounded-xl border border-slate-800 bg-slate-900 text-xs cursor-pointer">
                        <Calendar class="w-4 h-4 text-slate-400" />
                        <input type="date" :value="selectedDate" @change="changeDate($event.target.value)" class="bg-transparent text-white font-medium focus:outline-none cursor-pointer" />
                    </label>
                    <Link :href="`/reports/daily-summary?date=${selectedDate}`" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-800 bg-slate-900 hover:bg-slate-800 text-xs font-medium text-slate-200 transition">
                        <FileText class="w-4 h-4 text-slate-400" /> <span>রিপোর্ট</span>
                    </Link>
                </div>
            </div>

            <!-- Live 3-Number KPI Bar -->
            <div class="grid grid-cols-3 gap-3">
                <div class="bg-slate-900 border border-slate-800 rounded-2xl p-4">
                    <div class="text-xs text-slate-400">মোট সেল</div>
                    <div class="text-lg sm:text-2xl font-bold text-emerald-400 tabular-nums mt-1">{{ fmt(totalSales) }}</div>
                    <div v-if="todayCreditSales > 0" class="text-[10px] text-amber-400 mt-0.5 tabular-nums">বাকি বিক্রি সহ: {{ fmt(todayCreditSales) }}</div>
                </div>
                <div class="bg-slate-900 border border-slate-800 rounded-2xl p-4">
                    <div class="text-xs text-slate-400">লাভ-লসের খরচ</div>
                    <div class="text-lg sm:text-2xl font-bold text-white tabular-nums mt-1">{{ fmt(totalPnlCost) }}</div>
                </div>
                <div class="bg-slate-900 border border-slate-800 rounded-2xl p-4">
                    <div class="text-xs text-slate-400">{{ netProfit >= 0 ? 'নিট লাভ' : 'নিট লস' }}</div>
                    <div class="text-lg sm:text-2xl font-bold tabular-nums mt-1" :class="netProfit >= 0 ? 'text-emerald-400' : 'text-rose-400'">
                        {{ fmt(Math.abs(netProfit)) }}
                    </div>
                </div>
            </div>

            <!-- STEP 1: COMPACT CASH & SALES BAR -->
            <section class="bg-slate-900 border border-slate-800 rounded-2xl p-4 sm:p-5 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-sm font-bold text-white">১. সেল বের করুন (ক্যাশ ড্রয়ার)</h2>
                    <div class="flex items-center gap-3 text-xs">
                        <Link :href="`/credit-parties?date=${selectedDate}`" class="text-slate-300 hover:text-amber-400 hover:underline">
                            বাকি খাতা ({{ fmt(todayCreditSales) }})
                        </Link>
                        <button type="button" @click="showDigitalSales = !showDigitalSales" class="text-amber-400 hover:underline cursor-pointer">
                            {{ showDigitalSales ? 'ডিজিটাল লুকান' : '+ বিকাশ / নগদ / কার্ড' }}
                        </button>
                    </div>
                </div>
                <div v-if="todayCreditSales > 0 || todayDueCollections > 0" class="flex flex-wrap items-center gap-3 text-[11px] px-3 py-2 rounded-xl bg-slate-950 border border-slate-800">
                    <span v-if="todayCreditSales > 0" class="text-amber-400">আজকের বাকি বিক্রি: <strong class="tabular-nums">{{ fmt(todayCreditSales) }}</strong> (মোট সেলে অটো যোগ)</span>
                    <span v-if="todayDueCollections > 0" class="text-emerald-400">আজকের বাকি আদায়: <strong class="tabular-nums">{{ fmt(todayDueCollections) }}</strong> (নতুন সেল থেকে অটো বাদ)</span>
                </div>
                <div class="grid grid-cols-2 lg:grid-cols-5 gap-2.5 text-xs items-end">
                    <div>
                        <label class="block text-slate-400 mb-1">গতকালকের ক্যাশ</label>
                        <input type="number" step="1" v-model="yesterdayCash" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-sm text-white tabular-nums" />
                    </div>
                    <div>
                        <label class="block text-slate-400 mb-1">আজকের ক্যাশ খরচ</label>
                        <div class="w-full bg-slate-950/60 border border-slate-800 rounded-xl px-3 py-2 text-sm font-semibold text-white tabular-nums">{{ fmt(todayCashOutflows) }}</div>
                    </div>
                    <div>
                        <label class="block text-slate-400 mb-1">বর্তমান নগদ</label>
                        <input type="number" step="1" v-model="countedClosingCash" placeholder="ড্রয়ার গুনুন" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-sm text-white tabular-nums" />
                    </div>
                    <div>
                        <label class="block text-slate-400 mb-1">নগদ সেল (৳)</label>
                        <input type="number" step="1" v-model="sales.cash_sales" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-sm text-white tabular-nums" />
                    </div>
                    <button
                        type="button"
                        @click="applyAutoCashSales"
                        :disabled="autoCashSales === null || autoCashSales < 0"
                        class="col-span-2 lg:col-span-1 py-2.5 px-3 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold cursor-pointer disabled:opacity-40"
                    >
                        {{ autoCashSales !== null ? `অটো: ${fmt(autoCashSales)} বসান` : 'নগদ গুনুন' }}
                    </button>
                </div>
                <div v-if="showDigitalSales" class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 pt-2 border-t border-slate-800 text-xs">
                    <div><label class="block text-slate-400 mb-1">বিকাশ</label><input type="number" v-model="sales.bkash_sales" class="w-full bg-slate-950 border border-slate-800 rounded-lg px-2.5 py-1.5 text-white tabular-nums" /></div>
                    <div><label class="block text-slate-400 mb-1">নগদ</label><input type="number" v-model="sales.nagad_sales" class="w-full bg-slate-950 border border-slate-800 rounded-lg px-2.5 py-1.5 text-white tabular-nums" /></div>
                    <div><label class="block text-slate-400 mb-1">কার্ড / ব্যাংক</label><input type="number" v-model="sales.card_bank_sales" class="w-full bg-slate-950 border border-slate-800 rounded-lg px-2.5 py-1.5 text-white tabular-nums" /></div>
                    <div><label class="block text-slate-400 mb-1">অন্যান্য</label><input type="number" v-model="sales.other_sales" class="w-full bg-slate-950 border border-slate-800 rounded-lg px-2.5 py-1.5 text-white tabular-nums" /></div>
                </div>
            </section>

            <!-- Reminder Banner for Missing Required Presets -->
            <div v-if="missingPresets.length" class="px-4 py-3 rounded-xl bg-amber-950 border border-amber-800 text-amber-300 text-xs flex items-start gap-2">
                <AlertCircle class="w-4 h-4 shrink-0 mt-0.5" />
                <span><strong>রিমাইন্ডার:</strong> এখনো টিক দেওয়া হয়নি — {{ missingPresets.map(p => `${p.name} (${fmt(p.amount)})`).join(', ') }}</span>
            </div>

            <!-- Mobile Switcher between List 1 & List 2 -->
            <div class="lg:hidden grid grid-cols-2 gap-1.5 p-1 rounded-xl bg-slate-900 border border-slate-800">
                <button type="button" @click="mobileTab = 'list1'" :class="['py-2.5 rounded-lg text-xs font-semibold cursor-pointer', mobileTab === 'list1' ? 'bg-amber-500 text-slate-950' : 'text-slate-300']">
                    লিস্ট ১: আজকের এন্ট্রি ({{ $bn(importableEntries.length) }})
                </button>
                <button type="button" @click="mobileTab = 'list2'" :class="['py-2.5 rounded-lg text-xs font-semibold cursor-pointer', mobileTab === 'list2' ? 'bg-amber-500 text-slate-950' : 'text-slate-300']">
                    লিস্ট ২: লাভ-লস ({{ fmt(totalPnlCost) }})
                </button>
            </div>

            <!-- STEP 2: SIDE-BY-SIDE 1-TAP IMPORT (LIST 1 -> LIST 2) -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 items-start">
                <!-- LEFT: LIST 1 (Tap any card to import into P&L) -->
                <section :class="['bg-slate-900 border border-slate-800 rounded-2xl p-4 sm:p-5 space-y-3', mobileTab === 'list2' ? 'hidden lg:block' : 'block']">
                    <div class="flex items-start justify-between gap-2 pb-2.5 border-b border-slate-800">
                        <div>
                            <h2 class="text-sm font-bold text-white">লিস্ট ১ — আজকের এন্ট্রি ও ক্যাশ</h2>
                            <p class="text-[11px] text-slate-400">যেই খরচ লাভ-লসে ধরতে চান, ট্যাপ করে “+ নিন”</p>
                        </div>
                        <button type="button" @click="selectRecommended" class="text-[11px] font-semibold text-amber-400 hover:underline shrink-0 cursor-pointer">
                            সব দরকারি নিন
                        </button>
                    </div>

                    <div class="flex flex-wrap gap-1.5 text-[11px]">
                        <button type="button" @click="list1Filter = 'all'" :class="['px-2.5 py-1 rounded-full border cursor-pointer', list1Filter === 'all' ? 'bg-slate-800 text-white border-slate-700 font-semibold' : 'border-slate-800 text-slate-400']">সব</button>
                        <button type="button" @click="list1Filter = 'cash'" :class="['px-2.5 py-1 rounded-full border cursor-pointer', list1Filter === 'cash' ? 'bg-slate-800 text-white border-slate-700 font-semibold' : 'border-slate-800 text-slate-400']">ক্যাশ গেছে</button>
                        <button type="button" @click="list1Filter = 'purchase'" :class="['px-2.5 py-1 rounded-full border cursor-pointer', list1Filter === 'purchase' ? 'bg-slate-800 text-white border-slate-700 font-semibold' : 'border-slate-800 text-slate-400']">বাজার</button>
                        <button type="button" @click="list1Filter = 'due'" :class="['px-2.5 py-1 rounded-full border cursor-pointer', list1Filter === 'due' ? 'bg-slate-800 text-white border-slate-700 font-semibold' : 'border-slate-800 text-slate-400']">বাকি</button>
                        <button type="button" @click="list1Filter = 'expense'" :class="['px-2.5 py-1 rounded-full border cursor-pointer', list1Filter === 'expense' ? 'bg-slate-800 text-white border-slate-700 font-semibold' : 'border-slate-800 text-slate-400']">সাধারণ খরচ</button>
                    </div>

                    <div class="space-y-2 max-h-[520px] overflow-y-auto pr-0.5">
                        <button
                            v-for="entry in filteredList1"
                            :key="entry.key"
                            type="button"
                            @click="toggleImport(entry)"
                            :class="[
                                'w-full text-left p-3.5 rounded-xl border transition flex items-center justify-between gap-3 cursor-pointer',
                                importedKeySet.has(entry.key)
                                    ? 'bg-emerald-950/60 border-emerald-700/70'
                                    : entry.dimmed
                                        ? 'bg-slate-950/50 border-slate-800/70 opacity-75 hover:opacity-100'
                                        : 'bg-slate-950 border-slate-800 hover:border-amber-500/40'
                            ]"
                        >
                            <div class="min-w-0 space-y-1">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span :class="['px-1.5 py-0.5 rounded text-[10px] font-semibold border', badgeClass(entry.badge)]">{{ entry.badge_label }}</span>
                                    <span class="text-[10px] text-slate-400">{{ entry.hint }}</span>
                                </div>
                                <div class="text-xs sm:text-sm font-semibold text-white truncate">{{ entry.label }}</div>
                                <div class="text-[11px] text-slate-400 truncate">{{ entry.sublabel }}</div>
                            </div>

                            <div class="flex flex-col items-end gap-1.5 shrink-0">
                                <span class="text-sm font-bold text-white tabular-nums">{{ fmt(entry.amount) }}</span>
                                <span
                                    :class="[
                                        'inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-semibold',
                                        importedKeySet.has(entry.key)
                                            ? 'bg-emerald-600 text-white'
                                            : 'bg-slate-800 text-slate-200'
                                    ]"
                                >
                                    <Check v-if="importedKeySet.has(entry.key)" class="w-3 h-3" />
                                    <Plus v-else class="w-3 h-3" />
                                    <span>{{ importedKeySet.has(entry.key) ? 'নেওয়া হয়েছে' : 'নিন' }}</span>
                                </span>
                            </div>
                        </button>

                        <div v-if="!filteredList1.length" class="py-10 text-center text-xs text-slate-400">
                            এই তারিখে কোনো এন্ট্রি পাওয়া যায়নি।
                            <Link :href="`/daily-costs?date=${selectedDate}`" class="block text-amber-400 font-semibold mt-1 hover:underline">+ নতুন এন্ট্রি দিন</Link>
                        </div>
                    </div>
                </section>

                <!-- RIGHT: LIST 2 (P&L Bucket: Imported + Auto + Stock + Presets) -->
                <section :class="['bg-slate-900 border border-slate-800 rounded-2xl p-4 sm:p-5 space-y-4', mobileTab === 'list1' ? 'hidden lg:block' : 'block']">
                    <div class="flex items-start justify-between gap-2 pb-2.5 border-b border-slate-800">
                        <div>
                            <h2 class="text-sm font-bold text-white">লিস্ট ২ — লাভ-লসের খরচ</h2>
                            <p class="text-[11px] text-slate-400">এই সব মিলে সেল থেকে বাদ যাবে</p>
                        </div>
                        <span class="text-base font-bold text-white tabular-nums">{{ fmt(totalPnlCost) }}</span>
                    </div>

                    <!-- Auto Items (Staff & FIFO Stock) -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs">
                        <button
                            type="button"
                            @click="includeStaffSalary = !includeStaffSalary"
                            :class="['p-3 rounded-xl border text-left flex items-center justify-between cursor-pointer transition', includeStaffSalary ? 'bg-emerald-950/50 border-emerald-700/60' : 'bg-slate-950 border-slate-800 opacity-60']"
                        >
                            <div>
                                <div class="font-semibold text-white">স্টাফ হাজিরা বিল</div>
                                <div class="text-[10px] text-slate-400">অটো সিঙ্ক</div>
                            </div>
                            <span class="font-bold text-white tabular-nums">{{ fmt(staffSalaryCost) }}</span>
                        </button>
                        <button
                            type="button"
                            @click="includeConsumptions = !includeConsumptions"
                            :class="['p-3 rounded-xl border text-left flex items-center justify-between cursor-pointer transition', includeConsumptions ? 'bg-emerald-950/50 border-emerald-700/60' : 'bg-slate-950 border-slate-800 opacity-60']"
                        >
                            <div>
                                <div class="font-semibold text-white">স্টক ব্যবহার (FIFO)</div>
                                <div class="text-[10px] text-slate-400">{{ includeConsumptions ? 'যুক্ত আছে' : 'বাদ দেওয়া' }}</div>
                            </div>
                            <span class="font-bold text-white tabular-nums">{{ fmt(newUsageCost + alreadyConsumedTotal + consumablesAllocated) }}</span>
                        </button>
                    </div>

                    <!-- Imported Items from List 1 -->
                    <div class="space-y-1.5 text-xs">
                        <div class="flex items-center justify-between text-[11px] font-semibold text-slate-400">
                            <span>লিস্ট ১ থেকে নেওয়া ({{ $bn(importedEntriesList.length) }}টি)</span>
                            <span class="tabular-nums">{{ fmt(importedTotal) }}</span>
                        </div>
                        <div v-if="importedEntriesList.length" class="space-y-1.5 max-h-40 overflow-y-auto">
                            <div v-for="it in importedEntriesList" :key="'imp-' + it.key" class="px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 flex items-center justify-between gap-2">
                                <span class="text-white truncate">{{ it.label }}</span>
                                <div class="flex items-center gap-2 shrink-0">
                                    <span class="font-semibold text-white tabular-nums">{{ fmt(it.amount) }}</span>
                                    <button type="button" @click="toggleImport(it)" class="text-slate-400 hover:text-rose-400 cursor-pointer" title="বাদ দিন"><X class="w-3.5 h-3.5" /></button>
                                </div>
                            </div>
                        </div>
                        <p v-else class="text-[11px] text-slate-400 italic py-1">বাম দিক থেকে কোনো আইটেম ট্যাপ করলে এখানে আসবে।</p>
                    </div>

                    <!-- Collapsible Stock Usage Entry (Used / Remaining) -->
                    <div class="pt-2 border-t border-slate-800 space-y-2 text-xs">
                        <button type="button" @click="showStockSection = !showStockSection" class="w-full flex items-center justify-between font-semibold text-slate-200 cursor-pointer">
                            <span>+ স্টক থেকে আজকের ব্যবহার লিখুন (খরচ / বাকি)</span>
                            <ChevronDown class="w-4 h-4 text-slate-400 transition-transform" :class="showStockSection ? 'rotate-180' : ''" />
                        </button>
                        <div v-if="showStockSection" class="space-y-2">
                            <div v-for="(item, idx) in usageItems" :key="idx" class="flex flex-wrap items-center gap-1.5 p-2 rounded-xl bg-slate-950 border border-slate-800">
                                <select v-model="item.product_id" @change="onSelectProduct(item)" class="flex-1 min-w-[130px] bg-slate-900 border border-slate-800 rounded-lg px-2 py-1.5 text-white">
                                    <option value="" disabled>পণ্য...</option>
                                    <option v-for="p in products" :key="p.id" :value="p.id">{{ p.name }} ({{ p.current_stock }} {{ p.base_unit }})</option>
                                </select>
                                <div class="inline-flex rounded-lg border border-slate-800 bg-slate-900 p-0.5 text-[10px]">
                                    <button type="button" @click="item.mode = 'used'" :class="['px-1.5 py-1 rounded font-semibold cursor-pointer', item.mode === 'used' ? 'bg-amber-500 text-slate-950' : 'text-slate-400']">খরচ</button>
                                    <button type="button" @click="item.mode = 'remaining'; onRemainingInput(item)" :class="['px-1.5 py-1 rounded font-semibold cursor-pointer', item.mode === 'remaining' ? 'bg-amber-500 text-slate-950' : 'text-slate-400']">বাকি</button>
                                </div>
                                <input v-if="item.mode === 'used'" type="number" step="0.01" v-model="item.quantity_used" placeholder="কত" class="w-16 bg-slate-900 border border-slate-800 rounded-lg px-2 py-1.5 text-white tabular-nums" />
                                <input v-else type="number" step="0.01" v-model="item.remaining_stock" @input="onRemainingInput(item)" placeholder="বাকি" class="w-16 bg-slate-900 border border-amber-500/40 rounded-lg px-2 py-1.5 text-white tabular-nums" />
                                <span class="font-semibold text-white tabular-nums w-16 text-right">{{ fmt((parseFloat(item.quantity_used) || 0) * item.unit_cost) }}</span>
                                <button type="button" @click="removeUsageRow(idx)" class="text-slate-400 hover:text-rose-400 p-1 cursor-pointer"><Trash2 class="w-3.5 h-3.5" /></button>
                            </div>
                            <button type="button" @click="addUsageRow" class="text-[11px] font-semibold text-amber-400 hover:underline cursor-pointer">+ আরেকটি পণ্য</button>
                        </div>
                    </div>

                    <!-- Daily Presets (Tappable Chips) -->
                    <div class="pt-2 border-t border-slate-800 space-y-2 text-xs">
                        <div class="flex items-center justify-between text-[11px] font-semibold text-slate-400">
                            <span>দৈনিক প্রিসেট</span>
                            <span class="tabular-nums">{{ fmt(presetsTotal) }}</span>
                        </div>
                        <div class="space-y-1.5">
                            <div v-for="ps in presetStates" :key="ps.id" :class="['flex items-center gap-2 p-2 rounded-xl border transition', ps.checked ? 'bg-emerald-950/50 border-emerald-700/60' : 'bg-slate-950 border-slate-800']">
                                <button type="button" @click="ps.checked = !ps.checked" :class="['w-5 h-5 rounded-md flex items-center justify-center border shrink-0 cursor-pointer', ps.checked ? 'bg-emerald-600 border-emerald-600 text-white' : 'border-slate-700 text-transparent']">
                                    <Check class="w-3 h-3" />
                                </button>
                                <span @click="ps.checked = !ps.checked" class="flex-1 text-white font-medium truncate cursor-pointer">{{ ps.name }}</span>
                                <input type="number" v-model="ps.amount" class="w-20 text-right bg-slate-900 border border-slate-800 rounded-lg px-2 py-1 text-white tabular-nums" />
                                <button type="button" @click="deletePreset(ps.id)" class="text-slate-400 hover:text-rose-400 p-1 cursor-pointer"><Trash2 class="w-3.5 h-3.5" /></button>
                            </div>
                        </div>
                        <div class="flex gap-1.5">
                            <input type="text" v-model="newPresetName" placeholder="নতুন প্রিসেট (ভাড়া, গ্যাস...)" class="flex-1 bg-slate-950 border border-slate-800 rounded-lg px-2.5 py-1.5 text-white" />
                            <input type="number" v-model="newPresetAmount" placeholder="৳" class="w-20 bg-slate-950 border border-slate-800 rounded-lg px-2 py-1.5 text-white tabular-nums" />
                            <button type="button" @click="addPreset" class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-white font-semibold cursor-pointer">+ সেভ</button>
                        </div>
                    </div>

                    <!-- Ad-Hoc Extra Items -->
                    <div class="pt-2 border-t border-slate-800 space-y-1.5 text-xs">
                        <button type="button" @click="addManualExtra" class="text-[11px] font-semibold text-amber-400 hover:underline cursor-pointer">+ আজকের নতুন খরচ যোগ করুন</button>
                        <div v-for="(ex, i) in manualExtras" :key="i" class="flex gap-1.5">
                            <input type="text" v-model="ex.name" placeholder="খরচের নাম" class="flex-1 bg-slate-950 border border-slate-800 rounded-lg px-2.5 py-1.5 text-white" />
                            <input type="number" v-model="ex.amount" placeholder="৳" class="w-20 bg-slate-950 border border-slate-800 rounded-lg px-2 py-1.5 text-white tabular-nums" />
                            <button type="button" @click="removeManualExtra(i)" class="text-slate-400 hover:text-rose-400 p-1 cursor-pointer"><Trash2 class="w-3.5 h-3.5" /></button>
                        </div>
                    </div>
                </section>
            </div>

            <!-- STEP 3: NOTE & ONE SINGLE SAVE BUTTON -->
            <section class="bg-slate-900 border border-slate-800 rounded-2xl p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <input type="text" v-model="notes" placeholder="দিনের কোনো মন্তব্য (ঐচ্ছিক)..." class="flex-1 bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs sm:text-sm text-white" />
                <div class="flex items-center gap-2 shrink-0">
                    <Link :href="`/reports/daily-summary?date=${selectedDate}`" class="px-4 py-2.5 rounded-xl border border-slate-800 bg-slate-950 hover:bg-slate-800 text-xs sm:text-sm font-semibold text-slate-200">
                        রিপোর্ট ইমেজ
                    </Link>
                    <button
                        type="button"
                        @click="saveAll"
                        :disabled="saving"
                        class="flex-1 sm:flex-none px-6 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 font-semibold text-xs sm:text-sm inline-flex items-center justify-center gap-2 transition cursor-pointer disabled:opacity-50"
                    >
                        <Check class="w-4 h-4" />
                        <span>{{ saving ? 'সেভ হচ্ছে...' : 'সব সেভ করুন' }}</span>
                    </button>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
