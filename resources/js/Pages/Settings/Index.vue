<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import VoiceField from '@/Components/Voice/VoiceField.vue';
import {
    Sliders,
    Plus,
    Trash2,
    Users,
    Briefcase,
    Clock,
    Receipt,
    Store,
    AlertTriangle,
    Scale,
    Tag
} from 'lucide-vue-next';

const props = defineProps({
    options: Object,
    productCategories: Array,
});

const newInputs = ref({
    staff_roles: '',
    staff_departments: '',
    staff_shifts: '',
    expense_categories: '',
    supplier_categories: '',
    wastage_reasons: '',
    measurement_units: '',
});

const shiftTimes = ref('');
const deptIcon = ref('🏷️');

const addOption = (group) => {
    const label = (newInputs.value[group] || '').trim();
    if (!label) return;

    const extra = group === 'staff_shifts'
        ? (shiftTimes.value.trim() || 'কাস্টম সময়')
        : (group === 'staff_departments' ? deptIcon.value : null);

    router.post('/settings/options/add', {
        group,
        label,
        extra,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            newInputs.value[group] = '';
            if (group === 'staff_shifts') shiftTimes.value = '';
        },
    });
};

const removeOption = (group, identifier) => {
    if (!confirm('এই অপশনটি মুছে ফেলবেন?')) return;
    router.post('/settings/options/remove', {
        group,
        identifier,
    }, { preserveScroll: true });
};

// Product Categories CRUD
const catForm = useForm({
    name: '',
    type: 'raw_material',
    description: '',
});

const addCategory = () => {
    if (!catForm.name.trim()) return;
    catForm.post('/categories', {
        preserveScroll: true,
        onSuccess: () => catForm.reset('name', 'description'),
    });
};

const deleteCategory = (cat) => {
    if (!confirm(`"${cat.name}" ক্যাটাগরি মুছে ফেলবেন?`)) return;
    router.delete(`/categories/${cat.id}`, { preserveScroll: true });
};

const simpleSections = [
    {
        key: 'staff_roles',
        title: 'স্টাফের কাজ / পদবী',
        subtitle: 'যেমন: হেড কুক, হেল্পার, ওয়েটার, ক্যাশিয়ার, ডেলিভারি বয়',
        placeholder: 'নতুন পদবী লিখুন বা বলুন...',
        icon: Briefcase,
        color: 'text-amber-400',
    },
    {
        key: 'supplier_categories',
        title: 'মহাজনের ধরন',
        subtitle: 'যেমন: মাছ-মাংস, সবজি, মুদি, প্যাকেজিং',
        placeholder: 'নতুন ধরন লিখুন বা বলুন...',
        icon: Store,
        color: 'text-emerald-400',
    },
    {
        key: 'measurement_units',
        title: 'মাপের একক (Unit)',
        subtitle: 'যেমন: kg, g, L, pcs, packet, sack, box',
        placeholder: 'নতুন মাপ লিখুন বা বলুন...',
        icon: Scale,
        color: 'text-cyan-400',
    },
];

const objectSections = [
    {
        key: 'staff_departments',
        title: 'স্টাফ বিভাগ (Department)',
        subtitle: 'যেমন: কিচেন, সার্ভিস, ক্লিনিং, ক্যাশ, ডেলিভারি',
        placeholder: 'নতুন বিভাগ লিখুন বা বলুন...',
        icon: Users,
        color: 'text-indigo-400',
    },
    {
        key: 'staff_shifts',
        title: 'কাজের শিফট (Shift)',
        subtitle: 'যেমন: সকাল শিফট, রাত শিফট, দুপুর শিফট',
        placeholder: 'নতুন শিফটের নাম...',
        icon: Clock,
        color: 'text-amber-400',
    },
    {
        key: 'expense_categories',
        title: 'দোকান খরচের খাত',
        subtitle: 'যেমন: বিদ্যুৎ, গ্যাস, ভাড়া, ওয়াইফাই, মেরামত',
        placeholder: 'নতুন খরচের খাত লিখুন বা বলুন...',
        icon: Receipt,
        color: 'text-rose-400',
    },
    {
        key: 'wastage_reasons',
        title: 'মাল নষ্ট হওয়ার কারণ',
        subtitle: 'যেমন: পচে গেছে, ডেট শেষ, রান্নায় পুড়ে গেছে',
        placeholder: 'নতুন কারণ লিখুন বা বলুন...',
        icon: AlertTriangle,
        color: 'text-orange-400',
    },
];
</script>

<template>
    <AppLayout title="কাস্টম সেটিংস">
        <Head title="কাস্টম সেটিংস ও অপশন — Royal Nest" />

        <div class="space-y-6">
            <!-- Header -->
            <div class="bg-gradient-to-br from-slate-900 via-slate-900 to-amber-950/20 border border-amber-500/20 rounded-3xl p-5 sm:p-6 shadow-xl">
                <div class="flex items-center gap-3">
                    <div class="w-11 h-11 rounded-2xl bg-amber-500/20 text-amber-400 flex items-center justify-center">
                        <Sliders class="w-6 h-6" />
                    </div>
                    <div>
                        <h1 class="text-xl sm:text-2xl font-black text-white tracking-tight">
                            সবকিছু নিজের মতো সাজিয়ে নিন
                        </h1>
                        <p class="text-xs text-slate-300/80 mt-0.5">
                            স্টাফের পদবী, বিভাগ, শিফট, খরচের খাত, মহাজনের ধরন, মাপ — সব কিছু এখান থেকে যোগ বা বাদ দিতে পারবেন। মুখে বলেও যোগ করা যাবে!
                        </p>
                    </div>
                </div>
            </div>

            <!-- Simple String Lists Grid -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
                <div
                    v-for="sec in simpleSections"
                    :key="sec.key"
                    class="bg-slate-900/90 border border-slate-800 rounded-3xl p-5 flex flex-col justify-between shadow-md"
                >
                    <div>
                        <div class="flex items-center gap-2 mb-1">
                            <component :is="sec.icon" :class="['w-4 h-4', sec.color]" />
                            <h2 class="text-sm font-bold text-white">{{ sec.title }}</h2>
                        </div>
                        <p class="text-[11px] text-slate-400 mb-4">{{ sec.subtitle }}</p>

                        <!-- Current Pills -->
                        <div class="flex flex-wrap gap-1.5 mb-4">
                            <span
                                v-for="item in (options[sec.key] || [])"
                                :key="item"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl bg-slate-950 border border-slate-800 text-xs text-slate-200"
                            >
                                <span>{{ item }}</span>
                                <button
                                    type="button"
                                    @click="removeOption(sec.key, item)"
                                    class="text-slate-500 hover:text-rose-400 transition cursor-pointer"
                                    title="মুছুন"
                                >
                                    <Trash2 class="w-3 h-3" />
                                </button>
                            </span>
                        </div>
                    </div>

                    <!-- Add New Form with Voice -->
                    <div class="flex items-center gap-1.5 pt-3 border-t border-slate-800/80">
                        <input
                            v-model="newInputs[sec.key]"
                            @keyup.enter="addOption(sec.key)"
                            type="text"
                            :placeholder="sec.placeholder"
                            class="flex-1 bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white placeholder-slate-500 focus:outline-none focus:border-amber-500"
                        />
                        <VoiceField v-model="newInputs[sec.key]" title="মুখে বলুন" />
                        <button
                            type="button"
                            @click="addOption(sec.key)"
                            class="px-3 py-2 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold text-xs flex items-center gap-1 cursor-pointer shrink-0"
                        >
                            <Plus class="w-3.5 h-3.5" />
                            <span>যোগ</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Object Lists Grid (Departments, Shifts, Expenses, Wastage) -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
                <div
                    v-for="sec in objectSections"
                    :key="sec.key"
                    class="bg-slate-900/90 border border-slate-800 rounded-3xl p-5 flex flex-col justify-between shadow-md"
                >
                    <div>
                        <div class="flex items-center gap-2 mb-1">
                            <component :is="sec.icon" :class="['w-4 h-4', sec.color]" />
                            <h2 class="text-sm font-bold text-white">{{ sec.title }}</h2>
                        </div>
                        <p class="text-[11px] text-slate-400 mb-4">{{ sec.subtitle }}</p>

                        <div class="flex flex-wrap gap-2 mb-4">
                            <span
                                v-for="item in (options[sec.key] || [])"
                                :key="item.value"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-950 border border-slate-800 text-xs text-slate-200"
                            >
                                <span v-if="item.icon">{{ item.icon }}</span>
                                <span class="font-medium">{{ item.label }}</span>
                                <span v-if="item.time" class="text-[10px] text-slate-500 font-mono">({{ item.time }})</span>
                                <button
                                    type="button"
                                    @click="removeOption(sec.key, item.value)"
                                    class="text-slate-500 hover:text-rose-400 transition ml-1 cursor-pointer"
                                    title="মুছুন"
                                >
                                    <Trash2 class="w-3 h-3" />
                                </button>
                            </span>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-1.5 pt-3 border-t border-slate-800/80">
                        <input
                            v-model="newInputs[sec.key]"
                            @keyup.enter="addOption(sec.key)"
                            type="text"
                            :placeholder="sec.placeholder"
                            class="flex-1 min-w-[140px] bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white placeholder-slate-500 focus:outline-none focus:border-amber-500"
                        />
                        <input
                            v-if="sec.key === 'staff_shifts'"
                            v-model="shiftTimes"
                            type="text"
                            placeholder="সময় (যেমন: 10:00-18:00)"
                            class="w-36 bg-slate-950 border border-slate-800 rounded-xl px-2.5 py-2 text-xs text-slate-300 placeholder-slate-500 focus:outline-none focus:border-amber-500"
                        />
                        <VoiceField v-model="newInputs[sec.key]" title="মুখে বলুন" />
                        <button
                            type="button"
                            @click="addOption(sec.key)"
                            class="px-3 py-2 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold text-xs flex items-center gap-1 cursor-pointer shrink-0"
                        >
                            <Plus class="w-3.5 h-3.5" />
                            <span>যোগ করুন</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Product Categories Card -->
            <div class="bg-slate-900/90 border border-slate-800 rounded-3xl p-5 shadow-md">
                <div class="flex items-center gap-2 mb-1">
                    <Tag class="w-4 h-4 text-emerald-400" />
                    <h2 class="text-sm font-bold text-white">মালের ক্যাটাগরি (Product Categories)</h2>
                </div>
                <p class="text-[11px] text-slate-400 mb-4">কাঁচামাল, মসলা, প্যাকেজিং বা পানীয়ের ক্যাটাগরি যোগ বা বাদ দিন</p>

                <div class="flex flex-wrap gap-2 mb-4">
                    <span
                        v-for="cat in productCategories"
                        :key="cat.id"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-950 border border-slate-800 text-xs text-slate-200"
                    >
                        <span class="font-medium">{{ cat.name }}</span>
                        <span class="text-[10px] text-amber-400/80 uppercase font-mono">({{ cat.type }})</span>
                        <button
                            type="button"
                            @click="deleteCategory(cat)"
                            class="text-slate-500 hover:text-rose-400 ml-1 cursor-pointer"
                            title="মুছুন"
                        >
                            <Trash2 class="w-3 h-3" />
                        </button>
                    </span>
                </div>

                <form @submit.prevent="addCategory" class="flex flex-wrap items-center gap-2 pt-3 border-t border-slate-800/80">
                    <div class="flex items-center gap-1.5 flex-1 min-w-[180px]">
                        <input
                            v-model="catForm.name"
                            type="text"
                            required
                            placeholder="নতুন মালের ক্যাটাগরি (যেমন: মাছ ও মাংস)"
                            class="flex-1 bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white placeholder-slate-500 focus:outline-none focus:border-amber-500"
                        />
                        <VoiceField v-model="catForm.name" title="মুখে বলুন" />
                    </div>
                    <select
                        v-model="catForm.type"
                        class="bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:border-amber-500"
                    >
                        <option value="raw_material">কাঁচামাল (Raw Material)</option>
                        <option value="packaging">প্যাকেজিং (Packaging)</option>
                        <option value="consumable">অন্যান্য সামগ্রী (Consumable)</option>
                    </select>
                    <button
                        type="submit"
                        :disabled="catForm.processing"
                        class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs flex items-center gap-1 cursor-pointer"
                    >
                        <Plus class="w-3.5 h-3.5" />
                        <span>ক্যাটাগরি যোগ করুন</span>
                    </button>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
