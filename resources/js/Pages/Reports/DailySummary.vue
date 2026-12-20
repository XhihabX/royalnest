<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useDailyReportImage } from '@/Composables/useDailyReportImage';
import {
    Calendar,
    Download,
    Printer,
    FileText,
    CheckCircle2,
    TrendingUp,
    TrendingDown,
    Calculator,
} from 'lucide-vue-next';

const props = defineProps({
    date: String,
    restaurantName: String,
    summary: Object,
    buckets: Object,
    totals: Object,
});

const selectedDate = ref(props.date);
const exporting = ref(false);
const lastExportKb = ref(null);
const { downloadReportImage } = useDailyReportImage();

const isProfit = computed(() => Number(props.summary?.net_profit || 0) >= 0);

const fmt = (val) => {
    const n = Math.round(Number(val || 0));
    return (n < 0 ? '-৳' : '৳') + Math.abs(n).toLocaleString('bn-BD');
};

const changeDate = () => {
    router.get('/reports/daily-summary', { date: selectedDate.value }, { preserveState: false });
};

const handleDownloadImage = async () => {
    exporting.value = true;
    try {
        const kb = await downloadReportImage({
            date: props.date,
            restaurantName: props.restaurantName,
            summary: props.summary,
            buckets: props.buckets,
            totals: props.totals,
        });
        lastExportKb.value = kb;
    } finally {
        exporting.value = false;
    }
};

const handlePrint = () => {
    window.print();
};
</script>

<template>
    <AppLayout title="দৈনিক রিপোর্ট">
        <Head :title="`দৈনিক রিপোর্ট (${date}) — Royal Nest`" />

        <div class="max-w-4xl mx-auto space-y-5">
            <!-- Controls Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 print:hidden">
                <div class="flex items-center gap-2.5">
                    <div class="w-9 h-9 rounded-xl bg-amber-500/15 text-amber-400 flex items-center justify-center">
                        <FileText class="w-5 h-5" />
                    </div>
                    <div>
                        <h1 class="text-xl font-bold text-white tracking-tight">দৈনিক সম্পূর্ণ রিপোর্ট</h1>
                        <p class="text-xs text-slate-400">৪টি আলাদা লিস্ট, লাভ-লস ও কম সাইজের বাংলা ইমেজ ডাউনলোড</p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <div class="flex items-center gap-2 bg-slate-900 border border-slate-800 rounded-xl px-3 py-1.5 min-h-[40px]">
                        <Calendar class="w-4 h-4 text-amber-400" />
                        <input
                            type="date"
                            v-model="selectedDate"
                            @change="changeDate"
                            class="bg-transparent text-xs font-mono text-white focus:outline-none cursor-pointer"
                        />
                    </div>

                    <Link
                        :href="`/calculator?date=${date}`"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-slate-900 border border-slate-800 text-slate-200 hover:bg-slate-800 text-xs font-semibold min-h-[40px]"
                    >
                        <Calculator class="w-4 h-4 text-amber-400" />
                        <span>লাভ-লস এডিট</span>
                    </Link>

                    <button
                        type="button"
                        @click="handlePrint"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-slate-900 border border-slate-800 text-slate-200 hover:bg-slate-800 text-xs font-semibold cursor-pointer min-h-[40px]"
                    >
                        <Printer class="w-4 h-4" />
                        <span class="hidden sm:inline">প্রিন্ট</span>
                    </button>

                    <button
                        type="button"
                        @click="handleDownloadImage"
                        :disabled="exporting"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold shadow-sm transition cursor-pointer min-h-[40px] disabled:opacity-60"
                    >
                        <Download class="w-4 h-4" />
                        <span>{{ exporting ? 'তৈরি হচ্ছে...' : 'ইমেজ ডাউনলোড' }}</span>
                    </button>
                </div>
            </div>

            <div v-if="lastExportKb" class="p-3 rounded-xl bg-emerald-950 border border-emerald-800 text-emerald-300 text-xs flex items-center gap-2 print:hidden">
                <CheckCircle2 class="w-4 h-4 shrink-0" />
                <span>রিপোর্ট ইমেজ সেভ হয়েছে ({{ lastExportKb }} KB) — WhatsApp-এ শেয়ার করার জন্য প্রস্তুত।</span>
            </div>

            <!-- Printable Clean White Report Sheet (matches the exported image closely) -->
            <div class="rounded-2xl border border-slate-200 p-5 sm:p-7 shadow-sm space-y-6" style="background-color: #ffffff; color: #1e293b;">
                <!-- Sheet Header -->
                <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-2 pb-4 border-b border-slate-200">
                    <div>
                        <h2 class="text-xl sm:text-2xl font-bold" style="color: #0f172a;">{{ restaurantName }}</h2>
                        <p class="text-xs sm:text-sm font-medium mt-0.5" style="color: #475569;">দৈনিক হিসাব রিপোর্ট — {{ date }}</p>
                    </div>
                    <span
                        v-if="summary.has_saved_closing"
                        class="text-[11px] font-semibold px-2.5 py-1 rounded-full self-start sm:self-auto"
                        style="background-color: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0;"
                    >
                        ক্লোজিং শিট নিশ্চিতকৃত
                    </span>
                </div>

                <!-- 4 Key Figures -->
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    <div class="rounded-xl p-3 border" style="background-color: #f8fafc; border-color: #cbd5e1;">
                        <div class="text-xs font-semibold" style="color: #475569;">গতকালকের ক্যাশ</div>
                        <div class="text-lg sm:text-xl font-bold mt-1" style="color: #1e293b;">{{ fmt(summary.yesterday_cash) }}</div>
                    </div>
                    <div class="rounded-xl p-3 border" style="background-color: #f0fdf4; border-color: #bbf7d0;">
                        <div class="text-xs font-semibold" style="color: #475569;">সেল</div>
                        <div class="text-lg sm:text-xl font-bold mt-1" style="color: #166534;">{{ fmt(summary.sales_total) }}</div>
                        <div v-if="Number(summary.credit_sales || 0) > 0" class="text-[10px] mt-0.5" style="color: #475569;">বাকি বিক্রি সহ: {{ fmt(summary.credit_sales) }}</div>
                    </div>
                    <div
                        class="rounded-xl p-3 border"
                        :style="{
                            backgroundColor: isProfit ? '#ecfdf5' : '#fff1f2',
                            borderColor: isProfit ? '#6ee7b7' : '#fda4af',
                        }"
                    >
                        <div class="text-xs font-semibold flex items-center gap-1" style="color: #475569;">
                            <component :is="isProfit ? TrendingUp : TrendingDown" class="w-3.5 h-3.5" />
                            <span>{{ isProfit ? 'লাভ' : 'লস' }}</span>
                        </div>
                        <div class="text-lg sm:text-xl font-bold mt-1" :style="{ color: isProfit ? '#065f46' : '#9f1239' }">
                            {{ fmt(Math.abs(summary.net_profit || 0)) }}
                        </div>
                    </div>
                    <div class="rounded-xl p-3 border" style="background-color: #f8fafc; border-color: #cbd5e1;">
                        <div class="text-xs font-semibold" style="color: #475569;">নগদ (বর্তমান)</div>
                        <div class="text-lg sm:text-xl font-bold mt-1" style="color: #0f172a;">{{ fmt(summary.current_cash) }}</div>
                    </div>
                </div>

                <!-- 1. Cash Purchases -->
                <section class="space-y-2">
                    <div class="px-3 py-2 rounded-lg text-sm font-bold flex items-center justify-between" style="background-color: #f1f5f9; border-left: 4px solid #0f766e; color: #1e293b;">
                        <span>১. নগদে কেনা (বাজার ও মাল)</span>
                        <span style="color: #0f766e;">{{ fmt(totals.cash_purchases) }}</span>
                    </div>
                    <div v-if="buckets.cash_purchases.length" class="divide-y divide-slate-100 text-xs sm:text-sm">
                        <div v-for="p in buckets.cash_purchases" :key="'cp-' + p.id" class="py-2 px-2 flex items-start justify-between gap-3">
                            <div>
                                <span class="text-[11px] font-semibold px-1.5 py-0.5 rounded mr-1.5" style="background-color: #f1f5f9; color: #475569;">{{ p.category }}</span>
                                <span class="font-medium" style="color: #1e293b;">
                                    {{ p.items.map(i => `${i.name} (${i.qty} ${i.unit})`).join(', ') || p.supplier }}
                                </span>
                                <span v-if="p.is_purchase_and_consume" class="ml-1.5 text-[10px] font-semibold" style="color: #92400e;">• আজই শেষ</span>
                            </div>
                            <span class="font-semibold shrink-0" style="color: #0f172a;">{{ fmt(p.total) }}</span>
                        </div>
                    </div>
                    <p v-else class="text-xs px-2 py-1" style="color: #94a3b8;">— কোনো এন্ট্রি নেই</p>
                </section>

                <!-- 2. Credit / Due Purchases -->
                <section class="space-y-2">
                    <div class="px-3 py-2 rounded-lg text-sm font-bold flex items-center justify-between" style="background-color: #f1f5f9; border-left: 4px solid #be123c; color: #1e293b;">
                        <span>২. বাকিতে কেনা / বিল বাকি</span>
                        <span style="color: #be123c;">{{ fmt(totals.due_purchases_total) }} (বাকি {{ fmt(totals.due_purchases_remaining) }})</span>
                    </div>
                    <div v-if="buckets.due_purchases.length" class="divide-y divide-slate-100 text-xs sm:text-sm">
                        <div v-for="p in buckets.due_purchases" :key="'dp-' + p.id" class="py-2 px-2 flex items-start justify-between gap-3">
                            <div>
                                <span class="text-[11px] font-semibold px-1.5 py-0.5 rounded mr-1.5" style="background-color: #fff1f2; color: #9f1239;">{{ p.category }}</span>
                                <span class="font-medium" style="color: #1e293b;">{{ p.supplier }} — {{ p.items.map(i => `${i.name} (${i.qty} ${i.unit})`).join(', ') }}</span>
                                <div class="text-[11px] mt-0.5" style="color: #64748b;">নগদ: {{ fmt(p.paid) }} | বাকি: {{ fmt(p.due) }}</div>
                            </div>
                            <span class="font-semibold shrink-0" style="color: #0f172a;">{{ fmt(p.total) }}</span>
                        </div>
                    </div>
                    <p v-else class="text-xs px-2 py-1" style="color: #94a3b8;">— কোনো এন্ট্রি নেই</p>
                </section>

                <!-- 3. Old Supplier Due Paid -->
                <section class="space-y-2">
                    <div class="px-3 py-2 rounded-lg text-sm font-bold flex items-center justify-between" style="background-color: #f1f5f9; border-left: 4px solid #1d4ed8; color: #1e293b;">
                        <span>৩. আগের পুরানো বিল শোধ</span>
                        <span style="color: #1d4ed8;">{{ fmt(totals.old_due_payments) }}</span>
                    </div>
                    <div v-if="buckets.old_due_payments.length" class="divide-y divide-slate-100 text-xs sm:text-sm">
                        <div v-for="sp in buckets.old_due_payments" :key="'sp-' + sp.id" class="py-2 px-2 flex items-start justify-between gap-3">
                            <div>
                                <span class="font-medium" style="color: #1e293b;">{{ sp.supplier }}</span>
                                <span v-if="sp.notes" class="text-xs ml-1.5" style="color: #64748b;">— {{ sp.notes }}</span>
                                <div class="text-[11px]" style="color: #64748b;">{{ sp.account }}</div>
                            </div>
                            <span class="font-semibold shrink-0" style="color: #0f172a;">{{ fmt(sp.amount) }}</span>
                        </div>
                    </div>
                    <p v-else class="text-xs px-2 py-1" style="color: #94a3b8;">— কোনো এন্ট্রি নেই</p>
                </section>

                <!-- 4. Other Expenses & Staff Payouts -->
                <section class="space-y-2">
                    <div class="px-3 py-2 rounded-lg text-sm font-bold flex items-center justify-between" style="background-color: #f1f5f9; border-left: 4px solid #475569; color: #1e293b;">
                        <span>৪. অন্যান্য খরচ ও স্টাফ প্রদান</span>
                        <span style="color: #334155;">{{ fmt(totals.other_expenses_and_staff) }}</span>
                    </div>
                    <div v-if="buckets.salary_payments.length || buckets.staff_advances.length || buckets.operating_expenses.length" class="divide-y divide-slate-100 text-xs sm:text-sm">
                        <div v-for="s in buckets.salary_payments" :key="'sal-' + s.id" class="py-2 px-2 flex justify-between gap-3">
                            <span>স্টাফ বেতন: <strong>{{ s.employee }}</strong> <span class="text-[11px]" style="color: #64748b;">({{ s.account }})</span></span>
                            <span class="font-semibold">{{ fmt(s.amount) }}</span>
                        </div>
                        <div v-for="a in buckets.staff_advances" :key="'adv-' + a.id" class="py-2 px-2 flex justify-between gap-3">
                            <span>স্টাফ অগ্রিম: <strong>{{ a.employee }}</strong> <span class="text-[11px]" style="color: #64748b;">({{ a.account }})</span></span>
                            <span class="font-semibold">{{ fmt(a.amount) }}</span>
                        </div>
                        <div v-for="e in buckets.operating_expenses" :key="'exp-' + e.id" class="py-2 px-2 flex justify-between gap-3">
                            <span><strong class="capitalize">{{ e.category }}</strong>: {{ e.label }} <span class="text-[11px]" style="color: #64748b;">({{ e.account }})</span></span>
                            <span class="font-semibold">{{ fmt(e.amount) }}</span>
                        </div>
                    </div>
                    <p v-else class="text-xs px-2 py-1" style="color: #94a3b8;">— কোনো এন্ট্রি নেই</p>
                </section>

                <!-- 5. Stock Consumption (FIFO) -->
                <section v-if="buckets.consumptions.length" class="space-y-2">
                    <div class="px-3 py-2 rounded-lg text-sm font-bold flex items-center justify-between" style="background-color: #f1f5f9; border-left: 4px solid #92400e; color: #1e293b;">
                        <span>৫. স্টক থেকে আজকের ব্যবহার (FIFO)</span>
                        <span style="color: #92400e;">{{ fmt(totals.stock_consumption_cost) }}</span>
                    </div>
                    <div class="divide-y divide-slate-100 text-xs sm:text-sm">
                        <div v-for="(c, idx) in buckets.consumptions" :key="'c-' + idx" class="py-1.5 px-2 flex justify-between">
                            <span>{{ c.name }} ({{ c.qty }} {{ c.unit }})</span>
                            <span class="font-semibold">{{ fmt(c.cost) }}</span>
                        </div>
                    </div>
                </section>

                <!-- 6. Saved Presets & Extra Items (if closing sheet saved) -->
                <section v-if="(summary.closing_presets?.length || 0) + (summary.closing_extra_items?.length || 0) > 0" class="space-y-2">
                    <div class="px-3 py-2 rounded-lg text-sm font-bold flex items-center justify-between" style="background-color: #f1f5f9; border-left: 4px solid #334155; color: #1e293b;">
                        <span>৬. দৈনিক প্রিসেট ও অতিরিক্ত খরচ</span>
                        <span style="color: #334155;">{{ fmt([...(summary.closing_presets || []), ...(summary.closing_extra_items || [])].reduce((a, b) => a + Number(b.amount || 0), 0)) }}</span>
                    </div>
                    <div class="divide-y divide-slate-100 text-xs sm:text-sm">
                        <div v-for="(p, idx) in summary.closing_presets" :key="'pr-' + idx" class="py-1.5 px-2 flex justify-between">
                            <span>প্রিসেট: {{ p.name }}</span>
                            <span class="font-semibold">{{ fmt(p.amount) }}</span>
                        </div>
                        <div v-for="(x, idx) in summary.closing_extra_items" :key="'ex-' + idx" class="py-1.5 px-2 flex justify-between">
                            <span>অতিরিক্ত: {{ x.name }}</span>
                            <span class="font-semibold">{{ fmt(x.amount) }}</span>
                        </div>
                    </div>
                </section>

                <!-- Final Profit / Loss Box -->
                <div
                    class="rounded-xl p-4 sm:p-5 border-2 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
                    :style="{
                        backgroundColor: isProfit ? '#f0fdf4' : '#fff1f2',
                        borderColor: isProfit ? '#86efac' : '#fecdd3',
                    }"
                >
                    <div class="text-xs sm:text-sm space-y-1" style="color: #334155;">
                        <div>মোট সেল: <strong>{{ fmt(summary.sales_total) }}</strong> • লাভ-লসের মোট খরচ: <strong>{{ fmt(summary.pnl_cost) }}</strong></div>
                        <div>আজকের ক্যাশ বের হয়েছে: <strong>{{ fmt(totals.today_cash_outflows) }}</strong> • স্টাফ হাজিরা বিল: <strong>{{ fmt(summary.staff_salary_accrued) }}</strong></div>
                        <div>গতকালকের ক্যাশ: <strong>{{ fmt(summary.yesterday_cash) }}</strong> → নগদ: <strong>{{ fmt(summary.current_cash) }}</strong></div>
                    </div>
                    <div class="sm:text-right">
                        <div class="text-xs font-bold" :style="{ color: isProfit ? '#065f46' : '#9f1239' }">
                            {{ isProfit ? 'দিনের নিট লাভ' : 'দিনের নিট লস' }}
                        </div>
                        <div class="text-2xl sm:text-3xl font-extrabold" :style="{ color: isProfit ? '#065f46' : '#9f1239' }">
                            {{ fmt(Math.abs(summary.net_profit || 0)) }}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
