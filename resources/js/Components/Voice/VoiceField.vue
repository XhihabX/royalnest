<script setup>
import { ref } from 'vue';
import { Mic, MicOff } from 'lucide-vue-next';
import { bnToEnDigits, normalizeSpokenNumbers } from '@/Composables/parseBulkVoiceText';

const props = defineProps({
    modelValue: [String, Number],
    mode: {
        type: String,
        default: 'text', // 'text', 'number', 'phone'
    },
    lang: {
        type: String,
        default: 'bn-BD',
    },
    append: {
        type: Boolean,
        default: false,
    },
    title: {
        type: String,
        default: 'মুখে বলুন',
    },
});

const emit = defineEmits(['update:modelValue', 'spoken']);

const isListening = ref(false);
let recognition = null;

const bnDigitMap = {
    '০': '0', '১': '1', '২': '2', '৩': '3', '৪': '4',
    '৫': '5', '৬': '6', '৭': '7', '৮': '8', '৯': '9',
};

const normalizeDigits = (str) => {
    let clean = String(str || '');
    for (const [bn, en] of Object.entries(bnDigitMap)) {
        clean = clean.replaceAll(bn, en);
    }
    return clean;
};

const toggle = () => {
    if (typeof window === 'undefined') return;
    const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
    if (!SpeechRecognition) {
        alert('এই ব্রাউজারে ভয়েস টাইপিং সাপোর্ট নেই। Chrome বা Edge ব্যবহার করুন।');
        return;
    }

    if (isListening.value && recognition) {
        recognition.stop();
        isListening.value = false;
        return;
    }

    recognition = new SpeechRecognition();
    recognition.lang = props.lang;
    recognition.continuous = false;
    recognition.interimResults = true;

    recognition.onstart = () => {
        isListening.value = true;
    };

    recognition.onresult = (event) => {
        let finalText = '';
        let interimText = '';
        for (let i = event.resultIndex; i < event.results.length; i++) {
            const chunk = event.results[i][0]?.transcript || '';
            if (event.results[i].isFinal) {
                finalText += chunk;
            } else {
                interimText += chunk;
            }
        }
        const spoken = (finalText || interimText).trim();
        if (!spoken) return;

        let value = spoken;
        if (props.mode === 'number') {
            const norm = normalizeSpokenNumbers(spoken);
            const match = norm.match(/-?\d+(?:\.\d+)?/);
            value = match ? parseFloat(match[0]) : '';
        } else if (props.mode === 'phone') {
            const norm = bnToEnDigits(spoken);
            value = norm.replace(/[^\d+]/g, '');
        } else if (props.append && props.modelValue && finalText) {
            value = `${props.modelValue} ${spoken}`.trim();
        }

        if (value !== '') {
            emit('update:modelValue', value);
            if (finalText) emit('spoken', spoken);
        }
    };

    recognition.onerror = () => {
        isListening.value = false;
    };

    recognition.onend = () => {
        isListening.value = false;
    };

    try {
        recognition.start();
    } catch {
        isListening.value = false;
    }
};
</script>

<template>
    <button
        type="button"
        @click="toggle"
        :title="isListening ? 'শুনছি... বন্ধ করতে চাপ দিন' : title"
        :class="[
            'rn-explicit-voice inline-flex items-center justify-center rounded-lg transition shrink-0 cursor-pointer border',
            isListening
                ? 'bg-rose-500 text-white border-rose-400 animate-pulse shadow-md shadow-rose-500/30 p-1.5'
                : 'bg-amber-500/10 hover:bg-amber-500/25 text-amber-400 border-amber-500/30 p-1.5'
        ]"
    >
        <MicOff v-if="isListening" class="w-3.5 h-3.5" />
        <Mic v-else class="w-3.5 h-3.5" />
    </button>
</template>
