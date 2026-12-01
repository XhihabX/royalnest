<script setup>
import { ref, computed, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { 
    Mic, 
    MicOff, 
    X, 
    Check, 
    Globe, 
    AlertCircle, 
    Sparkles, 
    Edit3,
    Plus,
    Trash2,
    Keyboard
} from 'lucide-vue-next';
import { useVoiceCostParser } from '../../Composables/useVoiceCostParser';

const props = defineProps({
    modelValue: Boolean,
    contextType: {
        type: String,
        default: 'costs',
    },
    title: {
        type: String,
        default: 'ভয়েস এন্ট্রি',
    },
    hint: {
        type: String,
        default: 'যেমন: "আলু ৫ কেজি ৫০০ টাকা ক্যাশ" বা "বিক্রি ২৫০০০ টাকা"',
    },
});

const emit = defineEmits(['update:modelValue', 'confirm']);

const page = usePage();
const appOptions = computed(() => page.props.appOptions || {});
const expenseCategories = computed(() => appOptions.value.expense_categories || [
    { value: 'electricity', label: 'বিদ্যুৎ বিল' },
    { value: 'gas', label: 'গ্যাস বিল' },
    { value: 'rent', label: 'দোকান ভাড়া' },
    { value: 'other', label: 'অন্যান্য খরচ' },
]);
const wastageReasons = computed(() => appOptions.value.wastage_reasons || [
    { value: 'spoiled', label: 'পচে নষ্ট হয়েছে' },
    { value: 'expired', label: 'ডেট শেষ' },
    { value: 'burnt', label: 'রান্নায় পুড়ে গেছে' },
    { value: 'accidental_loss', label: 'পড়ে নষ্ট হয়েছে' },
    { value: 'other', label: 'অন্য কারণ' },
]);
const staffShifts = computed(() => appOptions.value.staff_shifts || [
    { value: 'morning', label: 'সকাল শিফট' },
    { value: 'evening', label: 'বিকাল / রাত শিফট' },
    { value: 'both', label: 'দুই শিফট' },
]);

const {
    isListening,
    transcript,
    interimTranscript,
    voiceLanguage,
    errorMessage,
    isSupported,
    startListening,
    stopListening,
    resetTranscript,
    setLanguage,
    parseSpokenCost,
} = useVoiceCostParser();

const isManualMode = ref(!isSupported.value);
const manualTextInput = ref('');
const isSearchingDb = ref(false);
const dbSearchResults = ref([]);

const reviewFields = ref({
    item_name: '',
    product_id: null,
    supplier_id: null,
    employee_id: null,
    payment_account_id: null,
    transaction_type: 'purchase',
    quantity: null,
    unit: 'kg',
    unit_price: null,
    amount: null,
    total_sales: null,
    cash_sales: null,
    bkash_sales: null,
    nagad_sales: null,
    card_sales: null,
    other_sales: null,
    shift: 'morning',
    attendance_status: 'present',
    attendance_records: [],
    phone: '',
    role: '',
    duration_days: 4,
    transfer_direction: 'transfer',
    reason: 'spoiled',
    category: 'electricity',
    payment_method: 'cash',
    counted_closing_cash: null,
    items: [],
    note: '',
});

voiceLanguage.value = 'bn-BD';

watch(transcript, async (newVal) => {
    if (newVal && newVal.trim().length > 1) {
        await processSpokenText(newVal.trim());
    }
});

const toggleListening = () => {
    if (isListening.value) {
        stopListening();
    } else {
        startListening();
    }
};

const toggleLanguage = () => {
    const nextLang = voiceLanguage.value === 'bn-BD' ? 'en-US' : 'bn-BD';
    setLanguage(nextLang);
};

const processSpokenText = async (rawText) => {
    const parsed = parseSpokenCost(rawText, props.contextType);
    if (!parsed) return;

    reviewFields.value.transaction_type = parsed.transaction_type || 'purchase';
    reviewFields.value.amount = parsed.amount || null;
    reviewFields.value.quantity = parsed.quantity || null;
    reviewFields.value.unit = parsed.unit || 'kg';
    reviewFields.value.unit_price = parsed.unit_price || null;
    reviewFields.value.item_name = parsed.item_name || parsed.name || '';
    reviewFields.value.note = rawText;
    reviewFields.value.payment_method = parsed.payment_method || 'cash';
    reviewFields.value.shift = parsed.shift || 'morning';
    reviewFields.value.attendance_status = parsed.attendance_status || 'present';
    reviewFields.value.attendance_records = (parsed.attendance_records || []).map(r => ({ ...r }));
    reviewFields.value.phone = parsed.phone || '';
    reviewFields.value.role = parsed.role || '';
    reviewFields.value.duration_days = parsed.duration_days || 4;
    reviewFields.value.transfer_direction = parsed.transfer_direction || 'transfer';
    reviewFields.value.reason = parsed.reason || 'spoiled';
    reviewFields.value.category = parsed.expense_category || 'electricity';
    reviewFields.value.counted_closing_cash = parsed.counted_closing_cash || parsed.amount || null;

    reviewFields.value.total_sales = parsed.total_sales || null;
    reviewFields.value.cash_sales = parsed.cash_sales || null;
    reviewFields.value.bkash_sales = parsed.bkash_sales || null;
    reviewFields.value.nagad_sales = parsed.nagad_sales || null;
    reviewFields.value.card_sales = parsed.card_sales || null;
    reviewFields.value.other_sales = parsed.other_sales || null;

    if (parsed.items && parsed.items.length > 0) {
        reviewFields.value.items = parsed.items.map(it => ({ ...it }));
    } else {
        reviewFields.value.items = [];
    }

    const term = parsed.item_name || parsed.name || rawText.split(' ')[0] || '';
    if (term.length >= 2 && !['sales', 'reconciliation', 'accounts'].includes(props.contextType)) {
        isSearchingDb.value = true;
        try {
            const lookupType = props.contextType === 'purchases' ? 'purchase_entities' :
                               (props.contextType === 'attendance' || props.contextType === 'employees') ? 'employees' : 'cost_entities';
            const params = new URLSearchParams({ type: lookupType, q: term });
            const res = await fetch(`/api/voice/lookup?${params.toString()}`, {
                headers: { 'Accept': 'application/json' }
            });
            const respData = await res.json();

            if (respData?.data) {
                const data = respData.data;
                dbSearchResults.value = data;

                if (data.products && data.products.length > 0 && !['employees', 'attendance', 'products'].includes(props.contextType)) {
                    reviewFields.value.item_name = data.products[0].name;
                    reviewFields.value.product_id = data.products[0].id;
                    if (!reviewFields.value.unit) {
                        reviewFields.value.unit = data.products[0].purchase_unit;
                    }
                }

                if (data.employees && data.employees.length > 0 && props.contextType !== 'employees') {
                    reviewFields.value.employee_id = data.employees[0].id;
                    if (!reviewFields.value.item_name) {
                        reviewFields.value.item_name = data.employees[0].name;
                    }
                }

                if (data.suppliers && data.suppliers.length > 0) {
                    reviewFields.value.supplier_id = data.suppliers[0].id;
                }
            }
        } catch (e) {
            console.error('Voice DB lookup failed:', e);
        } finally {
            isSearchingDb.value = false;
        }
    }
};

const handleManualSubmit = async () => {
    if (manualTextInput.value.trim()) {
        transcript.value = manualTextInput.value.trim();
        await processSpokenText(manualTextInput.value.trim());
    }
};

const addItemToReviewList = () => {
    reviewFields.value.items.push({ item_name: '', quantity: 1, unit: 'kg' });
};

const removeItemFromReviewList = (idx) => {
    reviewFields.value.items.splice(idx, 1);
};

const addAttendanceRow = () => {
    reviewFields.value.attendance_records.push({ name: '', status: 'present', shift: 'morning' });
};

const removeAttendanceRow = (idx) => {
    reviewFields.value.attendance_records.splice(idx, 1);
};

const handleConfirm = () => {
    emit('confirm', {
        ...reviewFields.value,
        raw_transcript: transcript.value,
    });
    closeModal();
};

const closeModal = () => {
    stopListening();
    resetTranscript();
    manualTextInput.value = '';
    emit('update:modelValue', false);
};
</script>

<template>
    <div 
        v-if="modelValue" 
        class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-5 bg-slate-950/80 backdrop-blur-sm animate-fade-in"
    >
        <div class="bg-slate-900 border border-slate-800 rounded-3xl w-full max-w-lg shadow-2xl overflow-hidden flex flex-col max-h-[92vh]">
            <!-- Header -->
            <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between bg-slate-900/60">
                <div class="flex items-center space-x-2.5">
                    <div class="w-9 h-9 rounded-xl bg-amber-500/20 text-amber-400 flex items-center justify-center">
                        <Sparkles class="w-5 h-5" />
                    </div>
                    <div>
                        <h3 class="text-sm font-bold text-white">{{ title }}</h3>
                        <p class="text-[11px] text-slate-400">মুখে বলুন, চেক করে ফর্মে বসান</p>
                    </div>
                </div>

                <div class="flex items-center space-x-2">
                    <button
                        type="button"
                        @click="isManualMode = !isManualMode"
                        class="p-1.5 rounded-lg text-slate-400 hover:text-amber-300 bg-slate-800/60 transition cursor-pointer"
                        title="লিখে এন্ট্রি করুন"
                    >
                        <Keyboard class="w-4 h-4" />
                    </button>

                    <button
                        type="button"
                        @click="toggleLanguage"
                        class="px-2.5 py-1 rounded-lg text-xs font-bold border transition flex items-center space-x-1 cursor-pointer"
                        :class="voiceLanguage === 'bn-BD' 
                            ? 'bg-emerald-950/60 border-emerald-800 text-emerald-300' 
                            : 'bg-indigo-950/60 border-indigo-800 text-indigo-300'"
                    >
                        <Globe class="w-3.5 h-3.5" />
                        <span>{{ voiceLanguage === 'bn-BD' ? 'বাংলা' : 'EN' }}</span>
                    </button>

                    <button 
                        type="button" 
                        @click="closeModal"
                        class="p-1.5 rounded-lg text-slate-400 hover:text-white bg-slate-800/60 transition cursor-pointer"
                    >
                        <X class="w-5 h-5" />
                    </button>
                </div>
            </div>

            <!-- Content Body -->
            <div class="p-5 space-y-4 overflow-y-auto">
                <!-- Mic Center -->
                <div class="flex flex-col items-center justify-center py-4 bg-slate-950/60 rounded-2xl border border-slate-800/80">
                    <button
                        type="button"
                        @click="toggleListening"
                        class="relative w-16 h-16 rounded-full flex items-center justify-center transition shadow-lg focus:outline-none cursor-pointer"
                        :class="isListening 
                            ? 'bg-rose-500 text-white animate-pulse shadow-rose-500/30' 
                            : 'bg-amber-500 hover:bg-amber-400 text-slate-950 shadow-amber-500/20'"
                    >
                        <Mic v-if="!isListening" class="w-8 h-8" />
                        <MicOff v-else class="w-8 h-8" />
                        <span 
                            v-if="isListening" 
                            class="absolute inset-0 rounded-full border-4 border-rose-400/60 animate-ping"
                        ></span>
                    </button>

                    <div v-if="isListening" class="flex items-center gap-1.5 mt-3">
                        <span class="w-1 h-3 bg-amber-400 rounded-full animate-pulse"></span>
                        <span class="w-1 h-6 bg-amber-300 rounded-full animate-bounce"></span>
                        <span class="w-1 h-8 bg-amber-400 rounded-full animate-pulse"></span>
                        <span class="w-1 h-5 bg-amber-300 rounded-full animate-bounce"></span>
                        <span class="w-1 h-3 bg-amber-400 rounded-full animate-pulse"></span>
                    </div>

                    <p class="text-xs font-semibold mt-2" :class="isListening ? 'text-amber-300' : 'text-slate-300'">
                        {{ isListening ? 'শুনছি... কথা বলুন' : 'কথা বলতে মাইকে চাপ দিন' }}
                    </p>
                    <p class="text-[11px] text-slate-400 mt-1 text-center px-4 max-w-sm">
                        {{ hint }}
                    </p>
                    <p v-if="errorMessage" class="text-[11px] text-rose-400 mt-2 px-3 text-center">
                        {{ errorMessage }}
                    </p>
                </div>

                <!-- Live Transcript -->
                <div class="p-3 bg-slate-950 rounded-xl border border-slate-800/60">
                    <span class="text-[10px] uppercase font-bold text-slate-400 tracking-wider block mb-1">
                        যা বলেছেন:
                    </span>
                    <p class="text-xs text-amber-200 min-h-[1.5rem] font-medium break-words">
                        {{ transcript || interimTranscript || 'এখনো কিছু বলেননি...' }}
                    </p>
                </div>

                <!-- Quick Keyboard Fallback -->
                <div v-if="!isSupported || isManualMode" class="space-y-1.5">
                    <label class="text-[11px] font-semibold text-slate-300 block">
                        কীবোর্ডে লিখে বসাতে পারেন:
                    </label>
                    <div class="flex gap-2">
                        <input
                            v-model="manualTextInput"
                            @keyup.enter="handleManualSubmit"
                            type="text"
                            :placeholder="hint"
                            class="flex-1 bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-xs text-white placeholder-slate-500 focus:outline-none focus:border-amber-500"
                        />
                        <button
                            type="button"
                            @click="handleManualSubmit"
                            class="px-3 py-2 bg-slate-800 hover:bg-slate-700 text-white rounded-xl text-xs font-bold transition cursor-pointer"
                        >
                            চেক করুন
                        </button>
                    </div>
                </div>

                <!-- Review & Edit Card -->
                <div class="p-4 bg-slate-950/90 rounded-2xl border border-amber-500/30 space-y-3">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-amber-400 flex items-center gap-1.5">
                            <Edit3 class="w-3.5 h-3.5" />
                            ভুল থাকলে ঠিক করে নিন
                        </span>
                        <span v-if="isSearchingDb" class="text-[10px] text-amber-400 animate-pulse">
                            মিলিয়ে দেখছি...
                        </span>
                    </div>

                    <!-- 1. SALES -->
                    <div v-if="contextType === 'sales' || contextType === 'daily_sales'" class="grid grid-cols-2 gap-3 text-xs">
                        <div class="col-span-2">
                            <label class="text-[10px] font-semibold text-slate-400 block mb-1">মোট বিক্রি (৳):</label>
                            <input v-model="reviewFields.total_sales" type="number" step="any" placeholder="৳ 0" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-amber-300 font-extrabold text-base focus:border-amber-500" />
                        </div>
                        <div>
                            <label class="text-[10px] font-semibold text-slate-400 block mb-1">ক্যাশ (৳):</label>
                            <input v-model="reviewFields.cash_sales" type="number" step="any" placeholder="0" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white font-bold focus:border-amber-500" />
                        </div>
                        <div>
                            <label class="text-[10px] font-semibold text-slate-400 block mb-1">বিকাশ (৳):</label>
                            <input v-model="reviewFields.bkash_sales" type="number" step="any" placeholder="0" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white font-bold focus:border-amber-500" />
                        </div>
                        <div>
                            <label class="text-[10px] font-semibold text-slate-400 block mb-1">নগদ (৳):</label>
                            <input v-model="reviewFields.nagad_sales" type="number" step="any" placeholder="0" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white font-bold focus:border-amber-500" />
                        </div>
                        <div>
                            <label class="text-[10px] font-semibold text-slate-400 block mb-1">কার্ড / ব্যাংক (৳):</label>
                            <input v-model="reviewFields.card_sales" type="number" step="any" placeholder="0" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white font-bold focus:border-amber-500" />
                        </div>
                    </div>

                    <!-- 2. MULTI-WORKER ATTENDANCE -->
                    <div v-else-if="contextType === 'attendance'" class="space-y-2.5 text-xs">
                        <div class="flex items-center justify-between">
                            <span class="text-[10px] font-semibold text-slate-400">যাদের হাজিরা পাওয়া গেছে:</span>
                            <button type="button" @click="addAttendanceRow" class="text-[10px] text-amber-400 font-bold flex items-center gap-1 cursor-pointer">
                                <Plus class="w-3 h-3" /> আরও যোগ করুন
                            </button>
                        </div>

                        <div v-if="reviewFields.attendance_records.length > 0" class="space-y-2 max-h-52 overflow-y-auto pr-1">
                            <div v-for="(rec, idx) in reviewFields.attendance_records" :key="idx" class="flex items-center gap-1.5 bg-slate-900 p-2 rounded-xl border border-slate-800">
                                <input v-model="rec.name" type="text" placeholder="স্টাফের নাম" class="flex-1 bg-slate-950 border border-slate-700 rounded-lg px-2 py-1.5 text-white text-xs" />
                                <select v-model="rec.status" class="bg-slate-950 border border-slate-700 rounded-lg px-2 py-1.5 text-white text-xs">
                                    <option value="present">আছে</option>
                                    <option value="half_day">হাফ ডে</option>
                                    <option value="leave">ছুটি</option>
                                    <option value="absent">আসেনি</option>
                                </select>
                                <button type="button" @click="removeAttendanceRow(idx)" class="text-rose-400 p-1 cursor-pointer">
                                    <Trash2 class="w-3.5 h-3.5" />
                                </button>
                            </div>
                        </div>

                        <div v-else class="grid grid-cols-2 gap-3">
                            <div class="col-span-2">
                                <label class="text-[10px] font-semibold text-slate-400 block mb-1">স্টাফের নাম:</label>
                                <input v-model="reviewFields.item_name" type="text" placeholder="যেমন: রহিম" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white" />
                            </div>
                            <div>
                                <label class="text-[10px] font-semibold text-slate-400 block mb-1">শিফট:</label>
                                <select v-model="reviewFields.shift" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white">
                                    <option v-for="sh in staffShifts" :key="sh.value" :value="sh.value">{{ sh.label }}</option>
                                </select>
                            </div>
                            <div>
                                <label class="text-[10px] font-semibold text-slate-400 block mb-1">হাজিরা:</label>
                                <select v-model="reviewFields.attendance_status" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white">
                                    <option value="present">আছে (Present)</option>
                                    <option value="half_day">হাফ ডে</option>
                                    <option value="leave">ছুটি</option>
                                    <option value="absent">আসেনি</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- 3. NEW EMPLOYEE PROFILE -->
                    <div v-else-if="contextType === 'employees'" class="grid grid-cols-2 gap-3 text-xs">
                        <div class="col-span-2">
                            <label class="text-[10px] font-semibold text-slate-400 block mb-1">স্টাফের নাম:</label>
                            <input v-model="reviewFields.item_name" type="text" placeholder="যেমন: করিম" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white" />
                        </div>
                        <div>
                            <label class="text-[10px] font-semibold text-slate-400 block mb-1">কাজ / পদবী:</label>
                            <input v-model="reviewFields.role" type="text" placeholder="শেফ / ওয়েটার" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white" />
                        </div>
                        <div>
                            <label class="text-[10px] font-semibold text-slate-400 block mb-1">মোবাইল নম্বর:</label>
                            <input v-model="reviewFields.phone" type="text" placeholder="017..." class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white font-mono" />
                        </div>
                        <div>
                            <label class="text-[10px] font-semibold text-slate-400 block mb-1">বেতন (৳):</label>
                            <input v-model="reviewFields.amount" type="number" step="any" placeholder="12000" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-amber-300 font-bold" />
                        </div>
                        <div>
                            <label class="text-[10px] font-semibold text-slate-400 block mb-1">শিফট:</label>
                            <select v-model="reviewFields.shift" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white">
                                <option v-for="sh in staffShifts" :key="sh.value" :value="sh.value">{{ sh.label }}</option>
                            </select>
                        </div>
                    </div>

                    <!-- 4. RECONCILIATION -->
                    <div v-else-if="contextType === 'reconciliation' || contextType === 'cash'" class="space-y-3 text-xs">
                        <div>
                            <label class="text-[10px] font-semibold text-slate-400 block mb-1">ক্যাশ বাক্সে গুনে পাওয়া টাকা (৳):</label>
                            <input v-model="reviewFields.counted_closing_cash" type="number" step="any" placeholder="৳ 0" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-amber-300 font-extrabold text-lg" />
                        </div>
                    </div>

                    <!-- 5. WASTAGE -->
                    <div v-else-if="contextType === 'wastage'" class="grid grid-cols-2 gap-3 text-xs">
                        <div class="col-span-2">
                            <label class="text-[10px] font-semibold text-slate-400 block mb-1">কোন মাল নষ্ট হয়েছে:</label>
                            <input v-model="reviewFields.item_name" type="text" placeholder="যেমন: টমেটো, মুরগি" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white" />
                        </div>
                        <div>
                            <label class="text-[10px] font-semibold text-slate-400 block mb-1">পরিমাণ:</label>
                            <input v-model="reviewFields.quantity" type="number" step="any" placeholder="0" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white font-bold" />
                        </div>
                        <div>
                            <label class="text-[10px] font-semibold text-slate-400 block mb-1">মাপ:</label>
                            <input v-model="reviewFields.unit" type="text" placeholder="kg, pcs, L" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white" />
                        </div>
                        <div class="col-span-2">
                            <label class="text-[10px] font-semibold text-slate-400 block mb-1">কেন নষ্ট হলো:</label>
                            <select v-model="reviewFields.reason" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white">
                                <option v-for="r in wastageReasons" :key="r.value" :value="r.value">{{ r.label }}</option>
                            </select>
                        </div>
                    </div>

                    <!-- 6. EXPENSES -->
                    <div v-else-if="contextType === 'expenses'" class="grid grid-cols-2 gap-3 text-xs">
                        <div>
                            <label class="text-[10px] font-semibold text-slate-400 block mb-1">কীসের খরচ:</label>
                            <select v-model="reviewFields.category" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white">
                                <option v-for="c in expenseCategories" :key="c.value" :value="c.value">{{ c.label }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="text-[10px] font-semibold text-slate-400 block mb-1">কত টাকা (৳):</label>
                            <input v-model="reviewFields.amount" type="number" step="any" placeholder="৳ 0" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-amber-300 font-extrabold text-base" />
                        </div>
                        <div class="col-span-2">
                            <label class="text-[10px] font-semibold text-slate-400 block mb-1">কাকে দিয়েছেন / বিবরণ:</label>
                            <input v-model="reviewFields.item_name" type="text" placeholder="যেমন: বাড়িওয়ালা, মিস্ত্রি" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white" />
                        </div>
                    </div>

                    <!-- 7. CONSUMABLES -->
                    <div v-else-if="contextType === 'consumables'" class="grid grid-cols-2 gap-3 text-xs">
                        <div class="col-span-2">
                            <label class="text-[10px] font-semibold text-slate-400 block mb-1">কোন সামগ্রী:</label>
                            <input v-model="reviewFields.item_name" type="text" placeholder="যেমন: টিস্যু, সাবান" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white" />
                        </div>
                        <div>
                            <label class="text-[10px] font-semibold text-slate-400 block mb-1">কয় দিন চলবে:</label>
                            <input v-model="reviewFields.duration_days" type="number" min="1" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white font-bold" />
                        </div>
                        <div>
                            <label class="text-[10px] font-semibold text-slate-400 block mb-1">মোট দাম (৳):</label>
                            <input v-model="reviewFields.amount" type="number" step="any" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-amber-300 font-bold" />
                        </div>
                    </div>

                    <!-- 8. ACCOUNTS -->
                    <div v-else-if="contextType === 'accounts'" class="grid grid-cols-2 gap-3 text-xs">
                        <div>
                            <label class="text-[10px] font-semibold text-slate-400 block mb-1">কাজের ধরন:</label>
                            <select v-model="reviewFields.transfer_direction" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white">
                                <option value="transfer">টাকা ট্রান্সফার</option>
                                <option value="deposit">টাকা জমা</option>
                                <option value="withdrawal">টাকা তোলা</option>
                            </select>
                        </div>
                        <div>
                            <label class="text-[10px] font-semibold text-slate-400 block mb-1">কত টাকা (৳):</label>
                            <input v-model="reviewFields.amount" type="number" step="any" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-amber-300 font-extrabold text-base" />
                        </div>
                    </div>

                    <!-- 9. SALARY / ADVANCE -->
                    <div v-else-if="contextType === 'salary'" class="grid grid-cols-2 gap-3 text-xs">
                        <div>
                            <label class="text-[10px] font-semibold text-slate-400 block mb-1">কী দিচ্ছেন:</label>
                            <select v-model="reviewFields.transaction_type" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white">
                                <option value="salary_payment">বেতন</option>
                                <option value="salary_advance">অ্যাডভান্স</option>
                            </select>
                        </div>
                        <div>
                            <label class="text-[10px] font-semibold text-slate-400 block mb-1">কত টাকা (৳):</label>
                            <input v-model="reviewFields.amount" type="number" step="any" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-amber-300 font-extrabold text-base" />
                        </div>
                    </div>

                    <!-- 10. CALCULATOR / CONSUMPTION / STOCK COUNTS MULTI-ITEM LIST -->
                    <div v-else-if="(['calculator', 'consumption', 'stock_counts'].includes(contextType)) && reviewFields.items && reviewFields.items.length > 0" class="space-y-2 text-xs">
                        <div class="flex items-center justify-between">
                            <label class="text-[10px] font-semibold text-slate-400">পাওয়া মালের তালিকা:</label>
                            <button type="button" @click="addItemToReviewList" class="text-[10px] text-amber-400 hover:text-amber-300 flex items-center gap-1 font-bold cursor-pointer">
                                <Plus class="w-3 h-3" /> আরও যোগ করুন
                            </button>
                        </div>

                        <div class="space-y-2 max-h-48 overflow-y-auto pr-1">
                            <div v-for="(it, idx) in reviewFields.items" :key="idx" class="flex items-center gap-2 bg-slate-900 p-2 rounded-xl border border-slate-800">
                                <input v-model="it.item_name" type="text" placeholder="মালের নাম" class="flex-1 bg-slate-950 border border-slate-700 rounded-lg px-2 py-1.5 text-white font-medium text-xs" />
                                <input v-model="it.quantity" type="number" step="any" placeholder="পরিমাণ" class="w-20 bg-slate-950 border border-slate-700 rounded-lg px-2 py-1.5 text-white font-bold text-xs text-right" />
                                <input v-model="it.unit" type="text" placeholder="মাপ" class="w-14 bg-slate-950 border border-slate-700 rounded-lg px-2 py-1.5 text-slate-300 text-xs" />
                                <button type="button" @click="removeItemFromReviewList(idx)" class="text-rose-400 hover:text-rose-300 p-1 cursor-pointer">
                                    <Trash2 class="w-3.5 h-3.5" />
                                </button>
                            </div>
                        </div>

                        <div v-if="reviewFields.total_sales" class="mt-2 pt-2 border-t border-slate-800 flex items-center justify-between">
                            <span class="text-[11px] text-slate-400">মোট বিক্রি:</span>
                            <span class="text-xs font-bold text-amber-300">৳ {{ reviewFields.total_sales }}</span>
                        </div>
                    </div>

                    <!-- 11. DEFAULT / PURCHASES / PRODUCTS / GENERAL COSTS -->
                    <div v-else class="grid grid-cols-2 gap-3 text-xs">
                        <div class="col-span-2">
                            <label class="text-[10px] font-semibold text-slate-400 block mb-1">মাল / মানুষ / খাতের নাম:</label>
                            <input v-model="reviewFields.item_name" type="text" placeholder="যেমন: আলু, মুরগি বা স্টাফের নাম" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white font-medium" />
                        </div>

                        <div>
                            <label class="text-[10px] font-semibold text-slate-400 block mb-1">পরিমাণ:</label>
                            <input v-model="reviewFields.quantity" type="number" step="any" placeholder="0" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white font-bold" />
                        </div>

                        <div>
                            <label class="text-[10px] font-semibold text-slate-400 block mb-1">মাপ:</label>
                            <input v-model="reviewFields.unit" type="text" placeholder="kg, L, pcs" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white font-medium" />
                        </div>

                        <div class="col-span-2">
                            <label class="text-[10px] font-semibold text-slate-400 block mb-1">টাকা (৳):</label>
                            <input v-model="reviewFields.amount" type="number" step="any" placeholder="৳ 0" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-amber-300 font-extrabold text-base" />
                        </div>
                    </div>

                    <div class="flex items-center gap-1.5 text-[11px] text-slate-400 bg-slate-900/60 p-2 rounded-lg">
                        <AlertCircle class="w-3.5 h-3.5 text-amber-400 shrink-0" />
                        <span>ঠিক আছে চাপলে ফর্মে বসবে, নিজে থেকে সেভ হবে না।</span>
                    </div>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="p-4 border-t border-slate-800 bg-slate-900/80 flex items-center justify-end gap-2.5">
                <button
                    type="button"
                    @click="closeModal"
                    class="px-4 py-2.5 rounded-xl border border-slate-700 text-slate-300 hover:text-white text-xs font-bold transition min-h-[44px] cursor-pointer"
                >
                    বাদ দিন
                </button>

                <button
                    type="button"
                    @click="handleConfirm"
                    class="px-5 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 text-xs font-extrabold transition flex items-center gap-1.5 min-h-[44px] shadow-lg shadow-amber-500/20 cursor-pointer"
                >
                    <Check class="w-4 h-4" />
                    <span>ফর্মে বসান</span>
                </button>
            </div>
        </div>
    </div>
</template>
