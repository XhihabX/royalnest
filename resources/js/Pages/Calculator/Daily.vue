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
});

const selectedDate = ref(props.date || new Date().toISOString().split('T')[0]);
const showCashList = ref(false);
const showDigitalSales = ref(
    Number(props.salesData?.bkash_sales || 0) +
    Number(props.salesData?.nagad_sales || 0) +
    Number(props.salesData?.card_bank_sales || 0) +
    Number(props.salesData?.other_sales || 0) > 0
);

// Step 1: Sales & Cash Drawer (List 1)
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
const autoCashSales = computed(() => {
    if (countedClosingCash.value === '' || countedClosingCash.value === null) return null;
    return Number(((parseFloat(countedClosingCash.value) || 0) + todayCashOutflows.value - (parseFloat(yesterdayCash.value) || 0)).toFixed(2));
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
        (parseFloat(sales.value.other_sales) || 0)
    ).toFixed(2))
);

// Step 2: Stock Usage (Used / Remaining toggle)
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

const addUsageRow = () => {
    usageItems.value.push({ product_id: '', mode: 'used', remaining_stock: '', quantity_used: '', unit_cost: 0, unit: '', available_stock: 0 });
};
const removeUsageRow = (idx) => {
    if (usageItems.value.length > 1) usageItems.value.splice(idx, 1);
    else usageItems.value[0] = { product_id: '', mode: 'used', remaining_stock: '', quantity_used: '', unit_cost: 0, unit: '', available_stock: 0 };
};

const newUsageCost = computed(() =>
    Number(usageItems.value.reduce((s, it) => s + (parseFloat(it.quantity_used) || 0) * (parseFloat(it.unit_cost) || 0), 0).toFixed(2))
);

// Step 2: Selectable Expenses, Presets & Extra Items (List 2)
const includeStaffSalary = ref(props.closing ? Boolean(props.closing.include_staff_salary) : true);
const includeConsumptions = ref(props.closing ? Boolean(props.closing.include_consumptions) : true);
const selectedExpenseIds = ref(
    props.closing && Array.isArray(props.closing.selected_expense_ids)
        ? [...props.closing.selected_expense_ids]
        : (props.operatingExpenses || []).map(e => e.id)
);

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

const extraItems = ref(
    Array.isArray(props.closing?.extra_items) ? props.closing.extra_items.map(x => ({ name: x.name, amount: x.amount })) : []
);
const addExtra = () => extraItems.value.push({ name: '', amount: '' });
const removeExtra = (i) => extraItems.value.splice(i, 1);

const notes = ref(props.closing?.notes || '');
const saving = ref(false);

const stockCostTotal = computed(() =>
    includeConsumptions.value ? Number((newUsageCost.value + (props.alreadyConsumedTotal || 0) + (props.consumablesAllocated || 0)).toFixed(2)) : 0
);
const selectedExpensesTotal = computed(() => {
    const ids = new Set(selectedExpenseIds.value);
    return Number((props.operatingExpenses || []).filter(e => ids.has(e.id)).reduce((s, e) => s + Number(e.amount || 0), 0).toFixed(2));
});
const selectedPresetsTotal = computed(() =>
    Number(presetStates.value.filter(p => p.checked).reduce((s, p) => s + (parseFloat(p.amount) || 0), 0).toFixed(2))
);
const extraItemsTotal = computed(() =>
    Number(extraItems.value.filter(x => x.name && x.name.trim()).reduce((s, x) => s + (parseFloat(x.amount) || 0), 0).toFixed(2))
);
const totalPnlCost = computed(() =>
    Number((stockCostTotal.value + (includeStaffSalary.value ? Number(props.staffSalaryCost || 0) : 0) + selectedExpensesTotal.value + Number(props.wastageCost || 0) + selectedPresetsTotal.value + extraItemsTotal.value).toFixed(2))
);
const netProfit = computed(() => Number((totalSales.value - totalPnlCost.value).toFixed(2)));

const fmt = (val) => {
    const n = Math.round(Number(val || 0));
    return (n < 0 ? '-৳' : '৳') + Math.abs(n).toLocaleString('bn-BD');
};

const changeDate = (d) => {
    selectedDate.value = d;
    router.get('/calculator', { date: d }, { preserveState: false });
};

// Single Unified Save Button: persists stock usage + sales (if any), then saves closing sheet
const saveAll = () => {
    saving.value = true;
    const validItems = usageItems.value
        .filter(it => it.product_id && parseFloat(it.quantity_used) > 0)
        .map(it => ({ product_id: it.product_id, quantity_used: parseFloat(it.quantity_used) }));

    const postClosing = () => {
        router.post('/calculator/closing', {
            closing_date: selectedDate.value,
            yesterday_cash: parseFloat(yesterdayCash.value) || 0,
            closing_cash: countedClosingCash.value === '' ? null : (parseFloat(countedClosingCash.value) || 0),
            cash_outflows: todayCashOutflows.value,
            total_sales: totalSales.value,
            selected_expense_ids: selectedExpenseIds.value,
            selected_presets: presetStates.value.filter(p => p.checked).map(p => ({ id: p.id, name: p.name, amount: parseFloat(p.amount) || 0 })),
            extra_items: extraItems.value.filter(x => x.name && x.name.trim()).map(x => ({ name: x.name.trim(), amount: parseFloat(x.amount) || 0 })),
            include_staff_salary: includeStaffSalary.value,
            include_consumptions: includeConsumptions.value,
            total_pnl_cost: totalPnlCost.value,
            net_profit: netProfit.value,
            notes: notes.value,
        }, {
            preserveScroll: true,
            onFinish: () => {
                saving.value = false;
            },
        });
    };

    const salesChanged =
        totalSales.value > 0 &&
        (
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
            onError: () => {
                saving.value = false;
            },
        });
    } else {
        postClosing();
    }
};
</script>

<template>
    <AppLayout title="সেল ও লাভ-লস">
        <Head title="সেল ও লাভ-লস — Royal Nest" />

        <div class="max-w-4xl mx-auto space-y-5">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h1 class="text-xl sm:text-2xl font-bold text-white tracking-tight">সেল ও লাভ-লস হিসাব</h1>
                    <p class="text-xs sm:text-sm text-slate-400 mt-0.5">৩টি সহজ ধাপে আজকের সেল ও লাভ-লস চূড়ান্ত করুন</p>
                </div>
                <div class="flex items-center gap-2 self-start sm:self-auto">
                    <label class="flex items-center gap-2 px-3 py-2 rounded-xl border border-slate-800 bg-slate-900 text-xs cursor-pointer">
                        <Calendar class="w-4 h-4 text-slate-400" />
                        <input type="date" :value="selectedDate" @change="changeDate($event.target.value)" class="bg-transparent text-white font-medium focus:outline-none cursor-pointer" />
                    </label>
                    <Link :href="`/reports/daily-summary?date=${selectedDate}`" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-800 bg-slate-900 hover:bg-slate-800 text-xs font-medium text-slate-200 transition">
                        <FileText class="w-4 h-4 text-slate-400" />
                        <span>রিপোর্ট</span>
                    </Link>
                </div>
            </div>

            <!-- Live 3-Number Summary Bar -->
            <div class="grid grid-cols-3 gap-3">
                <div class="bg-slate-900 border border-slate-800 rounded-2xl p-4">
                    <div class="text-xs text-slate-400">মোট সেল</div>
                    <div class="text-lg sm:text-2xl font-bold text-emerald-400 tabular-nums mt-1">{{ fmt(totalSales) }}</div>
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

            <!-- STEP 1: SALES CALCULATION (LIST 1) -->
            <section class="bg-slate-900 border border-slate-800 rounded-2xl p-5 space-y-4">
                <div class="flex items-center justify-between pb-3 border-b border-slate-800">
                    <div>
                        <h2 class="text-sm sm:text-base font-bold text-white">ধাপ ১ — সেল বের করুন (লিস্ট ১)</h2>
                        <p class="text-xs text-slate-400">গতকালকের ক্যাশ, আজকের ক্যাশ খরচ ও বর্তমান নগদ থেকে</p>
                    </div>
                    <span class="text-sm font-bold text-emerald-400 tabular-nums">{{ fmt(totalSales) }}</span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                    <div>
                        <label class="block text-slate-400 mb-1.5">গতকালকের ক্যাশ (৳)</label>
                        <input type="number" step="1" v-model="yesterdayCash" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2.5 text-sm text-white tabular-nums focus:outline-none focus:border-amber-500" />
                    </div>
                    <div>
                        <label class="block text-slate-400 mb-1.5">আজকের ক্যাশ খরচ (লিস্ট ১)</label>
                        <div class="w-full bg-slate-950/60 border border-slate-800 rounded-xl px-3 py-2.5 text-sm font-semibold text-white tabular-nums">
                            {{ fmt(todayCashOutflows) }}
                        </div>
                    </div>
                    <div>
                        <label class="block text-slate-400 mb-1.5">বর্তমান নগদ (ড্রয়ার গুনে লিখুন)</label>
                        <input type="number" step="1" v-model="countedClosingCash" placeholder="৳ লিখুন" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2.5 text-sm text-white tabular-nums focus:outline-none focus:border-amber-500" />
                    </div>
                </div>

                <div v-if="autoCashSales !== null" class="flex flex-wrap items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-800 text-xs">
                    <span class="text-slate-300">অটো হিসাবকৃত নগদ সেল: <strong class="text-emerald-400 tabular-nums">{{ fmt(autoCashSales) }}</strong></span>
                    <button type="button" @click="applyAutoCashSales" :disabled="autoCashSales < 0" class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-semibold cursor-pointer disabled:opacity-40">
                        নগদ সেলে বসান
                    </button>
                </div>

                <!-- Collapsible List 1 Items -->
                <div>
                    <button type="button" @click="showCashList = !showCashList" class="text-xs text-slate-400 hover:text-white inline-flex items-center gap-1 cursor-pointer">
                        <span>সেল বের করার লিস্ট দেখুন ({{ cashContext.cash_outflow_items?.length || 0 }}টি আইটেম)</span>
                        <ChevronDown class="w-3.5 h-3.5 transition-transform" :class="showCashList ? 'rotate-180' : ''" />
                    </button>
                    <div v-if="showCashList" class="mt-2 p-3 rounded-xl bg-slate-950 border border-slate-800 divide-y divide-slate-800/70 text-xs max-h-48 overflow-y-auto">
                        <div v-for="it in cashContext.cash_outflow_items" :key="it.id" class="py-1.5 flex justify-between gap-3">
                            <span class="text-slate-200 truncate">{{ it.label }}</span>
                            <span class="font-medium text-white tabular-nums shrink-0">{{ fmt(it.amount) }}</span>
                        </div>
                        <p v-if="!cashContext.cash_outflow_items?.length" class="py-2 text-slate-400 text-center">আজ ক্যাশ থেকে কোনো টাকা বের হয়নি।</p>
                    </div>
                </div>

                <div class="pt-2 border-t border-slate-800 space-y-3 text-xs">
                    <div class="flex flex-col sm:flex-row sm:items-end gap-3">
                        <div class="flex-1">
                            <label class="block text-slate-400 mb-1.5">নগদ সেল (৳)</label>
                            <input type="number" step="1" v-model="sales.cash_sales" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2.5 text-sm text-white tabular-nums focus:outline-none focus:border-amber-500" />
                        </div>
                        <button type="button" @click="showDigitalSales = !showDigitalSales" class="px-3 py-2.5 rounded-xl border border-slate-800 bg-slate-950 text-slate-300 hover:text-white text-xs font-medium cursor-pointer shrink-0">
                            {{ showDigitalSales ? 'ডিজিটাল সেল লুকান' : '+ বিকাশ / নগদ / কার্ড' }}
                        </button>
                    </div>
                    <div v-if="showDigitalSales" class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                        <div>
                            <label class="block text-slate-400 mb-1">বিকাশ</label>
                            <input type="number" step="1" v-model="sales.bkash_sales" class="w-full bg-slate-950 border border-slate-800 rounded-lg px-2.5 py-2 text-white tabular-nums" />
                        </div>
                        <div>
                            <label class="block text-slate-400 mb-1">নগদ</label>
                            <input type="number" step="1" v-model="sales.nagad_sales" class="w-full bg-slate-950 border border-slate-800 rounded-lg px-2.5 py-2 text-white tabular-nums" />
                        </div>
                        <div>
                            <label class="block text-slate-400 mb-1">কার্ড / ব্যাংক</label>
                            <input type="number" step="1" v-model="sales.card_bank_sales" class="w-full bg-slate-950 border border-slate-800 rounded-lg px-2.5 py-2 text-white tabular-nums" />
                        </div>
                        <div>
                            <label class="block text-slate-400 mb-1">অন্যান্য</label>
                            <input type="number" step="1" v-model="sales.other_sales" class="w-full bg-slate-950 border border-slate-800 rounded-lg px-2.5 py-2 text-white tabular-nums" />
                        </div>
                    </div>
                </div>
            </section>

            <!-- STEP 2: P&L COST LIST (LIST 2) -->
            <section class="bg-slate-900 border border-slate-800 rounded-2xl p-5 space-y-5">
                <div class="flex items-center justify-between pb-3 border-b border-slate-800">
                    <div>
                        <h2 class="text-sm sm:text-base font-bold text-white">ধাপ ২ — লাভ-লসের খরচ (লিস্ট ২)</h2>
                        <p class="text-xs text-slate-400">স্টক খরচ, হাজিরা, আজকের খরচ ও প্রিসেট বাছাই করুন</p>
                    </div>
                    <span class="text-sm font-bold text-white tabular-nums">{{ fmt(totalPnlCost) }}</span>
                </div>

                <!-- Reminder Banner -->
                <div v-if="missingPresets.length" class="p-3 rounded-xl bg-amber-950 border border-amber-800 text-amber-300 text-xs flex items-start gap-2">
                    <AlertCircle class="w-4 h-4 shrink-0 mt-0.5" />
                    <span><strong>রিমাইন্ডার:</strong> এখনো টিক দেওয়া হয়নি — {{ missingPresets.map(p => `${p.name} (${fmt(p.amount)})`).join(', ') }}</span>
                </div>

                <!-- 2A: Stock Usage -->
                <div class="space-y-2.5">
                    <div class="flex items-center justify-between">
                        <h3 class="text-xs font-semibold text-slate-300">ক) স্টক থেকে আজকের ব্যবহার (FIFO)</h3>
                        <button type="button" @click="addUsageRow" class="text-xs font-semibold text-amber-400 hover:underline inline-flex items-center gap-1 cursor-pointer">
                            <Plus class="w-3.5 h-3.5" /> আইটেম যোগ করুন
                        </button>
                    </div>
                    <div v-for="(item, idx) in usageItems" :key="idx" class="flex flex-col sm:flex-row gap-2 p-2.5 rounded-xl bg-slate-950 border border-slate-800 text-xs">
                        <select v-model="item.product_id" @change="onSelectProduct(item)" class="flex-1 bg-slate-900 border border-slate-800 rounded-lg px-2.5 py-2 text-white">
                            <option value="" disabled>পণ্য বাছুন...</option>
                            <option v-for="p in products" :key="p.id" :value="p.id">
                                {{ p.name }} (মজুদ: {{ p.current_stock }} {{ p.base_unit }} • ৳{{ p.fifo_unit_cost }})
                            </option>
                        </select>
                        <div class="flex items-center gap-1.5">
                            <div class="inline-flex rounded-lg border border-slate-800 bg-slate-900 p-0.5 text-[11px]">
                                <button type="button" @click="item.mode = 'used'" :class="['px-2 py-1 rounded font-semibold cursor-pointer', item.mode === 'used' ? 'bg-amber-500 text-slate-950' : 'text-slate-400']">খরচ</button>
                                <button type="button" @click="item.mode = 'remaining'; onRemainingInput(item)" :class="['px-2 py-1 rounded font-semibold cursor-pointer', item.mode === 'remaining' ? 'bg-amber-500 text-slate-950' : 'text-slate-400']">বাকি</button>
                            </div>
                            <input v-if="item.mode === 'used'" type="number" step="0.01" v-model="item.quantity_used" placeholder="কত খরচ" class="w-24 bg-slate-900 border border-slate-800 rounded-lg px-2.5 py-2 text-white tabular-nums" />
                            <input v-else type="number" step="0.01" v-model="item.remaining_stock" @input="onRemainingInput(item)" placeholder="কত বাকি" class="w-24 bg-slate-900 border border-amber-500/40 rounded-lg px-2.5 py-2 text-white tabular-nums" />
                            <span class="text-slate-300 font-semibold tabular-nums w-20 text-right">{{ fmt((parseFloat(item.quantity_used) || 0) * item.unit_cost) }}</span>
                            <button type="button" @click="removeUsageRow(idx)" class="p-1.5 text-slate-400 hover:text-rose-400 cursor-pointer"><Trash2 class="w-3.5 h-3.5" /></button>
                        </div>
                    </div>
                </div>

                <!-- 2B: Checkboxes for Staff, Stock & Recorded Expenses -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                    <div class="space-y-2">
                        <h3 class="font-semibold text-slate-300">খ) আজকের খরচ (টিক দিন)</h3>
                        <label class="flex items-center justify-between p-2.5 rounded-xl bg-slate-950 border border-slate-800 cursor-pointer">
                            <span class="flex items-center gap-2 text-slate-200"><input type="checkbox" v-model="includeStaffSalary" class="rounded text-amber-500" /> স্টাফ হাজিরা বিল (অটো)</span>
                            <span class="font-semibold text-white tabular-nums">{{ fmt(staffSalaryCost) }}</span>
                        </label>
                        <label class="flex items-center justify-between p-2.5 rounded-xl bg-slate-950 border border-slate-800 cursor-pointer">
                            <span class="flex items-center gap-2 text-slate-200"><input type="checkbox" v-model="includeConsumptions" class="rounded text-amber-500" /> স্টক থেকে ব্যবহার (FIFO)</span>
                            <span class="font-semibold text-white tabular-nums">{{ fmt(newUsageCost + alreadyConsumedTotal + consumablesAllocated) }}</span>
                        </label>
                        <label v-for="exp in operatingExpenses" :key="exp.id" class="flex items-center justify-between p-2.5 rounded-xl bg-slate-950 border border-slate-800 cursor-pointer">
                            <span class="flex items-center gap-2 text-slate-200 truncate"><input type="checkbox" :value="exp.id" v-model="selectedExpenseIds" class="rounded text-amber-500 shrink-0" /> <span class="truncate">{{ exp.payee || exp.notes || exp.category }}</span></span>
                            <span class="font-semibold text-white tabular-nums shrink-0 ml-2">{{ fmt(exp.amount) }}</span>
                        </label>
                    </div>

                    <!-- 2C: Presets & Extra Items -->
                    <div class="space-y-2">
                        <h3 class="font-semibold text-slate-300">গ) দৈনিক প্রিসেট ও নতুন খরচ</h3>
                        <div v-for="ps in presetStates" :key="ps.id" class="flex items-center gap-2 p-2 rounded-xl bg-slate-950 border border-slate-800">
                            <input type="checkbox" v-model="ps.checked" class="rounded text-amber-500 cursor-pointer" />
                            <span class="flex-1 text-slate-200 truncate">{{ ps.name }}</span>
                            <input type="number" v-model="ps.amount" class="w-20 text-right bg-slate-900 border border-slate-800 rounded-lg px-2 py-1 text-white tabular-nums" />
                            <button type="button" @click="deletePreset(ps.id)" class="text-slate-400 hover:text-rose-400 p-1 cursor-pointer"><Trash2 class="w-3.5 h-3.5" /></button>
                        </div>
                        <div class="flex gap-1.5">
                            <input type="text" v-model="newPresetName" placeholder="নতুন প্রিসেট (যেমন: ভাড়া)" class="flex-1 bg-slate-950 border border-slate-800 rounded-lg px-2.5 py-1.5 text-white" />
                            <input type="number" v-model="newPresetAmount" placeholder="৳" class="w-20 bg-slate-950 border border-slate-800 rounded-lg px-2 py-1.5 text-white tabular-nums" />
                            <button type="button" @click="addPreset" class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-white font-semibold cursor-pointer">+ সেভ</button>
                        </div>
                        <div class="pt-2 space-y-1.5">
                            <button type="button" @click="addExtra" class="text-[11px] font-semibold text-amber-400 hover:underline cursor-pointer">+ আজকের অতিরিক্ত খরচ</button>
                            <div v-for="(ex, i) in extraItems" :key="i" class="flex gap-1.5">
                                <input type="text" v-model="ex.name" placeholder="খরচের নাম" class="flex-1 bg-slate-950 border border-slate-800 rounded-lg px-2.5 py-1 text-white" />
                                <input type="number" v-model="ex.amount" placeholder="৳" class="w-20 bg-slate-950 border border-slate-800 rounded-lg px-2 py-1 text-white tabular-nums" />
                                <button type="button" @click="removeExtra(i)" class="text-slate-400 hover:text-rose-400 p-1 cursor-pointer"><Trash2 class="w-3.5 h-3.5" /></button>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- STEP 3: FINAL NOTE & ONE SINGLE SAVE BUTTON -->
            <section class="bg-slate-900 border border-slate-800 rounded-2xl p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <input type="text" v-model="notes" placeholder="দিনের কোনো মন্তব্য থাকলে লিখুন (ঐচ্ছিক)..." class="flex-1 bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs sm:text-sm text-white focus:outline-none focus:border-amber-500" />
                <div class="flex items-center gap-2 shrink-0">
                    <Link :href="`/reports/daily-summary?date=${selectedDate}`" class="px-4 py-2.5 rounded-xl border border-slate-800 bg-slate-950 hover:bg-slate-800 text-xs sm:text-sm font-semibold text-slate-200 transition">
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
