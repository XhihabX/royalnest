<script setup>
import { ref, computed } from 'vue';
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import {
    BookOpen,
    Plus,
    Search,
    Phone,
    Store,
    ArrowDownLeft,
    ArrowUpRight,
    X,
    CheckCircle2,
    AlertCircle,
    Calendar,
    Pencil,
    Trash2,
    Eye,
} from 'lucide-vue-next';

const props = defineProps({
    parties: { type: Array, default: () => [] },
    accounts: { type: Array, default: () => [] },
    todayTransactions: { type: Array, default: () => [] },
    summary: { type: Object, default: () => ({}) },
    selectedDate: String,
    filters: { type: Object, default: () => ({}) },
});

const date = ref(props.selectedDate || new Date().toISOString().split('T')[0]);
const search = ref(props.filters?.search || '');
const filter = ref(props.filters?.filter || 'all');

const defaultCashId = computed(() => {
    const cash = (props.accounts || []).find(a => a.type === 'cash');
    return cash ? cash.id : (props.accounts?.[0]?.id || '');
});

const applyFilters = () => {
    router.get('/credit-parties', {
        date: date.value,
        search: search.value || undefined,
        filter: filter.value !== 'all' ? filter.value : undefined,
    }, { preserveState: true, replace: true });
};

// === Add / Edit Party Modal ===
const showPartyModal = ref(false);
const editingParty = ref(null);
const partyForm = useForm({
    name: '',
    shop_name: '',
    phone: '',
    address: '',
    party_type: 'shopkeeper',
    opening_balance: '',
    notes: '',
});

const openAddParty = () => {
    editingParty.value = null;
    partyForm.reset();
    partyForm.clearErrors();
    partyForm.party_type = 'shopkeeper';
    showPartyModal.value = true;
};

const openEditParty = (p) => {
    editingParty.value = p;
    partyForm.clearErrors();
    partyForm.name = p.name || '';
    partyForm.shop_name = p.shop_name || '';
    partyForm.phone = p.phone || '';
    partyForm.address = p.address || '';
    partyForm.party_type = p.party_type || 'shopkeeper';
    partyForm.opening_balance = p.opening_balance || 0;
    partyForm.notes = p.notes || '';
    showPartyModal.value = true;
};

const submitParty = () => {
    if (editingParty.value) {
        partyForm.put(`/credit-parties/${editingParty.value.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                showPartyModal.value = false;
                editingParty.value = null;
            },
        });
    } else {
        partyForm.post('/credit-parties', {
            preserveScroll: true,
            onSuccess: () => {
                showPartyModal.value = false;
                partyForm.reset();
            },
        });
    }
};

// === Due Bill Modal (+ বাকি লিখুন) ===
const showDueModal = ref(false);
const activeParty = ref(null);
const dueForm = useForm({
    amount: '',
    transaction_date: date.value,
    notes: '',
});

const openDueModal = (party) => {
    activeParty.value = party;
    dueForm.reset();
    dueForm.clearErrors();
    dueForm.transaction_date = date.value;
    showDueModal.value = true;
};

const submitDue = () => {
    if (!activeParty.value) return;
    dueForm.post(`/credit-parties/${activeParty.value.id}/due`, {
        preserveScroll: true,
        onSuccess: () => {
            showDueModal.value = false;
            dueForm.reset();
        },
    });
};

// === Collection Modal (✓ টাকা আদায়) ===
const showCollectModal = ref(false);
const collectForm = useForm({
    amount: '',
    transaction_date: date.value,
    financial_account_id: defaultCashId.value,
    notes: '',
});

const openCollectModal = (party) => {
    activeParty.value = party;
    collectForm.reset();
    collectForm.clearErrors();
    collectForm.transaction_date = date.value;
    collectForm.financial_account_id = defaultCashId.value;
    if (Number(party.current_balance || 0) > 0) {
        collectForm.amount = Number(party.current_balance);
    }
    showCollectModal.value = true;
};

const submitCollect = () => {
    if (!activeParty.value) return;
    collectForm.post(`/credit-parties/${activeParty.value.id}/collect`, {
        preserveScroll: true,
        onSuccess: () => {
            showCollectModal.value = false;
            collectForm.reset();
        },
    });
};

// === Statement / History Drawer ===
const showHistoryModal = ref(false);
const historyPartyId = ref(null);
const historyParty = computed(() => (props.parties || []).find(p => p.id === historyPartyId.value) || null);

const openHistory = (party) => {
    historyPartyId.value = party.id;
    showHistoryModal.value = true;
};

const voidTxn = (txn) => {
    const reason = window.prompt('কেন বাতিল করছেন? কারণ লিখুন:', 'ভুল এন্ট্রি');
    if (reason && reason.trim()) {
        router.post(`/credit-parties/transactions/${txn.id}/void`, { reason: reason.trim() }, { preserveScroll: true });
    }
};

const deleteParty = (p) => {
    const dueWarn = Number(p.current_balance || 0) > 0
        ? `\n(বর্তমান পাওনা বাকি: ৳${Number(p.current_balance).toLocaleString('bn-BD')})`
        : '';
    if (!confirm(`"${p.name}" কে ডিলিট করে রিসাইকেল বিনে পাঠাবেন?${dueWarn}\n(চাইলে পরে রিসাইকেল বিন থেকে আবার ফিরিয়ে আনা যাবে)`)) return;
    router.delete(`/credit-parties/${p.id}`, { preserveScroll: true });
};

const partyTypeLabel = (t) => ({
    shopkeeper: 'আশেপাশের দোকানদার',
    party: 'পার্টি / অফিস',
    regular: 'নিয়মিত কাস্টমার',
}[t] || 'পার্টি');
</script>

<template>
    <AppLayout title="বাকি খাতা">
        <Head title="বাকি খাতা (দোকানদার ও পার্টি) — Royal Nest" />

        <div class="space-y-5">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h1 class="text-xl sm:text-2xl font-bold text-white tracking-tight flex items-center gap-2">
                        <BookOpen class="w-5 h-5 text-amber-400" />
                        <span>বাকি খাতা (দোকানদার ও পার্টি)</span>
                    </h1>
                    <p class="text-xs sm:text-sm text-slate-400 mt-0.5">
                        আজ বাকি লিখলে অটো আজকের সেলে যোগ হবে; পরে টাকা শোধ করলে শুধু ক্যাশে জমা হবে।
                    </p>
                </div>

                <div class="flex items-center gap-2 self-start sm:self-auto">
                    <label class="flex items-center gap-2 px-3 py-2 rounded-xl border border-slate-800 bg-slate-900 text-xs cursor-pointer">
                        <Calendar class="w-4 h-4 text-slate-400" />
                        <input type="date" v-model="date" @change="applyFilters" class="bg-transparent text-white font-medium focus:outline-none cursor-pointer" />
                    </label>
                    <button
                        type="button"
                        @click="openAddParty"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs font-semibold transition cursor-pointer"
                    >
                        <Plus class="w-4 h-4" />
                        <span>নতুন পার্টি</span>
                    </button>
                </div>
            </div>

            <!-- 4 KPI Cards -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                <div class="bg-slate-900 border border-slate-800 rounded-2xl p-4">
                    <div class="text-xs text-slate-400">মোট পাওনা বাকি</div>
                    <div class="text-xl sm:text-2xl font-bold text-rose-400 tabular-nums mt-1">{{ $tk(summary.total_receivable || 0) }}</div>
                    <div class="text-[11px] text-slate-400 mt-0.5">{{ $bn(summary.parties_with_due || 0) }} জনের কাছে পাওনা</div>
                </div>
                <div class="bg-slate-900 border border-slate-800 rounded-2xl p-4">
                    <div class="text-xs text-slate-400">আজকের বাকি বিক্রি</div>
                    <div class="text-xl sm:text-2xl font-bold text-amber-400 tabular-nums mt-1">{{ $tk(summary.today_credit_sales || 0) }}</div>
                    <div class="text-[11px] text-slate-400 mt-0.5">আজকের সেলে অটো যোগ</div>
                </div>
                <div class="bg-slate-900 border border-slate-800 rounded-2xl p-4">
                    <div class="text-xs text-slate-400">আজকের বাকি আদায়</div>
                    <div class="text-xl sm:text-2xl font-bold text-emerald-400 tabular-nums mt-1">{{ $tk(summary.today_collections || 0) }}</div>
                    <div class="text-[11px] text-slate-400 mt-0.5">ক্যাশ/ব্যাংকে জমা হয়েছে</div>
                </div>
                <div class="bg-slate-900 border border-slate-800 rounded-2xl p-4">
                    <div class="text-xs text-slate-400">মোট তালিকাভুক্ত পার্টি</div>
                    <div class="text-xl sm:text-2xl font-bold text-white tabular-nums mt-1">{{ $bn(summary.total_parties || 0) }} জন</div>
                    <Link :href="`/calculator?date=${date}`" class="text-[11px] text-amber-400 hover:underline mt-0.5 inline-block">হিসাব পেজে দেখুন →</Link>
                </div>
            </div>

            <!-- Search & Filter Bar -->
            <div class="flex flex-col sm:flex-row gap-2.5">
                <div class="relative flex-1">
                    <Search class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
                    <input
                        v-model="search"
                        @input="applyFilters"
                        type="text"
                        placeholder="দোকানদার/পার্টির নাম, দোকান বা ফোন দিয়ে খুঁজুন..."
                        class="w-full bg-slate-900 border border-slate-800 rounded-xl pl-10 pr-3.5 py-2.5 text-sm text-white focus:outline-none focus:border-amber-500"
                    />
                </div>
                <div class="flex items-center gap-1.5">
                    <button
                        type="button"
                        @click="filter = 'all'; applyFilters()"
                        :class="['px-3.5 py-2 rounded-xl border text-xs font-semibold cursor-pointer', filter === 'all' ? 'bg-slate-800 text-white border-slate-700' : 'bg-slate-900 text-slate-400 border-slate-800']"
                    >
                        সব ({{ $bn(summary.total_parties || 0) }})
                    </button>
                    <button
                        type="button"
                        @click="filter = 'due_only'; applyFilters()"
                        :class="['px-3.5 py-2 rounded-xl border text-xs font-semibold cursor-pointer', filter === 'due_only' ? 'bg-rose-950 text-rose-300 border-rose-800' : 'bg-slate-900 text-slate-400 border-slate-800']"
                    >
                        শুধু বাকি আছে ({{ $bn(summary.parties_with_due || 0) }})
                    </button>
                </div>
            </div>

            <!-- Main 2-Column Layout: Parties List + Today's Activity -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
                <!-- Parties Cards (8 cols) -->
                <div class="lg:col-span-8 space-y-3">
                    <div v-if="parties.length" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div
                            v-for="p in parties"
                            :key="p.id"
                            class="bg-slate-900 border border-slate-800 rounded-2xl p-4 flex flex-col justify-between gap-3"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <button type="button" @click="openHistory(p)" class="text-left font-bold text-white hover:text-amber-400 transition truncate block max-w-full cursor-pointer">
                                        {{ p.name }}
                                    </button>
                                    <div class="text-xs text-slate-400 flex flex-wrap items-center gap-x-2 gap-y-0.5 mt-0.5">
                                        <span v-if="p.shop_name" class="inline-flex items-center gap-1"><Store class="w-3 h-3" /> {{ p.shop_name }}</span>
                                        <span v-if="p.phone" class="inline-flex items-center gap-1 font-mono"><Phone class="w-3 h-3" /> {{ p.phone }}</span>
                                    </div>
                                    <span class="inline-block mt-1.5 text-[10px] px-2 py-0.5 rounded-full bg-slate-800 text-slate-300">
                                        {{ partyTypeLabel(p.party_type) }}
                                    </span>
                                </div>
                                <div class="text-right shrink-0">
                                    <div class="text-[10px] text-slate-400">বর্তমান বাকি</div>
                                    <div
                                        class="text-lg font-bold tabular-nums"
                                        :class="Number(p.current_balance || 0) > 0 ? 'text-rose-400' : 'text-emerald-400'"
                                    >
                                        {{ $tk(p.current_balance || 0) }}
                                    </div>
                                </div>
                            </div>

                            <div class="grid grid-cols-2 gap-2 pt-2 border-t border-slate-800">
                                <button
                                    type="button"
                                    @click="openDueModal(p)"
                                    class="py-2 px-2.5 rounded-xl bg-rose-950 border border-rose-800 text-rose-300 hover:opacity-90 text-xs font-semibold inline-flex items-center justify-center gap-1 cursor-pointer"
                                >
                                    <ArrowUpRight class="w-3.5 h-3.5" />
                                    <span>বাকি লিখুন</span>
                                </button>
                                <button
                                    type="button"
                                    @click="openCollectModal(p)"
                                    class="py-2 px-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold inline-flex items-center justify-center gap-1 cursor-pointer"
                                >
                                    <ArrowDownLeft class="w-3.5 h-3.5" />
                                    <span>টাকা আদায়</span>
                                </button>
                            </div>

                            <div class="flex items-center justify-between text-[11px] text-slate-400">
                                <button type="button" @click="openHistory(p)" class="hover:text-white inline-flex items-center gap-1 cursor-pointer">
                                    <Eye class="w-3.5 h-3.5" /> খাতা দেখুন ({{ $bn(p.transactions?.length || 0) }})
                                </button>
                                <div class="flex items-center gap-2">
                                    <button type="button" @click="openEditParty(p)" class="hover:text-amber-400 p-1 cursor-pointer" title="এডিট">
                                        <Pencil class="w-3.5 h-3.5" />
                                    </button>
                                    <button
                                        v-if="Math.abs(Number(p.current_balance || 0)) < 0.01"
                                        type="button"
                                        @click="deleteParty(p)"
                                        class="hover:text-rose-400 p-1 cursor-pointer"
                                        title="বাদ দিন"
                                    >
                                        <Trash2 class="w-3.5 h-3.5" />
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div v-else class="bg-slate-900 border border-slate-800 rounded-2xl p-10 text-center space-y-3">
                        <BookOpen class="w-8 h-8 text-slate-500 mx-auto" />
                        <p class="text-sm text-slate-300 font-medium">এখনো কোনো দোকানদার বা পার্টি যোগ করা হয়নি।</p>
                        <button
                            type="button"
                            @click="openAddParty"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs font-semibold cursor-pointer"
                        >
                            <Plus class="w-4 h-4" /> প্রথম পার্টি যোগ করুন
                        </button>
                    </div>
                </div>

                <!-- Today's Credit Ledger Activity (4 cols) -->
                <div class="lg:col-span-4 bg-slate-900 border border-slate-800 rounded-2xl p-4 space-y-3">
                    <div class="flex items-center justify-between pb-2.5 border-b border-slate-800">
                        <h2 class="text-sm font-bold text-white">এই তারিখের বাকি ও আদায়</h2>
                        <span class="text-[11px] text-slate-400 font-mono">{{ date }}</span>
                    </div>

                    <div v-if="todayTransactions.length" class="divide-y divide-slate-800/70 max-h-[460px] overflow-y-auto text-xs">
                        <div v-for="t in todayTransactions" :key="t.id" class="py-2.5 flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="flex items-center gap-1.5">
                                    <span
                                        :class="[
                                            'px-1.5 py-0.5 rounded text-[10px] font-semibold',
                                            t.type === 'due_bill' ? 'bg-rose-950 text-rose-300' : 'bg-emerald-950 text-emerald-300'
                                        ]"
                                    >
                                        {{ t.type === 'due_bill' ? 'বাকি বিল' : 'আদায়' }}
                                    </span>
                                    <span class="font-medium text-white truncate">{{ t.party?.name }}</span>
                                </div>
                                <div class="text-[11px] text-slate-400 mt-0.5 truncate">
                                    {{ t.notes }}<span v-if="t.financial_account"> • {{ t.financial_account.name }}</span>
                                </div>
                                <button v-if="t.reversal_status !== 'voided'" type="button" @click="voidTxn(t)" class="text-[10px] text-rose-400 hover:underline mt-0.5 cursor-pointer">বাতিল</button>
                                <span v-else class="text-[10px] text-rose-400">বাতিলকৃত</span>
                            </div>
                            <span
                                class="font-semibold tabular-nums shrink-0"
                                :class="t.reversal_status === 'voided' ? 'line-through text-slate-500' : (t.type === 'due_bill' ? 'text-rose-400' : 'text-emerald-400')"
                            >
                                {{ t.type === 'due_bill' ? '+' : '-' }}{{ $tk(t.amount) }}
                            </span>
                        </div>
                    </div>
                    <p v-else class="py-10 text-center text-xs text-slate-400">এই তারিখে কোনো বাকি বিল বা আদায় হয়নি।</p>
                </div>
            </div>
        </div>

        <!-- Modal 1: Add / Edit Party -->
        <div v-if="showPartyModal" class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-slate-950/80 p-0 sm:p-4" @click.self="showPartyModal = false">
            <div class="w-full sm:max-w-md bg-slate-900 border border-slate-800 rounded-t-3xl sm:rounded-2xl p-5 space-y-4 animate-slide-up">
                <div class="flex items-center justify-between pb-2 border-b border-slate-800">
                    <h3 class="text-base font-bold text-white">{{ editingParty ? 'পার্টি এডিট করুন' : 'নতুন দোকানদার / পার্টি যোগ করুন' }}</h3>
                    <button type="button" @click="showPartyModal = false" class="p-1 text-slate-400 hover:text-white cursor-pointer"><X class="w-5 h-5" /></button>
                </div>

                <div v-if="Object.keys(partyForm.errors).length" class="p-2.5 rounded-xl bg-rose-950 border border-rose-800 text-rose-300 text-xs space-y-1">
                    <div v-for="(msg, k) in partyForm.errors" :key="k" class="flex items-center gap-1.5"><AlertCircle class="w-3.5 h-3.5 shrink-0" /> {{ msg }}</div>
                </div>

                <form @submit.prevent="submitParty" class="space-y-3 text-sm">
                    <div>
                        <label class="block text-xs font-medium text-slate-300 mb-1">নাম *</label>
                        <input v-model="partyForm.name" type="text" required placeholder="যেমন: রফিক ভাই" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white" />
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-slate-300 mb-1">দোকান / প্রতিষ্ঠানের নাম</label>
                            <input v-model="partyForm.shop_name" type="text" placeholder="যেমন: রফিক হার্ডওয়্যার" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-300 mb-1">ফোন নাম্বার</label>
                            <input v-model="partyForm.phone" type="text" placeholder="017XXXXXXXX" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white font-mono" />
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-slate-300 mb-1">ধরন</label>
                            <select v-model="partyForm.party_type" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white">
                                <option value="shopkeeper">আশেপাশের দোকানদার</option>
                                <option value="party">পার্টি / অফিস</option>
                                <option value="regular">নিয়মিত কাস্টমার</option>
                            </select>
                        </div>
                        <div v-if="!editingParty">
                            <label class="block text-xs font-medium text-slate-300 mb-1">আগের পাওনা বাকি (৳)</label>
                            <input v-model="partyForm.opening_balance" type="number" step="any" min="0" placeholder="0" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white tabular-nums" />
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-300 mb-1">নোট / ঠিকানা</label>
                        <input v-model="partyForm.notes" type="text" placeholder="ঐচ্ছিক..." class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white" />
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="showPartyModal = false" class="px-4 py-2 rounded-xl text-xs text-slate-400 cursor-pointer">বাদ দিন</button>
                        <button type="submit" :disabled="partyForm.processing" class="px-5 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs font-semibold cursor-pointer">
                            {{ editingParty ? 'আপডেট করুন' : 'সেভ করুন' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal 2: Record Due Bill (+ বাকি লিখুন) -->
        <div v-if="showDueModal && activeParty" class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-slate-950/80 p-0 sm:p-4" @click.self="showDueModal = false">
            <div class="w-full sm:max-w-md bg-slate-900 border border-slate-800 rounded-t-3xl sm:rounded-2xl p-5 space-y-4 animate-slide-up">
                <div class="flex items-center justify-between pb-2 border-b border-slate-800">
                    <div>
                        <h3 class="text-base font-bold text-white">বাকি বিল লিখুন</h3>
                        <p class="text-xs text-slate-400">{{ activeParty.name }} • বর্তমান বাকি: <strong class="text-rose-400">{{ $tk(activeParty.current_balance) }}</strong></p>
                    </div>
                    <button type="button" @click="showDueModal = false" class="p-1 text-slate-400 hover:text-white cursor-pointer"><X class="w-5 h-5" /></button>
                </div>

                <div v-if="Object.keys(dueForm.errors).length" class="p-2.5 rounded-xl bg-rose-950 border border-rose-800 text-rose-300 text-xs">
                    <div v-for="(msg, k) in dueForm.errors" :key="k">{{ msg }}</div>
                </div>

                <form @submit.prevent="submitDue" class="space-y-3 text-sm">
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-slate-300 mb-1">বাকি টাকা (৳) *</label>
                            <input v-model="dueForm.amount" type="number" step="any" min="1" required placeholder="0" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white font-bold tabular-nums" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-300 mb-1">তারিখ *</label>
                            <input v-model="dueForm.transaction_date" type="date" required class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white font-mono" />
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-300 mb-1">কী নিলেন / বিবরণ</label>
                        <input v-model="dueForm.notes" type="text" placeholder="যেমন: দুপুরের খাবার ২ প্লেট ও চা" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white" />
                    </div>
                    <p class="text-[11px] text-amber-400 bg-amber-950 border border-amber-800 rounded-xl px-3 py-2">
                        এই টাকাটি অটোমেটিক আজকের মোট সেলের সাথে যোগ হয়ে যাবে।
                    </p>
                    <div class="flex justify-end gap-2 pt-1">
                        <button type="button" @click="showDueModal = false" class="px-4 py-2 rounded-xl text-xs text-slate-400 cursor-pointer">বাদ দিন</button>
                        <button type="submit" :disabled="dueForm.processing" class="px-5 py-2 rounded-xl bg-rose-600 hover:bg-rose-500 text-white text-xs font-semibold cursor-pointer">
                            বাকি সেভ করুন
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal 3: Record Collection (✓ টাকা আদায়) -->
        <div v-if="showCollectModal && activeParty" class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-slate-950/80 p-0 sm:p-4" @click.self="showCollectModal = false">
            <div class="w-full sm:max-w-md bg-slate-900 border border-slate-800 rounded-t-3xl sm:rounded-2xl p-5 space-y-4 animate-slide-up">
                <div class="flex items-center justify-between pb-2 border-b border-slate-800">
                    <div>
                        <h3 class="text-base font-bold text-white">বাকি টাকা আদায় করুন</h3>
                        <p class="text-xs text-slate-400">{{ activeParty.name }} • মোট বাকি: <strong class="text-rose-400">{{ $tk(activeParty.current_balance) }}</strong></p>
                    </div>
                    <button type="button" @click="showCollectModal = false" class="p-1 text-slate-400 hover:text-white cursor-pointer"><X class="w-5 h-5" /></button>
                </div>

                <div v-if="Object.keys(collectForm.errors).length" class="p-2.5 rounded-xl bg-rose-950 border border-rose-800 text-rose-300 text-xs">
                    <div v-for="(msg, k) in collectForm.errors" :key="k">{{ msg }}</div>
                </div>

                <form @submit.prevent="submitCollect" class="space-y-3 text-sm">
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-slate-300 mb-1">কত টাকা দিলেন (৳) *</label>
                            <input v-model="collectForm.amount" type="number" step="any" min="1" required placeholder="0" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white font-bold tabular-nums" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-300 mb-1">তারিখ *</label>
                            <input v-model="collectForm.transaction_date" type="date" required class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white font-mono" />
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-300 mb-1">কোন অ্যাকাউন্টে জমা হবে *</label>
                        <select v-model="collectForm.financial_account_id" required class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white">
                            <option v-for="acc in accounts" :key="acc.id" :value="acc.id">{{ acc.name }} ({{ $tk(acc.current_balance) }})</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-300 mb-1">নোট</label>
                        <input v-model="collectForm.notes" type="text" placeholder="যেমন: নগদ আংশিক পরিশোধ" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white" />
                    </div>
                    <p class="text-[11px] text-emerald-300 bg-emerald-950 border border-emerald-800 rounded-xl px-3 py-2">
                        টাকাটি আপনার অ্যাকাউন্টে জমা হবে এবং আজকের নতুন সেলে ডাবল-কাউন্ট হবে না।
                    </p>
                    <div class="flex justify-end gap-2 pt-1">
                        <button type="button" @click="showCollectModal = false" class="px-4 py-2 rounded-xl text-xs text-slate-400 cursor-pointer">বাদ দিন</button>
                        <button type="submit" :disabled="collectForm.processing" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold inline-flex items-center gap-1 cursor-pointer">
                            <CheckCircle2 class="w-4 h-4" /> টাকা জমা করুন
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal 4: Party Statement / History -->
        <div v-if="showHistoryModal && historyParty" class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-slate-950/80 p-0 sm:p-4" @click.self="showHistoryModal = false">
            <div class="w-full sm:max-w-lg bg-slate-900 border border-slate-800 rounded-t-3xl sm:rounded-2xl max-h-[88vh] flex flex-col animate-slide-up overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between">
                    <div>
                        <h3 class="text-base font-bold text-white">{{ historyParty.name }} — বাকি খাতা</h3>
                        <p class="text-xs text-slate-400">
                            <span v-if="historyParty.shop_name">{{ historyParty.shop_name }} • </span>
                            বর্তমান বাকি: <strong class="text-rose-400">{{ $tk(historyParty.current_balance) }}</strong>
                        </p>
                    </div>
                    <button type="button" @click="showHistoryModal = false" class="p-1 text-slate-400 hover:text-white cursor-pointer"><X class="w-5 h-5" /></button>
                </div>

                <div class="p-5 overflow-y-auto flex-1 space-y-2 text-xs">
                    <div v-if="Number(historyParty.opening_balance || 0) > 0" class="p-2.5 rounded-xl bg-slate-950 border border-slate-800 flex justify-between">
                        <span class="text-slate-400">শুরুর আগের বাকি (Opening)</span>
                        <span class="font-semibold text-white tabular-nums">{{ $tk(historyParty.opening_balance) }}</span>
                    </div>

                    <div v-for="t in (historyParty.transactions || [])" :key="t.id" class="p-3 rounded-xl bg-slate-950 border border-slate-800 flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <span class="font-mono text-[11px] text-slate-400">{{ t.transaction_date }}</span>
                                <span :class="['px-1.5 py-0.5 rounded text-[10px] font-semibold', t.type === 'due_bill' ? 'bg-rose-950 text-rose-300' : 'bg-emerald-950 text-emerald-300']">
                                    {{ t.type === 'due_bill' ? 'বাকি বিল' : 'টাকা আদায়' }}
                                </span>
                            </div>
                            <div class="text-slate-200 mt-1">{{ t.notes }}<span v-if="t.financial_account" class="text-slate-400"> ({{ t.financial_account.name }})</span></div>
                            <button v-if="t.reversal_status !== 'voided'" type="button" @click="voidTxn(t)" class="text-[10px] text-rose-400 hover:underline mt-1 cursor-pointer">বাতিল করুন</button>
                            <span v-else class="text-[10px] text-rose-400 mt-1 inline-block">বাতিলকৃত ({{ t.reversal_reason }})</span>
                        </div>
                        <span
                            class="font-bold tabular-nums shrink-0"
                            :class="t.reversal_status === 'voided' ? 'line-through text-slate-500' : (t.type === 'due_bill' ? 'text-rose-400' : 'text-emerald-400')"
                        >
                            {{ t.type === 'due_bill' ? '+' : '-' }}{{ $tk(t.amount) }}
                        </span>
                    </div>
                    <p v-if="!(historyParty.transactions || []).length" class="py-8 text-center text-slate-400">এখনো কোনো লেনদেন হয়নি।</p>
                </div>

                <div class="px-5 py-3 border-t border-slate-800 flex items-center justify-between gap-2">
                    <button type="button" @click="showHistoryModal = false; openDueModal(historyParty)" class="flex-1 py-2 rounded-xl bg-rose-950 border border-rose-800 text-rose-300 text-xs font-semibold cursor-pointer">+ বাকি লিখুন</button>
                    <button type="button" @click="showHistoryModal = false; openCollectModal(historyParty)" class="flex-1 py-2 rounded-xl bg-emerald-600 text-white text-xs font-semibold cursor-pointer">✓ টাকা আদায়</button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
