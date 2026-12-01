<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { Plus, Check, X } from 'lucide-vue-next';
import VoiceField from '@/Components/Voice/VoiceField.vue';

const props = defineProps({
    group: {
        type: String,
        required: true,
    },
    placeholder: {
        type: String,
        default: 'নতুন নাম লিখুন বা বলুন',
    },
    buttonLabel: {
        type: String,
        default: 'নতুন',
    },
});

const emit = defineEmits(['added']);

const open = ref(false);
const label = ref('');
const saving = ref(false);

const submit = () => {
    const clean = label.value.trim();
    if (!clean || saving.value) return;
    saving.value = true;

    router.post('/settings/options/add', {
        group: props.group,
        label: clean,
    }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            emit('added', clean);
            label.value = '';
            open.value = false;
        },
        onFinish: () => {
            saving.value = false;
        },
    });
};
</script>

<template>
    <div class="inline-flex items-center gap-1">
        <button
            v-if="!open"
            type="button"
            @click="open = true"
            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-amber-500/10 hover:bg-amber-500/20 text-amber-400 border border-amber-500/30 text-[10px] font-bold transition cursor-pointer"
        >
            <Plus class="w-3 h-3" />
            <span>{{ buttonLabel }}</span>
        </button>

        <div v-else class="flex items-center gap-1 bg-slate-950 border border-amber-500/40 rounded-lg px-1.5 py-0.5">
            <input
                v-model="label"
                @keyup.enter.prevent="submit"
                type="text"
                :placeholder="placeholder"
                class="w-28 sm:w-36 bg-transparent text-[11px] text-white placeholder-slate-500 focus:outline-none px-1"
                autofocus
            />
            <VoiceField v-model="label" title="মুখে বলুন" />
            <button
                type="button"
                @click="submit"
                :disabled="saving || !label.trim()"
                class="p-1 rounded bg-emerald-600 hover:bg-emerald-500 disabled:opacity-40 text-white cursor-pointer"
                title="যোগ করুন"
            >
                <Check class="w-3 h-3" />
            </button>
            <button
                type="button"
                @click="open = false; label = ''"
                class="p-1 rounded bg-slate-800 hover:bg-slate-700 text-slate-400 cursor-pointer"
                title="বাদ দিন"
            >
                <X class="w-3 h-3" />
            </button>
        </div>
    </div>
</template>
