<script setup>
import { ref, computed, watch } from 'vue';
import { useForm, router, Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { 
    Calculator, 
    Flame, 
    ShoppingBag, 
    Users, 
    Receipt, 
    Plus, 
    Trash2, 
    Check, 
    Search, 
    Calendar, 
    Sparkles,
    TrendingUp,
    TrendingDown,
    AlertCircle,
    ArrowRight,
    Layers,
    Boxes,
    FileText
} from 'lucide-vue-next';
import { useI18n } from '@/Composables/useI18n';
import VoiceInputButton from '@/Components/Voice/VoiceInputButton.vue';

const props = defineProps({
    date: String,
    products: Array,
    salesData: Object,
    recordedConsumptions: Array,
    alreadyConsumedTotal: Number,
    operatingExpenses: Array,
    operatingExpensesTotal: Number,
    staffSalaryCost: Number,
    consumablesAllocated: Number,
    wastageCost: Number,
    accounts: Array,
    cashContext: { type: Object, default: () => ({ yesterday_cash: 0, opening_cash: 0, today_cash_outflows: 0, counted_closing_cash: null }) },
    presets: { type: Array, default: () => [] },
    closing: { type: Object, default: null },
});

const { t } = useI18n();

const selectedDate = ref(props.date);
const productSearch = ref('');

// Dynamic material usage items for today (supports 'used' or 'remaining' entry mode)
const usageItems = ref([
    { product_id: '', mode: 'used', remaining_stock: '', quantity_used: '', unit_cost: 0, unit: '', name: '', available_stock: 0 }
]);

// Cash Closing -> Auto Cash Sales helper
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
const estimatedCashSalesFromDrawer = computed(() => {
    if (countedClosingCash.value === '' || countedClosingCash.value === null) return null;
    const closingVal = parseFloat(countedClosingCash.value) || 0;
    return Number((closingVal + todayCashOutflows.value - (parseFloat(yesterdayCash.value) || 0)).toFixed(2));
});
const applyEstimatedCashSales = () => {
    if (estimatedCashSalesFromDrawer.value !== null && estimatedCashSalesFromDrawer.value >= 0) {
        sales.value.cash_sales = estimatedCashSalesFromDrawer.value;
    }
};

// Daily Closing Sheet: Selectable Expenses, Presets & Extra Items
const includeStaffSalary = ref(props.closing ? Boolean(props.closing.include_staff_salary) : true);
const includeConsumptions = ref(props.closing ? Boolean(props.closing.include_consumptions) : true);

const selectedExpenseIds = ref(
    props.closing && Array.isArray(props.closing.selected_expense_ids)
        ? [...props.closing.selected_expense_ids]
        : (props.operatingExpenses || []).map(e => e.id)
);

const savedPresetMap = new Map(
    (props.closing?.selected_presets || []).map(p => [p.id, Number(p.amount)])
);
const presetStates = ref(
    (props.presets || []).map(p => ({
        id: p.id,
        name: p.name,
        is_required_daily: Boolean(p.is_required_daily),
        checked: props.closing ? savedPresetMap.has(p.id) : false,
        amount: savedPresetMap.has(p.id) ? savedPresetMap.get(p.id) : Number(p.default_amount || 0),
    }))
);
const missingRequiredPresets = computed(() =>
    presetStates.value.filter(p => p.is_required_daily && !p.checked)
);

watch(() => props.presets, (newPresets) => {
    const existingById = new Map(presetStates.value.map(p => [p.id, p]));
    presetStates.value = (newPresets || []).map(p => {
        const prev = existingById.get(p.id);
        return prev ? { ...prev, name: p.name, is_required_daily: Boolean(p.is_required_daily) } : {
            id: p.id,
            name: p.name,
            is_required_daily: Boolean(p.is_required_daily),
            checked: false,
            amount: Number(p.default_amount || 0),
        };
    });
}, { deep: true });

const newPresetName = ref('');
const newPresetAmount = ref('');
const newPresetRequired = ref(true);
const addPreset = () => {
    if (!newPresetName.value.trim()) return;
    router.post('/calculator/presets', {
        name: newPresetName.value.trim(),
        default_amount: parseFloat(newPresetAmount.value) || 0,
        is_required_daily: newPresetRequired.value,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            newPresetName.value = '';
            newPresetAmount.value = '';
            router.reload({ only: ['presets'] });
        },
    });
};
const removePreset = (presetId) => {
    router.delete(`/calculator/presets/${presetId}`, {
        preserveScroll: true,
        onSuccess: () => {
            presetStates.value = presetStates.value.filter(p => p.id !== presetId);
        },
    });
};

const extraItems = ref(
    Array.isArray(props.closing?.extra_items)
        ? props.closing.extra_items.map(x => ({ name: x.name, amount: x.amount }))
        : []
);
const addExtraItem = () => extraItems.value.push({ name: '', amount: '' });
const removeExtraItem = (idx) => extraItems.value.splice(idx, 1);

const savingClosing = ref(false);

// Sales form
const sales = ref({
    cash_sales: props.salesData?.cash_sales || 0,
    bkash_sales: props.salesData?.bkash_sales || 0,
    nagad_sales: props.salesData?.nagad_sales || 0,
    card_bank_sales: props.salesData?.card_bank_sales || 0,
    other_sales: props.salesData?.other_sales || 0,
    total_sales: props.salesData?.total_sales || 0,
});

const notes = ref('');

// Switch date
const changeDate = () => {
    router.get('/calculator', { date: selectedDate.value }, { preserveState: false });
};

// Filtered products for dropdown
const filteredProducts = computed(() => {
    if (!props.products) return [];
    if (!productSearch.value) return props.products;
    const q = productSearch.value.toLowerCase();
    return props.products.filter(p => 
        p.name.toLowerCase().includes(q) || 
        p.code?.toLowerCase().includes(q) ||
        p.category_name?.toLowerCase().includes(q)
    );
});

// On product selection in row
const onSelectProduct = (index) => {
    const item = usageItems.value[index];
    const product = props.products?.find(p => p.id === item.product_id);
    if (product) {
        item.name = product.name;
        item.unit = product.base_unit;
        item.unit_cost = product.fifo_unit_cost;
        item.available_stock = product.current_stock;
    }
};

const onRemainingChange = (item) => {
    if (item.mode === 'remaining' && item.remaining_stock !== '') {
        const rem = parseFloat(item.remaining_stock) || 0;
        item.quantity_used = Number(Math.max(0, (parseFloat(item.available_stock) || 0) - rem).toFixed(4));
    }
};

const setRowMode = (item, mode) => {
    item.mode = mode;
    if (mode === 'remaining') {
        onRemainingChange(item);
    }
};

const addItemRow = () => {
    usageItems.value.push({
        product_id: '',
        mode: 'used',
        remaining_stock: '',
        quantity_used: '',
        unit_cost: 0,
        unit: '',
        name: '',
        available_stock: 0
    });
};

const removeItemRow = (index) => {
    if (usageItems.value.length > 1) {
        usageItems.value.splice(index, 1);
    } else {
        usageItems.value[0] = { product_id: '', mode: 'used', remaining_stock: '', quantity_used: '', unit_cost: 0, unit: '', name: '', available_stock: 0 };
    }
};

// Live Computed Totals
const computedSalesTotal = computed(() => {
    const sum = (parseFloat(sales.value.cash_sales) || 0) +
                (parseFloat(sales.value.bkash_sales) || 0) +
                (parseFloat(sales.value.nagad_sales) || 0) +
                (parseFloat(sales.value.card_bank_sales) || 0) +
                (parseFloat(sales.value.other_sales) || 0);
    return Number(sum.toFixed(2));
});

const computedNewUsageCost = computed(() => {
    let total = 0;
    for (const item of usageItems.value) {
        const q = parseFloat(item.quantity_used) || 0;
        const c = parseFloat(item.unit_cost) || 0;
        total += (q * c);
    }
    return Number(total.toFixed(2));
});

const totalMaterialCostToday = computed(() => {
    if (!includeConsumptions.value) return 0;
    return Number((computedNewUsageCost.value + (props.alreadyConsumedTotal || 0) + (props.consumablesAllocated || 0)).toFixed(2));
});

const selectedExpensesTotal = computed(() => {
    const idSet = new Set(selectedExpenseIds.value);
    return Number(
        (props.operatingExpenses || [])
            .filter(e => idSet.has(e.id))
            .reduce((sum, e) => sum + Number(e.amount || 0), 0)
            .toFixed(2)
    );
});

const selectedPresetsTotal = computed(() =>
    Number(
        presetStates.value
            .filter(p => p.checked)
            .reduce((sum, p) => sum + (parseFloat(p.amount) || 0), 0)
            .toFixed(2)
    )
);

const extraItemsTotal = computed(() =>
    Number(
        extraItems.value
            .filter(x => x.name && x.name.trim())
            .reduce((sum, x) => sum + (parseFloat(x.amount) || 0), 0)
            .toFixed(2)
    )
);

const grossProfit = computed(() => {
    return Number((computedSalesTotal.value - totalMaterialCostToday.value).toFixed(2));
});

const totalOperatingExpenses = computed(() => {
    const staff = includeStaffSalary.value ? Number(props.staffSalaryCost || 0) : 0;
    return Number((selectedExpensesTotal.value + staff + Number(props.wastageCost || 0) + selectedPresetsTotal.value + extraItemsTotal.value).toFixed(2));
});

const netProfit = computed(() => {
    return Number((grossProfit.value - totalOperatingExpenses.value).toFixed(2));
});

const saveClosingSheet = () => {
    savingClosing.value = true;
    router.post('/calculator/closing', {
        closing_date: selectedDate.value,
        yesterday_cash: parseFloat(yesterdayCash.value) || 0,
        closing_cash: countedClosingCash.value === '' ? null : (parseFloat(countedClosingCash.value) || 0),
        cash_outflows: todayCashOutflows.value,
        total_sales: computedSalesTotal.value,
        selected_expense_ids: selectedExpenseIds.value,
        selected_presets: presetStates.value
            .filter(p => p.checked)
            .map(p => ({ id: p.id, name: p.name, amount: parseFloat(p.amount) || 0 })),
        extra_items: extraItems.value
            .filter(x => x.name && x.name.trim())
            .map(x => ({ name: x.name.trim(), amount: parseFloat(x.amount) || 0 })),
        include_staff_salary: includeStaffSalary.value,
        include_consumptions: includeConsumptions.value,
        total_pnl_cost: Number((totalMaterialCostToday.value + totalOperatingExpenses.value).toFixed(2)),
        net_profit: netProfit.value,
        notes: notes.value,
    }, {
        preserveScroll: true,
        onFinish: () => {
            savingClosing.value = false;
        },
    });
};

const profitMargin = computed(() => {
    if (computedSalesTotal.value <= 0) return 0;
    return Number(((netProfit.value / computedSalesTotal.value) * 100).toFixed(1));
});

// Form submission
const isSubmitting = ref(false);

const handleVoiceApply = (parsed) => {
    // 1. If sales data was spoken
    if (parsed.total_sales !== null && parsed.total_sales !== undefined) {
        sales.value.total_sales = parsed.total_sales;
        if (!parsed.cash_sales && !parsed.bkash_sales) {
            sales.value.cash_sales = parsed.total_sales;
        }
    } else if (parsed.amount && !parsed.items?.length) {
        sales.value.total_sales = parsed.amount;
        sales.value.cash_sales = parsed.amount;
    }

    if (parsed.cash_sales !== null && parsed.cash_sales !== undefined) sales.value.cash_sales = parsed.cash_sales;
    if (parsed.bkash_sales !== null && parsed.bkash_sales !== undefined) sales.value.bkash_sales = parsed.bkash_sales;
    if (parsed.nagad_sales !== null && parsed.nagad_sales !== undefined) sales.value.nagad_sales = parsed.nagad_sales;
    if (parsed.card_sales !== null && parsed.card_sales !== undefined) sales.value.card_bank_sales = parsed.card_sales;

    // 2. If ingredient usage items were detected
    const detectedItems = (parsed.items && parsed.items.length > 0) ? parsed.items : [];
    if (detectedItems.length === 0 && (parsed.item_name || parsed.name) && parsed.quantity) {
        detectedItems.push({
            item_name: parsed.item_name || parsed.name,
            quantity: parsed.quantity,
            unit: parsed.unit
        });
    }

    if (detectedItems.length > 0 && props.products) {
        // Clear empty initial row if unmodified
        if (usageItems.value.length === 1 && !usageItems.value[0].product_id) {
            usageItems.value = [];
        }

        for (const it of detectedItems) {
            const searchName = (it.item_name || '').toLowerCase();
            const matchedProd = props.products.find(p => p.name.toLowerCase().includes(searchName)) 
                || props.products.find(p => searchName.includes(p.name.toLowerCase()));

            if (matchedProd) {
                usageItems.value.push({
                    product_id: matchedProd.id,
                    quantity_used: it.quantity,
                    unit_cost: matchedProd.fifo_unit_cost || matchedProd.cost_price,
                    unit: matchedProd.base_unit || it.unit || 'kg',
                    name: matchedProd.name,
                    available_stock: matchedProd.current_stock
                });
            } else {
                usageItems.value.push({
                    product_id: '',
                    quantity_used: it.quantity,
                    unit_cost: 0,
                    unit: it.unit || 'kg',
                    name: it.item_name,
                    available_stock: 0
                });
            }
        }
        if (usageItems.value.length === 0) {
            usageItems.value.push({ product_id: '', quantity_used: '', unit_cost: 0, unit: '', name: '', available_stock: 0 });
        }
    }
};

const submit = () => {
    isSubmitting.value = true;
    
    // Filter only valid items
    const validItems = usageItems.value
        .filter(item => item.product_id && parseFloat(item.quantity_used) > 0)
        .map(item => ({
            product_id: item.product_id,
            quantity_used: parseFloat(item.quantity_used)
        }));

    router.post('/calculator', {
        date: selectedDate.value,
        sales: {
            total_sales: computedSalesTotal.value,
            cash_sales: parseFloat(sales.value.cash_sales) || 0,
            bkash_sales: parseFloat(sales.value.bkash_sales) || 0,
            nagad_sales: parseFloat(sales.value.nagad_sales) || 0,
            card_bank_sales: parseFloat(sales.value.card_bank_sales) || 0,
            other_sales: parseFloat(sales.value.other_sales) || 0,
        },
        items: validItems,
        notes: notes.value
    }, {
        onSuccess: () => {
            isSubmitting.value = false;
            usageItems.value = [{ product_id: '', quantity_used: '', unit_cost: 0, unit: '', name: '', available_stock: 0 }];
            notes.value = '';
        },
        onError: () => {
            isSubmitting.value = false;
        }
    });
};
</script>

<template>
    <AppLayout title="Daily Profit & Loss Calculator">
        <Head title="Daily Profit & Loss Calculator — Royal Nest" />

        <!-- Top Header & Date Navigation -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-5">
            <div>
                <div class="flex items-center space-x-2">
                    <div class="w-8 h-8 rounded-xl bg-amber-500/20 text-amber-400 flex items-center justify-center">
                        <Calculator class="w-5 h-5" />
                    </div>
                    <h1 class="text-xl sm:text-2xl font-bold text-white tracking-tight">
                        {{ t('daily_pnl_calculator', 'দৈনিক লাভ-ক্ষতি ক্যালকুলেটর') }}
                    </h1>
                </div>
                <p class="text-xs text-slate-400 mt-0.5">
                    {{ t('calculator_tagline', 'প্রতিদিনের কাঁচামাল (মাংস, তেল ইত্যাদি) ব্যবহার এন্ট্রি করুন এবং তাৎক্ষণিক নিট লাভ দেখুন।') }}
                </p>
            </div>

            <!-- Date Selector Pill & Voice Button -->
            <div class="flex items-center gap-2 self-start sm:self-auto">
                <VoiceInputButton
                    context-type="calculator"
                    title="ক্যালকুলেটর ভয়েস ইনপুট"
                    hint='যেমন: "বিক্রি ২৫০০০ টাকা, আলু ১০ কেজি, মুরগি ১৫ কেজি, তেল ৫ লিটার"'
                    @apply="handleVoiceApply"
                />

                <div class="flex items-center space-x-2 bg-slate-900 border border-slate-800 rounded-xl p-1.5 min-h-[40px]">
                    <Calendar class="w-4 h-4 text-amber-400 ml-1.5" />
                    <input
                        type="date"
                        v-model="selectedDate"
                        @change="changeDate"
                        class="bg-transparent border-none text-xs text-white font-mono focus:outline-none cursor-pointer"
                    />
                </div>
            </div>
        </div>

        <!-- LIVE PROFIT SUMMARY HERO CARD (Mobile-First Sticky/Top Overview) -->
        <div class="bg-gradient-to-br from-slate-900 via-slate-900 to-slate-950 border border-slate-800 rounded-2xl p-4 sm:p-6 mb-6 shadow-xl relative overflow-hidden">
            <div class="absolute -right-6 -bottom-6 w-36 h-36 bg-amber-500/5 rounded-full blur-2xl"></div>

            <div class="flex items-center justify-between mb-3 border-b border-slate-800/80 pb-3">
                <div class="flex items-center space-x-2">
                    <Sparkles class="w-4 h-4 text-amber-400" />
                    <span class="text-xs font-bold text-slate-300 uppercase tracking-wider">
                        {{ t('live_profit_preview', 'আজকের লাইভ লাভ-ক্ষতি প্রিভিউ') }}
                    </span>
                </div>
                <div class="flex items-center space-x-1.5">
                    <span class="text-xs text-slate-400">মার্জিন:</span>
                    <span 
                        :class="[
                            'text-xs font-mono font-bold px-2 py-0.5 rounded-md',
                            profitMargin >= 20 ? 'bg-emerald-500/20 text-emerald-300' :
                            profitMargin > 0 ? 'bg-amber-500/20 text-amber-300' : 'bg-rose-500/20 text-rose-300'
                        ]"
                    >
                        {{ profitMargin }}%
                    </span>
                </div>
            </div>

            <!-- 4 Metric Grid -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                <!-- 1. Total Sales -->
                <div class="bg-slate-950/70 border border-slate-800/80 rounded-xl p-3">
                    <span class="text-[11px] text-slate-400 block mb-0.5">{{ t('sales_revenue', 'মোট বিক্রয়') }}</span>
                    <span class="text-lg sm:text-xl font-bold font-mono text-emerald-400">৳{{ computedSalesTotal.toLocaleString() }}</span>
                    <span class="block text-[10px] text-slate-500 mt-0.5">{{ sales.cash_sales > 0 ? 'ক্যাশ + ডিজিটাল' : 'এন্ট্রি করুন' }}</span>
                </div>

                <!-- 2. Cost of Materials (COGS) -->
                <div class="bg-slate-950/70 border border-slate-800/80 rounded-xl p-3">
                    <span class="text-[11px] text-slate-400 block mb-0.5">{{ t('cost_of_materials', 'কাঁচামাল খরচ (COGS)') }}</span>
                    <span class="text-lg sm:text-xl font-bold font-mono text-amber-400">৳{{ totalMaterialCostToday.toLocaleString() }}</span>
                    <span class="block text-[10px] text-slate-500 mt-0.5">FIFO ব্যাচ মূল্য অনুযায়ী</span>
                </div>

                <!-- 3. Total Operating Costs -->
                <div class="bg-slate-950/70 border border-slate-800/80 rounded-xl p-3">
                    <span class="text-[11px] text-slate-400 block mb-0.5">{{ t('operating_expenses', 'পরিচালন ও বেতন') }}</span>
                    <span class="text-lg sm:text-xl font-bold font-mono text-rose-300">৳{{ totalOperatingExpenses.toLocaleString() }}</span>
                    <span class="block text-[10px] text-slate-500 mt-0.5">বেতন: ৳{{ staffSalaryCost }} • বিল: ৳{{ operatingExpensesTotal }}</span>
                </div>

                <!-- 4. True Net Profit -->
                <div 
                    :class="[
                        'border rounded-xl p-3 flex flex-col justify-between',
                        netProfit >= 0 
                            ? 'bg-emerald-950/30 border-emerald-500/40 text-emerald-200' 
                            : 'bg-rose-950/30 border-rose-500/40 text-rose-200'
                    ]"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold uppercase tracking-wider block">
                            {{ netProfit >= 0 ? t('net_profit', 'প্রকৃত নিট লাভ') : 'প্রকৃত নিট ক্ষতি' }}
                        </span>
                        <component :is="netProfit >= 0 ? TrendingUp : TrendingDown" class="w-4 h-4" />
                    </div>
                    <span class="text-xl sm:text-2xl font-black font-mono mt-1">৳{{ netProfit.toLocaleString() }}</span>
                    <span class="text-[10px] opacity-80 mt-0.5">সব খরচ বাদ দিয়ে</span>
                </div>
            </div>
        </div>

        <form @submit.prevent="submit" class="space-y-6">
            <!-- SECTION 1: TODAY'S SALES ENTRY -->
            <div class="bg-slate-900 border border-slate-800 rounded-2xl p-4 sm:p-5">
                <div class="flex items-center justify-between mb-3 border-b border-slate-800/80 pb-2.5">
                    <div class="flex items-center space-x-2">
                        <ShoppingBag class="w-4 h-4 text-emerald-400" />
                        <h2 class="text-xs sm:text-sm font-bold text-white uppercase tracking-wider">
                            ১. আজকের বিক্রয় এন্ট্রি (Today's Sales)
                        </h2>
                    </div>
                    <span class="text-xs font-mono font-bold text-emerald-400">
                        মোট: ৳{{ computedSalesTotal.toLocaleString() }}
                    </span>
                </div>

                <!-- Cash Drawer Auto Sales Helper -->
                <div class="mb-4 p-3 rounded-xl bg-slate-950 border border-slate-800 grid grid-cols-2 sm:grid-cols-4 gap-2.5 text-xs items-end">
                    <div>
                        <label class="block text-[11px] text-slate-400 mb-1">গতকালকের ক্যাশ (৳)</label>
                        <input type="number" step="1" v-model="yesterdayCash" class="w-full bg-slate-900 border border-slate-800 rounded-lg px-2.5 py-1.5 text-white font-mono focus:outline-none focus:border-amber-500" />
                    </div>
                    <div>
                        <label class="block text-[11px] text-slate-400 mb-1">আজকের ক্যাশ খরচ</label>
                        <div class="px-2.5 py-1.5 rounded-lg bg-slate-900/60 border border-slate-800 text-slate-200 font-mono">৳{{ todayCashOutflows.toLocaleString() }}</div>
                    </div>
                    <div>
                        <label class="block text-[11px] text-slate-400 mb-1">বর্তমান নগদ (৳)</label>
                        <input type="number" step="1" v-model="countedClosingCash" placeholder="ড্রয়ার গুনে লিখুন" class="w-full bg-slate-900 border border-slate-800 rounded-lg px-2.5 py-1.5 text-white font-mono focus:outline-none focus:border-amber-500" />
                    </div>
                    <div class="flex flex-col gap-1">
                        <span class="text-[10px] text-slate-400">
                            অটো নগদ সেল: <strong class="text-emerald-400 font-mono">{{ estimatedCashSalesFromDrawer !== null ? '৳' + estimatedCashSalesFromDrawer.toLocaleString() : '—' }}</strong>
                        </span>
                        <button
                            type="button"
                            @click="applyEstimatedCashSales"
                            :disabled="estimatedCashSalesFromDrawer === null || estimatedCashSalesFromDrawer < 0"
                            class="px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-[11px] font-bold transition cursor-pointer disabled:opacity-40"
                        >
                            নগদ সেলে বসান
                        </button>
                    </div>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-5 gap-3 text-xs">
                    <div>
                        <label class="block text-slate-400 font-medium mb-1">ক্যাশ বিক্রয় (Cash)</label>
                        <input
                            type="number"
                            step="0.01"
                            v-model="sales.cash_sales"
                            placeholder="0.00"
                            class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white font-mono focus:border-amber-500 focus:outline-none"
                        />
                    </div>
                    <div>
                        <label class="block text-slate-400 font-medium mb-1">বিকাশ (bKash)</label>
                        <input
                            type="number"
                            step="0.01"
                            v-model="sales.bkash_sales"
                            placeholder="0.00"
                            class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white font-mono focus:border-amber-500 focus:outline-none"
                        />
                    </div>
                    <div>
                        <label class="block text-slate-400 font-medium mb-1">নগদ (Nagad)</label>
                        <input
                            type="number"
                            step="0.01"
                            v-model="sales.nagad_sales"
                            placeholder="0.00"
                            class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white font-mono focus:border-amber-500 focus:outline-none"
                        />
                    </div>
                    <div>
                        <label class="block text-slate-400 font-medium mb-1">কার্ড / ব্যাংক (Card)</label>
                        <input
                            type="number"
                            step="0.01"
                            v-model="sales.card_bank_sales"
                            placeholder="0.00"
                            class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white font-mono focus:border-amber-500 focus:outline-none"
                        />
                    </div>
                    <div>
                        <label class="block text-slate-400 font-medium mb-1">অন্যান্য (Other)</label>
                        <input
                            type="number"
                            step="0.01"
                            v-model="sales.other_sales"
                            placeholder="0.00"
                            class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white font-mono focus:border-amber-500 focus:outline-none"
                        />
                    </div>
                </div>
            </div>

            <!-- SECTION 2: RAW MATERIALS USED TODAY (THE CORE CALCULATOR FEATURE) -->
            <div class="bg-slate-900 border border-slate-800 rounded-2xl p-4 sm:p-5">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-3 border-b border-slate-800/80 pb-2.5">
                    <div class="flex items-center space-x-2">
                        <Flame class="w-4 h-4 text-amber-400" />
                        <div>
                            <h2 class="text-xs sm:text-sm font-bold text-white uppercase tracking-wider">
                                ২. আজ ব্যবহৃত কাঁচামাল (মাংস, তেল, চাল ইত্যাদি)
                            </h2>
                            <p class="text-[11px] text-slate-400">
                                আজ কত কেজি মাংস বা লিটার তেল ব্যবহার হয়েছে লিখুন। সিস্টেম স্বয়ংক্রিয়ভাবে FIFO ক্রয়মূল্য বসিয়ে খরচ বের করবে।
                            </p>
                        </div>
                    </div>

                    <button
                        type="button"
                        @click="addItemRow"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-amber-500/15 hover:bg-amber-500/25 border border-amber-500/30 text-amber-300 text-xs font-bold transition self-start sm:self-auto cursor-pointer"
                    >
                        <Plus class="w-3.5 h-3.5" />
                        <span>আইটেম যুক্ত করুন</span>
                    </button>
                </div>

                <!-- Input Rows -->
                <div class="space-y-3">
                    <div 
                        v-for="(item, idx) in usageItems" 
                        :key="'usage-' + idx"
                        class="bg-slate-950 border border-slate-800/90 rounded-xl p-3 flex flex-col sm:flex-row sm:items-center gap-2.5 text-xs"
                    >
                        <!-- Product Selection -->
                        <div class="flex-1">
                            <label class="block text-slate-400 font-medium mb-1 sm:hidden">পণ্য / কাঁচামাল</label>
                            <select
                                v-model="item.product_id"
                                @change="onSelectProduct(idx)"
                                class="w-full bg-slate-900 border border-slate-800 rounded-lg px-3 py-2 text-white focus:border-amber-500 focus:outline-none"
                            >
                                <option value="" disabled>কাঁচামাল নির্বাচন করুন (যেমন: গরুর মাংস, তেল)</option>
                                <option v-for="p in products" :key="p.id" :value="p.id">
                                    {{ p.name }} (মজুদ: {{ p.current_stock }} {{ p.base_unit }} • FIFO: ৳{{ p.fifo_unit_cost }}/{{ p.base_unit }})
                                </option>
                            </select>
                        </div>

                        <!-- Quantity Used OR Remaining Stock Toggle -->
                        <div class="w-full sm:w-52 flex items-center gap-1.5">
                            <div class="inline-flex rounded-lg border border-slate-800 bg-slate-900 p-0.5 shrink-0 text-[10px]">
                                <button type="button" @click="setRowMode(item, 'used')" :class="['px-1.5 py-1 rounded font-bold cursor-pointer', item.mode === 'used' ? 'bg-amber-500 text-slate-950' : 'text-slate-400']">খরচ</button>
                                <button type="button" @click="setRowMode(item, 'remaining')" :class="['px-1.5 py-1 rounded font-bold cursor-pointer', item.mode === 'remaining' ? 'bg-amber-500 text-slate-950' : 'text-slate-400']">বাকি</button>
                            </div>
                            <div class="relative flex-1">
                                <input
                                    v-if="item.mode === 'used'"
                                    type="number"
                                    step="0.01"
                                    v-model="item.quantity_used"
                                    placeholder="কত খরচ"
                                    class="w-full bg-slate-900 border border-slate-800 rounded-lg pl-2.5 pr-9 py-2 text-white font-mono focus:border-amber-500 focus:outline-none"
                                />
                                <input
                                    v-else
                                    type="number"
                                    step="0.01"
                                    v-model="item.remaining_stock"
                                    @input="onRemainingChange(item)"
                                    placeholder="কত বাকি"
                                    class="w-full bg-slate-900 border border-amber-500/40 rounded-lg pl-2.5 pr-9 py-2 text-white font-mono focus:border-amber-500 focus:outline-none"
                                />
                                <span class="absolute right-2 top-2 text-[10px] text-slate-400 font-medium">
                                    {{ item.unit || 'একক' }}
                                </span>
                            </div>
                        </div>

                        <!-- Live Row Cost Calculation -->
                        <div class="w-full sm:w-36 text-right sm:text-center bg-slate-900/60 sm:bg-transparent p-2 sm:p-0 rounded-lg flex items-center justify-between sm:justify-center">
                            <span class="text-slate-400 sm:hidden">খরচ:</span>
                            <span class="font-mono font-bold text-amber-300 text-sm">
                                ৳{{ ((parseFloat(item.quantity_used) || 0) * (parseFloat(item.unit_cost) || 0)).toFixed(2) }}
                            </span>
                        </div>

                        <!-- Remove Row -->
                        <div class="flex justify-end sm:justify-center">
                            <button
                                type="button"
                                @click="removeItemRow(idx)"
                                class="p-2 text-slate-500 hover:text-rose-400 rounded-lg transition"
                                title="মুছুন"
                            >
                                <Trash2 class="w-4 h-4" />
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Already Recorded Kitchen Usage Today -->
                <div v-if="recordedConsumptions.length > 0" class="mt-4 pt-3 border-t border-slate-800/80">
                    <span class="text-[11px] font-bold text-slate-400 block mb-2">
                        আজ পূর্বে রেকর্ডকৃত রান্নাঘরের খরচ: ৳{{ alreadyConsumedTotal.toLocaleString() }}
                    </span>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <div 
                            v-for="rec in recordedConsumptions" 
                            :key="'rec-' + rec.id"
                            class="bg-slate-950/60 border border-slate-800/60 rounded-lg p-2.5 flex items-center justify-between text-xs"
                        >
                            <div>
                                <span class="font-medium text-slate-200 block">
                                    {{ rec.items?.map(i => `${i.product?.name} (${i.quantity_used} ${i.unit})`).join(', ') }}
                                </span>
                                <span class="text-[10px] text-slate-500 font-mono">{{ rec.notes || 'রান্নাঘরের ব্যবহার' }}</span>
                            </div>
                            <span class="font-mono font-bold text-amber-400">৳{{ rec.total_cost }}</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SECTION 3: SELECTABLE EXPENSES, DAILY PRESETS & REMINDERS -->
            <div class="space-y-4">
                <!-- Gentle Reminder for Missing Daily Presets -->
                <div v-if="missingRequiredPresets.length" class="p-3.5 rounded-2xl bg-amber-950 border border-amber-800 text-amber-300 text-xs flex items-start gap-2.5">
                    <AlertCircle class="w-4 h-4 shrink-0 mt-0.5" />
                    <div>
                        <strong class="block mb-0.5">রিমাইন্ডার — এই দৈনিক খরচগুলো এখনো টিক দেওয়া হয়নি:</strong>
                        <span>{{ missingRequiredPresets.map(p => `${p.name} (৳${p.amount})`).join(', ') }}</span>
                    </div>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                    <!-- Today's Selectable Costs (Staff + Stock + Operating Expenses) -->
                    <div class="bg-slate-900 border border-slate-800 rounded-2xl p-4 text-xs space-y-3">
                        <div class="flex items-center justify-between border-b border-slate-800 pb-2">
                            <h3 class="font-bold text-white flex items-center gap-1.5">
                                <Receipt class="w-4 h-4 text-amber-400" />
                                <span>৩. লাভ-লসে যোগ করার খরচ (টিক দিন)</span>
                            </h3>
                            <span class="font-mono font-bold text-rose-300">৳{{ (selectedExpensesTotal + (includeStaffSalary ? staffSalaryCost : 0)).toLocaleString() }}</span>
                        </div>

                        <label class="flex items-center justify-between p-2.5 rounded-xl bg-slate-950 border border-slate-800 cursor-pointer">
                            <span class="flex items-center gap-2 text-slate-200 font-medium">
                                <input type="checkbox" v-model="includeStaffSalary" class="rounded text-amber-500" />
                                <span>আজকের স্টাফ হাজিরা বিল (অটো)</span>
                            </span>
                            <span class="font-mono font-bold text-amber-300">৳{{ staffSalaryCost.toLocaleString() }}</span>
                        </label>

                        <label class="flex items-center justify-between p-2.5 rounded-xl bg-slate-950 border border-slate-800 cursor-pointer">
                            <span class="flex items-center gap-2 text-slate-200 font-medium">
                                <input type="checkbox" v-model="includeConsumptions" class="rounded text-amber-500" />
                                <span>আজকের স্টক থেকে ব্যবহার (FIFO)</span>
                            </span>
                            <span class="font-mono font-bold text-amber-300">৳{{ (computedNewUsageCost + alreadyConsumedTotal + consumablesAllocated).toLocaleString() }}</span>
                        </label>

                        <div v-if="operatingExpenses.length" class="space-y-1.5 max-h-48 overflow-y-auto pr-1">
                            <div class="text-[10px] font-bold text-slate-400 uppercase pt-1">আজকের এন্ট্রি করা খরচ</div>
                            <label v-for="exp in operatingExpenses" :key="'sel-exp-' + exp.id" class="flex items-center justify-between p-2 rounded-lg bg-slate-950 border border-slate-800/80 cursor-pointer">
                                <span class="flex items-center gap-2 text-slate-200 truncate">
                                    <input type="checkbox" :value="exp.id" v-model="selectedExpenseIds" class="rounded text-amber-500 shrink-0" />
                                    <span class="truncate">{{ exp.category }} — {{ exp.payee || exp.notes || 'খরচ' }}</span>
                                </span>
                                <span class="font-mono font-semibold text-slate-200 shrink-0 ml-2">৳{{ exp.amount }}</span>
                            </label>
                        </div>
                        <p v-else class="text-[11px] text-slate-400 italic">আজ কোনো সাধারণ খরচ এন্ট্রি করা হয়নি।</p>
                    </div>

                    <!-- Reusable Daily Presets & Extra Ad-Hoc Items -->
                    <div class="bg-slate-900 border border-slate-800 rounded-2xl p-4 text-xs space-y-3">
                        <div class="flex items-center justify-between border-b border-slate-800 pb-2">
                            <h3 class="font-bold text-white flex items-center gap-1.5">
                                <Sparkles class="w-4 h-4 text-amber-400" />
                                <span>৪. দৈনিক প্রিসেট ও নতুন খরচ</span>
                            </h3>
                            <span class="font-mono font-bold text-rose-300">৳{{ (selectedPresetsTotal + extraItemsTotal).toLocaleString() }}</span>
                        </div>

                        <div v-if="presetStates.length" class="space-y-1.5 max-h-44 overflow-y-auto pr-1">
                            <div v-for="ps in presetStates" :key="'ps-' + ps.id" class="flex items-center gap-2 p-2 rounded-lg bg-slate-950 border border-slate-800/80">
                                <input type="checkbox" v-model="ps.checked" class="rounded text-amber-500 shrink-0 cursor-pointer" />
                                <span class="flex-1 text-slate-200 font-medium truncate">{{ ps.name }}</span>
                                <input type="number" v-model="ps.amount" class="w-20 text-right bg-slate-900 border border-slate-800 rounded px-2 py-1 font-mono text-white" />
                                <button type="button" @click="removePreset(ps.id)" class="text-slate-400 hover:text-rose-400 p-1 cursor-pointer" title="প্রিসেট মুছুন">
                                    <Trash2 class="w-3.5 h-3.5" />
                                </button>
                            </div>
                        </div>
                        <p v-else class="text-[11px] text-slate-400 italic">নিচে আপনার দৈনিক প্রিসেট যোগ করুন (যেমন: দৈনিক ভাড়া, গ্যাস, বিদ্যুৎ)।</p>

                        <!-- Quick Add Preset -->
                        <div class="flex items-center gap-1.5 pt-1">
                            <input type="text" v-model="newPresetName" placeholder="প্রিসেট নাম (যেমন: ভাড়া)" class="flex-1 bg-slate-950 border border-slate-800 rounded-lg px-2.5 py-1.5 text-white focus:outline-none focus:border-amber-500" />
                            <input type="number" v-model="newPresetAmount" placeholder="৳" class="w-20 bg-slate-950 border border-slate-800 rounded-lg px-2 py-1.5 font-mono text-white focus:outline-none focus:border-amber-500" />
                            <button type="button" @click="addPreset" class="px-2.5 py-1.5 rounded-lg bg-amber-500 text-slate-950 font-bold cursor-pointer shrink-0">+ সেভ</button>
                        </div>

                        <!-- Extra One-Time Items -->
                        <div class="pt-2 border-t border-slate-800/80 space-y-1.5">
                            <div class="flex items-center justify-between">
                                <span class="text-[10px] font-bold text-slate-400 uppercase">আজকের অতিরিক্ত খরচ (প্রিসেটে নেই)</span>
                                <button type="button" @click="addExtraItem" class="text-[11px] text-amber-400 font-bold hover:underline cursor-pointer">+ যোগ করুন</button>
                            </div>
                            <div v-for="(ex, i) in extraItems" :key="'ex-' + i" class="flex items-center gap-1.5">
                                <input type="text" v-model="ex.name" placeholder="খরচের নাম" class="flex-1 bg-slate-950 border border-slate-800 rounded-lg px-2 py-1 text-white" />
                                <input type="number" v-model="ex.amount" placeholder="৳" class="w-20 bg-slate-950 border border-slate-800 rounded-lg px-2 py-1 font-mono text-white" />
                                <button type="button" @click="removeExtraItem(i)" class="text-slate-400 hover:text-rose-400 p-1 cursor-pointer"><Trash2 class="w-3.5 h-3.5" /></button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Notes -->
            <div class="bg-slate-900 border border-slate-800 rounded-2xl p-4 text-xs">
                <label class="block text-slate-400 font-medium mb-1">অতিরিক্ত মন্তব্য / নোট (ঐচ্ছিক)</label>
                <input
                    type="text"
                    v-model="notes"
                    placeholder="যেমন: দুপুরের স্পেশাল ক্যাটারিং বা অতিরিক্ত মাংস ব্যবহার..."
                    class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white focus:border-amber-500 focus:outline-none"
                />
            </div>

            <!-- FINAL 1-CLICK SAVE & SYNC BUTTON -->
            <div class="flex flex-col sm:flex-row items-center justify-between gap-4 pt-2">
                <div class="text-xs text-slate-400 text-center sm:text-left">
                    "সংরক্ষণ ও সিঙ্ক করুন" চাপলে কাঁচামাল ইনভেন্টরি থেকে FIFO ব্যাচে মাইনাস হবে এবং বিক্রয় রেকর্ড হবে।
                </div>

                <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto justify-end">
                    <Link
                        :href="`/reports/daily-summary?date=${selectedDate}`"
                        class="px-4 py-3 rounded-xl bg-slate-900 border border-slate-800 text-slate-200 hover:bg-slate-800 font-bold text-xs flex items-center gap-1.5 transition"
                    >
                        <FileText class="w-4 h-4 text-amber-400" />
                        <span>রিপোর্ট ও ইমেজ</span>
                    </Link>

                    <button
                        type="button"
                        @click="saveClosingSheet"
                        :disabled="savingClosing"
                        class="px-4 py-3 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs flex items-center gap-1.5 transition cursor-pointer disabled:opacity-50"
                    >
                        <Check class="w-4 h-4" />
                        <span>{{ savingClosing ? 'সেভ হচ্ছে...' : 'ক্লোজিং শিট সেভ করুন' }}</span>
                    </button>

                    <button
                        type="submit"
                        :disabled="isSubmitting"
                        class="flex-1 sm:flex-none px-5 py-3 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold text-xs sm:text-sm flex items-center justify-center space-x-2 transition active:scale-95 cursor-pointer disabled:opacity-50"
                    >
                        <Check class="w-4 h-4" />
                        <span>{{ isSubmitting ? 'সংরক্ষণ হচ্ছে...' : 'স্টক ও সেল সেভ করুন' }}</span>
                    </button>
                </div>
            </div>
        </form>
    </AppLayout>
</template>

