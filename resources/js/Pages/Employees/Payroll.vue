<script setup>
import { ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import VoiceInputButton from '@/Components/Voice/VoiceInputButton.vue';
import VoiceField from '@/Components/Voice/VoiceField.vue';
import {
    Users,
    Calendar,
    DollarSign,
    Send,
    Printer,
    Eye,
    ArrowLeft,
    CalendarCheck,
    X,
    CheckCircle2
} from 'lucide-vue-next';

const props = defineProps({
    payroll: Object,
    accounts: Array,
    selectedMonth: String,
});

const month = ref(props.selectedMonth);
const showPayModal = ref(false);
const showAdvanceModal = ref(false);
const activeWorker = ref(null);

const onMonthChange = () => {
    router.get('/employees/payroll', { month: month.value }, { preserveState: true });
};

const payForm = useForm({
    employee_id: '',
    amount: '',
    advance_deduction: 0,
    payment_date: new Date().toISOString().split('T')[0],
    payment_account_id: props.accounts?.[0]?.id || '',
    payment_type: 'salary_payment',
    month_year: props.selectedMonth,
    notes: '',
});

const advForm = useForm({
    employee_id: '',
    amount: '',
    advance_date: new Date().toISOString().split('T')[0],
    payment_account_id: props.accounts?.[0]?.id || '',
    payment_method: 'cash',
    reason: '',
});

const openPayModal = (worker) => {
    activeWorker.value = worker;
    payForm.reset();
    payForm.employee_id = worker.id;
    payForm.amount = worker.remaining_due > 0 ? worker.remaining_due : worker.earned_salary;
    payForm.advance_deduction = Math.min(worker.outstanding_advances || 0, payForm.amount || 0);
    payForm.payment_account_id = props.accounts?.[0]?.id || '';
    payForm.month_year = month.value;
    showPayModal.value = true;
};

const openAdvanceModal = (worker) => {
    activeWorker.value = worker;
    advForm.reset();
    advForm.employee_id = worker.id;
    advForm.payment_account_id = props.accounts?.[0]?.id || '';
    showAdvanceModal.value = true;
};

const submitPay = () => {
    payForm.post('/employees/pay-salary', {
        preserveScroll: true,
        onSuccess: () => {
            showPayModal.value = false;
        },
    });
};

const submitAdvance = () => {
    advForm.post('/employees/advance', {
        preserveScroll: true,
        onSuccess: () => {
            showAdvanceModal.value = false;
        },
    });
};

const handlePayVoice = (parsed) => {
    if (parsed.amount) payForm.amount = parsed.amount;
    if (parsed.note) payForm.notes = parsed.note;
};

const printSheet = () => {
    window.print();
};
</script>

<template>
    <AppLayout title="স্টাফ বেতন ও কাজের রিপোর্ট">
        <Head :title="`বেতন রিপোর্ট (${selectedMonth}) — Royal Nest`" />

        <div class="space-y-6">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-slate-800 pb-4">
                <div class="flex items-center gap-3">
                    <Link
                        href="/employees"
                        class="p-2 rounded-xl bg-slate-900 border border-slate-800 text-slate-400 hover:text-white transition"
                    >
                        <ArrowLeft class="w-5 h-5" />
                    </Link>
                    <div>
                        <h1 class="text-xl sm:text-2xl font-black text-white tracking-tight flex items-center gap-2">
                            <DollarSign class="w-6 h-6 text-emerald-400" />
                            <span>মাসিক বেতন ও কাজের রিপোর্ট</span>
                        </h1>
                        <p class="text-xs text-slate-400 mt-0.5">
                            কে কয়দিন কাজ করেছে, কত বেতন হয়েছে, কত নিয়েছে এবং এখনো কত বাকি — সব এক পাতায়।
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <div class="flex items-center gap-2 bg-slate-900 border border-slate-800 rounded-xl px-3 py-1.5">
                        <Calendar class="w-4 h-4 text-amber-400" />
                        <input
                            v-model="month"
                            @change="onMonthChange"
                            type="month"
                            class="bg-transparent text-amber-400 font-mono text-xs font-bold focus:outline-none cursor-pointer"
                        />
                    </div>

                    <Link
                        href="/employees/attendance/bulk"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 border border-slate-700 text-xs font-bold transition min-h-[38px]"
                    >
                        <CalendarCheck class="w-4 h-4 text-emerald-400" />
                        <span>আজকের হাজিরা</span>
                    </Link>

                    <button
                        type="button"
                        @click="printSheet"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold text-xs transition cursor-pointer min-h-[38px]"
                    >
                        <Printer class="w-4 h-4" />
                        <span>প্রিন্ট</span>
                    </button>
                </div>
            </div>

            <!-- Totals Summary Cards -->
            <div class="grid grid-cols-2 lg:grid-cols-5 gap-3 sm:gap-4">
                <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-4">
                    <span class="text-[11px] font-bold text-slate-400 block">মোট অর্জিত বেতন</span>
                    <span class="text-xl font-black font-mono text-white mt-1 block">
                        ৳ {{ Number(payroll.totals?.total_earned || 0).toLocaleString('bn-BD') }}
                    </span>
                </div>
                <div class="bg-slate-900/90 border border-emerald-500/30 rounded-2xl p-4">
                    <span class="text-[11px] font-bold text-emerald-400 block">এই মাসে দেওয়া হয়েছে</span>
                    <span class="text-xl font-black font-mono text-emerald-400 mt-1 block">
                        ৳ {{ Number(payroll.totals?.total_paid || 0).toLocaleString('bn-BD') }}
                    </span>
                </div>
                <div class="bg-slate-900/90 border border-rose-500/30 rounded-2xl p-4">
                    <span class="text-[11px] font-bold text-rose-400 block">এখনো বাকি পাওনা</span>
                    <span class="text-xl font-black font-mono text-rose-400 mt-1 block">
                        ৳ {{ Number(payroll.totals?.total_due || 0).toLocaleString('bn-BD') }}
                    </span>
                </div>
                <div class="bg-slate-900/90 border border-amber-500/30 rounded-2xl p-4">
                    <span class="text-[11px] font-bold text-amber-400 block">মোট অ্যাডভান্স বাকি</span>
                    <span class="text-xl font-black font-mono text-amber-400 mt-1 block">
                        ৳ {{ Number(payroll.totals?.total_advances || 0).toLocaleString('bn-BD') }}
                    </span>
                </div>
                <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-4 col-span-2 lg:col-span-1">
                    <span class="text-[11px] font-bold text-slate-400 block">হোল্ড বেতন (জমা)</span>
                    <span class="text-xl font-black font-mono text-slate-200 mt-1 block">
                        ৳ {{ Number(payroll.totals?.total_held || 0).toLocaleString('bn-BD') }}
                    </span>
                </div>
            </div>

            <!-- Payroll Table -->
            <div class="bg-slate-900/90 border border-slate-800 rounded-3xl overflow-hidden shadow-xl">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-slate-300">
                        <thead class="bg-slate-950/80 border-b border-slate-800 text-[11px] font-bold text-slate-400">
                            <tr>
                                <th class="px-4 py-3.5">স্টাফ</th>
                                <th class="px-3 py-3.5 text-center">কাজের দিন (আছে / হাফ / ছুটি / আসেনি)</th>
                                <th class="px-3 py-3.5 text-right">নির্ধারিত বেতন</th>
                                <th class="px-3 py-3.5 text-right">কাজ অনুযায়ী পাওনা</th>
                                <th class="px-3 py-3.5 text-right">পেয়েছে</th>
                                <th class="px-3 py-3.5 text-right">অ্যাডভান্স বাকি</th>
                                <th class="px-3 py-3.5 text-right">বাকি পাওনা</th>
                                <th class="px-4 py-3.5 text-right print:hidden">কাজ</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-800/60">
                            <tr v-for="w in payroll.rows" :key="w.id" class="hover:bg-slate-800/40 transition">
                                <td class="px-4 py-3.5">
                                    <Link :href="`/employees/${w.id}/profile?month=${month}`" class="font-bold text-white hover:text-amber-400 block">
                                        {{ w.name }}
                                    </Link>
                                    <span class="text-[11px] text-slate-400">
                                        {{ w.role }} • {{ w.salary_type === 'daily' ? 'দৈনিক' : 'মাসিক' }}
                                    </span>
                                </td>
                                <td class="px-3 py-3.5 text-center">
                                    <div class="inline-flex items-center gap-1.5 font-mono text-[11px]">
                                        <span class="px-1.5 py-0.5 rounded bg-emerald-950/70 text-emerald-400 border border-emerald-800/40" title="আছে">{{ $bn(w.present_days) }}P</span>
                                        <span class="px-1.5 py-0.5 rounded bg-amber-950/70 text-amber-400 border border-amber-800/40" title="হাফ ডে">{{ $bn(w.half_days) }}H</span>
                                        <span class="px-1.5 py-0.5 rounded bg-blue-950/70 text-blue-400 border border-blue-800/40" title="ছুটি">{{ $bn(w.leave_days) }}L</span>
                                        <span class="px-1.5 py-0.5 rounded bg-rose-950/70 text-rose-400 border border-rose-800/40" title="আসেনি">{{ $bn(w.absent_days) }}A</span>
                                    </div>
                                    <span class="block text-[10px] text-slate-500 mt-0.5">মোট {{ $bnNum(w.effective_days) }} দিন কাজ</span>
                                </td>
                                <td class="px-3 py-3.5 text-right font-mono text-slate-300">
                                    ৳{{ w.agreed_salary.toLocaleString('bn-BD') }}
                                    <span class="block text-[10px] text-slate-500">৳{{ w.daily_rate }}/দিন</span>
                                </td>
                                <td class="px-3 py-3.5 text-right font-mono font-bold text-amber-300">
                                    ৳{{ w.earned_salary.toLocaleString('bn-BD') }}
                                </td>
                                <td class="px-3 py-3.5 text-right font-mono font-bold text-emerald-400">
                                    ৳{{ w.paid_this_month.toLocaleString('bn-BD') }}
                                </td>
                                <td class="px-3 py-3.5 text-right font-mono text-amber-400">
                                    ৳{{ w.outstanding_advances.toLocaleString('bn-BD') }}
                                </td>
                                <td class="px-3 py-3.5 text-right font-mono font-black">
                                    <span v-if="w.remaining_due > 0" class="text-rose-400">
                                        ৳{{ w.remaining_due.toLocaleString('bn-BD') }}
                                    </span>
                                    <span v-else class="inline-flex items-center gap-1 text-emerald-400 text-[11px]">
                                        <CheckCircle2 class="w-3.5 h-3.5" /> পরিশোধ
                                    </span>
                                    <span v-if="w.held_deposit > 0" class="block text-[10px] text-slate-500 font-normal">
                                        হোল্ড: ৳{{ w.held_deposit }}
                                    </span>
                                </td>
                                <td class="px-4 py-3.5 text-right print:hidden">
                                    <div class="flex items-center justify-end gap-1.5">
                                        <button
                                            type="button"
                                            @click="openPayModal(w)"
                                            class="px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-[11px] transition cursor-pointer"
                                        >
                                            বেতন দিন
                                        </button>
                                        <button
                                            type="button"
                                            @click="openAdvanceModal(w)"
                                            class="px-2.5 py-1.5 rounded-lg bg-amber-500/15 hover:bg-amber-500/25 text-amber-300 border border-amber-500/30 font-bold text-[11px] transition cursor-pointer"
                                        >
                                            অ্যাডভান্স
                                        </button>
                                        <Link
                                            :href="`/employees/${w.id}/profile?month=${month}`"
                                            class="p-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 border border-slate-700"
                                            title="প্রোফাইল দেখুন"
                                        >
                                            <Eye class="w-3.5 h-3.5 text-amber-400" />
                                        </Link>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="!payroll.rows || payroll.rows.length === 0">
                                <td colspan="8" class="px-4 py-10 text-center text-slate-500">
                                    এখনো কোনো স্টাফ যোগ করা হয়নি।
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Pay Salary Modal -->
        <div v-if="showPayModal && activeWorker" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/80 backdrop-blur-sm">
            <div class="bg-slate-900 border border-slate-800 rounded-3xl w-full max-w-md overflow-hidden shadow-2xl">
                <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between bg-slate-950/60">
                    <div>
                        <h3 class="font-bold text-white text-base">{{ activeWorker.name }} — বেতন দিন</h3>
                        <p class="text-[11px] text-slate-400">বাকি পাওনা: ৳{{ activeWorker.remaining_due }}</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <VoiceInputButton context-type="salary" title="বেতন ভয়েস এন্ট্রি" hint='যেমন: "৫০০০ টাকা ক্যাশ"' @apply="handlePayVoice" />
                        <button type="button" @click="showPayModal = false" class="text-slate-400 hover:text-white cursor-pointer"><X class="w-5 h-5" /></button>
                    </div>
                </div>
                <form @submit.prevent="submitPay" class="p-5 space-y-4 text-xs">
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-slate-300 font-semibold mb-1">কত টাকা দিচ্ছেন (৳) *</label>
                            <div class="flex items-center gap-1">
                                <input v-model.number="payForm.amount" type="number" step="0.01" required class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-amber-300 font-mono font-bold" />
                                <VoiceField v-model="payForm.amount" mode="number" />
                            </div>
                        </div>
                        <div>
                            <label class="block text-slate-300 font-semibold mb-1">অ্যাডভান্স কাটবেন (৳)</label>
                            <input v-model.number="payForm.advance_deduction" type="number" step="0.01" min="0" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white font-mono" />
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-slate-300 font-semibold mb-1">তারিখ *</label>
                            <input v-model="payForm.payment_date" type="date" required class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white font-mono" />
                        </div>
                        <div>
                            <label class="block text-slate-300 font-semibold mb-1">কোন অ্যাকাউন্ট থেকে *</label>
                            <select v-model="payForm.payment_account_id" required class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white">
                                <option v-for="acc in accounts" :key="acc.id" :value="acc.id">{{ acc.name }} (৳{{ acc.current_balance }})</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="block text-slate-300 font-semibold mb-1">নোট</label>
                        <div class="flex items-center gap-1">
                            <input v-model="payForm.notes" type="text" placeholder="যেমন: মাসের আংশিক বেতন" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white" />
                            <VoiceField v-model="payForm.notes" />
                        </div>
                    </div>
                    <div class="flex justify-end gap-2 pt-3 border-t border-slate-800">
                        <button type="button" @click="showPayModal = false" class="px-4 py-2 rounded-xl text-slate-400 cursor-pointer">বাদ দিন</button>
                        <button type="submit" :disabled="payForm.processing" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold cursor-pointer">বেতন সেভ করুন</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Issue Advance Modal -->
        <div v-if="showAdvanceModal && activeWorker" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/80 backdrop-blur-sm">
            <div class="bg-slate-900 border border-slate-800 rounded-3xl w-full max-w-md overflow-hidden shadow-2xl">
                <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between bg-slate-950/60">
                    <div>
                        <h3 class="font-bold text-white text-base">{{ activeWorker.name }} — অ্যাডভান্স দিন</h3>
                        <p class="text-[11px] text-slate-400">আগের অ্যাডভান্স বাকি: ৳{{ activeWorker.outstanding_advances }}</p>
                    </div>
                    <button type="button" @click="showAdvanceModal = false" class="text-slate-400 hover:text-white cursor-pointer"><X class="w-5 h-5" /></button>
                </div>
                <form @submit.prevent="submitAdvance" class="p-5 space-y-4 text-xs">
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-slate-300 font-semibold mb-1">টাকার পরিমাণ (৳) *</label>
                            <div class="flex items-center gap-1">
                                <input v-model.number="advForm.amount" type="number" step="0.01" required class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-amber-300 font-mono font-bold" />
                                <VoiceField v-model="advForm.amount" mode="number" />
                            </div>
                        </div>
                        <div>
                            <label class="block text-slate-300 font-semibold mb-1">তারিখ *</label>
                            <input v-model="advForm.advance_date" type="date" required class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white font-mono" />
                        </div>
                    </div>
                    <div>
                        <label class="block text-slate-300 font-semibold mb-1">কোন অ্যাকাউন্ট থেকে *</label>
                        <select v-model="advForm.payment_account_id" required class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white">
                            <option v-for="acc in accounts" :key="acc.id" :value="acc.id">{{ acc.name }} (৳{{ acc.current_balance }})</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-slate-300 font-semibold mb-1">কারণ / নোট</label>
                        <div class="flex items-center gap-1">
                            <input v-model="advForm.reason" type="text" placeholder="যেমন: বাসায় টাকা পাঠাবে" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white" />
                            <VoiceField v-model="advForm.reason" />
                        </div>
                    </div>
                    <div class="flex justify-end gap-2 pt-3 border-t border-slate-800">
                        <button type="button" @click="showAdvanceModal = false" class="px-4 py-2 rounded-xl text-slate-400 cursor-pointer">বাদ দিন</button>
                        <button type="submit" :disabled="advForm.processing" class="px-5 py-2 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold cursor-pointer">অ্যাডভান্স সেভ করুন</button>
                    </div>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
