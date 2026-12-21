<script setup>
import { ref, watch, nextTick, onMounted, onUnmounted } from 'vue';
import { router } from '@inertiajs/vue3';
import { Search, Mic, MicOff, X, ArrowRight, Sparkles } from 'lucide-vue-next';

const props = defineProps({
    modelValue: Boolean,
    autoVoice: { type: Boolean, default: false },
});

const emit = defineEmits(['update:modelValue']);

const query = ref('');
const results = ref([]);
const loading = ref(false);
const activeIndex = ref(0);
const isListening = ref(false);
const voiceHint = ref('');
const inputRef = ref(null);

let debounceTimer = null;
let recognition = null;

const fetchResults = async (q, autoOpenIfSingleVoice = false) => {
    loading.value = true;
    try {
        const res = await fetch(`/api/universal-search?q=${encodeURIComponent(q)}`, {
            headers: { Accept: 'application/json' },
        });
        if (res.ok) {
            const data = await res.json();
            results.value = data.results || [];
            activeIndex.value = 0;

            // Instant jump when voice spoken & clear top match exists!
            if (autoOpenIfSingleVoice && results.value.length > 0) {
                const top = results.value[0];
                const second = results.value[1];
                if (results.value.length === 1 || (top.score >= 95 && (!second || top.score - second.score >= 20))) {
                    navigateTo(top);
                }
            }
        }
    } catch {
        // ignore network hiccup
    } finally {
        loading.value = false;
    }
};

const navigateTo = (item) => {
    if (!item?.url) return;
    stopVoice();
    emit('update:modelValue', false);
    router.visit(item.url);
};

const stopVoice = () => {
    if (recognition) {
        try {
            recognition.onresult = null;
            recognition.onerror = null;
            recognition.onend = null;
            recognition.stop();
        } catch {
            // ignore
        }
        recognition = null;
    }
    isListening.value = false;
};

const startVoice = () => {
    if (typeof window === 'undefined') return;
    const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
    if (!SR) {
        voiceHint.value = 'এই ব্রাউজারে ভয়েস সার্চ নেই — সরাসরি টাইপ করুন।';
        return;
    }
    if (isListening.value) {
        stopVoice();
        return;
    }

    stopVoice();
    const rec = new SR();
    rec.lang = 'bn-BD';
    rec.continuous = false;
    rec.interimResults = true;
    recognition = rec;

    rec.onstart = () => {
        isListening.value = true;
        voiceHint.value = 'শুনছি... বলুন: যেমন "বাকি খাতা", "ফাহিম গ্লাস বয় স্যালারি", বা "মুদি"';
    };

    rec.onresult = (event) => {
        let finalText = '';
        let interimText = '';
        for (let i = event.resultIndex; i < event.results.length; i++) {
            const chunk = event.results[i][0]?.transcript || '';
            if (event.results[i].isFinal) finalText += chunk;
            else interimText += chunk;
        }
        const spoken = (finalText || interimText).trim();
        if (!spoken) return;
        query.value = spoken;

        if (finalText) {
            voiceHint.value = `খোঁজা হচ্ছে: “${spoken}”`;
            fetchResults(spoken, true);
        }
    };

    rec.onerror = () => {
        isListening.value = false;
        voiceHint.value = 'ভয়েস শোনা যায়নি — আবার মাইক চাপুন বা টাইপ করুন।';
    };

    rec.onend = () => {
        isListening.value = false;
    };

    try {
        rec.start();
    } catch {
        isListening.value = false;
    }
};

watch(() => props.modelValue, async (open) => {
    if (open) {
        query.value = '';
        voiceHint.value = '';
        fetchResults('');
        await nextTick();
        inputRef.value?.focus();
        if (props.autoVoice) {
            startVoice();
        }
    } else {
        stopVoice();
    }
});

watch(query, (val) => {
    if (debounceTimer) clearTimeout(debounceTimer);
    debounceTimer = setTimeout(() => {
        fetchResults(val, false);
    }, 120);
});

const onKeydown = (e) => {
    if (!props.modelValue) return;
    if (e.key === 'Escape') {
        emit('update:modelValue', false);
    } else if (e.key === 'ArrowDown') {
        e.preventDefault();
        if (results.value.length) activeIndex.value = (activeIndex.value + 1) % results.value.length;
    } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        if (results.value.length) activeIndex.value = (activeIndex.value - 1 + results.value.length) % results.value.length;
    } else if (e.key === 'Enter' && results.value[activeIndex.value]) {
        e.preventDefault();
        navigateTo(results.value[activeIndex.value]);
    }
};

onMounted(() => window.addEventListener('keydown', onKeydown));
onUnmounted(() => {
    stopVoice();
    window.removeEventListener('keydown', onKeydown);
});
</script>

<template>
    <div
        v-if="modelValue"
        class="fixed inset-0 z-50 flex items-start justify-center pt-12 sm:pt-20 px-3 bg-slate-950/80"
        @click.self="emit('update:modelValue', false)"
    >
        <div class="w-full max-w-xl bg-slate-900 border border-slate-800 rounded-2xl shadow-2xl overflow-hidden animate-slide-up">
            <!-- Search + Voice Input Bar -->
            <div class="p-3.5 border-b border-slate-800 flex items-center gap-2">
                <Search class="w-4 h-4 text-slate-400 shrink-0" />
                <input
                    ref="inputRef"
                    v-model="query"
                    data-no-voice
                    type="text"
                    placeholder="খুঁজুন বা মুখে বলুন: বাকি খাতা, মুদি, ফাহিম গ্লাস বয় স্যালারি..."
                    class="flex-1 bg-transparent text-sm text-white placeholder:text-slate-400 focus:outline-none"
                />
                <button
                    type="button"
                    @click="startVoice"
                    :class="[
                        'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer shrink-0',
                        isListening
                            ? 'bg-rose-600 text-white animate-pulse'
                            : 'bg-amber-500 hover:bg-amber-600 text-white'
                    ]"
                >
                    <MicOff v-if="isListening" class="w-3.5 h-3.5" />
                    <Mic v-else class="w-3.5 h-3.5" />
                    <span>{{ isListening ? 'থামান' : 'বলুন' }}</span>
                </button>
                <button
                    type="button"
                    @click="emit('update:modelValue', false)"
                    class="p-1.5 rounded-lg text-slate-400 hover:text-white cursor-pointer"
                >
                    <X class="w-4 h-4" />
                </button>
            </div>

            <!-- Live Voice Hint -->
            <div v-if="voiceHint" class="px-4 py-2 bg-slate-950/70 border-b border-slate-800 text-[11px] text-amber-400 flex items-center gap-1.5">
                <Sparkles class="w-3.5 h-3.5 shrink-0" />
                <span>{{ voiceHint }}</span>
            </div>

            <!-- Instant Results -->
            <div class="max-h-[60vh] overflow-y-auto divide-y divide-slate-800/70">
                <button
                    v-for="(item, idx) in results"
                    :key="item.url + '-' + idx"
                    type="button"
                    @click="navigateTo(item)"
                    @mouseenter="activeIndex = idx"
                    :class="[
                        'w-full px-4 py-3 text-left flex items-center justify-between gap-3 transition cursor-pointer',
                        idx === activeIndex ? 'bg-slate-800/80' : 'hover:bg-slate-800/40'
                    ]"
                >
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <span class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-amber-950 text-amber-300 border border-amber-800/60 shrink-0">
                                {{ item.badge }}
                            </span>
                            <span class="text-sm font-semibold text-white truncate">{{ item.title }}</span>
                        </div>
                        <p class="text-[11px] text-slate-400 mt-0.5 truncate">{{ item.subtitle }}</p>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <span v-if="item.meta" class="text-xs font-semibold text-amber-400 tabular-nums">{{ $bn(item.meta) }}</span>
                        <ArrowRight class="w-4 h-4 text-slate-400" />
                    </div>
                </button>

                <div v-if="!loading && results.length === 0" class="py-10 text-center text-xs text-slate-400">
                    “{{ query }}” দিয়ে কিছু পাওয়া যায়নি। অন্য নাম বা পদবি দিয়ে চেষ্টা করুন।
                </div>
            </div>

            <!-- Quick Voice Examples Footer -->
            <div class="px-4 py-2.5 bg-slate-950/60 border-t border-slate-800 flex flex-wrap items-center gap-1.5 text-[11px] text-slate-400">
                <span>উদাহরণ:</span>
                <button type="button" @click="query = 'বাকি খাতা'" class="px-2 py-0.5 rounded-lg bg-slate-900 border border-slate-800 hover:border-amber-500 text-slate-300 cursor-pointer">বাকি খাতা</button>
                <button type="button" @click="query = 'পার্টি'" class="px-2 py-0.5 rounded-lg bg-slate-900 border border-slate-800 hover:border-amber-500 text-slate-300 cursor-pointer">পার্টি / মহাজন</button>
                <button type="button" @click="query = 'হাজিরা'" class="px-2 py-0.5 rounded-lg bg-slate-900 border border-slate-800 hover:border-amber-500 text-slate-300 cursor-pointer">হাজিরা</button>
                <button type="button" @click="query = 'স্যালারি'" class="px-2 py-0.5 rounded-lg bg-slate-900 border border-slate-800 hover:border-amber-500 text-slate-300 cursor-pointer">স্যালারি</button>
            </div>
        </div>
    </div>
</template>
