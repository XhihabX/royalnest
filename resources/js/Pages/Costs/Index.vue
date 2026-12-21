<script setup>
import { ref, computed, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import BulkVoiceEntryModal from '@/Components/Voice/BulkVoiceEntryModal.vue';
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
    Mic,
    Plus,
    Trash2,
    ChevronDown,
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
const showMoreOptions = ref(false);
const showBulkVoice = ref(false);
const bulkSaving = ref(false);
const queue = ref([]);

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
    if (activeTab.value === 'staff') form.transaction_type = mode;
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

const resetFormFields = () => {
    form.product_id = '';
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
};

const addCurrentToQueue = () => {
    const type = activeTab.value === 'staff' ? staffMode.value : activeTab.value;
    const total = type === 'purchase' ? purchaseTotal.value : (parseFloat(form.amount) || 0);
    if (total <= 0) return;
    if (type === 'purchase' && !form.product_id) return;
    if (type === 'supplier_payment' && !form.supplier_id) return;
    if ((type === 'salary_payment' || type === 'salary_advance') && !form.employee_id) return;

    queue.value.push({
        uid: Math.random().toString(36).slice(2, 9),
        transaction_type: type,
        name: selectedProduct.value?.name || selectedEmployee.value?.name || selectedSupplier.value?.name || form.payee || expenseCategories.find(c => c.value === form.expense_category)?.label || 'খরচ',
        product_id: form.product_id || '',
        supplier_id: form.supplier_id || '',
        employee_id: form.employee_id || '',
        expense_category: form.expense_category || 'other',
        quantity: parseFloat(form.quantity) || 1,
        unit: form.unit || 'kg',
        amount: total,
        paid_amount: type === 'purchase' ? (parseFloat(form.paid_amount) || 0) : total,
        payment_mode: type === 'purchase' ? paymentMode.value : 'cash',
        payment_account_id: form.payment_account_id || defaultCashAccountId.value,
        is_purchase_and_consume: form.is_purchase_and_consume,
        notes: form.notes || '',
    });
    resetFormFields();
};

const removeFromQueue = (idx) => queue.value.splice(idx, 1);

const appendVoiceToQueue = (rows) => {
    for (const r of rows) {
        queue.value.push({
            ...r,
            paid_amount: r.transaction_type === 'purchase' ? (r.payment_mode === 'due' ? 0 : Number(r.amount || 0)) : Number(r.amount || 0),
            payment_account_id: defaultCashAccountId.value,
        });
    }
};

const queueTotal = computed(() => queue.value.reduce((s, r) => s + Number(r.amount || 0), 0));

const toBulkPayload = (rows) => rows.map(r => {
    const amt = Number(r.amount || 0);
    const qty = parseFloat(r.quantity) || 1;
    const isDue = r.transaction_type === 'purchase' && r.payment_mode === 'due';
    const paid = r.transaction_type === 'purchase'
        ? (isDue ? 0 : (r.payment_mode === 'partial' ? Number(r.paid_amount || 0) : amt))
        : amt;
    return {
        transaction_type: r.transaction_type,
        name: r.name,
        payee: r.name,
        product_id: r.product_id || null,
        supplier_id: r.supplier_id || null,
        employee_id: r.employee_id || null,
        expense_category: r.expense_category || 'other',
        quantity: qty,
        unit: r.unit || 'kg',
        unit_price: r.transaction_type === 'purchase' ? Number((amt / qty).toFixed(4)) : amt,
        amount: amt,
        paid_amount: paid,
        payment_account_id: paid > 0 ? (r.payment_account_id || defaultCashAccountId.value) : null,
        is_purchase_and_consume: Boolean(r.is_purchase_and_consume),
        notes: r.notes || '',
    };
});

const submitBulkRows = (rows, clearQueue = true) => {
    if (!rows.length) return;
    bulkSaving.value = true;
    router.post('/daily-costs/bulk', {
        transaction_date: date.value,
        entries: toBulkPayload(rows),
    }, {
        preserveScroll: true,
        onSuccess: () => {
            if (clearQueue) queue.value = [];
            showBulkVoice.value = false;
        },
        onFinish: () => {
            bulkSaving.value = false;
        },
    });
};

const changeDate = (newDate) => {
    date.value = newDate;
    router.get('/daily-costs', { date: newDate }, { preserveState: false });
};

const submitSingle = () => {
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
        onSuccess: () => resetFormFields(),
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
        router.post(`/expenses/${e.id}/void`, { reason: reason.trim() }, { preserveScroll: true });
    }
};

const voidSupplierPayment = (sp) => {
    const reason = window.prompt('কেন বাতিল করছেন? কারণ লিখুন:', 'ভুল এন্ট্রি');
    if (reason && reason.trim()) {
        router.post(`/supplier-payments/${sp.id}/void`, { reason: reason.trim() }, { preserveScroll: true });
    }
};

const voidSalaryPayment = (s) => {
    const reason = window.prompt('কেন বাতিল করছেন? কারণ লিখুন:', 'ভুল এন্ট্রি');
    if (reason && reason.trim()) {
        router.post(`/salary-payments/${s.id}/void`, { reason: reason.trim() }, { preserveScroll: true });
    }
};

const voidAdvance = (a) => {
    const reason = window.prompt('কেন বাতিল করছেন? কারণ লিখুন:', 'ভুল এন্ট্রি');
    if (reason && reason.trim()) {
        router.post(`/employee-advances/${a.id}/void`, { reason: reason.trim() }, { preserveScroll: true });
    }
};

const typeLabel = (t) => ({
    purchase: 'বাজার',
    expense: 'খরচ',
    salary_payment: 'বেতন',
    salary_advance: 'অগ্রিম',
    supplier_payment: 'বিল শোধ',
}[t] || 'এন্ট্রি');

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
    <AppLayout title="দৈনিক বাজার, খরচ ও পেমেন্ট এন্ট্রি">
        <Head title="দৈনিক বাজার, খরচ ও পেমেন্ট এন্ট্রি — Royal Nest" />

        <div class="space-y-5">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h1 class="text-xl sm:text-2xl font-bold text-white tracking-tight">দৈনিক বাজার, খরচ ও পেমেন্ট এন্ট্রি</h1>
                    <p class="text-xs sm:text-sm text-slate-400 mt-0.5">প্রতিদিনের সব টাকা-পয়সার মূল এন্ট্রি: বাজার/মাল কেনা, দোকান খরচ, মহাজনের বিল ও স্টাফ বেতন/অগ্রিম — সব এক জায়গায় দিন</p>
                </div>

                <div class="flex items-center gap-2 self-start sm:self-auto">
                    <button
                        type="button"
                        @click="showBulkVoice = true"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs font-semibold transition cursor-pointer"
                    >
                        <Mic class="w-3.5 h-3.5" />
                        <span>বাল্ক ভয়েস</span>
                    </button>

                    <label class="flex items-center gap-2 px-3 py-2 rounded-xl border border-slate-800 bg-slate-900 text-xs cursor-pointer">
                        <Calendar class="w-4 h-4 text-slate-400" />
                        <input type="date" :value="date" @change="changeDate($event.target.value)" class="bg-transparent text-white font-medium focus:outline-none cursor-pointer" />
                    </label>
                </div>
            </div>

            <!-- Quiet Shortcuts -->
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

            <!-- Bulk Queue Banner (when items queued manually or from voice) -->
            <div v-if="queue.length" class="bg-slate-900 border border-amber-500/40 rounded-2xl p-4 sm:p-5 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2 pb-2.5 border-b border-slate-800">
                    <div>
                        <h2 class="text-sm font-bold text-white">একসাথে সেভের তালিকা ({{ $bn(queue.length) }}টি)</h2>
                        <p class="text-[11px] text-slate-400">সব ঠিক থাকলে “সব সেভ করুন” চাপুন</p>
                    </div>
                    <button
                        type="button"
                        @click="submitBulkRows(queue, true)"
                        :disabled="bulkSaving"
                        class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold inline-flex items-center gap-1.5 cursor-pointer disabled:opacity-50"
                    >
                        <CheckCircle2 class="w-4 h-4" />
                        <span>{{ bulkSaving ? 'সেভ হচ্ছে...' : `সব সেভ করুন (${$bn(queue.length)}টি) — ${fmt(queueTotal)}` }}</span>
                    </button>
                </div>
                <div class="divide-y divide-slate-800/70 max-h-56 overflow-y-auto text-xs">
                    <div v-for="(item, idx) in queue" :key="item.uid" class="py-2 flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2 min-w-0">
                            <span class="px-2 py-0.5 rounded-md bg-slate-800 text-slate-300 text-[10px] font-semibold shrink-0">{{ typeLabel(item.transaction_type) }}</span>
                            <span class="text-white font-medium truncate">
                                {{ item.name }}<span v-if="item.transaction_type === 'purchase'" class="text-slate-400"> ({{ $bnNum(item.quantity) }} {{ item.unit }})</span>
                            </span>
                            <button
                                v-if="item.transaction_type === 'purchase'"
                                type="button"
                                @click="item.payment_mode = item.payment_mode === 'due' ? 'cash' : 'due'"
                                :class="['px-1.5 py-0.5 rounded text-[10px] font-semibold cursor-pointer shrink-0', item.payment_mode === 'due' ? 'bg-rose-950 text-rose-300 border border-rose-800' : 'bg-emerald-950 text-emerald-300 border border-emerald-800']"
                            >
                                {{ item.payment_mode === 'due' ? 'বাকি' : 'নগদ' }}
                            </button>
                            <select
                                v-if="item.transaction_type === 'purchase' && item.payment_mode === 'due'"
                                v-model="item.supplier_id"
                                class="max-w-[135px] bg-slate-950 border border-rose-800/70 rounded px-1.5 py-0.5 text-[10px] text-white shrink-0"
                            >
                                <option value="">মহাজন...</option>
                                <option v-for="s in suppliers" :key="s.id" :value="s.id">{{ s.name }}</option>
                            </select>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <span class="font-semibold text-white tabular-nums">{{ fmt(item.amount) }}</span>
                            <button type="button" @click="removeFromQueue(idx)" class="text-slate-400 hover:text-rose-400 p-1 cursor-pointer">
                                <Trash2 class="w-3.5 h-3.5" />
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Main 2-Column Workspace -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
                <!-- Left: Effortless Minimal Form (7 cols) -->
                <div class="lg:col-span-7 bg-slate-900 border border-slate-800 rounded-2xl p-5 sm:p-6 space-y-5">
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                        <button type="button" @click="switchTab('purchase')" :class="['px-3 py-2.5 rounded-xl border text-xs font-semibold flex items-center justify-center gap-1.5 transition cursor-pointer', activeTab === 'purchase' ? 'bg-amber-500 text-slate-950 border-amber-500' : 'bg-slate-950 border-slate-800 text-slate-300']">
                            <Truck class="w-3.5 h-3.5 shrink-0" /> <span>মাল/বাজার</span>
                        </button>
                        <button type="button" @click="switchTab('expense')" :class="['px-3 py-2.5 rounded-xl border text-xs font-semibold flex items-center justify-center gap-1.5 transition cursor-pointer', activeTab === 'expense' ? 'bg-amber-500 text-slate-950 border-amber-500' : 'bg-slate-950 border-slate-800 text-slate-300']">
                            <Receipt class="w-3.5 h-3.5 shrink-0" /> <span>সাধারণ খরচ</span>
                        </button>
                        <button type="button" @click="switchTab('supplier_payment')" :class="['px-3 py-2.5 rounded-xl border text-xs font-semibold flex items-center justify-center gap-1.5 transition cursor-pointer', activeTab === 'supplier_payment' ? 'bg-amber-500 text-slate-950 border-amber-500' : 'bg-slate-950 border-slate-800 text-slate-300']">
                            <Store class="w-3.5 h-3.5 shrink-0" /> <span>বিল শোধ</span>
                        </button>
                        <button type="button" @click="switchTab('staff')" :class="['px-3 py-2.5 rounded-xl border text-xs font-semibold flex items-center justify-center gap-1.5 transition cursor-pointer', activeTab === 'staff' ? 'bg-amber-500 text-slate-950 border-amber-500' : 'bg-slate-950 border-slate-800 text-slate-300']">
                            <Users class="w-3.5 h-3.5 shrink-0" /> <span>স্টাফ</span>
                        </button>
                    </div>

                    <form @submit.prevent="submitSingle" class="space-y-4 text-sm">
                        <!-- TAB 1: PURCHASE (Only 3 core fields up front!) -->
                        <template v-if="activeTab === 'purchase'">
                            <div>
                                <div class="flex items-center justify-between mb-1.5">
                                    <label class="text-xs font-medium text-slate-300">পণ্য</label>
                                    <Link href="/products" class="text-[11px] text-amber-400 hover:underline">+ নতুন পণ্য</Link>
                                </div>
                                <select v-model="form.product_id" @change="onProductChange" required class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-sm text-white focus:outline-none focus:border-amber-500">
                                    <option value="" disabled>পণ্য নির্বাচন করুন...</option>
                                    <option v-for="p in products" :key="p.id" :value="p.id">
                                        {{ p.name }} ({{ $bnNum(p.current_stock || 0) }} {{ p.base_unit }} • {{ $tk(p.cost_price || 0) }})
                                    </option>
                                </select>
                            </div>

                            <div class="grid grid-cols-3 gap-2.5">
                                <div>
                                    <label class="block text-xs font-medium text-slate-300 mb-1.5">পরিমাণ</label>
                                    <input type="number" step="any" min="0.001" v-model="form.quantity" required class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2.5 text-white tabular-nums focus:outline-none focus:border-amber-500" />
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-slate-300 mb-1.5">একক</label>
                                    <input type="text" v-model="form.unit" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2.5 text-white focus:outline-none focus:border-amber-500" />
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-slate-300 mb-1.5">দর (৳)</label>
                                    <input type="number" step="any" min="0" v-model="form.unit_price" required placeholder="0" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2.5 text-white tabular-nums focus:outline-none focus:border-amber-500" />
                                </div>
                            </div>

                            <div class="flex items-center justify-between gap-3">
                                <div class="grid grid-cols-3 gap-1.5 flex-1">
                                    <button type="button" @click="setPaymentMode('cash')" :class="['py-2 rounded-xl border text-xs font-semibold cursor-pointer', paymentMode === 'cash' ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-slate-950 border-slate-800 text-slate-300']">নগদ</button>
                                    <button type="button" @click="setPaymentMode('due')" :class="['py-2 rounded-xl border text-xs font-semibold cursor-pointer', paymentMode === 'due' ? 'bg-rose-600 text-white border-rose-600' : 'bg-slate-950 border-slate-800 text-slate-300']">বাকি</button>
                                    <button type="button" @click="setPaymentMode('partial')" :class="['py-2 rounded-xl border text-xs font-semibold cursor-pointer', paymentMode === 'partial' ? 'bg-amber-600 text-white border-amber-600' : 'bg-slate-950 border-slate-800 text-slate-300']">আংশিক</button>
                                </div>
                                <div class="text-right shrink-0 pl-2">
                                    <div class="text-[10px] text-slate-400">মোট</div>
                                    <div class="text-base font-bold text-white tabular-nums">{{ fmt(purchaseTotal) }}</div>
                                </div>
                            </div>

                            <!-- Auto-shown only when Due or Partial -->
                            <div v-if="paymentMode !== 'cash'" class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                                <div>
                                    <label class="block text-xs text-slate-300 mb-1">মহাজন</label>
                                    <select v-model="form.supplier_id" required class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-sm text-white">
                                        <option value="" disabled>মহাজন বাছুন...</option>
                                        <option v-for="s in suppliers" :key="s.id" :value="s.id">{{ s.name }}</option>
                                    </select>
                                </div>
                                <div v-if="paymentMode === 'partial'">
                                    <label class="block text-xs text-slate-300 mb-1">আজ নগদ দিয়েছেন (৳)</label>
                                    <input type="number" step="any" min="0" v-model="form.paid_amount" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white tabular-nums" />
                                </div>
                            </div>
                        </template>

                        <!-- TAB 2: EXPENSE -->
                        <template v-else-if="activeTab === 'expense'">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-medium text-slate-300 mb-1.5">খরচের ধরন</label>
                                    <select v-model="form.expense_category" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2.5 text-sm text-white">
                                        <option v-for="c in expenseCategories" :key="c.value" :value="c.value">{{ c.label }}</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-slate-300 mb-1.5">টাকা (৳)</label>
                                    <input type="number" step="any" min="1" v-model="form.amount" required placeholder="0" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2.5 text-white tabular-nums" />
                                </div>
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-300 mb-1.5">বিবরণ / কাকে দিলেন</label>
                                <input type="text" v-model="form.payee" placeholder="যেমন: রিকশা ভাড়া বা বিদ্যুৎ বিল" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2.5 text-white" />
                            </div>
                        </template>

                        <!-- TAB 3: OLD DUE PAYMENT -->
                        <template v-else-if="activeTab === 'supplier_payment'">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-medium text-slate-300 mb-1.5">মহাজন</label>
                                    <select v-model="form.supplier_id" required class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2.5 text-sm text-white">
                                        <option value="" disabled>মহাজন বাছুন...</option>
                                        <option v-for="s in suppliers" :key="s.id" :value="s.id">{{ s.name }} (বাকি {{ $tk(s.current_balance || 0) }})</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-slate-300 mb-1.5">কত টাকা দিলেন (৳)</label>
                                    <input type="number" step="any" min="1" v-model="form.amount" required placeholder="0" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2.5 text-white tabular-nums" />
                                </div>
                            </div>
                            <p v-if="selectedSupplier" class="text-xs text-slate-400">মোট বাকি: <strong class="text-rose-400">{{ fmt(selectedSupplier.current_balance) }}</strong></p>
                        </template>

                        <!-- TAB 4: STAFF -->
                        <template v-else-if="activeTab === 'staff'">
                            <div class="grid grid-cols-2 gap-2">
                                <button type="button" @click="staffMode = 'salary_payment'" :class="['py-2 rounded-xl border text-xs font-semibold cursor-pointer', staffMode === 'salary_payment' ? 'bg-slate-800 text-white border-amber-500/60' : 'bg-slate-950 border-slate-800 text-slate-400']">হাজিরা / বেতন</button>
                                <button type="button" @click="staffMode = 'salary_advance'" :class="['py-2 rounded-xl border text-xs font-semibold cursor-pointer', staffMode === 'salary_advance' ? 'bg-slate-800 text-white border-amber-500/60' : 'bg-slate-950 border-slate-800 text-slate-400']">অগ্রিম</button>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-medium text-slate-300 mb-1.5">স্টাফ</label>
                                    <select v-model="form.employee_id" required class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2.5 text-sm text-white">
                                        <option value="" disabled>স্টাফ বাছুন...</option>
                                        <option v-for="emp in employees" :key="emp.id" :value="emp.id">{{ emp.name }} (পাবে {{ $tk(emp.unpaid_payable || 0) }})</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-slate-300 mb-1.5">টাকা (৳)</label>
                                    <input type="number" step="any" min="1" v-model="form.amount" required placeholder="0" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2.5 text-white tabular-nums" />
                                </div>
                            </div>
                            <p v-if="selectedEmployee" class="text-xs text-slate-400">এখন পাবে: <strong class="text-emerald-400">{{ fmt(selectedEmployee.unpaid_payable) }}</strong></p>
                        </template>

                        <!-- Collapsible Optional Fields (Keeps form effortless!) -->
                        <div>
                            <button type="button" @click="showMoreOptions = !showMoreOptions" class="text-xs text-slate-400 hover:text-white inline-flex items-center gap-1 cursor-pointer">
                                <span>+ আরও অপশন (অ্যাকাউন্ট, নোট, আজই শেষ)</span>
                                <ChevronDown class="w-3.5 h-3.5 transition-transform" :class="showMoreOptions ? 'rotate-180' : ''" />
                            </button>
                            <div v-if="showMoreOptions" class="mt-3 p-3.5 rounded-xl bg-slate-950 border border-slate-800 space-y-3 text-xs">
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-slate-400 mb-1">অ্যাকাউন্ট (ডিফল্ট ক্যাশ)</label>
                                        <select v-model="form.payment_account_id" class="w-full bg-slate-900 border border-slate-800 rounded-lg px-2.5 py-2 text-white">
                                            <option v-for="acc in accounts" :key="acc.id" :value="acc.id">{{ acc.name }}</option>
                                        </select>
                                    </div>
                                    <div v-if="activeTab === 'purchase' && paymentMode === 'cash'">
                                        <label class="block text-slate-400 mb-1">মহাজন (ঐচ্ছিক)</label>
                                        <select v-model="form.supplier_id" class="w-full bg-slate-900 border border-slate-800 rounded-lg px-2.5 py-2 text-white">
                                            <option value="">খুচরা বাজার</option>
                                            <option v-for="s in suppliers" :key="s.id" :value="s.id">{{ s.name }}</option>
                                        </select>
                                    </div>
                                </div>
                                <input type="text" v-model="form.notes" placeholder="নোট (ঐচ্ছিক)..." class="w-full bg-slate-900 border border-slate-800 rounded-lg px-2.5 py-2 text-white" />
                                <div class="flex flex-wrap gap-4">
                                    <label v-if="activeTab === 'purchase'" class="inline-flex items-center gap-2 text-slate-200 cursor-pointer">
                                        <input type="checkbox" v-model="form.is_purchase_and_consume" class="rounded text-amber-500" />
                                        <span>আজই শেষ হয়ে যাবে</span>
                                    </label>
                                    <label class="inline-flex items-center gap-2 text-slate-300 cursor-pointer">
                                        <input type="checkbox" v-model="form.save_as_template" class="rounded text-amber-500" />
                                        <span>শর্টকাট সেভ করুন</span>
                                    </label>
                                </div>
                            </div>
                        </div>

                        <!-- 2 Clean Action Buttons: Add to Queue OR Save Now -->
                        <div class="grid grid-cols-2 gap-2.5 pt-1">
                            <button
                                type="button"
                                @click="addCurrentToQueue"
                                class="py-3 rounded-xl border border-slate-800 bg-slate-950 hover:bg-slate-800 text-white font-semibold text-xs sm:text-sm inline-flex items-center justify-center gap-1.5 transition cursor-pointer"
                            >
                                <Plus class="w-4 h-4" />
                                <span>লিস্টে যোগ</span>
                            </button>
                            <button
                                type="submit"
                                :disabled="form.processing"
                                class="py-3 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 font-semibold text-xs sm:text-sm inline-flex items-center justify-center gap-1.5 transition cursor-pointer disabled:opacity-50"
                            >
                                <CheckCircle2 class="w-4 h-4" />
                                <span>{{ form.processing ? 'সেভ হচ্ছে...' : 'সেভ করুন' }}</span>
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Right: Today's Two-View List (5 cols) -->
                <div class="lg:col-span-5 bg-slate-900 border border-slate-800 rounded-2xl flex flex-col">
                    <div class="p-4 border-b border-slate-800 grid grid-cols-2 gap-1.5 bg-slate-950/40 rounded-t-2xl">
                        <button type="button" @click="listTab = 'cash_list'" :class="['py-2 px-2.5 rounded-lg text-xs font-semibold transition cursor-pointer', listTab === 'cash_list' ? 'bg-slate-900 text-white border border-slate-800' : 'text-slate-400']">সেল বের করার লিস্ট</button>
                        <button type="button" @click="listTab = 'four_buckets'" :class="['py-2 px-2.5 rounded-lg text-xs font-semibold transition cursor-pointer', listTab === 'four_buckets' ? 'bg-slate-900 text-white border border-slate-800' : 'text-slate-400']">সব এন্ট্রি (৪ ভাগ)</button>
                    </div>

                    <div v-if="listTab === 'cash_list'" class="p-4 space-y-3">
                        <div class="flex items-center justify-between text-xs pb-2 border-b border-slate-800">
                            <span class="text-slate-400">আজ ক্যাশ থেকে মোট গেছে</span>
                            <span class="text-base font-bold text-white tabular-nums">{{ fmt(cashOutflows.total) }}</span>
                        </div>
                        <div v-if="cashOutflows.items?.length" class="divide-y divide-slate-800/70 max-h-[420px] overflow-y-auto">
                            <div v-for="item in cashOutflows.items" :key="item.id" class="py-2.5 flex items-center justify-between gap-3 text-xs">
                                <span class="text-slate-200 truncate">{{ item.label }}</span>
                                <span class="font-semibold text-white tabular-nums shrink-0">{{ fmt(item.amount) }}</span>
                            </div>
                        </div>
                        <p v-else class="py-10 text-center text-xs text-slate-400">আজ এখনো ক্যাশ থেকে কোনো টাকা বের হয়নি।</p>
                    </div>

                    <div v-else class="p-4 space-y-3">
                        <div class="flex flex-wrap gap-1.5 text-[11px]">
                            <button type="button" @click="bucketFilter = 'all'" :class="['px-2.5 py-1 rounded-full border cursor-pointer', bucketFilter === 'all' ? 'bg-slate-800 text-white border-slate-700 font-semibold' : 'border-slate-800 text-slate-400']">সব</button>
                            <button type="button" @click="bucketFilter = 'cash'" :class="['px-2.5 py-1 rounded-full border cursor-pointer', bucketFilter === 'cash' ? 'bg-emerald-950 text-emerald-300 border-emerald-800 font-semibold' : 'border-slate-800 text-slate-400']">নগদ ({{ $bn(cashPurchases.length) }})</button>
                            <button type="button" @click="bucketFilter = 'due'" :class="['px-2.5 py-1 rounded-full border cursor-pointer', bucketFilter === 'due' ? 'bg-rose-950 text-rose-300 border-rose-800 font-semibold' : 'border-slate-800 text-slate-400']">বাকি ({{ $bn(duePurchases.length) }})</button>
                            <button type="button" @click="bucketFilter = 'old_due'" :class="['px-2.5 py-1 rounded-full border cursor-pointer', bucketFilter === 'old_due' ? 'bg-blue-950 text-blue-300 border-blue-800 font-semibold' : 'border-slate-800 text-slate-400']">বিল শোধ ({{ $bn(recentSupplierPayments.length) }})</button>
                            <button type="button" @click="bucketFilter = 'other'" :class="['px-2.5 py-1 rounded-full border cursor-pointer', bucketFilter === 'other' ? 'bg-slate-800 text-white border-slate-700 font-semibold' : 'border-slate-800 text-slate-400']">খরচ ও স্টাফ ({{ $bn(recentExpenses.length + recentSalaryPayments.length + recentAdvances.length) }})</button>
                        </div>

                        <div class="space-y-2.5 max-h-[420px] overflow-y-auto text-xs">
                            <template v-if="(bucketFilter === 'all' || bucketFilter === 'cash') && cashPurchases.length">
                                <div class="text-[11px] font-semibold text-emerald-400">১. নগদে কেনা</div>
                                <div v-for="p in cashPurchases" :key="'cp-' + p.id" class="p-2.5 rounded-xl bg-slate-950 border border-slate-800 flex justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="font-medium text-white truncate">{{ p.items?.map(i => `${i.product?.name} (${$bnNum(i.purchase_quantity)} ${i.purchase_unit})`).join(', ') || p.supplier?.name }}</div>
                                        <button v-if="p.reversal_status !== 'voided'" type="button" @click="voidPurchase(p)" class="text-[10px] text-rose-400 hover:underline cursor-pointer">বাতিল</button>
                                        <span v-else class="text-[10px] text-rose-400">বাতিলকৃত</span>
                                    </div>
                                    <span class="font-semibold text-white tabular-nums shrink-0">{{ fmt(p.total_amount) }}</span>
                                </div>
                            </template>

                            <template v-if="(bucketFilter === 'all' || bucketFilter === 'due') && duePurchases.length">
                                <div class="text-[11px] font-semibold text-rose-400">২. বাকিতে কেনা</div>
                                <div v-for="p in duePurchases" :key="'dp-' + p.id" class="p-2.5 rounded-xl bg-slate-950 border border-slate-800 flex justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="font-medium text-white truncate">{{ p.supplier?.name }} — {{ p.items?.map(i => i.product?.name).join(', ') }}</div>
                                        <div class="flex items-center gap-2 text-[10px]">
                                            <span class="text-slate-400">বাকি {{ fmt(Number(p.total_amount) - Number(p.paid_amount)) }}</span>
                                            <button v-if="p.reversal_status !== 'voided'" type="button" @click="voidPurchase(p)" class="text-rose-400 hover:underline cursor-pointer">বাতিল</button>
                                            <span v-else class="text-rose-400">বাতিলকৃত</span>
                                        </div>
                                    </div>
                                    <span class="font-semibold text-white tabular-nums shrink-0">{{ fmt(p.total_amount) }}</span>
                                </div>
                            </template>

                            <template v-if="(bucketFilter === 'all' || bucketFilter === 'old_due') && recentSupplierPayments.length">
                                <div class="text-[11px] font-semibold text-blue-400">৩. পুরানো বিল শোধ</div>
                                <div v-for="sp in recentSupplierPayments" :key="'sp-' + sp.id" class="p-2.5 rounded-xl bg-slate-950 border border-slate-800 flex justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="text-white truncate">{{ sp.supplier?.name }}</div>
                                        <button v-if="sp.reversal_status !== 'voided'" type="button" @click="voidSupplierPayment(sp)" class="text-[10px] text-rose-400 hover:underline cursor-pointer">বাতিল</button>
                                        <span v-else class="text-[10px] text-rose-400">বাতিলকৃত</span>
                                    </div>
                                    <span class="font-semibold text-white tabular-nums shrink-0">{{ fmt(sp.amount) }}</span>
                                </div>
                            </template>

                            <template v-if="(bucketFilter === 'all' || bucketFilter === 'other') && (recentSalaryPayments.length || recentAdvances.length || recentExpenses.length)">
                                <div class="text-[11px] font-semibold text-slate-400">৪. খরচ ও স্টাফ</div>
                                <div v-for="s in recentSalaryPayments" :key="'sal-' + s.id" class="p-2.5 rounded-xl bg-slate-950 border border-slate-800 flex justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="text-white truncate">বেতন: {{ s.employee?.name }}</div>
                                        <button v-if="s.reversal_status !== 'voided'" type="button" @click="voidSalaryPayment(s)" class="text-[10px] text-rose-400 hover:underline cursor-pointer">বাতিল</button>
                                        <span v-else class="text-[10px] text-rose-400">বাতিলকৃত</span>
                                    </div>
                                    <span class="font-semibold text-white tabular-nums shrink-0">{{ fmt(s.amount) }}</span>
                                </div>
                                <div v-for="a in recentAdvances" :key="'adv-' + a.id" class="p-2.5 rounded-xl bg-slate-950 border border-slate-800 flex justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="text-white truncate">অগ্রিম: {{ a.employee?.name }}</div>
                                        <button v-if="a.reversal_status !== 'voided'" type="button" @click="voidAdvance(a)" class="text-[10px] text-rose-400 hover:underline cursor-pointer">বাতিল</button>
                                        <span v-else class="text-[10px] text-rose-400">বাতিলকৃত</span>
                                    </div>
                                    <span class="font-semibold text-white tabular-nums shrink-0">{{ fmt(a.amount) }}</span>
                                </div>
                                <div v-for="e in recentExpenses" :key="'exp-' + e.id" class="p-2.5 rounded-xl bg-slate-950 border border-slate-800 flex justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="text-white truncate">{{ e.payee || e.notes || e.category }}</div>
                                        <button v-if="e.reversal_status !== 'voided'" type="button" @click="voidExpense(e)" class="text-[10px] text-rose-400 hover:underline cursor-pointer">বাতিল</button>
                                        <span v-else class="text-[10px] text-rose-400">বাতিলকৃত</span>
                                    </div>
                                    <span class="font-semibold text-white tabular-nums shrink-0">{{ fmt(e.amount) }}</span>
                                </div>
                            </template>

                            <p v-if="!hasAnyEntry" class="py-10 text-center text-xs text-slate-400">এই তারিখে এখনো কোনো এন্ট্রি হয়নি।</p>
                        </div>
                    </div>

                    <div class="px-4 py-3 border-t border-slate-800 bg-slate-950/40 rounded-b-2xl flex items-center justify-between text-xs">
                        <Link :href="`/calculator?date=${date}`" class="font-semibold text-amber-400 hover:underline flex items-center gap-1">
                            লাভ-লসে নিন <ArrowRight class="w-3.5 h-3.5" />
                        </Link>
                        <Link :href="`/reports/daily-summary?date=${date}`" class="text-slate-300 hover:text-white flex items-center gap-1">
                            <FileText class="w-3.5 h-3.5" /> রিপোর্ট
                        </Link>
                    </div>
                </div>
            </div>
        </div>

        <!-- Bulk Voice Entry Modal -->
        <BulkVoiceEntryModal
            v-model="showBulkVoice"
            :products="products"
            :employees="employees"
            :suppliers="suppliers"
            :saving="bulkSaving"
            @add-to-queue="appendVoiceToQueue"
            @save-now="(rows) => submitBulkRows(rows, false)"
        />
    </AppLayout>
</template>
