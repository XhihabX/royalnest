<script setup>
import { ref, computed, watch } from 'vue';
import { useVoiceCostParser } from '@/Composables/useVoiceCostParser';
import { parseBulkVoiceText } from '@/Composables/parseBulkVoiceText';
import {
    Mic,
    MicOff,
    X,
    Check,
    Trash2,
    Sparkles,
    Plus,
    Globe,
    RotateCcw,
} from 'lucide-vue-next';

const props = defineProps({
    modelValue: Boolean,
    products: { type: Array, default: () => [] },
    employees: { type: Array, default: () => [] },
    suppliers: { type: Array, default: () => [] },
    saving: { type: Boolean, default: false },
});

const emit = defineEmits(['update:modelValue', 'add-to-queue', 'save-now']);

const {
    isListening,
    transcript,
    interimTranscript,
    voiceLanguage,
    errorMessage,
    statusText,
    isSupported,
    startListening,
    stopListening,
    resetTranscript,
    setLanguage,
} = useVoiceCostParser();

const rawText = ref('');
const parsedRows = ref([]);
const prefixBeforeMic = ref('');
let parseTimer = null;

watch(transcript, (val) => {
    if (isListening.value || (val && val.trim())) {
        const base = prefixBeforeMic.value.trim();
        const spoken = (val || '').trim();
        rawText.value = base && spoken ? `${base}, ${spoken}` : (spoken || base);
    }
});

watch(rawText, (val) => {
    if (parseTimer) window.clearTimeout(parseTimer);
    if (!val || !val.trim()) {
        parsedRows.value = [];
        return;
    }
    parseTimer = window.setTimeout(() => {
        parseAll();
    }, 350);
});

watch(isListening, (listening, wasListening) => {
    if (wasListening && !listening && rawText.value.trim()) {
        parseAll();
    }
});

const toggleMic = async () => {
    if (isListening.value) {
        stopListening();
    } else {
        prefixBeforeMic.value = rawText.value.trim();
        resetTranscript();
        await startListening({ continuous: true, append: false });
    }
};

const toggleLang = () => {
    setLanguage(voiceLanguage.value === 'bn-BD' ? 'en-US' : 'bn-BD');
};

const findBestMatch = (text, list, key = 'name') => {
    const norm = text.toLowerCase();
    const sorted = [...(list || [])].sort((a, b) => (b[key]?.length || 0) - (a[key]?.length || 0));
    for (const item of sorted) {
        const candidate = (item[key] || '').toLowerCase().trim();
        if (candidate.length >= 2 && norm.includes(candidate)) {
            return item;
        }
    }
    const words = norm.split(/\s+/).filter(w => w.length >= 2);
    for (const item of sorted) {
        const cWords = (item[key] || '').toLowerCase().split(/\s+/).filter(w => w.length >= 2);
        if (cWords.some(cw => words.includes(cw))) {
            return item;
        }
    }
    return null;
};

const detectExpenseCategory = (text) => {
    const t = text.toLowerCase();
    if (/গ্যাস|gas/.test(t)) return 'gas';
    if (/বিদ্যুৎ|কারেন্ট|electric|bill/.test(t)) return 'electricity';
    if (/পানি|water/.test(t)) return 'water';
    if (/দোকান ভাড়া|বাড়ি ভাড়া|rent/.test(t)) return 'rent';
    if (/রিকশা|ভ্যান|সিএনজি|গাড়ি|ভাড়া|transport|auto/.test(t)) return 'transport';
    if (/মেরামত|মিস্ত্রি|repair/.test(t)) return 'repairs';
    if (/পরিষ্কার|সাবান|হারপিক|clean/.test(t)) return 'cleaning';
    return 'other';
};

const unitMap = [
    { re: /(\d+(?:\.\d+)?)\s*(কেজি|kg|kilo)/i, unit: 'kg' },
    { re: /(\d+(?:\.\d+)?)\s*(গ্রাম|gm|gram|g\b)/i, unit: 'g' },
    { re: /(\d+(?:\.\d+)?)\s*(লিটার|ltr|liter|litre|l\b)/i, unit: 'L' },
    { re: /(\d+(?:\.\d+)?)\s*(মিলি|ml\b)/i, unit: 'ml' },
    { re: /(\d+(?:\.\d+)?)\s*(বস্তা|sack|bag)/i, unit: 'sack' },
    { re: /(\d+(?:\.\d+)?)\s*(প্যাকেট|pkt|pack)/i, unit: 'pkt' },
    { re: /(\d+(?:\.\d+)?)\s*(বক্স|box|কার্টন|carton)/i, unit: 'box' },
    { re: /(\d+(?:\.\d+)?)\s*(ডজন|dozen)/i, unit: 'dozen' },
    { re: /(\d+(?:\.\d+)?)\s*(বোতল|bottle)/i, unit: 'bottle' },
    { re: /(\d+(?:\.\d+)?)\s*(পিস|pcs|pc|টা|টি)/i, unit: 'pcs' },
];

const parseClause = (raw) => {
    // Convert Bengali digits and strip commas inside numbers (e.g. 1,200 -> 1200)
    const clean = bnToEnDigits(raw).replace(/(\d),(\d{3})/g, '$1$2').trim();
    if (!clean) return null;

    const isDue = /বাকি|বাকিতে|বকেয়া|\bdue\b|\bcredit\b/i.test(clean);
    const isOldDuePay = /বিল শোধ|বাকি শোধ|মহাজন|due pay/i.test(clean);
    const isAdvance = /অগ্রিম|এডভান্স|advance/i.test(clean);
    const isSalary = /বেতন|হাজিরা|স্যালারি|salary|wage/i.test(clean);
    const isConsumeNow = /আজই শেষ|আজকের রান্না|consume/i.test(clean);

    // Extract quantity + unit
    let qty = 1;
    let unit = 'kg';
    let hasQty = false;
    let working = clean;
    for (const u of unitMap) {
        const m = working.match(u.re);
        if (m) {
            qty = parseFloat(m[1]) || 1;
            unit = u.unit;
            hasQty = true;
            working = working.replace(m[0], ' ');
            break;
        }
    }

    // Extract amount (prefer number followed by টাকা/tk/৳, else last number in clause)
    let amount = 0;
    const tkMatch = working.match(/(?:৳\s*)?(\d+(?:\.\d+)?)\s*(?:টাকা|taka|tk\b)/i)
        || working.match(/৳\s*(\d+(?:\.\d+)?)/i);
    if (tkMatch) {
        amount = parseFloat(tkMatch[1]) || 0;
    } else {
        const nums = [...working.matchAll(/\d+(?:\.\d+)?/g)].map(m => parseFloat(m[0]));
        if (nums.length > 0) {
            amount = nums[nums.length - 1] || 0;
        }
    }

    // Check explicit type
    let type = 'expense';
    let product = null;
    let employee = null;
    let supplier = null;

    if (isOldDuePay) {
        type = 'supplier_payment';
        supplier = findBestMatch(clean, props.suppliers);
    } else if (isAdvance) {
        type = 'salary_advance';
        employee = findBestMatch(clean, props.employees);
    } else if (isSalary) {
        type = 'salary_payment';
        employee = findBestMatch(clean, props.employees);
    } else {
        product = findBestMatch(clean, props.products);
        if (product) {
            type = 'purchase';
            if (!hasQty) {
                unit = product.purchase_unit || product.base_unit || 'kg';
            }
            if (amount <= 0 && Number(product.cost_price || 0) > 0) {
                amount = Math.round(qty * Number(product.cost_price));
            }
        } else {
            // Also check if an employee name was spoken alone with an amount
            const empMaybe = findBestMatch(clean, props.employees);
            if (empMaybe && !hasQty && !/ভাড়া|গ্যাস|বিদ্যুৎ|পানি|রিকশা|মেরামত/.test(clean)) {
                type = 'salary_payment';
                employee = empMaybe;
            }
        }
    }

    const labelText = working
        .replace(/(?:৳\s*)?\d+(?:\.\d+)?\s*(?:টাকা|taka|tk\b)?/gi, ' ')
        .replace(/বাকিতে|বাকি শোধ|বিল শোধ|বাকি|নগদে|নগদ|ক্যাশে|ক্যাশ|বেতন|হাজিরা|অগ্রিম|আজই শেষ|\bdue\b|\bcash\b|\bcredit\b/gi, ' ')
        .replace(/\s+/g, ' ')
        .trim();

    return {
        uid: Math.random().toString(36).slice(2, 9),
        transaction_type: type,
        name: product?.name || employee?.name || supplier?.name || labelText || clean,
        product_id: product?.id || '',
        employee_id: employee?.id || '',
        supplier_id: supplier?.id || product?.supplier_id || '',
        expense_category: type === 'expense' ? detectExpenseCategory(clean) : 'other',
        quantity: qty,
        unit,
        amount: Math.round(amount * 100) / 100,
        payment_mode: isDue && type === 'purchase' ? 'due' : 'cash',
        is_purchase_and_consume: isConsumeNow,
        notes: '',
    };
};

const parseAll = () => {
    parsedRows.value = parseBulkVoiceText(rawText.value, {
        products: props.products,
        employees: props.employees,
        suppliers: props.suppliers,
    });
};

const addBlankRow = () => {
    parsedRows.value.push({
        uid: Math.random().toString(36).slice(2, 9),
        transaction_type: 'expense',
        name: '',
        product_id: '',
        employee_id: '',
        supplier_id: '',
        expense_category: 'other',
        quantity: 1,
        unit: 'kg',
        amount: 0,
        payment_mode: 'cash',
        is_purchase_and_consume: false,
        notes: '',
    });
};

const removeRow = (idx) => parsedRows.value.splice(idx, 1);

const onRowProductChange = (row) => {
    const prod = (props.products || []).find(p => p.id === row.product_id);
    if (!prod) return;
    row.name = prod.name;
    row.unit = prod.purchase_unit || prod.base_unit || 'kg';
    if (!row.amount && Number(prod.cost_price || 0) > 0) {
        row.amount = Math.round((parseFloat(row.quantity) || 1) * Number(prod.cost_price));
    }
};

const validRows = computed(() =>
    parsedRows.value.filter(r => Number(r.amount || 0) > 0 && (r.name?.trim() || r.product_id || r.employee_id || r.supplier_id))
);
const totalPreview = computed(() =>
    validRows.value.reduce((s, r) => s + Number(r.amount || 0), 0)
);

const fmt = (val) => '৳' + Math.round(Number(val || 0)).toLocaleString('bn-BD');

const close = () => {
    if (isListening.value) stopListening();
    emit('update:modelValue', false);
};

const resetAll = () => {
    if (isListening.value) stopListening();
    resetTranscript();
    prefixBeforeMic.value = '';
    rawText.value = '';
    parsedRows.value = [];
};

const confirmQueue = () => {
    if (!validRows.value.length) return;
    emit('add-to-queue', validRows.value.map(r => ({ ...r })));
    resetAll();
    close();
};

const confirmSaveNow = () => {
    if (!validRows.value.length) return;
    emit('save-now', validRows.value.map(r => ({ ...r })));
};

watch(() => props.modelValue, (open) => {
    if (!open && isListening.value) {
        stopListening();
    }
});
</script>

<template>
    <div
        v-if="modelValue"
        class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-slate-950/80 backdrop-blur-sm p-0 sm:p-4"
        @click.self="close"
    >
        <div class="w-full sm:max-w-2xl bg-slate-900 border border-slate-800 rounded-t-3xl sm:rounded-2xl max-h-[92vh] flex flex-col animate-slide-up overflow-hidden">
            <!-- Header -->
            <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between">
                <div>
                    <h2 class="text-base font-bold text-white flex items-center gap-2">
                        <Mic class="w-4 h-4 text-amber-400" />
                        <span>একসাথে বাল্ক ভয়েস / টেক্সট এন্ট্রি</span>
                    </h2>
                    <p class="text-[11px] text-slate-400 mt-0.5">একবারেই অনেকগুলো বাজার, খরচ বা স্টাফ বিল বলুন বা পেস্ট করুন</p>
                </div>
                <div class="flex items-center gap-1.5">
                    <button type="button" @click="toggleLang" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-800 bg-slate-950 text-xs text-slate-200 cursor-pointer">
                        <Globe class="w-3.5 h-3.5 text-amber-400" />
                        <span>{{ voiceLanguage === 'bn-BD' ? 'বাংলা' : 'EN' }}</span>
                    </button>
                    <button type="button" @click="close" class="p-1.5 rounded-lg text-slate-400 hover:bg-slate-800 cursor-pointer">
                        <X class="w-5 h-5" />
                    </button>
                </div>
            </div>

            <!-- Body -->
            <div class="p-5 overflow-y-auto space-y-4 flex-1">
                <!-- Mic + Textarea -->
                <div class="flex flex-col sm:flex-row gap-3 items-stretch sm:items-start">
                    <button
                        type="button"
                        @click="toggleMic"
                        :class="[
                            'px-4 py-3 sm:py-6 rounded-2xl border font-semibold text-xs flex sm:flex-col items-center justify-center gap-2 shrink-0 sm:w-28 transition cursor-pointer',
                            isListening
                                ? 'bg-rose-600 text-white border-rose-500 ring-4 ring-rose-500/25'
                                : 'bg-amber-500 text-slate-950 border-amber-500'
                        ]"
                    >
                        <MicOff v-if="isListening" class="w-5 h-5" />
                        <Mic v-else class="w-5 h-5" />
                        <span>{{ isListening ? 'থামান' : 'বলুন' }}</span>
                        <span class="text-[10px] opacity-85 hidden sm:inline">{{ isListening ? 'শুনছে...' : 'একটানা বলুন' }}</span>
                    </button>

                    <div class="flex-1 space-y-2">
                        <textarea
                            v-model="rawText"
                            rows="3"
                            placeholder='একটানা বলুন বা লিখুন: "চাল দশ কেজি বারোশো টাকা তেল দুই লিটার তিনশো ষাট টাকা মুরগি পাঁচ কেজি বাকি রিকশা ভাড়া পঞ্চাশ টাকা করিম পাঁচশো টাকা বেতন"'
                            class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-sm text-white focus:outline-none focus:border-amber-500 resize-none"
                        ></textarea>
                        <div v-if="isListening || statusText === 'মাইক চালু হচ্ছে...'" class="text-[11px] text-emerald-400 font-medium flex items-center gap-1.5">
                            <span class="w-2 h-2 rounded-full bg-emerald-400 animate-ping"></span>
                            <span>{{ statusText }}</span>
                            <span v-if="interimTranscript" class="text-amber-300 italic truncate">“{{ interimTranscript }}”</span>
                        </div>
                        <div v-if="errorMessage" class="p-2.5 rounded-xl bg-rose-950 border border-rose-800 text-[11px] text-rose-300">
                            {{ errorMessage }}
                        </div>
                        <div v-else-if="!isSupported" class="p-2.5 rounded-xl bg-amber-950 border border-amber-800 text-[11px] text-amber-300">
                            এই ব্রাউজারে সরাসরি মাইক সাপোর্ট নেই। উপরের বক্সে আপনার <strong>ফোন কীবোর্ডের মাইক</strong> দিয়ে বলুন — সিস্টেম সাথে সাথে লিস্ট বানিয়ে দেবে।
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[11px] text-slate-400">কমা ছাড়াই “টাকা” বলে একটানা বলুন — অটো আলাদা হবে</span>
                            <div class="flex items-center gap-1.5">
                                <button v-if="rawText || parsedRows.length" type="button" @click="resetAll" class="px-2.5 py-1.5 rounded-lg border border-slate-800 text-xs text-slate-300 hover:bg-slate-800 inline-flex items-center gap-1 cursor-pointer">
                                    <RotateCcw class="w-3 h-3" /> মুছুন
                                </button>
                                <button type="button" @click="parseAll" :disabled="!rawText.trim()" class="px-3.5 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-white text-xs font-semibold inline-flex items-center gap-1.5 cursor-pointer disabled:opacity-40">
                                    <Sparkles class="w-3.5 h-3.5 text-amber-400" />
                                    <span>লিস্ট বানান</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Parsed Editable Preview Rows -->
                <div v-if="parsedRows.length" class="space-y-2.5 pt-2 border-t border-slate-800">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-white">যাচাই ও এডিট করুন ({{ parsedRows.length }}টি — আগে দেখুন, অটো সেভ হবে না)</span>
                        <button type="button" @click="addBlankRow" class="text-xs font-semibold text-amber-400 hover:underline inline-flex items-center gap-1 cursor-pointer">
                            <Plus class="w-3.5 h-3.5" /> লাইন যোগ
                        </button>
                    </div>

                    <div v-for="(row, idx) in parsedRows" :key="row.uid" class="p-3 rounded-xl bg-slate-950 border border-slate-800 space-y-2 text-xs">
                        <div class="flex flex-wrap items-center gap-2">
                            <select v-model="row.transaction_type" class="bg-slate-900 border border-slate-800 rounded-lg px-2 py-1.5 text-white font-medium">
                                <option value="purchase">বাজার (স্টক)</option>
                                <option value="expense">সাধারণ খরচ</option>
                                <option value="salary_payment">স্টাফ বেতন</option>
                                <option value="salary_advance">স্টাফ অগ্রিম</option>
                                <option value="supplier_payment">পুরানো বিল শোধ</option>
                            </select>

                            <select v-if="row.transaction_type === 'purchase'" v-model="row.product_id" @change="onRowProductChange(row)" class="flex-1 min-w-[140px] bg-slate-900 border border-slate-800 rounded-lg px-2 py-1.5 text-white">
                                <option value="">{{ row.name }} (সাধারণ খরচ হবে)</option>
                                <option v-for="p in products" :key="p.id" :value="p.id">{{ p.name }}</option>
                            </select>
                            <select v-else-if="row.transaction_type === 'salary_payment' || row.transaction_type === 'salary_advance'" v-model="row.employee_id" class="flex-1 min-w-[140px] bg-slate-900 border border-slate-800 rounded-lg px-2 py-1.5 text-white">
                                <option value="" disabled>স্টাফ বাছুন...</option>
                                <option v-for="e in employees" :key="e.id" :value="e.id">{{ e.name }}</option>
                            </select>
                            <select v-else-if="row.transaction_type === 'supplier_payment'" v-model="row.supplier_id" class="flex-1 min-w-[140px] bg-slate-900 border border-slate-800 rounded-lg px-2 py-1.5 text-white">
                                <option value="" disabled>মহাজন বাছুন...</option>
                                <option v-for="s in suppliers" :key="s.id" :value="s.id">{{ s.name }}</option>
                            </select>
                            <input v-else type="text" v-model="row.name" placeholder="খরচের নাম" class="flex-1 min-w-[140px] bg-slate-900 border border-slate-800 rounded-lg px-2.5 py-1.5 text-white" />

                            <button type="button" @click="removeRow(idx)" class="p-1.5 text-slate-400 hover:text-rose-400 cursor-pointer" title="বাদ দিন">
                                <Trash2 class="w-3.5 h-3.5" />
                            </button>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <template v-if="row.transaction_type === 'purchase'">
                                <input type="number" step="any" v-model="row.quantity" class="w-16 bg-slate-900 border border-slate-800 rounded-lg px-2 py-1 text-white tabular-nums" placeholder="পরিমাণ" />
                                <input type="text" v-model="row.unit" class="w-14 bg-slate-900 border border-slate-800 rounded-lg px-2 py-1 text-white" placeholder="একক" />
                                <div class="inline-flex rounded-lg border border-slate-800 bg-slate-900 p-0.5 text-[11px]">
                                    <button type="button" @click="row.payment_mode = 'cash'" :class="['px-2 py-0.5 rounded font-semibold cursor-pointer', row.payment_mode === 'cash' ? 'bg-emerald-600 text-white' : 'text-slate-400']">নগদ</button>
                                    <button type="button" @click="row.payment_mode = 'due'" :class="['px-2 py-0.5 rounded font-semibold cursor-pointer', row.payment_mode === 'due' ? 'bg-rose-600 text-white' : 'text-slate-400']">বাকি</button>
                                </div>
                            </template>

                            <div class="ml-auto flex items-center gap-1.5">
                                <span class="text-slate-400">মোট ৳</span>
                                <input type="number" step="any" v-model="row.amount" class="w-24 text-right bg-slate-900 border border-slate-800 rounded-lg px-2 py-1 text-white font-semibold tabular-nums" />
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Footer -->
            <div class="px-5 py-3.5 border-t border-slate-800 bg-slate-950/60 flex flex-wrap items-center justify-between gap-2">
                <div class="text-xs text-slate-300">
                    মোট <strong class="text-white">{{ validRows.length }}টি</strong> • <strong class="text-white tabular-nums">{{ fmt(totalPreview) }}</strong>
                </div>
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        @click="confirmQueue"
                        :disabled="!validRows.length || saving"
                        class="px-3.5 py-2 rounded-xl border border-slate-800 bg-slate-900 hover:bg-slate-800 text-xs font-semibold text-white cursor-pointer disabled:opacity-40"
                    >
                        কিউতে যোগ করুন
                    </button>
                    <button
                        type="button"
                        @click="confirmSaveNow"
                        :disabled="!validRows.length || saving"
                        class="px-4 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs font-semibold inline-flex items-center gap-1.5 cursor-pointer disabled:opacity-40"
                    >
                        <Check class="w-3.5 h-3.5" />
                        <span>{{ saving ? 'সেভ হচ্ছে...' : 'সব ইমপোর্ট ও সেভ করুন' }}</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
