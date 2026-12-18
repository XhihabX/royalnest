<script setup>
import { ref, computed, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import VoiceInputButton from '@/Components/Voice/VoiceInputButton.vue';
import {
    Calendar,
    Truck,
    Receipt,
    Store,
    Users,
    CheckCircle2,
    ArrowRight,
    FileText,
    Star,
} from 'lucide-vue-next';

const props = defineProps({
    templates: { type: Object, default: () => ({ favorites: [], frequently_used: [], recently_used: [], all: [] }) },
    products: { type: Array, default: () => [] },
    categories: { type: Array, default: () => [] },
    suppliers: { type: Array, default: () => [] },
    employees: { type: Array, default: () => [] },
    accounts: { type: Array, default: () => [] },
    recentPurchases: { type: Array, default: () => [] },
    recentExpenses: { type: Array, default: () => [] },
    recentSalaryPayments: { type: Array, default: () => [] },
    recentAdvances: { type: Array, default: () => [] },
    recentSupplierPayments: { type: Array, default: () => [] },
    cashOutflows: { type: Object, default: () => ({ yesterday_cash: 0, total: 0, items: [] }) },
    selectedDate: String,
});

const date = ref(props.selectedDate || new Date().toISOString().split('T')[0]);
const activeTab = ref('purchase'); // purchase, expense, supplier_payment, staff
const staffMode = ref('salary_payment'); // salary_payment, salary_advance
const paymentMode = ref('cash'); // cash, due, partial
const listTab = ref('cash_list'); // cash_list, four_buckets
const bucketFilter = ref('all'); // all, cash, due, old_due, other

const defaultCashAccountId = computed(() => {
    const cash = (props.accounts || []).find(a => a.type === 'cash');
    return cash ? cash.id : (props.accounts?.[0]?.id || '');
});

const form = useForm({
    transaction_type: 'purchase',
    transaction_date: date.value,
    name: '',
    product_id: '',
    category_id: '',
    supplier_id: '',
    employee_id: '',
    expense_category: 'gas',
    payee: '',
    quantity: 1,
    unit: 'kg',
    unit_price: '',
    amount: '',
    paid_amount: 0,
    payment_account_id: defaultCashAccountId.value,
    is_purchase_and_consume: false,
    salary_month: date.value.slice(0, 7),
    notes: '',
    save_as_template: false,
    template_id: null,
    is_favorite: false,
});

const expenseCategories = [
    { value: 'gas', label: 'গ্যাস' },
    { value: 'electricity', label: 'বিদ্যুৎ' },
    { value: 'water', label: 'পানি' },
    { value: 'rent', label: 'ভাড়া' },
    { value: 'transport', label: 'যাতায়াত' },
    { value: 'repairs', label: 'মেরামত' },
    { value: 'cleaning', label: 'পরিষ্কার' },
    { value: 'marketing', label: 'মার্কেটিং' },
    { value: 'other', label: 'অন্যান্য' },
];

const fmt = (val) => {
    const n = Math.round(Number(val || 0));
    return (n < 0 ? '-৳' : '৳') + Math.abs(n).toLocaleString('bn-BD');
};

const switchTab = (tab) => {
    activeTab.value = tab;
    form.transaction_type = tab === 'staff' ? staffMode.value : tab;
    form.clearErrors();
};

watch(staffMode, (mode) => {
    if (activeTab.value === 'staff') {
        form.transaction_type = mode;
    }
});

const purchaseTotal = computed(() => {
    const q = parseFloat(form.quantity) || 0;
    const p = parseFloat(form.unit_price) || 0;
    return Number((q * p).toFixed(2));
});

watch(purchaseTotal, (total) => {
    if (activeTab.value === 'purchase') {
        if (paymentMode.value === 'cash') form.paid_amount = total;
        if (paymentMode.value === 'due') form.paid_amount = 0;
    }
});

const setPaymentMode = (mode) => {
    paymentMode.value = mode;
    if (mode === 'cash') form.paid_amount = purchaseTotal.value;
    else if (mode === 'due') form.paid_amount = 0;
};

const selectedProduct = computed(() => (props.products || []).find(p => p.id === form.product_id));
const selectedSupplier = computed(() => (props.suppliers || []).find(s => s.id === form.supplier_id));
const selectedEmployee = computed(() => (props.employees || []).find(e => e.id === form.employee_id));

const onProductChange = () => {
    const prod = selectedProduct.value;
    if (!prod) return;
    form.name = prod.name;
    form.unit = prod.purchase_unit || prod.base_unit || 'kg';
    const mult = prod.unit_conversions?.[0]?.multiplier_to_base || 1;
    form.unit_price = Number((Number(prod.cost_price || 0) * mult).toFixed(2));
    if (prod.category_id) form.category_id = prod.category_id;
    if (prod.supplier_id) form.supplier_id = prod.supplier_id;
};

const quickShortcuts = computed(() => {
    const fav = props.templates?.favorites || [];
    const freq = props.templates?.frequently_used || [];
    const seen = new Set();
    return [...fav, ...freq].filter(t => {
        if (seen.has(t.id)) return false;
        seen.add(t.id);
        return true;
    }).slice(0, 8);
});

const applyShortcut = (tpl) => {
    if (tpl.transaction_type === 'salary_payment' || tpl.transaction_type === 'salary_advance') {
        staffMode.value = tpl.transaction_type;
        switchTab('staff');
    } else if (['purchase', 'expense', 'supplier_payment'].includes(tpl.transaction_type)) {
        switchTab(tpl.transaction_type);
    }
    form.template_id = tpl.id;
    form.name = tpl.name || '';
    form.product_id = tpl.product_id || '';
    form.supplier_id = tpl.supplier_id || '';
    form.employee_id = tpl.employee_id || '';
    form.expense_category = tpl.expense_category || 'other';
    form.unit = tpl.default_unit || 'kg';
    form.quantity = 1;
    if (tpl.transaction_type === 'purchase') {
        form.unit_price = Number(tpl.last_unit_price || tpl.product?.cost_price || 0);
    } else {
        form.amount = Number(tpl.last_unit_price || 0);
    }
    if (tpl.default_payment_account_id) form.payment_account_id = tpl.default_payment_account_id;
};

const onVoiceApply = (parsed) => {
    if (parsed.transaction_type === 'salary_payment' || parsed.transaction_type === 'salary_advance') {
        staffMode.value = parsed.transaction_type;
        switchTab('staff');
    } else if (['purchase', 'expense', 'supplier_payment'].includes(parsed.transaction_type)) {
        switchTab(parsed.transaction_type);
    }
    if (parsed.product_id) {
        form.product_id = parsed.product_id;
        onProductChange();
    }
    if (parsed.supplier_id) form.supplier_id = parsed.supplier_id;
    if (parsed.employee_id) form.employee_id = parsed.employee_id;
    if (parsed.quantity) form.quantity = parsed.quantity;
    if (parsed.unit_price) form.unit_price = parsed.unit_price;
    if (parsed.amount) form.amount = parsed.amount;
    if (parsed.expense_category) form.expense_category = parsed.expense_category;
    if (parsed.note || parsed.notes) form.notes = parsed.note || parsed.notes;
    if (parsed.is_due) setPaymentMode('due');
};

const changeDate = (newDate) => {
    date.value = newDate;
    router.get('/daily-costs', { date: newDate }, { preserveState: false });
};

const submit = () => {
    form.transaction_date = date.value;
    form.salary_month = date.value.slice(0, 7);
    if (!form.payment_account_id) form.payment_account_id = defaultCashAccountId.value;
    if (activeTab.value === 'purchase') {
        form.amount = purchaseTotal.value;
    } else if (activeTab.value === 'expense' && !form.name) {
        form.name = form.payee || expenseCategories.find(c => c.value === form.expense_category)?.label || 'খরচ';
    }

    form.post('/daily-costs', {
        preserveScroll: true,
        onSuccess: () => {
            form.quantity = 1;
            form.unit_price = '';
            form.amount = '';
            form.paid_amount = 0;
            form.notes = '';
            form.payee = '';
            form.is_purchase_and_consume = false;
            form.save_as_template = false;
            form.template_id = null;
            paymentMode.value = 'cash';
        },
    });
};

const voidPurchase = (p) => {
    const reason = window.prompt('কেন বাতিল করছেন? কারণ লিখুন:', 'ভুল এন্ট্রি');
    if (reason && reason.trim()) {
        router.post(`/purchases/${p.id}/void`, { reason: reason.trim() }, { preserveScroll: true });
    }
};

const voidExpense = (e) => {
    const reason = window.prompt('কেন বাতিল করছেন? কারণ লিখুন:', 'ভুল এন্ট্রি');
    if (reason && reason.trim()) {
        router.post(`/operating-expenses/${e.id}/void`, { reason: reason.trim() }, { preserveScroll: true });
    }
};

const cashPurchases = computed(() =>
    (props.recentPurchases || []).filter(p => Number(p.paid_amount || 0) >= Number(p.total_amount || 0) && Number(p.total_amount || 0) > 0)
);
const duePurchases = computed(() =>
    (props.recentPurchases || []).filter(p => Number(p.paid_amount || 0) < Number(p.total_amount || 0))
);
const hasAnyEntry = computed(() =>
    (props.recentPurchases?.length || 0) +
    (props.recentExpenses?.length || 0) +
    (props.recentSalaryPayments?.length || 0) +
    (props.recentAdvances?.length || 0) +
    (props.recentSupplierPayments?.length || 0) > 0
);
</script>

<template>
    <AppLayout title="নতুন এন্ট্রি">
        <Head title="নতুন এন্ট্রি — Royal Nest" />

        <div class="space-y-5">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h1 class="text-xl sm:text-2xl font-bold text-white tracking-tight">নতুন এন্ট্রি</h1>
                    <p class="text-xs sm:text-sm text-slate-400 mt-0.5">বাজার, খরচ, পুরানো বিল শোধ বা স্টাফ পেমেন্ট — সব এক জায়গায়</p>
                </div>

                <div class="flex items-center gap-2 self-start sm:self-auto">
                    <VoiceInputButton
                        context-type="costs"
                        title="মুখে বলে এন্ট্রি দিন"
                        hint='যেমন: "চাল ১০ কেজি ১২০০ টাকা নগদ" বা "করিম ৫০০ টাকা বেতন"'
                        button-class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-800 bg-slate-900 hover:bg-slate-800 text-xs font-medium text-slate-200 transition cursor-pointer"
                        @apply="onVoiceApply"
                    >
                        <span>ভয়েস</span>
                    </VoiceInputButton>

                    <label class="flex items-center gap-2 px-3 py-2 rounded-xl border border-slate-800 bg-slate-900 text-xs cursor-pointer">
                        <Calendar class="w-4 h-4 text-slate-400" />
                        <input
                            type="date"
                            :value="date"
                            @change="changeDate($event.target.value)"
                            class="bg-transparent text-white font-medium focus:outline-none cursor-pointer"
                        />
                    </label>
                </div>
            </div>

            <!-- Quiet Saved Shortcuts Strip (only if templates exist) -->
            <div v-if="quickShortcuts.length" class="flex items-center gap-2 overflow-x-auto pb-1">
                <span class="text-xs text-slate-400 shrink-0">দ্রুত:</span>
                <button
                    v-for="tpl in quickShortcuts"
                    :key="tpl.id"
                    type="button"
                    @click="applyShortcut(tpl)"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full border border-slate-800 bg-slate-900 hover:bg-slate-800 text-xs text-slate-200 shrink-0 transition cursor-pointer"
                >
                    <Star v-if="tpl.is_favorite" class="w-3 h-3 text-amber-400" />
                    <span>{{ tpl.name }}</span>
                </button>
            </div>

            <!-- Main 2-Column Workspace -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
                <!-- Left: Clean Entry Form (7 cols) -->
                <div class="lg:col-span-7 bg-slate-900 border border-slate-800 rounded-2xl p-5 sm:p-6 space-y-5">
                    <!-- 4 Clear Bangla Tabs -->
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                        <button
                            type="button"
                            @click="switchTab('purchase')"
                            :class="['px-3 py-2.5 rounded-xl border text-xs font-semibold flex items-center justify-center gap-1.5 transition cursor-pointer', activeTab === 'purchase' ? 'bg-amber-500 text-slate-950 border-amber-500' : 'bg-slate-950 border-slate-800 text-slate-300 hover:bg-slate-800/60']"
                        >
                            <Truck class="w-3.5 h-3.5 shrink-0" />
                            <span>মাল/বাজার কেনা</span>
                        </button>
                        <button
                            type="button"
                            @click="switchTab('expense')"
                            :class="['px-3 py-2.5 rounded-xl border text-xs font-semibold flex items-center justify-center gap-1.5 transition cursor-pointer', activeTab === 'expense' ? 'bg-amber-500 text-slate-950 border-amber-500' : 'bg-slate-950 border-slate-800 text-slate-300 hover:bg-slate-800/60']"
                        >
                            <Receipt class="w-3.5 h-3.5 shrink-0" />
                            <span>সাধারণ খরচ</span>
                        </button>
                        <button
                            type="button"
                            @click="switchTab('supplier_payment')"
                            :class="['px-3 py-2.5 rounded-xl border text-xs font-semibold flex items-center justify-center gap-1.5 transition cursor-pointer', activeTab === 'supplier_payment' ? 'bg-amber-500 text-slate-950 border-amber-500' : 'bg-slate-950 border-slate-800 text-slate-300 hover:bg-slate-800/60']"
                        >
                            <Store class="w-3.5 h-3.5 shrink-0" />
                            <span>পুরানো বিল শোধ</span>
                        </button>
                        <button
                            type="button"
                            @click="switchTab('staff')"
                            :class="['px-3 py-2.5 rounded-xl border text-xs font-semibold flex items-center justify-center gap-1.5 transition cursor-pointer', activeTab === 'staff' ? 'bg-amber-500 text-slate-950 border-amber-500' : 'bg-slate-950 border-slate-800 text-slate-300 hover:bg-slate-800/60']"
                        >
                            <Users class="w-3.5 h-3.5 shrink-0" />
                            <span>স্টাফ পেমেন্ট</span>
                        </button>
                    </div>

                    <form @submit.prevent="submit" class="space-y-4 text-sm">
                        <!-- TAB 1: PURCHASE -->
                        <template v-if="activeTab === 'purchase'">
                            <div>
                                <div class="flex items-center justify-between mb-1.5">
                                    <label class="text-xs font-medium text-slate-300">পণ্য বাছুন</label>
                                    <Link href="/products" class="text-[11px] text-amber-400 hover:underline">+ নতুন পণ্য</Link>
                                </div>
                                <select
                                    v-model="form.product_id"
                                    @change="onProductChange"
                                    required
                                    class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-sm text-white focus:outline-none focus:border-amber-500"
                                >
                                    <option value="" disabled>পণ্যের নাম নির্বাচন করুন...</option>
                                    <option v-for="p in products" :key="p.id" :value="p.id">
                                        {{ p.name }} (মজুদ: {{ Number(p.current_stock || 0) }} {{ p.base_unit }} • আগের দর: ৳{{ Number(p.cost_price || 0) }})
                                    </option>
                                </select>
                                <p v-if="form.errors.product_id" class="text-xs text-rose-400 mt-1">{{ form.errors.product_id }}</p>
                            </div>

                            <div class="grid grid-cols-3 gap-3">
                                <div>
                                    <label class="block text-xs font-medium text-slate-300 mb-1.5">পরিমাণ</label>
                                    <input type="number" step="any" min="0.001" v-model="form.quantity" required class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2.5 text-white tabular-nums focus:outline-none focus:border-amber-500" />
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-slate-300 mb-1.5">একক</label>
                                    <input type="text" v-model="form.unit" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2.5 text-white focus:outline-none focus:border-amber-500" />
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-slate-300 mb-1.5">দর (৳ / একক)</label>
                                    <input type="number" step="any" min="0" v-model="form.unit_price" required placeholder="0" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2.5 text-white tabular-nums focus:outline-none focus:border-amber-500" />
                                </div>
                            </div>

                            <div class="px-4 py-3 rounded-xl bg-slate-950 border border-slate-800 flex items-center justify-between">
                                <span class="text-xs font-medium text-slate-400">মোট বিল</span>
                                <span class="text-lg font-bold text-white tabular-nums">{{ fmt(purchaseTotal) }}</span>
                            </div>

                            <!-- Cash / Due / Partial -->
                            <div>
                                <label class="block text-xs font-medium text-slate-300 mb-1.5">পেমেন্টের ধরন</label>
                                <div class="grid grid-cols-3 gap-2">
                                    <button type="button" @click="setPaymentMode('cash')" :class="['py-2 rounded-xl border text-xs font-semibold transition cursor-pointer', paymentMode === 'cash' ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-slate-950 border-slate-800 text-slate-300']">নগদ</button>
                                    <button type="button" @click="setPaymentMode('due')" :class="['py-2 rounded-xl border text-xs font-semibold transition cursor-pointer', paymentMode === 'due' ? 'bg-rose-600 text-white border-rose-600' : 'bg-slate-950 border-slate-800 text-slate-300']">বাকি</button>
                                    <button type="button" @click="setPaymentMode('partial')" :class="['py-2 rounded-xl border text-xs font-semibold transition cursor-pointer', paymentMode === 'partial' ? 'bg-amber-600 text-white border-amber-600' : 'bg-slate-950 border-slate-800 text-slate-300']">আংশিক</button>
                                </div>
                                <div v-if="paymentMode === 'partial'" class="mt-2.5">
                                    <label class="block text-xs text-slate-400 mb-1">আজ নগদ দিয়েছেন (৳)</label>
                                    <input type="number" step="any" min="0" v-model="form.paid_amount" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white tabular-nums focus:outline-none focus:border-amber-500" />
                                </div>
                                <p v-if="paymentMode !== 'cash'" class="text-[11px] text-slate-400 mt-1.5">
                                    বাকি থাকবে: <strong class="text-rose-400 tabular-nums">{{ fmt(Math.max(0, purchaseTotal - (parseFloat(form.paid_amount) || 0))) }}</strong> — এটি ক্যাশ থেকে কাটবে না, মহাজনের বাকিতে যোগ হবে।
                                </p>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-medium text-slate-300 mb-1.5">মহাজন {{ paymentMode === 'cash' ? '(ঐচ্ছিক)' : '' }}</label>
                                    <select v-model="form.supplier_id" :required="paymentMode !== 'cash'" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2.5 text-sm text-white focus:outline-none focus:border-amber-500">
                                        <option value="">সাধারণ / খুচরা বাজার</option>
                                        <option v-for="s in suppliers" :key="s.id" :value="s.id">{{ s.name }}</option>
                                    </select>
                                </div>
                                <div v-if="paymentMode !== 'due'">
                                    <label class="block text-xs font-medium text-slate-300 mb-1.5">কোন অ্যাকাউন্ট থেকে</label>
                                    <select v-model="form.payment_account_id" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2.5 text-sm text-white focus:outline-none focus:border-amber-500">
                                        <option v-for="acc in accounts" :key="acc.id" :value="acc.id">{{ acc.name }}</option>
                                    </select>
                                </div>
                            </div>

                            <label class="flex items-center gap-2.5 p-3 rounded-xl bg-slate-950 border border-slate-800 cursor-pointer text-xs text-slate-200">
                                <input type="checkbox" v-model="form.is_purchase_and_consume" class="rounded text-amber-500" />
                                <span><strong>আজই শেষ হয়ে যাবে</strong> (স্টকে ঢুকে সাথে সাথে আজকের খরচে যোগ হবে)</span>
                            </label>
                        </template>

                        <!-- TAB 2: GENERAL EXPENSE -->
                        <template v-else-if="activeTab === 'expense'">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-medium text-slate-300 mb-1.5">খরচের ধরন</label>
                                    <select v-model="form.expense_category" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2.5 text-sm text-white focus:outline-none focus:border-amber-500">
                                        <option v-for="c in expenseCategories" :key="c.value" :value="c.value">{{ c.label }}</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-slate-300 mb-1.5">টাকা (৳)</label>
                                    <input type="number" step="any" min="1" v-model="form.amount" required placeholder="0" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2.5 text-white tabular-nums focus:outline-none focus:border-amber-500" />
                                </div>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-medium text-slate-300 mb-1.5">বিবরণ / কাকে দিলেন</label>
                                    <input type="text" v-model="form.payee" placeholder="যেমন: রিকশা ভাড়া বা বিদ্যুৎ বিল" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2.5 text-white focus:outline-none focus:border-amber-500" />
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-slate-300 mb-1.5">কোন অ্যাকাউন্ট থেকে</label>
                                    <select v-model="form.payment_account_id" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2.5 text-sm text-white focus:outline-none focus:border-amber-500">
                                        <option v-for="acc in accounts" :key="acc.id" :value="acc.id">{{ acc.name }}</option>
                                    </select>
                                </div>
                            </div>
                        </template>

                        <!-- TAB 3: OLD SUPPLIER DUE PAYMENT -->
                        <template v-else-if="activeTab === 'supplier_payment'">
                            <div>
                                <label class="block text-xs font-medium text-slate-300 mb-1.5">মহাজন বাছুন</label>
                                <select v-model="form.supplier_id" required class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2.5 text-sm text-white focus:outline-none focus:border-amber-500">
                                    <option value="" disabled>মহাজনের নাম নির্বাচন করুন...</option>
                                    <option v-for="s in suppliers" :key="s.id" :value="s.id">
                                        {{ s.name }} (বাকি: ৳{{ Number(s.current_balance || 0).toLocaleString('bn-BD') }})
                                    </option>
                                </select>
                                <p v-if="selectedSupplier" class="text-xs text-slate-400 mt-1.5">
                                    মোট পাওনা বাকি: <strong class="text-rose-400 tabular-nums">{{ fmt(selectedSupplier.current_balance) }}</strong>
                                </p>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-medium text-slate-300 mb-1.5">কত টাকা দিলেন (৳)</label>
                                    <input type="number" step="any" min="1" v-model="form.amount" required placeholder="0" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2.5 text-white tabular-nums focus:outline-none focus:border-amber-500" />
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-slate-300 mb-1.5">কোন অ্যাকাউন্ট থেকে</label>
                                    <select v-model="form.payment_account_id" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2.5 text-sm text-white focus:outline-none focus:border-amber-500">
                                        <option v-for="acc in accounts" :key="acc.id" :value="acc.id">{{ acc.name }}</option>
                                    </select>
                                </div>
                            </div>
                            <p class="text-[11px] text-slate-400 bg-slate-950 border border-slate-800 rounded-xl px-3 py-2">
                                এটি স্টকে বা আজকের লাভ-লসে যোগ হবে না — শুধু মহাজনের বাকি কমবে এবং ক্যাশ দিলে সেল বের করার লিস্টে যোগ হবে।
                            </p>
                        </template>

                        <!-- TAB 4: STAFF PAYMENT -->
                        <template v-else-if="activeTab === 'staff'">
                            <div class="grid grid-cols-2 gap-2">
                                <button type="button" @click="staffMode = 'salary_payment'" :class="['py-2 rounded-xl border text-xs font-semibold transition cursor-pointer', staffMode === 'salary_payment' ? 'bg-slate-800 text-white border-amber-500/60' : 'bg-slate-950 border-slate-800 text-slate-400']">হাজিরা / বেতন প্রদান</button>
                                <button type="button" @click="staffMode = 'salary_advance'" :class="['py-2 rounded-xl border text-xs font-semibold transition cursor-pointer', staffMode === 'salary_advance' ? 'bg-slate-800 text-white border-amber-500/60' : 'bg-slate-950 border-slate-800 text-slate-400']">অগ্রিম প্রদান</button>
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-300 mb-1.5">স্টাফ বাছুন</label>
                                <select v-model="form.employee_id" required class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2.5 text-sm text-white focus:outline-none focus:border-amber-500">
                                    <option value="" disabled>স্টাফের নাম নির্বাচন করুন...</option>
                                    <option v-for="emp in employees" :key="emp.id" :value="emp.id">
                                        {{ emp.name }} — {{ emp.role }} (পাবে: ৳{{ Number(emp.unpaid_payable || 0).toLocaleString('bn-BD') }})
                                    </option>
                                </select>
                                <p v-if="selectedEmployee" class="text-xs text-slate-400 mt-1.5 flex flex-wrap gap-3">
                                    <span>এখন পাবে: <strong class="text-emerald-400 tabular-nums">{{ fmt(selectedEmployee.unpaid_payable) }}</strong></span>
                                    <span v-if="selectedEmployee.outstanding_advance > 0">অগ্রিম নেওয়া: <strong class="text-amber-400 tabular-nums">{{ fmt(selectedEmployee.outstanding_advance) }}</strong></span>
                                </p>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-medium text-slate-300 mb-1.5">টাকা (৳)</label>
                                    <input type="number" step="any" min="1" v-model="form.amount" required placeholder="0" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2.5 text-white tabular-nums focus:outline-none focus:border-amber-500" />
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-slate-300 mb-1.5">কোন অ্যাকাউন্ট থেকে</label>
                                    <select v-model="form.payment_account_id" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2.5 text-sm text-white focus:outline-none focus:border-amber-500">
                                        <option v-for="acc in accounts" :key="acc.id" :value="acc.id">{{ acc.name }}</option>
                                    </select>
                                </div>
                            </div>
                            <p class="text-[11px] text-slate-400 bg-slate-950 border border-slate-800 rounded-xl px-3 py-2">
                                টাকা দিলে তার প্রোফাইলের পাওনা থেকে কমবে, তারিখসহ লিস্ট হবে এবং সেল বের করার লিস্টে যোগ হবে।
                            </p>
                        </template>

                        <!-- Notes & Shortcut -->
                        <div>
                            <label class="block text-xs font-medium text-slate-300 mb-1.5">নোট (ঐচ্ছিক)</label>
                            <input type="text" v-model="form.notes" placeholder="কোনো মন্তব্য থাকলে লিখুন..." class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-sm text-white focus:outline-none focus:border-amber-500" />
                        </div>

                        <label class="inline-flex items-center gap-2 text-xs text-slate-400 cursor-pointer">
                            <input type="checkbox" v-model="form.save_as_template" class="rounded text-amber-500" />
                            <span>শর্টকাট হিসেবে সেভ করে রাখুন</span>
                        </label>

                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="w-full py-3 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 font-semibold text-sm flex items-center justify-center gap-2 transition cursor-pointer disabled:opacity-50"
                        >
                            <CheckCircle2 class="w-4 h-4" />
                            <span>{{ form.processing ? 'সেভ হচ্ছে...' : 'এন্ট্রি সেভ করুন' }}</span>
                        </button>
                    </form>
                </div>

                <!-- Right: Today's Two-View List (5 cols) -->
                <div class="lg:col-span-5 bg-slate-900 border border-slate-800 rounded-2xl flex flex-col">
                    <div class="p-4 border-b border-slate-800 grid grid-cols-2 gap-1.5 bg-slate-950/40 rounded-t-2xl">
                        <button
                            type="button"
                            @click="listTab = 'cash_list'"
                            :class="['py-2 px-2.5 rounded-lg text-xs font-semibold transition cursor-pointer', listTab === 'cash_list' ? 'bg-slate-900 text-white border border-slate-800 shadow-xs' : 'text-slate-400 hover:text-white']"
                        >
                            সেল বের করার লিস্ট
                        </button>
                        <button
                            type="button"
                            @click="listTab = 'four_buckets'"
                            :class="['py-2 px-2.5 rounded-lg text-xs font-semibold transition cursor-pointer', listTab === 'four_buckets' ? 'bg-slate-900 text-white border border-slate-800 shadow-xs' : 'text-slate-400 hover:text-white']"
                        >
                            সব এন্ট্রি (৪ ভাগ)
                        </button>
                    </div>

                    <!-- View A: Exact Cash-Drawer Outflows (List 1) -->
                    <div v-if="listTab === 'cash_list'" class="p-4 space-y-3">
                        <div class="flex items-center justify-between text-xs pb-2 border-b border-slate-800">
                            <span class="text-slate-400">আজ ক্যাশ থেকে মোট বের হয়েছে</span>
                            <span class="text-base font-bold text-white tabular-nums">{{ fmt(cashOutflows.total) }}</span>
                        </div>
                        <div v-if="cashOutflows.items?.length" class="divide-y divide-slate-800/70 max-h-[460px] overflow-y-auto">
                            <div v-for="item in cashOutflows.items" :key="item.id" class="py-2.5 flex items-center justify-between gap-3 text-xs">
                                <span class="text-slate-200 truncate">{{ item.label }}</span>
                                <span class="font-semibold text-white tabular-nums shrink-0">{{ fmt(item.amount) }}</span>
                            </div>
                        </div>
                        <p v-else class="py-10 text-center text-xs text-slate-400">আজ এখনো ক্যাশ থেকে কোনো টাকা বের হয়নি।</p>
                    </div>

                    <!-- View B: 4 Separated Buckets -->
                    <div v-else class="p-4 space-y-3">
                        <div class="flex flex-wrap gap-1.5 text-[11px]">
                            <button type="button" @click="bucketFilter = 'all'" :class="['px-2.5 py-1 rounded-full border cursor-pointer', bucketFilter === 'all' ? 'bg-slate-800 text-white border-slate-700 font-semibold' : 'border-slate-800 text-slate-400']">সব</button>
                            <button type="button" @click="bucketFilter = 'cash'" :class="['px-2.5 py-1 rounded-full border cursor-pointer', bucketFilter === 'cash' ? 'bg-emerald-950 text-emerald-300 border-emerald-800 font-semibold' : 'border-slate-800 text-slate-400']">নগদ ({{ cashPurchases.length }})</button>
                            <button type="button" @click="bucketFilter = 'due'" :class="['px-2.5 py-1 rounded-full border cursor-pointer', bucketFilter === 'due' ? 'bg-rose-950 text-rose-300 border-rose-800 font-semibold' : 'border-slate-800 text-slate-400']">বাকি ({{ duePurchases.length }})</button>
                            <button type="button" @click="bucketFilter = 'old_due'" :class="['px-2.5 py-1 rounded-full border cursor-pointer', bucketFilter === 'old_due' ? 'bg-blue-950 text-blue-300 border-blue-800 font-semibold' : 'border-slate-800 text-slate-400']">বিল শোধ ({{ recentSupplierPayments.length }})</button>
                            <button type="button" @click="bucketFilter = 'other'" :class="['px-2.5 py-1 rounded-full border cursor-pointer', bucketFilter === 'other' ? 'bg-slate-800 text-white border-slate-700 font-semibold' : 'border-slate-800 text-slate-400']">খরচ ও স্টাফ ({{ recentExpenses.length + recentSalaryPayments.length + recentAdvances.length }})</button>
                        </div>

                        <div class="space-y-3 max-h-[460px] overflow-y-auto text-xs">
                            <template v-if="(bucketFilter === 'all' || bucketFilter === 'cash') && cashPurchases.length">
                                <div class="text-[11px] font-semibold text-emerald-400">১. নগদে কেনা</div>
                                <div v-for="p in cashPurchases" :key="'cp-' + p.id" class="p-3 rounded-xl bg-slate-950 border border-slate-800 space-y-1">
                                    <div class="flex justify-between font-semibold text-white">
                                        <span class="truncate">{{ p.items?.map(i => `${i.product?.name} (${Number(i.purchase_quantity)} ${i.purchase_unit})`).join(', ') || p.supplier?.name }}</span>
                                        <span class="tabular-nums shrink-0 ml-2">{{ fmt(p.total_amount) }}</span>
                                    </div>
                                    <div class="flex justify-between text-[11px] text-slate-400">
                                        <span>{{ p.is_purchase_and_consume ? 'আজই শেষ' : 'স্টকে যুক্ত' }}</span>
                                        <button v-if="p.reversal_status !== 'voided'" type="button" @click="voidPurchase(p)" class="text-rose-400 hover:underline cursor-pointer">বাতিল</button>
                                        <span v-else class="text-rose-400">বাতিলকৃত</span>
                                    </div>
                                </div>
                            </template>

                            <template v-if="(bucketFilter === 'all' || bucketFilter === 'due') && duePurchases.length">
                                <div class="text-[11px] font-semibold text-rose-400">২. বাকিতে কেনা / বিল বাকি</div>
                                <div v-for="p in duePurchases" :key="'dp-' + p.id" class="p-3 rounded-xl bg-slate-950 border border-slate-800 space-y-1">
                                    <div class="flex justify-between font-semibold text-white">
                                        <span class="truncate">{{ p.supplier?.name }} — {{ p.items?.map(i => i.product?.name).join(', ') }}</span>
                                        <span class="tabular-nums shrink-0 ml-2">{{ fmt(p.total_amount) }}</span>
                                    </div>
                                    <div class="flex justify-between text-[11px] text-slate-400">
                                        <span>নগদ {{ fmt(p.paid_amount) }} • বাকি {{ fmt(Number(p.total_amount) - Number(p.paid_amount)) }}</span>
                                        <button v-if="p.reversal_status !== 'voided'" type="button" @click="voidPurchase(p)" class="text-rose-400 hover:underline cursor-pointer">বাতিল</button>
                                        <span v-else class="text-rose-400">বাতিলকৃত</span>
                                    </div>
                                </div>
                            </template>

                            <template v-if="(bucketFilter === 'all' || bucketFilter === 'old_due') && recentSupplierPayments.length">
                                <div class="text-[11px] font-semibold text-blue-400">৩. আগের পুরানো বিল শোধ</div>
                                <div v-for="sp in recentSupplierPayments" :key="'sp-' + sp.id" class="p-3 rounded-xl bg-slate-950 border border-slate-800 flex justify-between">
                                    <span class="text-white font-medium">{{ sp.supplier?.name }}</span>
                                    <span class="font-semibold text-white tabular-nums">{{ fmt(sp.amount) }}</span>
                                </div>
                            </template>

                            <template v-if="(bucketFilter === 'all' || bucketFilter === 'other') && (recentSalaryPayments.length || recentAdvances.length || recentExpenses.length)">
                                <div class="text-[11px] font-semibold text-slate-400">৪. অন্যান্য খরচ ও স্টাফ</div>
                                <div v-for="s in recentSalaryPayments" :key="'sal-' + s.id" class="p-3 rounded-xl bg-slate-950 border border-slate-800 flex justify-between">
                                    <span class="text-white">বেতন: {{ s.employee?.name }}</span>
                                    <span class="font-semibold text-white tabular-nums">{{ fmt(s.amount) }}</span>
                                </div>
                                <div v-for="a in recentAdvances" :key="'adv-' + a.id" class="p-3 rounded-xl bg-slate-950 border border-slate-800 flex justify-between">
                                    <span class="text-white">অগ্রিম: {{ a.employee?.name }}</span>
                                    <span class="font-semibold text-white tabular-nums">{{ fmt(a.amount) }}</span>
                                </div>
                                <div v-for="e in recentExpenses" :key="'exp-' + e.id" class="p-3 rounded-xl bg-slate-950 border border-slate-800 space-y-1">
                                    <div class="flex justify-between font-medium text-white">
                                        <span>{{ e.payee || e.notes || e.category }}</span>
                                        <span class="tabular-nums">{{ fmt(e.amount) }}</span>
                                    </div>
                                    <div class="flex justify-end text-[11px]">
                                        <button v-if="e.reversal_status !== 'voided'" type="button" @click="voidExpense(e)" class="text-rose-400 hover:underline cursor-pointer">বাতিল</button>
                                        <span v-else class="text-rose-400">বাতিলকৃত</span>
                                    </div>
                                </div>
                            </template>

                            <p v-if="!hasAnyEntry" class="py-10 text-center text-xs text-slate-400">এই তারিখে এখনো কোনো এন্ট্রি হয়নি।</p>
                        </div>
                    </div>

                    <!-- Footer Quick Links -->
                    <div class="px-4 py-3 border-t border-slate-800 bg-slate-950/40 rounded-b-2xl flex items-center justify-between text-xs">
                        <Link :href="`/calculator?date=${date}`" class="font-semibold text-amber-400 hover:underline flex items-center gap-1">
                            লাভ-লস হিসাব <ArrowRight class="w-3.5 h-3.5" />
                        </Link>
                        <Link :href="`/reports/daily-summary?date=${date}`" class="text-slate-300 hover:text-white flex items-center gap-1">
                            <FileText class="w-3.5 h-3.5" /> রিপোর্ট
                        </Link>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
