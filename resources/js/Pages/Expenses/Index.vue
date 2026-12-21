<script setup>
import { ref, computed } from 'vue';
import { useForm, router, usePage, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Receipt, Plus, Ban } from 'lucide-vue-next';
import { useI18n } from '@/Composables/useI18n';
import VoiceInputButton from '@/Components/Voice/VoiceInputButton.vue';
import VoiceField from '@/Components/Voice/VoiceField.vue';
import QuickAddOption from '@/Components/QuickAddOption.vue';

const { t } = useI18n();
const page = usePage();
const expenseCategories = computed(() => page.props.appOptions?.expense_categories || [
    { value: 'electricity', label: 'বিদ্যুৎ বিল' },
    { value: 'gas', label: 'গ্যাস বিল' },
    { value: 'water', label: 'পানির বিল' },
    { value: 'rent', label: 'দোকান ভাড়া' },
    { value: 'transport', label: 'যাতায়াত / ভাড়া' },
    { value: 'repairs', label: 'মেরামত / ঠিকঠাক' },
    { value: 'cleaning', label: 'ক্লিনিং খরচ' },
    { value: 'marketing', label: 'প্রচার / মার্কেটিং' },
    { value: 'other', label: 'অন্যান্য খরচ' },
]);

const props = defineProps({
    expenses: Array,
    accounts: Array,
});

const showModal = ref(false);

const form = useForm({
    expense_date: new Date().toISOString().split('T')[0],
    category: 'electricity',
    amount: '',
    payment_account_id: '',
    payee: '',
    notes: '',
});

const handleVoiceApply = (parsed) => {
    if (parsed.amount) form.amount = parsed.amount;
    if (parsed.item_name) form.payee = parsed.item_name;
    if (parsed.category) form.category = parsed.category;
    if (parsed.payment_account_id) form.payment_account_id = parsed.payment_account_id;
    if (parsed.note) form.notes = parsed.note;
    showModal.value = true;
};

const handleVoid = (expense) => {
    const reason = prompt(`খরচ #${expense.id} (${expense.category}) বাতিল (Void) করার কারণ লিখুন:`);
    if (reason && reason.trim()) {
        router.post(`/expenses/${expense.id}/void`, {
            reason: reason.trim(),
        });
    }
};

const openModal = () => {
    form.reset();
    form.category = 'electricity';
    showModal.value = true;
};

const submit = () => {
    form.post('/expenses', {
        onSuccess: () => {
            showModal.value = false;
        }
    });
};
</script>

<template>
    <AppLayout title="দোকান খরচ (বিল ও পরিচালন ব্যয়)">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
            <div>
                <h1 class="text-xl sm:text-2xl font-bold text-white tracking-tight">দোকান খরচ (গ্যাস, বিদ্যুৎ, ভাড়া ও বিল)</h1>
                <p class="text-xs text-slate-400 mt-1">
                    শুধুমাত্র দোকানের বিল ও পরিচালন খরচ (বাজার/মাল কেনা বাদে)।
                    <Link href="/daily-costs" class="text-amber-400 hover:underline font-semibold ml-1">সব এন্ট্রি একসাথে দিতে: বাজার ও খরচ →</Link>
                </p>
            </div>

            <div class="flex items-center gap-2">
                <VoiceInputButton
                    context-type="expenses"
                    title="খরচ ভয়েস টাইপিং"
                    hint='যেমন: "বিদ্যুৎ বিল ১৫০০ টাকা ক্যাশ"'
                    @apply="handleVoiceApply"
                />

                <button 
                    @click="openModal"
                    class="bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold px-4 py-2 rounded-xl text-xs flex items-center space-x-1.5 shadow-lg shadow-amber-500/10 transition cursor-pointer min-h-[40px]"
                >
                    <Plus class="w-4 h-4" />
                    <span>নতুন দোকান খরচ</span>
                </button>
            </div>
        </div>

        <!-- Expenses Table -->
        <div class="bg-slate-900 border border-slate-800 rounded-2xl overflow-hidden shadow-sm">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="text-slate-400 bg-slate-950/60 border-b border-slate-800 font-semibold">
                            <th class="py-3 px-4">তারিখ</th>
                            <th class="py-3 px-4">খরচের খাত</th>
                            <th class="py-3 px-4">যাকে দেওয়া হয়েছে</th>
                            <th class="py-3 px-4 text-right">টাকা (৳)</th>
                            <th class="py-3 px-4">মাধ্যম</th>
                            <th class="py-3 px-4">নোট</th>
                            <th class="py-3 px-4 text-right">অ্যাকশন</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/60">
                        <tr v-for="e in expenses" :key="e.id" class="hover:bg-slate-800/30">
                            <td class="py-3 px-4 font-mono font-medium text-slate-300">{{ e.expense_date }}</td>
                            <td class="py-3 px-4">
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase bg-slate-800 text-slate-300">
                                    {{ e.category }}
                                </span>
                            </td>
                            <td class="py-3 px-4 font-medium text-white">{{ e.payee || '-' }}</td>
                            <td class="py-3 px-4 text-right font-mono font-bold text-rose-400">
                                ৳{{ $bnNum(e.amount, 2) }}
                            </td>
                            <td class="py-3 px-4 text-slate-400">{{ e.payment_account?.name || 'Unlinked' }}</td>
                            <td class="py-3 px-4 text-slate-500 max-w-xs truncate">{{ e.notes || '-' }}</td>
                            <td class="py-3 px-4 text-right">
                                <button
                                    v-if="e.reversal_status !== 'voided'"
                                    type="button"
                                    @click="handleVoid(e)"
                                    class="px-2.5 py-1 rounded bg-rose-950/60 hover:bg-rose-900 border border-rose-800 text-rose-300 text-[11px] font-bold transition inline-flex items-center gap-1"
                                >
                                    <Ban class="w-3 h-3" />
                                    <span>Void</span>
                                </button>
                                <span v-else class="text-[10px] text-slate-500 italic">বাতিলকৃত</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Add Expense Modal -->
        <div v-if="showModal" class="fixed inset-0 bg-slate-950/80 backdrop-blur-sm flex items-center justify-center z-50 p-4">
            <div class="bg-slate-900 border border-slate-800 rounded-2xl max-w-md w-full p-6 shadow-2xl">
                <h2 class="text-base font-bold text-white mb-4">Record Operating Expense</h2>

                <form @submit.prevent="submit" class="space-y-4 text-xs">
                    <div>
                        <label class="block text-slate-300 font-medium mb-1">Date *</label>
                        <input 
                            type="date" 
                            v-model="form.expense_date" 
                            required
                            class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white font-mono focus:border-amber-500 focus:outline-none"
                        />
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label class="block text-slate-300 font-medium">কীসের খরচ *</label>
                            <QuickAddOption group="expense_categories" button-label="নতুন খাত" placeholder="নতুন খরচের খাত..." />
                        </div>
                        <select 
                            v-model="form.category" 
                            required
                            class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white focus:border-amber-500 focus:outline-none"
                        >
                            <option v-for="c in expenseCategories" :key="c.value" :value="c.value">{{ c.label }}</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-slate-300 font-medium mb-1">কত টাকা (৳) *</label>
                        <div class="flex items-center gap-1.5">
                            <input 
                                type="number" 
                                step="0.01" 
                                v-model="form.amount" 
                                required
                                placeholder="0.00"
                                class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white font-mono font-bold focus:border-amber-500 focus:outline-none"
                            />
                            <VoiceField v-model="form.amount" mode="number" title="টাকা বলুন" />
                        </div>
                    </div>

                    <div>
                        <label class="block text-slate-300 font-medium mb-1">কাকে দিয়েছেন</label>
                        <div class="flex items-center gap-1.5">
                            <input 
                                type="text" 
                                v-model="form.payee" 
                                placeholder="যেমন: বাড়িওয়ালা, মিস্ত্রি"
                                class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white focus:border-amber-500 focus:outline-none"
                            />
                            <VoiceField v-model="form.payee" title="নাম বলুন" />
                        </div>
                    </div>

                    <div>
                        <label class="block text-slate-300 font-medium mb-1">কোন অ্যাকাউন্ট থেকে</label>
                        <select 
                            v-model="form.payment_account_id" 
                            class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white focus:border-amber-500 focus:outline-none"
                        >
                            <option value="">অন্য উৎস / বাইরে থেকে</option>
                            <option v-for="a in accounts" :key="a.id" :value="a.id">
                                {{ a.name }} (জমা: ৳{{ a.current_balance }})
                            </option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-slate-300 font-medium mb-1">নোট</label>
                        <div class="flex items-center gap-1.5">
                            <input 
                                type="text" 
                                v-model="form.notes" 
                                placeholder="যেমন: এই মাসের বিদ্যুৎ বিল"
                                class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white focus:border-amber-500 focus:outline-none"
                            />
                            <VoiceField v-model="form.notes" title="নোট বলুন" />
                        </div>
                    </div>

                    <div class="flex items-center justify-end space-x-3 pt-4 border-t border-slate-800">
                        <button 
                            type="button" 
                            @click="showModal = false"
                            class="px-4 py-2 rounded-xl text-slate-400 hover:text-white transition cursor-pointer"
                        >
                            Cancel
                        </button>
                        <button 
                            type="submit" 
                            :disabled="form.processing"
                            class="bg-amber-500 hover:bg-amber-400 disabled:opacity-50 text-slate-950 font-bold px-4 py-2 rounded-xl transition cursor-pointer"
                        >
                            Record Expense
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AppLayout>
</template>

