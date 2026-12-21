<script setup>
import { ref, computed } from 'vue';
import { Head, Link, useForm, router, usePage } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import CameraCapture from '../../Components/CameraCapture.vue';
import VoiceInputButton from '@/Components/Voice/VoiceInputButton.vue';
import VoiceField from '@/Components/Voice/VoiceField.vue';
import QuickAddOption from '@/Components/QuickAddOption.vue';
import { 
    Users, 
    Plus, 
    CalendarCheck, 
    DollarSign, 
    Search, 
    Phone, 
    Camera, 
    IdCard, 
    X, 
    Eye, 
    CheckCircle2, 
    AlertCircle, 
    Clock, 
    Send,
    Lock,
    ArrowUpRight,
    Pencil,
    Trash2,
    Sliders
} from 'lucide-vue-next';

const props = defineProps({
    employees: Array,
    accounts: Array,
    stats: Object,
    missingAlerts: { type: Array, default: () => [] },
    payrollSummary: { type: Object, default: () => ({ rows: [], totals: {} }) },
    selectedDate: String,
    selectedMonth: String,
    nextEmployeeId: String,
    filters: Object,
});

const page = usePage();
const appOptions = computed(() => page.props.appOptions || {});
const staffRoles = computed(() => appOptions.value.staff_roles || [
    'বাবুর্চি',
    'বাবুর্চির হেল্পার',
    'রুটির কারিগর',
    'রুটির হেল্পার',
    'পরোটার কারিগর',
    'পরোটার হেল্পার',
    'হান্ডিওয়ালা',
    'গ্লাস বয়',
    'প্লেট বয়',
    'পার্সেল বয়',
    'ওয়েটার',
    'ক্লিনার',
    'কারিগর',
    'হেল্পার',
    'ক্যাশিয়ার',
    'ম্যানেজার',
]);
const staffDepartments = computed(() => appOptions.value.staff_departments || [
    { value: 'kitchen', label: 'কিচেন / রান্নাঘর', icon: '🍳' },
    { value: 'service', label: 'সার্ভিস / ওয়েটার', icon: '🛎️' },
    { value: 'cleaning', label: 'ক্লিনিং', icon: '🧹' },
    { value: 'cashier', label: 'ক্যাশ কাউন্টার', icon: '💵' },
    { value: 'management', label: 'ম্যানেজমেন্ট', icon: '👔' },
]);
const staffShifts = computed(() => appOptions.value.staff_shifts || [
    { value: 'morning', label: 'সকাল' },
    { value: 'evening', label: 'বিকাল / রাত' },
    { value: 'full_day', label: 'পুরো দিন' },
]);

const payrollByEmpId = computed(() => {
    const map = {};
    for (const row of (props.payrollSummary?.rows || [])) {
        map[row.id] = row;
    }
    return map;
});

const search = ref(props.filters?.search || '');
const status = ref(props.filters?.status || 'active');
const department = ref(props.filters?.department || 'all');
const currentDate = ref(props.selectedDate);

const showEmployeeModal = ref(false);
const editingEmployeeId = ref(null);
const showCameraModal = ref(false);
const cameraTarget = ref('photo');
const showImageModal = ref(false);
const viewImageUrl = ref('');
const viewImageTitle = ref('');

const empForm = useForm({
    employee_id: props.nextEmployeeId,
    name: '',
    phone: '',
    alternative_phone: '',
    nid_number: '',
    emergency_contact: '',
    address: '',
    role: '',
    department: 'kitchen',
    tags: '',
    joining_date: new Date().toISOString().split('T')[0],
    salary_type: 'daily',
    agreed_salary: '',
    assigned_shift: 'flexible',
    held_salary_days: 0,
    held_salary_amount: 0,
    initial_advance: 0,
    payment_account_id: props.accounts?.length > 0 ? props.accounts[0].id : '',
    hourly_rate: '',
    status: 'active',
    notes: '',
    photo: null,
    nid_photo: null,
});

const openAddModal = () => {
    editingEmployeeId.value = null;
    empForm.reset();
    empForm.clearErrors();
    empForm.employee_id = props.nextEmployeeId;
    empForm.department = staffDepartments.value[0]?.value || 'kitchen';
    empForm.assigned_shift = 'flexible';
    empForm.joining_date = new Date().toISOString().split('T')[0];
    empForm.payment_account_id = props.accounts?.length > 0 ? props.accounts[0].id : '';
    showEmployeeModal.value = true;
};

const openEditModal = (emp) => {
    editingEmployeeId.value = emp.id;
    empForm.clearErrors();
    empForm.employee_id = emp.employee_id || '';
    empForm.name = emp.name || '';
    empForm.phone = emp.phone || '';
    empForm.alternative_phone = emp.alternative_phone || '';
    empForm.nid_number = emp.nid_number || '';
    empForm.emergency_contact = emp.emergency_contact || '';
    empForm.address = emp.address || '';
    empForm.role = emp.role || '';
    empForm.department = emp.department || 'kitchen';
    empForm.tags = emp.tags || '';
    empForm.joining_date = emp.joining_date || new Date().toISOString().split('T')[0];
    empForm.salary_type = emp.salary_type || 'daily';
    empForm.agreed_salary = emp.agreed_salary || '';
    empForm.assigned_shift = emp.assigned_shift || 'morning';
    empForm.held_salary_days = emp.held_salary_days || 0;
    empForm.held_salary_amount = emp.held_salary_amount || 0;
    empForm.initial_advance = 0;
    empForm.status = emp.status || 'active';
    empForm.notes = emp.notes || '';
    empForm.photo = null;
    empForm.nid_photo = null;
    showEmployeeModal.value = true;
};

const handleVoiceApply = (parsed) => {
    openAddModal();
    if (parsed.item_name) empForm.name = parsed.item_name;
    if (parsed.role) empForm.role = parsed.role;
    if (parsed.phone) empForm.phone = parsed.phone;
    if (parsed.amount) empForm.agreed_salary = parsed.amount;
    if (parsed.shift) empForm.assigned_shift = parsed.shift;
};

const applyFilters = () => {
    router.get('/employees', {
        search: search.value || undefined,
        status: status.value !== 'all' ? status.value : undefined,
        department: department.value !== 'all' ? department.value : undefined,
        date: currentDate.value,
    }, { preserveState: true, replace: true });
};

const selectDepartment = (dept) => {
    department.value = dept;
    applyFilters();
};

const onDateChange = () => {
    applyFilters();
};

const openCamera = (target) => {
    cameraTarget.value = target;
    showCameraModal.value = true;
};

const onPhotoCaptured = (base64) => {
    if (cameraTarget.value === 'photo') {
        empForm.photo = base64;
    } else if (cameraTarget.value === 'nid') {
        empForm.nid_photo = base64;
    }
};

const viewFullImage = (url, title) => {
    viewImageUrl.value = url;
    viewImageTitle.value = title;
    showImageModal.value = true;
};

// Quick Attendance Confirmation Modal (prevents accidental 1-click saves)
const showAttConfirmModal = ref(false);
const attTargetEmp = ref(null);
const attForm = useForm({
    employee_id: '',
    attendance_date: '',
    status: 'present',
    shift: 'morning',
    wage_amount: '',
    notes: '',
});

const openAttendanceConfirm = (emp, preset) => {
    attTargetEmp.value = emp;
    attForm.clearErrors();
    const existing = emp.attendances?.[0];
    const prefShift = emp.assigned_shift === 'both' ? 'full_day' : (emp.assigned_shift || 'morning');
    const baseShift = ['morning', 'evening', 'full_day'].includes(prefShift) ? prefShift : 'morning';

    attForm.employee_id = emp.id;
    attForm.attendance_date = currentDate.value;
    if (preset === 'double') {
        attForm.status = 'present';
        attForm.shift = 'double';
    } else {
        attForm.status = preset; // 'present' | 'half_day' | 'absent'
        attForm.shift = existing && existing.shift && existing.shift !== 'double' ? existing.shift : baseShift;
    }
    attForm.wage_amount = existing && existing.wage_amount !== null && existing.wage_amount !== undefined && preset === getShortcutState(emp)
        ? String(existing.wage_amount)
        : '';
    attForm.notes = existing?.notes || '';
    showAttConfirmModal.value = true;
};

const attAutoWage = computed(() => {
    if (!attTargetEmp.value) return 0;
    const base = attTargetEmp.value.salary_type === 'monthly'
        ? Number(attTargetEmp.value.agreed_salary || 0) / 30
        : Number(attTargetEmp.value.agreed_salary || 0);
    if (attForm.status === 'present') {
        return Math.round(attForm.shift === 'double' ? base * 2 : base);
    }
    if (attForm.status === 'half_day') return Math.round(base * 0.5);
    return 0;
});

const confirmMarkAttendance = () => {
    attForm.post('/employees/attendance', {
        preserveScroll: true,
        onSuccess: () => {
            showAttConfirmModal.value = false;
            attTargetEmp.value = null;
        },
    });
};

const getShortcutState = (emp) => {
    const att = emp.attendances?.[0];
    if (!att) return 'none';
    if (att.status === 'present' && att.shift === 'double') return 'double';
    return att.status;
};

const deleteEmployee = (emp) => {
    if (!confirm(`"${emp.name}" কে তালিকা থেকে বাদ দেবেন? (পরে Recycle Bin থেকে ফেরত আনা যাবে)`)) return;
    router.delete(`/employees/${emp.id}`, { preserveScroll: true });
};

const submitEmployee = () => {
    if (editingEmployeeId.value) {
        empForm.put(`/employees/${editingEmployeeId.value}`, {
            onSuccess: () => {
                showEmployeeModal.value = false;
                editingEmployeeId.value = null;
                empForm.reset();
            },
        });
    } else {
        empForm.post('/employees', {
            onSuccess: () => {
                showEmployeeModal.value = false;
                empForm.reset();
            },
        });
    }
};

const getDeptLabel = (val) => {
    const found = staffDepartments.value.find(d => d.value === val);
    return found ? `${found.icon || ''} ${found.label}` : val;
};

const getShiftLabel = (val) => {
    if (!val || val === 'flexible') return 'হাজিরায় ঠিক হবে';
    if (val === 'both' || val === 'full_day') return 'পুরো দিন';
    if (val === 'double') return 'ডাবল (২x)';
    const found = staffShifts.value.find(s => s.value === val);
    return found ? found.label : val;
};
</script>

<template>
    <AppLayout title="স্টাফ ও বেতন">
        <Head title="স্টাফ, হাজিরা ও বেতন — Royal Nest" />

        <div class="space-y-6">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-slate-800 pb-4">
                <div>
                    <h1 class="text-xl sm:text-2xl font-black text-white tracking-tight flex items-center gap-2.5">
                        <Users class="w-6 h-6 text-amber-500" />
                        <span>স্টাফ, হাজিরা ও বেতন হিসাব</span>
                    </h1>
                    <p class="text-xs text-slate-400 mt-1">
                        স্টাফদের প্রোফাইল, রোজকার হাজিরা, কে কয়দিন কাজ করেছে, কত পেয়েছে ও কত বাকি — সব এখান থেকে দেখুন। (স্টাফদের কোনো লগইন লাগবে না)
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <VoiceInputButton
                        context-type="employees"
                        title="মুখে বলে স্টাফ যোগ করুন"
                        hint='যেমন: "করিম, শেফ, ফোন ০১৭১২৩৪৫৬৭৮, বেতন ১৫০০০ টাকা"'
                        @apply="handleVoiceApply"
                    />

                    <Link
                        href="/employees/attendance/bulk"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-emerald-600/20 hover:bg-emerald-600/30 text-emerald-300 border border-emerald-500/40 text-xs font-bold transition shadow active:scale-95 min-h-[40px]"
                    >
                        <CalendarCheck class="w-4 h-4 text-emerald-400" />
                        <span>আজকের হাজিরা</span>
                    </Link>

                    <Link
                        href="/employees/payroll"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-amber-300 border border-amber-500/30 text-xs font-bold transition shadow active:scale-95 min-h-[40px]"
                    >
                        <DollarSign class="w-4 h-4 text-amber-400" />
                        <span>মাসিক বেতন রিপোর্ট</span>
                    </Link>

                    <button
                        type="button"
                        @click="openAddModal"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-extrabold text-xs shadow-lg shadow-amber-500/15 transition active:scale-95 shrink-0 cursor-pointer min-h-[40px]"
                    >
                        <Plus class="w-4 h-4" />
                        <span>নতুন স্টাফ</span>
                    </button>
                </div>
            </div>

            <!-- Stats Bar -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 sm:gap-4">
                <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-3.5 flex items-center justify-between">
                    <div>
                        <span class="text-xs font-medium text-slate-400 block">চালু স্টাফ</span>
                        <span class="text-xl sm:text-2xl font-black font-mono text-emerald-400 mt-0.5 block">{{ $bn(stats.active_staff) }} জন</span>
                    </div>
                    <div class="w-9 h-9 rounded-xl bg-emerald-500/10 border border-emerald-500/20 flex items-center justify-center text-emerald-400">
                        <CheckCircle2 class="w-5 h-5" />
                    </div>
                </div>

                <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-3.5 flex items-center justify-between">
                    <div>
                        <span class="text-xs font-medium text-amber-400 block">আজ হাজিরা বাকি</span>
                        <span class="text-xl sm:text-2xl font-black font-mono text-amber-400 mt-0.5 block">{{ $bn(stats.unmarked_today) }} টি</span>
                    </div>
                    <div class="w-9 h-9 rounded-xl bg-amber-500/10 border border-amber-500/20 flex items-center justify-center text-amber-400">
                        <Clock class="w-5 h-5" />
                    </div>
                </div>

                <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-3.5 flex items-center justify-between">
                    <div>
                        <span class="text-xs font-medium text-rose-400 block">এই মাসে বাকি বেতন</span>
                        <span class="text-xl sm:text-2xl font-black font-mono text-rose-400 mt-0.5 block">৳ {{ Number(payrollSummary?.totals?.total_due || 0).toLocaleString('bn-BD') }}</span>
                    </div>
                    <div class="w-9 h-9 rounded-xl bg-rose-500/10 border border-rose-500/20 flex items-center justify-center text-rose-400">
                        <DollarSign class="w-5 h-5" />
                    </div>
                </div>

                <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-3.5 flex items-center justify-between">
                    <div>
                        <span class="text-xs font-medium text-amber-300 block">মোট অ্যাডভান্স বাকি</span>
                        <span class="text-xl sm:text-2xl font-black font-mono text-amber-300 mt-0.5 block">৳ {{ Number(stats.total_advances || 0).toLocaleString('bn-BD') }}</span>
                    </div>
                    <div class="w-9 h-9 rounded-xl bg-amber-500/10 border border-amber-500/20 flex items-center justify-center text-amber-400">
                        <Send class="w-5 h-5" />
                    </div>
                </div>
            </div>

            <!-- Dynamic Department Filter Tabs + Quick Customize Link -->
            <div class="flex items-center justify-between gap-2 flex-wrap">
                <div class="flex items-center gap-1.5 overflow-x-auto pb-1 scrollbar-none">
                    <button
                        type="button"
                        @click="selectDepartment('all')"
                        :class="[
                            'px-3.5 py-1.5 rounded-xl text-xs font-bold transition shrink-0 cursor-pointer',
                            department === 'all' ? 'bg-amber-500 text-slate-950 shadow-md' : 'bg-slate-900 border border-slate-800 text-slate-400 hover:text-white'
                        ]"
                    >
                        সবাই
                    </button>
                    <button
                        v-for="dept in staffDepartments"
                        :key="dept.value"
                        type="button"
                        @click="selectDepartment(dept.value)"
                        :class="[
                            'px-3.5 py-1.5 rounded-xl text-xs font-bold transition shrink-0 cursor-pointer',
                            department === dept.value ? 'bg-amber-500 text-slate-950 shadow-md' : 'bg-slate-900 border border-slate-800 text-slate-400 hover:text-white'
                        ]"
                    >
                        {{ dept.icon }} {{ dept.label }}
                    </button>
                </div>

                <Link
                    href="/settings"
                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-slate-900 hover:bg-slate-800 border border-slate-800 text-[11px] font-bold text-amber-400 transition shrink-0"
                >
                    <Sliders class="w-3.5 h-3.5" />
                    <span>পদবী / বিভাগ কাস্টমাইজ করুন</span>
                </Link>
            </div>

            <!-- Search & Date Filter Bar -->
            <div class="flex flex-wrap items-center gap-3">
                <div class="relative flex-1 min-w-[200px] max-w-sm flex items-center gap-1.5">
                    <div class="relative flex-1">
                        <Search class="w-4 h-4 text-slate-500 absolute left-3.5 top-1/2 -translate-y-1/2" />
                        <input
                            v-model="search"
                            @input="applyFilters"
                            type="text"
                            placeholder="নাম, আইডি বা ফোন খুঁজুন..."
                            class="w-full bg-slate-900 border border-slate-800 rounded-xl pl-10 pr-3 py-2 text-xs text-slate-200 placeholder-slate-500 focus:outline-none focus:border-amber-500"
                        />
                    </div>
                    <VoiceField v-model="search" @spoken="applyFilters" title="নাম বলে খুঁজুন" />
                </div>

                <select
                    v-model="status"
                    @change="applyFilters"
                    class="bg-slate-900 border border-slate-800 rounded-xl px-3 py-2 text-xs text-slate-300 focus:outline-none focus:border-amber-500"
                >
                    <option value="all">সব অবস্থা</option>
                    <option value="active">চালু স্টাফ</option>
                    <option value="on_leave">ছুটিতে</option>
                    <option value="inactive">বন্ধ</option>
                    <option value="archived">পুরনো</option>
                </select>

                <div class="flex items-center bg-slate-900 border border-slate-800 rounded-xl px-3 py-1.5 text-xs">
                    <span class="text-slate-400 mr-2 font-medium">হাজিরার তারিখ:</span>
                    <input
                        v-model="currentDate"
                        @change="onDateChange"
                        type="date"
                        class="bg-transparent text-amber-400 font-mono font-bold focus:outline-none cursor-pointer"
                    />
                </div>
            </div>

            <!-- Missing Attendance Alerts (1-Tap Clear!) -->
            <div v-if="missingAlerts && missingAlerts.length > 0" class="bg-amber-500/10 border border-amber-500/40 rounded-2xl p-4 space-y-3">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <AlertCircle class="w-5 h-5 text-amber-400 shrink-0" />
                        <h3 class="text-xs sm:text-sm font-bold text-amber-200">
                            আজ ({{ currentDate }}) {{ $bn(missingAlerts.length) }}টি শিফটের হাজিরা বাকি আছে
                        </h3>
                    </div>
                    <Link href="/employees/attendance/bulk" class="text-xs font-bold text-amber-400 hover:underline flex items-center gap-1">
                        <span>একসাথে দিন</span>
                        <ArrowUpRight class="w-3.5 h-3.5" />
                    </Link>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                    <div
                        v-for="alert in missingAlerts"
                        :key="alert.employee_id + '-' + alert.missing_shift"
                        class="bg-slate-900 border border-slate-800 rounded-xl p-2.5 flex items-center justify-between gap-2 text-xs"
                    >
                        <div>
                            <span class="font-bold text-white block">{{ alert.name }}</span>
                            <span class="text-[11px] text-amber-400 font-medium">{{ alert.shift_label }}</span>
                            <span class="text-[10px] text-slate-500 block">{{ alert.role }}</span>
                        </div>
                        <div class="flex items-center gap-1">
                            <button type="button" @click="markAttendance(alert.employee_id, 'present', alert.missing_shift)" class="px-2 py-1 rounded bg-emerald-500/20 text-emerald-400 hover:bg-emerald-500/30 font-bold text-[11px] transition cursor-pointer">আছে</button>
                            <button type="button" @click="markAttendance(alert.employee_id, 'half_day', alert.missing_shift)" class="px-2 py-1 rounded bg-amber-500/20 text-amber-400 hover:bg-amber-500/30 font-bold text-[11px] transition cursor-pointer">হাফ</button>
                            <button type="button" @click="markAttendance(alert.employee_id, 'absent', alert.missing_shift)" class="px-2 py-1 rounded bg-rose-500/20 text-rose-400 hover:bg-rose-500/30 font-bold text-[11px] transition cursor-pointer">আসেনি</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Staff Directory Table -->
            <div class="bg-slate-900/90 border border-slate-800 rounded-3xl overflow-hidden shadow-md">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs sm:text-sm text-slate-300">
                        <thead class="bg-slate-950/70 border-b border-slate-800 text-[11px] font-bold text-slate-400">
                            <tr>
                                <th class="px-4 py-3.5">স্টাফ</th>
                                <th class="px-3 py-3.5">পদবী ও শিফট</th>
                                <th class="px-3 py-3.5 text-right">বেতন ও এই মাসের হিসাব</th>
                                <th class="px-3 py-3.5 text-center">আজকের হাজিরা</th>
                                <th class="px-4 py-3.5 text-right">কাজ</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-800/60">
                            <tr v-for="emp in employees" :key="emp.id" class="hover:bg-slate-800/40 transition">
                                <td class="px-4 py-3.5">
                                    <div class="flex items-center gap-3">
                                        <div
                                            @click="emp.photo_url ? viewFullImage(emp.photo_url, emp.name) : null"
                                            :class="['w-10 h-10 rounded-full border border-slate-700 overflow-hidden flex items-center justify-center bg-slate-800 shrink-0', emp.photo_url ? 'cursor-pointer hover:border-amber-400' : '']"
                                        >
                                            <img v-if="emp.photo_url" :src="emp.photo_url" :alt="emp.name" class="w-full h-full object-cover" />
                                            <span v-else class="text-xs font-bold text-amber-400">
                                                {{ emp.name.split(' ').map(n => n[0]).slice(0, 2).join('') }}
                                            </span>
                                        </div>
                                        <div>
                                            <div class="font-bold text-slate-100 flex items-center gap-1.5 text-sm">
                                                <Link :href="`/employees/${emp.id}/profile`" class="hover:text-amber-400 hover:underline">
                                                    {{ emp.name }}
                                                </Link>
                                                <span class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-slate-800 text-amber-400 border border-slate-700">
                                                    {{ emp.employee_id || ('EMP-' + emp.id) }}
                                                </span>
                                            </div>
                                            <div class="flex items-center gap-2 mt-0.5 text-[11px] text-slate-400">
                                                <a v-if="emp.phone" :href="'tel:' + emp.phone" class="font-mono text-amber-400/90 hover:underline flex items-center gap-1">
                                                    <Phone class="w-3 h-3" />{{ emp.phone }}
                                                </a>
                                                <button
                                                    v-if="emp.nid_photo_url"
                                                    type="button"
                                                    @click="viewFullImage(emp.nid_photo_url, emp.name + ' — NID')"
                                                    class="text-[10px] px-1.5 py-0.2 rounded bg-amber-500/10 text-amber-400 border border-amber-500/30 cursor-pointer"
                                                >
                                                    NID
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </td>

                                <td class="px-3 py-3.5">
                                    <span class="font-bold text-slate-200 block text-xs">{{ emp.role }}</span>
                                    <div class="flex flex-wrap items-center gap-1 mt-1">
                                        <span class="px-2 py-0.5 rounded-lg text-[10px] font-semibold bg-slate-800 text-slate-300 border border-slate-700">
                                            {{ getDeptLabel(emp.department) }}
                                        </span>
                                        <span class="px-2 py-0.5 rounded-lg text-[10px] font-semibold bg-amber-500/10 text-amber-300 border border-amber-500/20">
                                            {{ getShiftLabel(emp.assigned_shift) }}
                                        </span>
                                        <span v-if="emp.held_salary_days > 0" class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded text-[10px] bg-slate-950 text-amber-400 border border-amber-500/30">
                                            <Lock class="w-2.5 h-2.5" /> {{ $bn(emp.held_salary_days) }} দিন হোল্ড
                                        </span>
                                    </div>
                                </td>

                                <td class="px-3 py-3.5 text-right">
                                    <div class="font-mono font-bold text-white text-sm">
                                        ৳{{ Number(emp.agreed_salary).toLocaleString('bn-BD') }}
                                        <span class="text-[10px] text-slate-400 font-normal">/{{ emp.salary_type === 'daily' ? 'দিন' : 'মাস' }}</span>
                                    </div>
                                    <div v-if="payrollByEmpId[emp.id]" class="text-[11px] font-mono mt-1 space-y-0.5">
                                        <div class="text-slate-400">
                                            কাজ: <strong class="text-emerald-400">{{ $bnNum(payrollByEmpId[emp.id].effective_days) }} দিন</strong> •
                                            পেয়েছে: <strong class="text-emerald-300">৳{{ payrollByEmpId[emp.id].paid_this_month.toLocaleString('bn-BD') }}</strong>
                                        </div>
                                        <div :class="payrollByEmpId[emp.id].remaining_due > 0 ? 'text-rose-400 font-bold' : 'text-emerald-400'">
                                            বাকি: ৳{{ payrollByEmpId[emp.id].remaining_due.toLocaleString('bn-BD') }}
                                        </div>
                                    </div>
                                </td>

                                <td class="px-3 py-3.5 text-center">
                                    <div class="inline-flex rounded-xl border border-slate-800 p-0.5 bg-slate-950 gap-0.5">
                                        <button type="button" @click="openAttendanceConfirm(emp, 'present')" :class="['px-2.5 py-1 rounded-lg text-xs font-bold transition cursor-pointer', getShortcutState(emp) === 'present' ? 'bg-emerald-600 text-white shadow' : 'text-slate-400 hover:text-white']" title="আছে (১ শিফট / ১২ ঘণ্টা)">আছে</button>
                                        <button type="button" @click="openAttendanceConfirm(emp, 'half_day')" :class="['px-2 py-1 rounded-lg text-xs font-bold transition cursor-pointer', getShortcutState(emp) === 'half_day' ? 'bg-amber-600 text-white shadow' : 'text-slate-400 hover:text-white']" title="হাফ ডে">হাফ</button>
                                        <button type="button" @click="openAttendanceConfirm(emp, 'double')" :class="['px-2 py-1 rounded-lg text-xs font-bold transition cursor-pointer', getShortcutState(emp) === 'double' ? 'bg-amber-500 text-white shadow' : 'text-slate-400 hover:text-white']" title="ডাবল ডিউটি (২x)">ডাবল</button>
                                        <button type="button" @click="openAttendanceConfirm(emp, 'absent')" :class="['px-2 py-1 rounded-lg text-xs font-bold transition cursor-pointer', getShortcutState(emp) === 'absent' ? 'bg-rose-600 text-white shadow' : 'text-slate-400 hover:text-white']" title="আসেনি">আসেনি</button>
                                    </div>
                                    <div v-if="emp.attendances?.[0]?.wage_amount !== null && emp.attendances?.[0]?.wage_amount !== undefined" class="text-[10px] text-amber-400 font-semibold mt-1 tabular-nums">
                                        কাস্টম: {{ $tk(emp.attendances[0].wage_amount) }}
                                    </div>
                                </td>

                                <td class="px-4 py-3.5 text-right">
                                    <div class="flex items-center justify-end gap-1.5">
                                        <Link
                                            :href="`/employees/${emp.id}/profile`"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-200 border border-slate-700 text-xs font-bold transition"
                                        >
                                            <Eye class="w-3.5 h-3.5 text-amber-400" />
                                            <span>রিপোর্ট</span>
                                        </Link>
                                        <button
                                            type="button"
                                            @click="openEditModal(emp)"
                                            class="p-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 border border-slate-700 cursor-pointer"
                                            title="এডিট করুন"
                                        >
                                            <Pencil class="w-3.5 h-3.5 text-cyan-400" />
                                        </button>
                                        <button
                                            type="button"
                                            @click="deleteEmployee(emp)"
                                            class="p-1.5 rounded-lg bg-slate-800 hover:bg-rose-950/60 text-slate-400 hover:text-rose-400 border border-slate-700 cursor-pointer"
                                            title="ডিলিট করুন"
                                        >
                                            <Trash2 class="w-3.5 h-3.5" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="employees.length === 0">
                                <td colspan="5" class="px-5 py-10 text-center text-slate-500 text-xs">
                                    এখনো কোনো স্টাফ যোগ করা হয়নি। উপরে "+ নতুন স্টাফ" চাপুন।
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Modal: Add / Edit Staff Member (Fully Dynamic Roles, Departments, Shifts + Voice Fields) -->
        <div v-if="showEmployeeModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/80 backdrop-blur-sm animate-fade-in overflow-y-auto">
            <div class="bg-slate-900 border border-slate-800 rounded-3xl w-full max-w-xl overflow-hidden shadow-2xl my-8">
                <div class="px-6 py-4 border-b border-slate-800 flex items-center justify-between bg-slate-950/60">
                    <h3 class="font-bold text-white text-lg flex items-center gap-2">
                        <Users class="w-5 h-5 text-amber-500" />
                        <span>{{ editingEmployeeId ? 'স্টাফ তথ্য এডিট করুন' : 'নতুন স্টাফ যোগ করুন' }}</span>
                    </h3>
                    <button type="button" @click="showEmployeeModal = false" class="text-slate-400 hover:text-white cursor-pointer"><X class="w-5 h-5" /></button>
                </div>

                <form @submit.prevent="submitEmployee" class="p-6 space-y-4 max-h-[80vh] overflow-y-auto text-xs">
                    <!-- Photo & NID Camera Section -->
                    <div class="bg-slate-950/70 border border-slate-800 rounded-2xl p-4">
                        <span class="text-xs font-bold text-slate-300 block mb-3">স্টাফের ছবি ও এনআইডি ছবি (ঐচ্ছিক)</span>
                        <div class="grid grid-cols-2 gap-4">
                            <div class="flex flex-col items-center justify-center border border-dashed border-slate-700 rounded-xl p-3 bg-slate-900/50">
                                <div v-if="empForm.photo" class="relative w-20 h-20 rounded-lg overflow-hidden border border-amber-500/40 mb-2">
                                    <img :src="empForm.photo" alt="Photo" class="w-full h-full object-cover" />
                                    <button type="button" @click="empForm.photo = null" class="absolute top-1 right-1 p-0.5 rounded-full bg-rose-600 text-white"><X class="w-3 h-3" /></button>
                                </div>
                                <div v-else class="w-12 h-12 rounded-full bg-slate-800 flex items-center justify-center text-slate-500 mb-2">
                                    <Users class="w-5 h-5" />
                                </div>
                                <button type="button" @click="openCamera('photo')" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-500 text-white font-bold text-xs cursor-pointer">
                                    <Camera class="w-3.5 h-3.5" />
                                    <span>{{ empForm.photo ? 'আবার তুলুন' : 'ছবি তুলুন' }}</span>
                                </button>
                            </div>

                            <div class="flex flex-col items-center justify-center border border-dashed border-slate-700 rounded-xl p-3 bg-slate-900/50">
                                <div v-if="empForm.nid_photo" class="relative w-24 h-16 rounded-lg overflow-hidden border border-amber-500/40 mb-2">
                                    <img :src="empForm.nid_photo" alt="NID" class="w-full h-full object-cover" />
                                    <button type="button" @click="empForm.nid_photo = null" class="absolute top-1 right-1 p-0.5 rounded-full bg-rose-600 text-white"><X class="w-3 h-3" /></button>
                                </div>
                                <div v-else class="w-12 h-12 rounded-lg bg-slate-800 flex items-center justify-center text-slate-500 mb-2">
                                    <IdCard class="w-5 h-5" />
                                </div>
                                <button type="button" @click="openCamera('nid')" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-200 border border-slate-700 font-bold text-xs cursor-pointer">
                                    <Camera class="w-3.5 h-3.5 text-amber-400" />
                                    <span>{{ empForm.nid_photo ? 'আবার তুলুন' : 'এনআইডি ছবি' }}</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Validation Errors inside Modal -->
                    <div v-if="Object.keys(empForm.errors).length" class="p-3 rounded-xl bg-rose-950 border border-rose-800 text-rose-300 text-xs space-y-1">
                        <div v-for="(msg, field) in empForm.errors" :key="field" class="flex items-start gap-1.5">
                            <AlertCircle class="w-3.5 h-3.5 shrink-0 mt-0.5" />
                            <span>{{ msg }}</span>
                        </div>
                    </div>

                    <!-- Basic Info with Inline Voice Mics -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block font-semibold text-slate-300 mb-1.5">স্টাফ আইডি</label>
                            <input v-model="empForm.employee_id" type="text" :readonly="Boolean(editingEmployeeId)" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 font-mono text-amber-400 focus:outline-none focus:border-amber-500" />
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-300 mb-1.5">পুরো নাম *</label>
                            <div class="flex items-center gap-1.5">
                                <input v-model="empForm.name" type="text" required placeholder="যেমন: কামাল হোসেন" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-slate-200 focus:outline-none focus:border-amber-500" />
                                <VoiceField v-model="empForm.name" title="নাম বলুন" />
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block font-semibold text-slate-300 mb-1.5">মোবাইল নম্বর</label>
                            <div class="flex items-center gap-1.5">
                                <input v-model="empForm.phone" type="text" placeholder="017XXXXXXXX" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-slate-200 font-mono focus:outline-none focus:border-amber-500" />
                                <VoiceField v-model="empForm.phone" mode="phone" title="নম্বর বলুন" />
                            </div>
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-300 mb-1.5">জরুরি নম্বর / বাড়ির নম্বর</label>
                            <div class="flex items-center gap-1.5">
                                <input v-model="empForm.emergency_contact" type="text" placeholder="ভাই/বাসার নম্বর" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-slate-200 focus:outline-none focus:border-amber-500" />
                                <VoiceField v-model="empForm.emergency_contact" title="জরুরি নম্বর বলুন" />
                            </div>
                        </div>
                    </div>

                    <!-- Dynamic Customizable Department, Role & Shift -->
                    <div class="space-y-3 bg-slate-950/60 border border-slate-800 rounded-2xl p-4">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <div class="flex items-center justify-between mb-1.5">
                                    <label class="font-semibold text-slate-300">বিভাগ (Department) *</label>
                                    <QuickAddOption group="staff_departments" button-label="নতুন বিভাগ" placeholder="নতুন বিভাগ..." />
                                </div>
                                <select v-model="empForm.department" required class="w-full bg-slate-900 border border-slate-800 rounded-xl px-3 py-2 text-slate-200 focus:outline-none focus:border-amber-500">
                                    <option v-for="d in staffDepartments" :key="d.value" :value="d.value">{{ d.icon }} {{ d.label }}</option>
                                </select>
                            </div>

                            <div>
                                <div class="flex items-center justify-between mb-1.5">
                                    <label class="font-semibold text-slate-300">কাজ / পদবী (Role) *</label>
                                    <QuickAddOption group="staff_roles" button-label="নতুন পদবী" placeholder="নতুন পদবী..." @added="(val) => empForm.role = val" />
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <input
                                        v-model="empForm.role"
                                        list="dynamic-staff-roles"
                                        type="text"
                                        required
                                        placeholder="বাছুন বা নিজের মতো লিখুন"
                                        class="w-full bg-slate-900 border border-slate-800 rounded-xl px-3 py-2 text-slate-200 focus:outline-none focus:border-amber-500"
                                    />
                                    <datalist id="dynamic-staff-roles">
                                        <option v-for="r in staffRoles" :key="r" :value="r" />
                                    </datalist>
                                    <VoiceField v-model="empForm.role" title="পদবী বলুন" />
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <div class="flex items-center justify-between mb-1.5">
                                    <label class="font-semibold text-slate-300">ডিফল্ট শিফট (ঐচ্ছিক)</label>
                                    <QuickAddOption group="staff_shifts" button-label="নতুন শিফট" placeholder="যেমন: দুপুর শিফট" />
                                </div>
                                <select v-model="empForm.assigned_shift" class="w-full bg-slate-900 border border-slate-800 rounded-xl px-3 py-2 text-slate-200 focus:outline-none focus:border-amber-500">
                                    <option value="flexible">প্রতিদিন হাজিরায় ঠিক হবে</option>
                                    <option v-for="sh in staffShifts" :key="sh.value" :value="sh.value">{{ sh.label }}</option>
                                </select>
                            </div>

                            <div>
                                <label class="block font-semibold text-slate-300 mb-1.5">অবস্থা (Status)</label>
                                <select v-model="empForm.status" class="w-full bg-slate-900 border border-slate-800 rounded-xl px-3 py-2 text-slate-200 focus:outline-none focus:border-amber-500">
                                    <option value="active">চালু (Active)</option>
                                    <option value="on_leave">ছুটিতে (On Leave)</option>
                                    <option value="inactive">বন্ধ (Inactive)</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Salary & Joining -->
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block font-semibold text-slate-300 mb-1.5">বেতনের ধরন *</label>
                            <select v-model="empForm.salary_type" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-slate-200">
                                <option value="monthly">মাসিক বেতন</option>
                                <option value="daily">দৈনিক মজুরি</option>
                                <option value="hourly">ঘণ্টা হিসেবে</option>
                            </select>
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-300 mb-1.5">বেতন (৳) *</label>
                            <div class="flex items-center gap-1">
                                <input v-model.number="empForm.agreed_salary" type="number" step="0.01" required placeholder="15000" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 font-mono font-bold text-amber-400" />
                                <VoiceField v-model="empForm.agreed_salary" mode="number" title="বেতন বলুন" />
                            </div>
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-300 mb-1.5">কাজে যোগের তারিখ *</label>
                            <input v-model="empForm.joining_date" type="date" required class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-slate-200 font-mono" />
                        </div>
                    </div>

                    <!-- Optional Held Salary -->
                    <div class="bg-amber-950/20 border border-amber-500/30 rounded-2xl p-4 space-y-2.5">
                        <div class="flex items-center gap-2">
                            <Lock class="w-4 h-4 text-amber-400" />
                            <h4 class="text-xs font-bold text-amber-300">হোল্ড বেতন / জমা (ঐচ্ছিক)</h4>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-[11px] text-slate-300 mb-1">কয় দিনের বেতন হোল্ড</label>
                                <input type="number" min="0" max="30" v-model.number="empForm.held_salary_days" placeholder="0" class="w-full bg-slate-900 border border-slate-800 rounded-lg px-3 py-1.5 font-mono text-white" />
                            </div>
                            <div>
                                <label class="block text-[11px] text-slate-300 mb-1">অথবা নির্দিষ্ট টাকা (৳)</label>
                                <input type="number" min="0" v-model.number="empForm.held_salary_amount" placeholder="0" class="w-full bg-slate-900 border border-slate-800 rounded-lg px-3 py-1.5 font-mono text-white" />
                            </div>
                        </div>
                    </div>

                    <!-- Initial Advance (Only on Add) -->
                    <div v-if="!editingEmployeeId" class="bg-slate-950 border border-slate-800 rounded-2xl p-4 space-y-2.5">
                        <h4 class="text-xs font-bold text-slate-200">শুরুতে অ্যাডভান্স দিলে (ঐচ্ছিক)</h4>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-[11px] text-slate-400 mb-1">অ্যাডভান্স টাকা (৳)</label>
                                <input type="number" min="0" step="0.01" v-model.number="empForm.initial_advance" placeholder="0" class="w-full bg-slate-900 border border-slate-800 rounded-lg px-3 py-1.5 font-mono text-white" />
                            </div>
                            <div>
                                <label class="block text-[11px] text-slate-400 mb-1">কোন অ্যাকাউন্ট থেকে</label>
                                <select v-model="empForm.payment_account_id" class="w-full bg-slate-900 border border-slate-800 rounded-lg px-3 py-1.5 text-white">
                                    <option v-for="acc in accounts" :key="acc.id" :value="acc.id">{{ acc.name }} ({{ $tk(acc.current_balance) }})</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Address -->
                    <div>
                        <label class="block font-semibold text-slate-300 mb-1.5">ঠিকানা</label>
                        <div class="flex items-start gap-1.5">
                            <textarea v-model="empForm.address" rows="2" placeholder="বাসার ঠিকানা..." class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-slate-200 focus:outline-none focus:border-amber-500"></textarea>
                            <VoiceField v-model="empForm.address" :append="true" title="ঠিকানা বলুন" />
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-800">
                        <button type="button" @click="showEmployeeModal = false" class="px-4 py-2 rounded-xl text-slate-400 hover:text-white cursor-pointer">বাদ দিন</button>
                        <button type="submit" :disabled="empForm.processing" class="px-5 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-extrabold shadow-lg transition cursor-pointer">
                            {{ editingEmployeeId ? 'আপডেট করুন' : 'স্টাফ সেভ করুন' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Confirm Attendance Shortcut Modal (prevents accidental 1-click saves + supports custom amount) -->
        <div v-if="showAttConfirmModal && attTargetEmp" class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-slate-950/80 p-0 sm:p-4" @click.self="showAttConfirmModal = false">
            <div class="w-full sm:max-w-md bg-slate-900 border border-slate-800 rounded-t-3xl sm:rounded-2xl p-5 space-y-4 animate-slide-up">
                <div class="flex items-center justify-between pb-2.5 border-b border-slate-800">
                    <div>
                        <h3 class="text-base font-bold text-white">হাজিরা নিশ্চিত করুন</h3>
                        <p class="text-xs text-slate-400">{{ attTargetEmp.name }} ({{ attTargetEmp.role }}) • <span class="font-mono">{{ currentDate }}</span></p>
                    </div>
                    <button type="button" @click="showAttConfirmModal = false" class="p-1 text-slate-400 hover:text-white cursor-pointer"><X class="w-5 h-5" /></button>
                </div>

                <form @submit.prevent="confirmMarkAttendance" class="space-y-3.5 text-xs sm:text-sm">
                    <!-- 4 Attendance Options -->
                    <div>
                        <label class="block text-xs font-semibold text-slate-300 mb-1.5">হাজিরার ধরন</label>
                        <div class="grid grid-cols-4 gap-1.5">
                            <button type="button" @click="attForm.status = 'present'; if (attForm.shift === 'double') attForm.shift = 'morning';" :class="['py-2 rounded-xl border text-xs font-bold cursor-pointer transition', (attForm.status === 'present' && attForm.shift !== 'double') ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-slate-950 border-slate-800 text-slate-300']">আছে</button>
                            <button type="button" @click="attForm.status = 'half_day'; if (attForm.shift === 'double') attForm.shift = 'morning';" :class="['py-2 rounded-xl border text-xs font-bold cursor-pointer transition', attForm.status === 'half_day' ? 'bg-amber-600 text-white border-amber-600' : 'bg-slate-950 border-slate-800 text-slate-300']">হাফ</button>
                            <button type="button" @click="attForm.status = 'present'; attForm.shift = 'double';" :class="['py-2 rounded-xl border text-xs font-bold cursor-pointer transition', (attForm.status === 'present' && attForm.shift === 'double') ? 'bg-amber-500 text-white border-amber-500' : 'bg-slate-950 border-slate-800 text-slate-300']">ডাবল (২x)</button>
                            <button type="button" @click="attForm.status = 'absent'; attForm.wage_amount = '';" :class="['py-2 rounded-xl border text-xs font-bold cursor-pointer transition', attForm.status === 'absent' ? 'bg-rose-600 text-white border-rose-600' : 'bg-slate-950 border-slate-800 text-slate-300']">আসেনি</button>
                        </div>
                    </div>

                    <!-- Shift Selector (for Present / Half Day) -->
                    <div v-if="attForm.status !== 'absent' && attForm.shift !== 'double'">
                        <label class="block text-xs font-semibold text-slate-300 mb-1.5">আজকের শিফট</label>
                        <div class="grid grid-cols-3 gap-1.5">
                            <button type="button" @click="attForm.shift = 'morning'" :class="['py-2 rounded-xl border text-xs font-semibold cursor-pointer', attForm.shift === 'morning' ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-slate-950 border-slate-800 text-slate-300']">সকাল</button>
                            <button type="button" @click="attForm.shift = 'evening'" :class="['py-2 rounded-xl border text-xs font-semibold cursor-pointer', attForm.shift === 'evening' ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-slate-950 border-slate-800 text-slate-300']">বিকাল / রাত</button>
                            <button type="button" @click="attForm.shift = 'full_day'" :class="['py-2 rounded-xl border text-xs font-semibold cursor-pointer', attForm.shift === 'full_day' ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-slate-950 border-slate-800 text-slate-300']">পুরো দিন (১২ ঘ.)</button>
                        </div>
                    </div>

                    <!-- Custom Wage Amount Override -->
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label class="text-xs font-semibold text-slate-300">আজকের হাজিরা টাকা (কাস্টম — ঐচ্ছিক)</label>
                            <span class="text-[11px] text-amber-400 font-semibold tabular-nums">অটো: {{ $tk(attAutoWage) }}</span>
                        </div>
                        <input
                            v-model="attForm.wage_amount"
                            type="number"
                            min="0"
                            step="any"
                            :placeholder="`খালি রাখলে ${attAutoWage} টাকা ধরবে`"
                            class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-sm text-white font-semibold tabular-nums"
                        />
                        <p class="text-[11px] text-slate-400 mt-1">হাফ বা ফুল না ধরে নির্দিষ্ট কোনো টাকা দিতে চাইলে এখানে লিখুন।</p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-300 mb-1">নোট (ঐচ্ছিক)</label>
                        <input v-model="attForm.notes" type="text" placeholder="যেমন: দেরিতে এসেছে বা অতিরিক্ত কাজ" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-sm text-white" />
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-800">
                        <button type="button" @click="showAttConfirmModal = false" class="px-4 py-2 rounded-xl text-xs text-slate-400 cursor-pointer">বাদ দিন</button>
                        <button type="submit" :disabled="attForm.processing" class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer disabled:opacity-50">
                            <CheckCircle2 class="w-4 h-4" />
                            <span>{{ attForm.processing ? 'সেভ হচ্ছে...' : 'নিশ্চিত করুন' }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <CameraCapture
            v-if="showCameraModal"
            :title="cameraTarget === 'photo' ? 'স্টাফের ছবি তুলুন' : 'এনআইডি কার্ডের ছবি তুলুন'"
            @captured="onPhotoCaptured"
            @close="showCameraModal = false"
        />

        <div v-if="showImageModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/90 backdrop-blur-md">
            <div class="relative max-w-2xl max-h-[90vh] bg-slate-900 border border-slate-800 rounded-2xl overflow-hidden p-2 shadow-2xl flex flex-col">
                <div class="px-4 py-2 flex items-center justify-between border-b border-slate-800 mb-2">
                    <span class="text-sm font-semibold text-slate-200">{{ viewImageTitle }}</span>
                    <button type="button" @click="showImageModal = false" class="text-slate-400 hover:text-white cursor-pointer"><X class="w-5 h-5" /></button>
                </div>
                <div class="flex-1 flex items-center justify-center overflow-hidden">
                    <img :src="viewImageUrl" :alt="viewImageTitle" class="max-w-full max-h-[75vh] object-contain rounded-lg" />
                </div>
            </div>
        </div>
    </AppLayout>
</template>
