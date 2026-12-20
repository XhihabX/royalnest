<script setup>
import { ref, computed, watch } from 'vue';
import { useVoiceCostParser } from '@/Composables/useVoiceCostParser';
import { parseBulkVoiceText, parseSingleVoiceItem } from '@/Composables/parseBulkVoiceText';
import {
    Mic,
    MicOff,
    X,
    Check,
    Trash2,
    Plus,
    Globe,
    RotateCcw,
    CheckCircle2,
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

const mode = ref('single'); // 'single' (একটা করে) | 'bulk' (সব একসাথে)
const rawText = ref('');
const parsedRows = ref([]);
const lastAddedMsg = ref('');
let sessionSpokenCommitted = false;

const fmt = (val) => '৳' + Math.round(Number(val || 0)).toLocaleString('bn-BD');

const parserContext = () => ({
    products: props.products,
    employees: props.employees,
    suppliers: props.suppliers,
});

const commitInputToList = (textOverride = null) => {
    const text = (textOverride !== null ? textOverride : rawText.value).trim();
    if (!text) return;

    if (mode.value === 'single') {
        // Parse as 1 separate item; if user pasted multiple lines/commas, split cleanly
        const hasMultipleLines = /[\n]/.test(text);
        const added = hasMultipleLines
            ? parseBulkVoiceText(text, parserContext()).map(r => ({ ...r, raw_spoken: text }))
            : [parseSingleVoiceItem(text, parserContext())].filter(Boolean);

        if (added.length) {
            parsedRows.value.push(...added);
            const last = added[added.length - 1];
            lastAddedMsg.value = added.length === 1
                ? `যোগ হয়েছে: ${last.name} — ${fmt(last.amount)}`
                : `${added.length}টি আইটেম লিস্টে যোগ হয়েছে`;
        }
    } else {
        const added = parseBulkVoiceText(text, parserContext());
        if (added.length) {
            parsedRows.value.push(...added);
            lastAddedMsg.value = `${added.length}টি আইটেম লিস্টে যোগ হয়েছে`;
        }
    }

    rawText.value = '';
    resetTranscript();
};

// Keep textarea showing live finalized transcript while listening
watch(transcript, (val) => {
    if (isListening.value && val && val.trim()) {
        rawText.value = val.trim();
    }
});

// When listening finishes in 'single' mode, auto-append that 1 item as its own card!
watch(isListening, (listening, wasListening) => {
    if (wasListening && !listening && !sessionSpokenCommitted) {
        const finalText = (transcript.value || rawText.value || '').trim();
        if (finalText) {
            sessionSpokenCommitted = true;
            if (mode.value === 'single') {
                commitInputToList(finalText);
            } else {
                rawText.value = finalText;
            }
        }
    }
});

// Clear rows only after a successful save closes the modal
watch(() => props.saving, (nowSaving, prevSaving) => {
    if (prevSaving && !nowSaving && !props.modelValue) {
        parsedRows.value = [];
        rawText.value = '';
        lastAddedMsg.value = '';
    }
});

watch(() => props.modelValue, (open) => {
    if (!open && isListening.value) {
        stopListening();
    }
});

const toggleMic = async () => {
    lastAddedMsg.value = '';
    if (isListening.value) {
        stopListening();
    } else {
        sessionSpokenCommitted = false;
        rawText.value = '';
        resetTranscript();
        await startListening({
            continuous: mode.value === 'bulk',
            append: false,
        });
    }
};

const toggleLang = () => {
    setLanguage(voiceLanguage.value === 'bn-BD' ? 'en-US' : 'bn-BD');
};

const onInputKeydown = (e) => {
    if (mode.value === 'single' && e.key === 'Enter' && !e.shiftKey) {
        e.preventDefault();
        commitInputToList();
    }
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
        raw_spoken: '',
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

const clearList = () => {
    if (isListening.value) stopListening();
    resetTranscript();
    rawText.value = '';
    parsedRows.value = [];
    lastAddedMsg.value = '';
};

const close = () => {
    if (isListening.value) stopListening();
    emit('update:modelValue', false);
};

const confirmQueue = () => {
    if (!validRows.value.length) return;
    emit('add-to-queue', validRows.value.map(r => ({ ...r })));
    clearList();
    close();
};

const confirmSaveNow = () => {
    if (!validRows.value.length) return;
    emit('save-now', validRows.value.map(r => ({ ...r })));
};
</script>

<template>
    <div
        v-if="modelValue"
        class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-slate-950/80 backdrop-blur-sm p-0 sm:p-4"
        @click.self="close"
    >
        <div class="w-full sm:max-w-2xl bg-slate-900 border border-slate-800 rounded-t-3xl sm:rounded-2xl max-h-[92vh] flex flex-col animate-slide-up overflow-hidden">
            <!-- Header -->
            <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between gap-2">
                <div>
                    <h2 class="text-base font-bold text-white flex items-center gap-2">
                        <Mic class="w-4 h-4 text-amber-400" />
                        <span>ভয়েস এন্ট্রি</span>
                    </h2>
                    <p class="text-[11px] text-slate-400 mt-0.5">একটা করে বলুন — প্রতিটা আলাদা লাইন হয়ে নিচে জমবে</p>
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
                <!-- Mode Switcher: One-by-One (default) vs All-at-Once -->
                <div class="grid grid-cols-2 gap-1.5 p-1 rounded-xl bg-slate-950 border border-slate-800 text-xs">
                    <button
                        type="button"
                        @click="mode = 'single'"
                        :class="['py-2 rounded-lg font-semibold transition cursor-pointer', mode === 'single' ? 'bg-amber-500 text-slate-950' : 'text-slate-300']"
                    >
                        একটা করে বলুন (সঠিক)
                    </button>
                    <button
                        type="button"
                        @click="mode = 'bulk'"
                        :class="['py-2 rounded-lg font-semibold transition cursor-pointer', mode === 'bulk' ? 'bg-amber-500 text-slate-950' : 'text-slate-300']"
                    >
                        সব একসাথে / পেস্ট
                    </button>
                </div>

                <!-- Mic + Input Box -->
                <div class="flex flex-col sm:flex-row gap-3 items-stretch sm:items-start">
                    <button
                        type="button"
                        @click="toggleMic"
                        :class="[
                            'px-4 py-3.5 sm:py-6 rounded-2xl border font-semibold text-xs flex sm:flex-col items-center justify-center gap-1.5 shrink-0 sm:w-28 transition cursor-pointer',
                            isListening
                                ? 'bg-rose-600 text-white border-rose-500 ring-4 ring-rose-500/25'
                                : 'bg-amber-500 text-slate-950 border-amber-500'
                        ]"
                    >
                        <MicOff v-if="isListening" class="w-5 h-5" />
                        <Mic v-else class="w-5 h-5" />
                        <span>{{ isListening ? 'থামান' : (parsedRows.length && mode === 'single' ? 'পরেরটা বলুন' : 'বলুন') }}</span>
                    </button>

                    <div class="flex-1 space-y-2">
                        <textarea
                            v-model="rawText"
                            data-no-voice
                            @keydown="onInputKeydown"
                            :rows="mode === 'single' ? 2 : 3"
                            :placeholder="mode === 'single' ? '১টি আইটেম বলুন বা লিখুন: যেমন “চাল ১০ কেজি ১২০০ টাকা”' : 'অনেকগুলো একসাথে লিখুন বা পেস্ট করুন (প্রতি লাইনে একটি)...'"
                            class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-sm text-white focus:outline-none focus:border-amber-500 resize-none"
                        ></textarea>

                        <div v-if="isListening || statusText === 'মাইক চালু হচ্ছে...'" class="text-[11px] text-emerald-400 font-medium flex items-center gap-1.5">
                            <span class="w-2 h-2 rounded-full bg-emerald-400 animate-ping shrink-0"></span>
                            <span>{{ statusText }}</span>
                            <span v-if="interimTranscript" class="text-amber-300 italic truncate">“{{ interimTranscript }}”</span>
                        </div>

                        <div v-else-if="lastAddedMsg" class="text-[11px] text-emerald-400 font-medium flex items-center gap-1.5">
                            <CheckCircle2 class="w-3.5 h-3.5 shrink-0" />
                            <span>{{ lastAddedMsg }} — পরেরটা বলতে আবার “পরেরটা বলুন” চাপুন</span>
                        </div>

                        <div v-if="errorMessage" class="p-2.5 rounded-xl bg-rose-950 border border-rose-800 text-[11px] text-rose-300">
                            {{ errorMessage }}
                        </div>
                        <div v-else-if="!isSupported" class="p-2.5 rounded-xl bg-amber-950 border border-amber-800 text-[11px] text-amber-300">
                            এই ব্রাউজারে সরাসরি মাইক সাপোর্ট নেই। বক্সে আপনার <strong>ফোন কীবোর্ডের মাইক</strong> দিয়ে বলে “+ লিস্টে যোগ” চাপুন।
                        </div>

                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[11px] text-slate-400">
                                {{ mode === 'single' ? 'বলা শেষ হলেই অটো নিচে আলাদা লাইন হবে' : 'বলা/পেস্ট শেষে নিচের বাটন চাপুন' }}
                            </span>
                            <button
                                type="button"
                                @click="commitInputToList()"
                                :disabled="!rawText.trim()"
                                class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-white text-xs font-semibold inline-flex items-center gap-1 cursor-pointer disabled:opacity-40 shrink-0"
                            >
                                <Plus class="w-3.5 h-3.5" />
                                <span>লিস্টে যোগ</span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Separate Accumulated Items List -->
                <div class="space-y-2.5 pt-3 border-t border-slate-800">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-white">তৈরি হওয়া লিস্ট ({{ $bn(parsedRows.length) }}টি)</span>
                        <div class="flex items-center gap-3">
                            <button v-if="parsedRows.length" type="button" @click="clearList" class="text-[11px] text-slate-400 hover:text-rose-400 inline-flex items-center gap-1 cursor-pointer">
                                <RotateCcw class="w-3 h-3" /> সব মুছুন
                            </button>
                            <button type="button" @click="addBlankRow" class="text-xs font-semibold text-amber-400 hover:underline inline-flex items-center gap-1 cursor-pointer">
                                <Plus class="w-3.5 h-3.5" /> খালি লাইন
                            </button>
                        </div>
                    </div>

                    <div v-if="parsedRows.length" class="space-y-2">
                        <div v-for="(row, idx) in parsedRows" :key="row.uid" class="p-3 rounded-xl bg-slate-950 border border-slate-800 space-y-2 text-xs">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="w-5 h-5 rounded-full bg-slate-800 text-slate-300 text-[10px] font-bold flex items-center justify-center shrink-0">{{ $bn(idx + 1) }}</span>

                                <select v-model="row.transaction_type" class="bg-slate-900 border border-slate-800 rounded-lg px-2 py-1.5 text-white font-medium">
                                    <option value="purchase">বাজার (স্টক)</option>
                                    <option value="expense">সাধারণ খরচ</option>
                                    <option value="salary_payment">স্টাফ বেতন</option>
                                    <option value="salary_advance">স্টাফ অগ্রিম</option>
                                    <option value="supplier_payment">পুরানো বিল শোধ</option>
                                </select>

                                <select v-if="row.transaction_type === 'purchase'" v-model="row.product_id" @change="onRowProductChange(row)" class="flex-1 min-w-[130px] bg-slate-900 border border-slate-800 rounded-lg px-2 py-1.5 text-white">
                                    <option value="">{{ row.name }} (সাধারণ খরচ হবে)</option>
                                    <option v-for="p in products" :key="p.id" :value="p.id">{{ p.name }}</option>
                                </select>
                                <select v-else-if="row.transaction_type === 'salary_payment' || row.transaction_type === 'salary_advance'" v-model="row.employee_id" class="flex-1 min-w-[130px] bg-slate-900 border border-slate-800 rounded-lg px-2 py-1.5 text-white">
                                    <option value="" disabled>স্টাফ বাছুন...</option>
                                    <option v-for="e in employees" :key="e.id" :value="e.id">{{ e.name }}</option>
                                </select>
                                <select v-else-if="row.transaction_type === 'supplier_payment'" v-model="row.supplier_id" class="flex-1 min-w-[130px] bg-slate-900 border border-slate-800 rounded-lg px-2 py-1.5 text-white">
                                    <option value="" disabled>মহাজন বাছুন...</option>
                                    <option v-for="s in suppliers" :key="s.id" :value="s.id">{{ s.name }}</option>
                                </select>
                                <input v-else type="text" v-model="row.name" placeholder="খরচের নাম" class="flex-1 min-w-[130px] bg-slate-900 border border-slate-800 rounded-lg px-2.5 py-1.5 text-white" />

                                <button type="button" @click="removeRow(idx)" class="p-1.5 text-slate-400 hover:text-rose-400 cursor-pointer" title="বাদ দিন">
                                    <Trash2 class="w-3.5 h-3.5" />
                                </button>
                            </div>

                            <div class="flex flex-wrap items-center gap-2 pl-7">
                                <template v-if="row.transaction_type === 'purchase'">
                                    <input type="number" step="any" v-model="row.quantity" class="w-16 bg-slate-900 border border-slate-800 rounded-lg px-2 py-1 text-white tabular-nums" placeholder="পরিমাণ" />
                                    <input type="text" v-model="row.unit" class="w-14 bg-slate-900 border border-slate-800 rounded-lg px-2 py-1 text-white" placeholder="একক" />
                                    <div class="inline-flex rounded-lg border border-slate-800 bg-slate-900 p-0.5 text-[11px]">
                                        <button type="button" @click="row.payment_mode = 'cash'" :class="['px-2 py-0.5 rounded font-semibold cursor-pointer', row.payment_mode === 'cash' ? 'bg-emerald-600 text-white' : 'text-slate-400']">নগদ</button>
                                        <button type="button" @click="row.payment_mode = 'due'" :class="['px-2 py-0.5 rounded font-semibold cursor-pointer', row.payment_mode === 'due' ? 'bg-rose-600 text-white' : 'text-slate-400']">বাকি</button>
                                    </div>
                                    <select
                                        v-if="row.payment_mode === 'due'"
                                        v-model="row.supplier_id"
                                        class="min-w-[130px] max-w-[180px] bg-slate-900 border border-rose-800/70 rounded-lg px-2 py-1 text-white text-[11px]"
                                    >
                                        <option value="">মহাজন বাছুন...</option>
                                        <option v-for="s in suppliers" :key="s.id" :value="s.id">{{ s.name }}</option>
                                    </select>
                                </template>
                                <span v-if="row.raw_spoken" class="text-[10px] text-slate-400 italic truncate max-w-[200px]">“{{ row.raw_spoken }}”</span>

                                <div class="ml-auto flex items-center gap-1.5">
                                    <span class="text-slate-400">৳</span>
                                    <input type="number" step="any" v-model="row.amount" class="w-24 text-right bg-slate-900 border border-slate-800 rounded-lg px-2 py-1 text-white font-semibold tabular-nums" />
                                </div>
                            </div>
                        </div>
                    </div>
                    <p v-else class="py-6 text-center text-xs text-slate-400">
                        “বলুন” চেপে ১টি আইটেম বলুন — এখানে ১, ২, ৩ করে আলাদা লাইন জমা হবে।
                    </p>
                </div>
            </div>

            <!-- Footer -->
            <div class="px-5 py-3.5 border-t border-slate-800 bg-slate-950/60 flex flex-wrap items-center justify-between gap-2">
                <div class="text-xs text-slate-300">
                    মোট <strong class="text-white">{{ $bn(validRows.length) }}টি</strong> • <strong class="text-white tabular-nums">{{ fmt(totalPreview) }}</strong>
                </div>
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        @click="confirmQueue"
                        :disabled="!validRows.length || saving"
                        class="px-3.5 py-2 rounded-xl border border-slate-800 bg-slate-900 hover:bg-slate-800 text-xs font-semibold text-white cursor-pointer disabled:opacity-40"
                    >
                        কিউতে পাঠান
                    </button>
                    <button
                        type="button"
                        @click="confirmSaveNow"
                        :disabled="!validRows.length || saving"
                        class="px-4 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs font-semibold inline-flex items-center gap-1.5 cursor-pointer disabled:opacity-40"
                    >
                        <Check class="w-3.5 h-3.5" />
                        <span>{{ saving ? 'সেভ হচ্ছে...' : 'সব সেভ করুন' }}</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
