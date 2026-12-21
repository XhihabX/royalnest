<script setup>
import { ref, computed } from 'vue';
import { Head, Link, useForm, router, usePage } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import VoiceInputButton from '@/Components/Voice/VoiceInputButton.vue';
import VoiceField from '@/Components/Voice/VoiceField.vue';
import { 
    CalendarCheck, 
    ArrowLeft, 
    Save, 
    DollarSign,
    CheckCircle2
} from 'lucide-vue-next';

const props = defineProps({
    employees: Array,
    missingAlerts: { type: Array, default: () => [] },
    date: String,
});

const page = usePage();
const dailyShiftOptions = [
    { value: 'morning', label: 'সকাল' },
    { value: 'evening', label: 'বিকাল/রাত' },
    { value: 'full_day', label: 'পুরো দিন' },
    { value: 'double', label: 'ডাবল (২x)' },
];

const attendanceDate = ref(props.date);
const voiceFeedback = ref('');

const onDateChange = () => {
    router.get('/employees/attendance/bulk', {
        date: attendanceDate.value,
    }, { preserveState: false });
};

const form = useForm({
    date: props.date,
    records: props.employees.map(emp => {
        const pref = emp.assigned_shift === 'both' ? 'full_day' : (emp.assigned_shift || 'morning');
        const defaultShift = ['morning', 'evening', 'full_day'].includes(pref) ? pref : 'morning';
        const existingAtt = emp.attendances?.[0];
        return {
            employee_id: emp.id,
            name: emp.name,
            role: emp.role,
            salary_type: emp.salary_type || 'daily',
            agreed_salary: Number(emp.agreed_salary || 0),
            assigned_shift: emp.assigned_shift || 'flexible',
            shift: existingAtt?.shift || defaultShift,
            photo_url: emp.photo_url,
            employee_id_code: emp.employee_id || ('EMP-' + emp.id),
            status: existingAtt ? existingAtt.status : 'present',
            wage_amount: existingAtt && existingAtt.wage_amount !== null && existingAtt.wage_amount !== undefined ? String(existingAtt.wage_amount) : '',
            notes: existingAtt ? (existingAtt.notes || '') : '',
        };
    }),
});

const handleVoiceApply = (parsed) => {
    const incoming = (parsed.attendance_records && parsed.attendance_records.length > 0)
        ? parsed.attendance_records
        : ((parsed.item_name || parsed.name) ? [{
            name: parsed.item_name || parsed.name,
            status: parsed.attendance_status || 'present',
            shift: parsed.shift || null,
            notes: parsed.note || '',
        }] : []);

    let updatedCount = 0;
    const updatedNames = [];

    for (const item of incoming) {
        const searchName = (item.name || '').toLowerCase().trim();
        if (!searchName) continue;
        const target = form.records.find(r => r.name.toLowerCase().includes(searchName))
            || form.records.find(r => searchName.includes(r.name.toLowerCase().split(' ')[0]))
            || (parsed.employee_id ? form.records.find(r => r.employee_id === parsed.employee_id) : null);

        if (target) {
            if (item.status) target.status = item.status;
            if (item.shift && item.shift !== 'both') target.shift = item.shift;
            if (item.notes) target.notes = item.notes;
            updatedCount++;
            updatedNames.push(target.name);
        }
    }

    if (updatedCount > 0) {
        voiceFeedback.value = `ভয়েসে ${updatedCount} জনের হাজিরা আপডেট হয়েছে: ${updatedNames.join(', ')}। নিচে "সব হাজিরা সেভ করুন" চাপুন।`;
    } else {
        voiceFeedback.value = 'কারো নাম মেলেনি। স্টাফের নাম স্পষ্ট করে আবার বলুন।';
    }
};

const defaultWageFor = (rec) => {
    const rate = rec.salary_type === 'monthly' ? (rec.agreed_salary / 30) : rec.agreed_salary;
    if (rec.status === 'present') {
        return Math.round(rec.shift === 'double' ? rate * 2 : rate);
    }
    if (rec.status === 'half_day') return Math.round(rate * 0.5);
    return 0;
};

const totalTodayWage = computed(() => {
    return form.records.reduce((sum, rec) => {
        if (rec.wage_amount !== '' && rec.wage_amount !== null && !isNaN(Number(rec.wage_amount))) {
            return sum + Number(rec.wage_amount);
        }
        return sum + defaultWageFor(rec);
    }, 0);
});

const markAll = (st) => {
    form.records.forEach(rec => {
        rec.status = st;
    });
};

const submitBulk = () => {
    form.date = attendanceDate.value;
    form.post('/employees/attendance/bulk');
};
</script>

<template>
    <AppLayout title="সবাইকে হাজিরা দিন">
        <Head title="আজকের হাজিরা — Royal Nest" />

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
                            <CalendarCheck class="w-6 h-6 text-emerald-500" />
                            <span>আজকের স্টাফ হাজিরা</span>
                        </h1>
                        <p class="text-xs text-slate-400 mt-0.5">
                            এক ক্লিকে বা মুখে বলে সবার হাজিরা দিন। যেমন: "রহিম আছে, করিম হাফ ডে, জামাল আসেনি"।
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <VoiceInputButton
                        context-type="attendance"
                        title="মুখে বলে হাজিরা দিন"
                        hint='যেমন: "রহিম আছে, করিম হাফ ডে, জামাল আসেনি, সালাম ছুটি"'
                        @apply="handleVoiceApply"
                    />

                    <div class="flex items-center bg-slate-900 border border-slate-800 rounded-xl px-3 py-1.5 text-xs min-h-[40px]">
                        <span class="text-slate-400 mr-2 font-medium">তারিখ:</span>
                        <input
                            v-model="attendanceDate"
                            @change="onDateChange"
                            type="date"
                            class="bg-transparent text-amber-400 font-mono font-bold focus:outline-none cursor-pointer"
                        />
                    </div>

                    <Link
                        href="/employees/payroll"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 border border-slate-700 text-xs font-bold transition min-h-[40px]"
                    >
                        <DollarSign class="w-4 h-4 text-amber-400" />
                        <span>বেতন রিপোর্ট</span>
                    </Link>

                    <button
                        type="button"
                        @click="submitBulk"
                        :disabled="form.processing"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs shadow-lg shadow-emerald-950 transition active:scale-95 cursor-pointer min-h-[40px]"
                    >
                        <Save class="w-4 h-4" />
                        <span>সব হাজিরা সেভ করুন</span>
                    </button>
                </div>
            </div>

            <!-- Voice Feedback -->
            <div v-if="voiceFeedback" class="p-3.5 rounded-2xl bg-amber-500/15 border border-amber-500/40 text-amber-200 text-xs font-medium flex items-center gap-2">
                <CheckCircle2 class="w-4 h-4 text-amber-400 shrink-0" />
                <span>{{ voiceFeedback }}</span>
            </div>

            <!-- Quick Batch Select & Auto P&L Total -->
            <div class="bg-slate-900 border border-slate-800 rounded-2xl p-4 flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-3">
                    <span class="text-xs font-bold text-slate-300">একসাথে সবাইকে মার্ক করুন:</span>
                    <span class="text-xs px-2.5 py-1 rounded-lg bg-emerald-500/10 border border-emerald-500/30 text-emerald-300 font-semibold">
                        আজকের মোট স্টাফ বিল: ৳{{ totalTodayWage.toLocaleString('bn-BD') }}
                    </span>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" @click="markAll('present')" class="px-3 py-1.5 rounded-xl bg-emerald-950/60 text-emerald-400 hover:bg-emerald-900/60 border border-emerald-800/40 text-xs font-bold transition cursor-pointer">
                        সবাই আছে
                    </button>
                    <button type="button" @click="markAll('half_day')" class="px-3 py-1.5 rounded-xl bg-amber-950/60 text-amber-400 hover:bg-amber-900/60 border border-amber-800/40 text-xs font-bold transition cursor-pointer">
                        সবাই হাফ ডে
                    </button>
                    <button type="button" @click="markAll('leave')" class="px-3 py-1.5 rounded-xl bg-blue-950/60 text-blue-400 hover:bg-blue-900/60 border border-blue-800/40 text-xs font-bold transition cursor-pointer">
                        সবাই ছুটি
                    </button>
                    <button type="button" @click="markAll('absent')" class="px-3 py-1.5 rounded-xl bg-rose-950/60 text-rose-400 hover:bg-rose-900/60 border border-rose-800/40 text-xs font-bold transition cursor-pointer">
                        সবাই আসেনি
                    </button>
                </div>
            </div>

            <!-- Attendance Grid -->
            <div class="bg-slate-900 border border-slate-800 rounded-3xl overflow-hidden shadow-md">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs sm:text-sm text-slate-300">
                        <thead class="bg-slate-950/70 border-b border-slate-800 text-[11px] font-bold text-slate-400">
                            <tr>
                                <th class="px-5 py-3.5">স্টাফ</th>
                                <th class="px-4 py-3.5">কাজ / পদবী</th>
                                <th class="px-4 py-3.5 text-center">শিফট</th>
                                <th class="px-4 py-3.5 text-center">হাজিরা</th>
                                <th class="px-4 py-3.5 text-center">আজকের হাজিরা (৳)</th>
                                <th class="px-5 py-3.5">নোট (মুখে বলুন বা লিখুন)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-800/60">
                            <tr v-for="rec in form.records" :key="rec.employee_id" class="hover:bg-slate-800/40 transition">
                                <td class="px-5 py-3.5">
                                    <div class="flex items-center gap-3">
                                        <div class="w-9 h-9 rounded-full bg-slate-800 border border-slate-700 flex items-center justify-center overflow-hidden shrink-0">
                                            <img v-if="rec.photo_url" :src="rec.photo_url" class="w-full h-full object-cover" />
                                            <span v-else class="text-xs font-bold text-amber-400">{{ rec.name.split(' ').map(n => n[0]).slice(0, 2).join('') }}</span>
                                        </div>
                                        <div>
                                            <span class="font-bold text-slate-100 block">{{ rec.name }}</span>
                                            <span class="text-[10px] text-amber-400 font-mono">{{ rec.employee_id_code }}</span>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 text-slate-400 text-xs">{{ rec.role }}</td>
                                <td class="px-4 py-3.5 text-center">
                                    <div class="inline-flex flex-wrap justify-center rounded-xl border border-slate-800 p-0.5 bg-slate-950 gap-0.5">
                                        <button
                                            v-for="sh in dailyShiftOptions"
                                            :key="sh.value"
                                            type="button"
                                            @click="rec.shift = sh.value; if (sh.value === 'double') rec.status = 'present';"
                                            :class="[
                                                'px-2 py-1 rounded-lg text-[11px] font-bold transition cursor-pointer',
                                                rec.shift === sh.value
                                                    ? (sh.value === 'double' ? 'bg-amber-500 text-white shadow' : 'bg-emerald-600 text-white shadow')
                                                    : 'text-slate-400 hover:text-white'
                                            ]"
                                        >
                                            {{ sh.label }}
                                        </button>
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 text-center">
                                    <div class="inline-flex rounded-xl border border-slate-800 p-0.5 bg-slate-950 gap-0.5">
                                        <button type="button" @click="rec.status = 'present'" :class="['px-2.5 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer', rec.status === 'present' ? 'bg-emerald-600 text-white shadow' : 'text-slate-400 hover:text-white']">আছে</button>
                                        <button type="button" @click="rec.status = 'half_day'" :class="['px-2.5 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer', rec.status === 'half_day' ? 'bg-amber-600 text-white shadow' : 'text-slate-400 hover:text-white']">হাফ</button>
                                        <button type="button" @click="rec.status = 'leave'" :class="['px-2.5 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer', rec.status === 'leave' ? 'bg-blue-600 text-white shadow' : 'text-slate-400 hover:text-white']">ছুটি</button>
                                        <button type="button" @click="rec.status = 'absent'" :class="['px-2.5 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer', rec.status === 'absent' ? 'bg-rose-600 text-white shadow' : 'text-slate-400 hover:text-white']">আসেনি</button>
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 text-center">
                                    <input
                                        v-model="rec.wage_amount"
                                        type="number"
                                        min="0"
                                        step="10"
                                        :placeholder="'৳' + defaultWageFor(rec)"
                                        title="খালি রাখলে অটো হাজিরা ধরবে; কম-বেশি হলে নির্দিষ্ট টাকা লিখুন"
                                        class="w-24 text-center bg-slate-950 border border-slate-800 rounded-lg px-2 py-1.5 text-xs font-mono text-amber-300 placeholder:text-slate-500 focus:outline-none focus:border-amber-500"
                                    />
                                </td>
                                <td class="px-5 py-3.5">
                                    <div class="flex items-center gap-1.5">
                                        <input
                                            v-model="rec.notes"
                                            type="text"
                                            placeholder="কিছু লিখতে চাইলে..."
                                            class="w-full bg-slate-950 border border-slate-800 rounded-lg px-2.5 py-1.5 text-xs text-slate-200 focus:outline-none focus:border-amber-500"
                                        />
                                        <VoiceField v-model="rec.notes" title="নোট বলুন" />
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Bottom Save Bar -->
            <div class="flex justify-end pt-2">
                <button
                    type="button"
                    @click="submitBulk"
                    :disabled="form.processing"
                    class="inline-flex items-center gap-2 px-6 py-3 rounded-2xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-sm shadow-xl shadow-emerald-950 transition active:scale-95 cursor-pointer"
                >
                    <Save class="w-4 h-4" />
                    <span>সব হাজিরা সেভ করুন</span>
                </button>
            </div>
        </div>
    </AppLayout>
</template>
