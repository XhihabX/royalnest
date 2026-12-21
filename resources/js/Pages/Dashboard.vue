<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import {
    Calendar,
    PlusCircle,
    FileText,
    ArrowRight,
    CalendarCheck,
    Boxes,
    Store,
    AlertCircle,
    CheckCircle2,
} from 'lucide-vue-next';

const props = defineProps({
    selectedDate: String,
    overview: {
        type: Object,
        default: () => ({
            yesterday_cash: 0,
            current_cash: 0,
            cash_outflows_total: 0,
            cash_outflow_items: [],
            sales_total: 0,
            pnl_cost_total: 0,
            net_profit: 0,
            stock_consumption_today: 0,
            staff_salary_today: 0,
            operating_expenses_today: 0,
            due_purchases_today: 0,
            old_due_paid_today: 0,
            has_saved_closing: false,
        }),
    },
    lowStockProducts: { type: Array, default: () => [] },
    supplierStats: { type: Object, default: () => ({ total_payable: 0 }) },
    staffStats: { type: Object, default: () => ({ attendance: { unmarked: 0, present: 0, total_active: 0 } }) },
});

const date = ref(props.selectedDate || new Date().toISOString().split('T')[0]);
const todayStr = new Date().toISOString().split('T')[0];

const isProfit = computed(() => Number(props.overview.net_profit || 0) >= 0);
const visibleCashItems = computed(() => (props.overview.cash_outflow_items || []).slice(0, 6));
const extraCashCount = computed(() => Math.max(0, (props.overview.cash_outflow_items || []).length - 6));

const fmt = (val) => {
    const n = Math.round(Number(val || 0));
    return (n < 0 ? '-৳' : '৳') + Math.abs(n).toLocaleString('bn-BD');
};

const changeDate = (newDate) => {
    date.value = newDate;
    router.get('/', { date: newDate }, { preserveState: false });
};
</script>

<template>
    <AppLayout title="হোম">
        <Head title="হোম — Royal Nest" />

        <div class="space-y-6">
            <!-- Header Row -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h1 class="text-xl sm:text-2xl font-bold text-white tracking-tight">আজকের হিসাব</h1>
                    <p class="text-xs sm:text-sm text-slate-400 mt-0.5">রয়্যাল নেস্ট ক্যাফে অ্যান্ড রেস্টুরেন্ট</p>
                </div>

                <div class="flex items-center gap-2 self-start sm:self-auto">
                    <button
                        v-if="date !== todayStr"
                        type="button"
                        @click="changeDate(todayStr)"
                        class="px-3 py-2 rounded-xl border border-slate-800 bg-slate-900 hover:bg-slate-800 text-xs font-medium text-slate-200 transition cursor-pointer"
                    >
                        আজ
                    </button>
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

            <!-- Gentle Attendance Reminder (only when staff unmarked) -->
            <Link
                v-if="(staffStats.attendance?.unmarked || 0) > 0"
                :href="`/employees/attendance/bulk?date=${date}`"
                class="flex items-center justify-between px-4 py-3 rounded-xl bg-amber-950 border border-amber-800 text-amber-300 text-xs sm:text-sm hover:opacity-95 transition"
            >
                <span class="flex items-center gap-2">
                    <AlertCircle class="w-4 h-4 shrink-0" />
                    <span>আজ <strong>{{ $bn(staffStats.attendance.unmarked) }}</strong> জন স্টাফের হাজিরা দেওয়া বাকি আছে</span>
                </span>
                <span class="font-semibold flex items-center gap-1 shrink-0">
                    হাজিরা দিন <ArrowRight class="w-3.5 h-3.5" />
                </span>
            </Link>

            <!-- 4 Calm Primary KPI Cards -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                <div class="bg-slate-900 border border-slate-800 rounded-2xl p-4 sm:p-5">
                    <div class="text-xs font-medium text-slate-400">গতকালকের ক্যাশ</div>
                    <div class="text-xl sm:text-2xl font-bold text-white tabular-nums mt-1.5">{{ fmt(overview.yesterday_cash) }}</div>
                </div>

                <div class="bg-slate-900 border border-slate-800 rounded-2xl p-4 sm:p-5">
                    <div class="text-xs font-medium text-slate-400">সেল</div>
                    <div class="text-xl sm:text-2xl font-bold text-emerald-400 tabular-nums mt-1.5">{{ fmt(overview.sales_total) }}</div>
                    <div v-if="Number(overview.credit_sales_today || 0) > 0" class="text-[11px] text-amber-400 mt-0.5 tabular-nums">বাকি বিক্রি: {{ fmt(overview.credit_sales_today) }}</div>
                </div>

                <div class="bg-slate-900 border border-slate-800 rounded-2xl p-4 sm:p-5">
                    <div class="text-xs font-medium text-slate-400 flex items-center justify-between">
                        <span>{{ isProfit ? 'লাভ' : 'লস' }}</span>
                        <CheckCircle2 v-if="overview.has_saved_closing" class="w-3.5 h-3.5 text-emerald-400" title="ক্লোজিং শিট সেভ করা" />
                    </div>
                    <div
                        class="text-xl sm:text-2xl font-bold tabular-nums mt-1.5"
                        :class="isProfit ? 'text-emerald-400' : 'text-rose-400'"
                    >
                        {{ fmt(Math.abs(overview.net_profit || 0)) }}
                    </div>
                </div>

                <div class="bg-slate-900 border border-slate-800 rounded-2xl p-4 sm:p-5">
                    <div class="text-xs font-medium text-slate-400">নগদ (বর্তমান)</div>
                    <div class="text-xl sm:text-2xl font-bold text-white tabular-nums mt-1.5">{{ fmt(overview.current_cash) }}</div>
                </div>
            </div>

            <!-- 2 Clear Primary Actions -->
            <div class="grid grid-cols-2 gap-3 sm:max-w-md">
                <Link
                    :href="`/daily-costs?date=${date}`"
                    class="inline-flex items-center justify-center gap-2 px-4 py-3 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 font-semibold text-sm transition"
                >
                    <PlusCircle class="w-4 h-4" />
                    <span>বাজার ও খরচ এন্ট্রি</span>
                </Link>
                <Link
                    :href="`/reports/daily-summary?date=${date}`"
                    class="inline-flex items-center justify-center gap-2 px-4 py-3 rounded-xl bg-slate-900 border border-slate-800 hover:bg-slate-800 text-white font-semibold text-sm transition"
                >
                    <FileText class="w-4 h-4 text-slate-400" />
                    <span>দৈনিক রিপোর্ট</span>
                </Link>
            </div>

            <!-- THE TWO UNMISTAKABLE LISTS -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 sm:gap-5">
                <!-- LIST 1: Sales Calculation List (Cash Outflows Today) -->
                <section class="bg-slate-900 border border-slate-800 rounded-2xl flex flex-col">
                    <div class="p-5 pb-4 border-b border-slate-800 flex items-start justify-between gap-3">
                        <div>
                            <h2 class="text-sm sm:text-base font-bold text-white">১. সেল বের করার লিস্ট</h2>
                            <p class="text-xs text-slate-400 mt-0.5">আজ ক্যাশ বাক্স থেকে যে টাকা বাস্তবে বের হয়েছে</p>
                        </div>
                        <div class="text-right shrink-0">
                            <div class="text-base sm:text-lg font-bold text-white tabular-nums">{{ fmt(overview.cash_outflows_total) }}</div>
                            <div class="text-[11px] text-slate-400">{{ $bn(overview.cash_outflow_items?.length || 0) }}টি আইটেম</div>
                        </div>
                    </div>

                    <div class="p-5 py-3 flex-1">
                        <div v-if="visibleCashItems.length" class="divide-y divide-slate-800/70">
                            <div v-for="item in visibleCashItems" :key="item.id" class="py-2.5 flex items-center justify-between gap-3 text-xs sm:text-sm">
                                <span class="text-slate-200 truncate">{{ item.label }}</span>
                                <span class="font-medium text-white tabular-nums shrink-0">{{ fmt(item.amount) }}</span>
                            </div>
                        </div>
                        <p v-else class="py-8 text-center text-xs text-slate-400">আজ এখনো ক্যাশ থেকে কোনো টাকা বের হয়নি।</p>
                        <div v-if="extraCashCount > 0" class="pt-2 text-xs text-slate-400 text-center">
                            + আরও {{ $bn(extraCashCount) }}টি এন্ট্রি
                        </div>
                    </div>

                    <div class="px-5 py-3.5 border-t border-slate-800 bg-slate-950/40 rounded-b-2xl flex items-center justify-between gap-2 text-xs">
                        <span class="text-slate-400 truncate">সেল = (নগদ + এই লিস্ট) − গতকালকের ক্যাশ</span>
                        <Link :href="`/calculator?date=${date}`" class="font-semibold text-amber-400 hover:underline shrink-0 flex items-center gap-1">
                            হিসাব <ArrowRight class="w-3.5 h-3.5" />
                        </Link>
                    </div>
                </section>

                <!-- LIST 2: Profit & Loss Cost List -->
                <section class="bg-slate-900 border border-slate-800 rounded-2xl flex flex-col">
                    <div class="p-5 pb-4 border-b border-slate-800 flex items-start justify-between gap-3">
                        <div>
                            <h2 class="text-sm sm:text-base font-bold text-white">২. লাভ-লসের খরচের লিস্ট</h2>
                            <p class="text-xs text-slate-400 mt-0.5">আজকের প্রকৃত খরচ (পুরানো বিল শোধ বাদ)</p>
                        </div>
                        <div class="text-right shrink-0">
                            <div class="text-base sm:text-lg font-bold text-white tabular-nums">{{ fmt(overview.pnl_cost_total) }}</div>
                            <div class="text-[11px] text-slate-400">{{ overview.has_saved_closing ? 'বাছাইকৃত' : 'অটো হিসাব' }}</div>
                        </div>
                    </div>

                    <div class="p-5 py-3 flex-1 divide-y divide-slate-800/70 text-xs sm:text-sm">
                        <div class="py-3 flex items-center justify-between">
                            <span class="text-slate-200">স্টক থেকে ব্যবহার (FIFO)</span>
                            <span class="font-medium text-white tabular-nums">{{ fmt(overview.stock_consumption_today) }}</span>
                        </div>
                        <div class="py-3 flex items-center justify-between">
                            <span class="text-slate-200">আজকের স্টাফ হাজিরা বিল</span>
                            <span class="font-medium text-white tabular-nums">{{ fmt(overview.staff_salary_today) }}</span>
                        </div>
                        <div class="py-3 flex items-center justify-between">
                            <span class="text-slate-200">সাধারণ খরচ (বিল, গ্যাস, নাস্তা)</span>
                            <span class="font-medium text-white tabular-nums">{{ fmt(overview.operating_expenses_today) }}</span>
                        </div>
                        <div class="py-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-400">
                            <span>বাকিতে কেনা: <strong class="text-slate-200 tabular-nums">{{ fmt(overview.due_purchases_today) }}</strong></span>
                            <span>পুরানো বিল শোধ: <strong class="text-slate-200 tabular-nums">{{ fmt(overview.old_due_paid_today) }}</strong></span>
                        </div>
                    </div>

                    <div class="px-5 py-3.5 border-t border-slate-800 bg-slate-950/40 rounded-b-2xl flex items-center justify-between gap-2 text-xs">
                        <span class="text-slate-400 truncate">লাভ/লস = সেল − এই লিস্ট</span>
                        <Link :href="`/calculator?date=${date}`" class="font-semibold text-amber-400 hover:underline shrink-0 flex items-center gap-1">
                            বাছাই ও প্রিসেট <ArrowRight class="w-3.5 h-3.5" />
                        </Link>
                    </div>
                </section>
            </div>

            <!-- Quiet 3-Tile Operations Footer -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <Link :href="`/employees/attendance/bulk?date=${date}`" class="bg-slate-900 border border-slate-800 hover:bg-slate-800/40 rounded-xl p-4 flex items-center justify-between transition">
                    <div class="flex items-center gap-3">
                        <CalendarCheck class="w-5 h-5 text-slate-400" />
                        <div>
                            <div class="text-xs sm:text-sm font-semibold text-white">আজকের হাজিরা</div>
                            <div class="text-[11px] text-slate-400">উপস্থিত {{ $bn(staffStats.attendance?.present || 0) }} / {{ $bn(staffStats.attendance?.total_active || 0) }}</div>
                        </div>
                    </div>
                    <ArrowRight class="w-4 h-4 text-slate-400" />
                </Link>

                <Link href="/products" class="bg-slate-900 border border-slate-800 hover:bg-slate-800/40 rounded-xl p-4 flex items-center justify-between transition">
                    <div class="flex items-center gap-3">
                        <Boxes class="w-5 h-5 text-slate-400" />
                        <div>
                            <div class="text-xs sm:text-sm font-semibold text-white">স্টক ও মালপত্র</div>
                            <div class="text-[11px]" :class="lowStockProducts.length ? 'text-rose-400' : 'text-slate-400'">
                                {{ lowStockProducts.length ? $bn(lowStockProducts.length) + 'টি পণ্য কমে গেছে' : 'সব স্টক ঠিক আছে' }}
                            </div>
                        </div>
                    </div>
                    <ArrowRight class="w-4 h-4 text-slate-400" />
                </Link>

                <Link href="/suppliers/active" class="bg-slate-900 border border-slate-800 hover:bg-slate-800/40 rounded-xl p-4 flex items-center justify-between transition">
                    <div class="flex items-center gap-3">
                        <Store class="w-5 h-5 text-slate-400" />
                        <div>
                            <div class="text-xs sm:text-sm font-semibold text-white">মহাজন ও বাকি</div>
                            <div class="text-[11px] text-slate-400 tabular-nums">মোট বাকি: {{ fmt(supplierStats.total_payable) }}</div>
                        </div>
                    </div>
                    <ArrowRight class="w-4 h-4 text-slate-400" />
                </Link>
            </div>
        </div>
    </AppLayout>
</template>
