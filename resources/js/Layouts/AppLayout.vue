<script setup>
import { Link, usePage, router } from '@inertiajs/vue3';
import { computed, ref, onMounted, onUnmounted } from 'vue';
import {
    UtensilsCrossed,
    LayoutDashboard,
    PlusCircle,
    Boxes,
    Users,
    Calculator,
    FileText,
    Menu,
    X,
    ChevronDown,
    Sun,
    Moon,
    Palette,
    LogOut,
    AlertCircle,
    CheckCircle2,
    Truck,
    Flame,
    PackageCheck,
    Layers,
    Trash2,
    ClipboardCheck,
    Receipt,
    Landmark,
    TrendingUp,
    Store,
    ShoppingBag,
    Sliders,
    ShieldCheck,
    Archive,
    UserCog,
    CalendarCheck,
    DollarSign,
    Search,
    Mic,
    PanelLeft,
} from 'lucide-vue-next';
import { useTheme } from '../Composables/useTheme';
import { mountUniversalFieldVoice } from '../Composables/useUniversalFieldVoice';
import UniversalSearchModal from '../Components/UniversalSearchModal.vue';

defineProps({
    title: String,
});

const page = usePage();
const flash = computed(() => page.props.flash || {});
const firstValidationError = computed(() => {
    const errs = page.props.errors || {};
    const values = Object.values(errs).flat().filter(Boolean);
    return values.length ? String(values[0]) : null;
});
const authUser = computed(() => page.props.auth?.user || null);
const unmarkedStaffCount = computed(() => page.props.unmarked_staff_count || 0);
const { themes, currentTheme, setTheme, cycleTheme, activeThemeMeta } = useTheme();

const showMobileMenu = ref(false);
const showQuickSidebar = ref(false);
const showMoreDropdown = ref(false);
const showUniversalSearch = ref(false);
const searchAutoVoice = ref(false);

const openSearch = (withVoice = false) => {
    searchAutoVoice.value = withVoice;
    showUniversalSearch.value = true;
};

const handleGlobalShortcut = (e) => {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        openSearch(false);
    } else if (e.key === 'Escape') {
        showQuickSidebar.value = false;
        showMobileMenu.value = false;
        showMoreDropdown.value = false;
    }
};

const closeDropdowns = (e) => {
    if (!e.target.closest('.more-dropdown-container')) {
        showMoreDropdown.value = false;
    }
};

let unmountFieldVoice = null;

onMounted(() => {
    if (typeof window !== 'undefined') {
        window.addEventListener('click', closeDropdowns);
        window.addEventListener('keydown', handleGlobalShortcut);
        unmountFieldVoice = mountUniversalFieldVoice();
    }
});

onUnmounted(() => {
    if (typeof window !== 'undefined') {
        window.removeEventListener('click', closeDropdowns);
        window.removeEventListener('keydown', handleGlobalShortcut);
    }
    if (unmountFieldVoice) {
        unmountFieldVoice();
        unmountFieldVoice = null;
    }
});

const coreNav = computed(() => [
    { label: 'হোম', href: '/', icon: LayoutDashboard },
    { label: 'বাজার ও খরচ', href: '/daily-costs', icon: PlusCircle },
    { label: 'স্টক', href: '/products', icon: Boxes },
    { label: 'স্টাফ', href: '/employees', icon: Users, badge: unmarkedStaffCount.value > 0 ? unmarkedStaffCount.value : null },
    { label: 'লাভ-লস', href: '/calculator', icon: Calculator },
    { label: 'রিপোর্ট', href: '/reports/daily-summary', icon: FileText },
]);

const quickSidebarItems = computed(() => [
    { label: 'হোম ড্যাশবোর্ড', href: '/', icon: LayoutDashboard },
    { label: 'আজকের বাজার ও এন্ট্রি', href: '/daily-costs', icon: PlusCircle },
    { label: 'স্টাফ তালিকা', href: '/employees', icon: Users, badge: unmarkedStaffCount.value > 0 ? unmarkedStaffCount.value : null },
    { label: 'আজকের হাজিরা', href: '/employees/attendance/bulk', icon: CalendarCheck, badge: unmarkedStaffCount.value > 0 ? unmarkedStaffCount.value : null },
    { label: 'বাকি খাতা (পার্টি)', href: '/credit-parties', icon: ShoppingBag },
    { label: 'দৈনিক সেল', href: '/sales', icon: TrendingUp },
    { label: 'দোকান খরচ', href: '/expenses', icon: Receipt },
    { label: 'লাভ-ক্ষতি হিসাব', href: '/calculator', icon: Calculator },
    { label: 'মালপত্র ও স্টক', href: '/products', icon: Boxes },
    { label: 'মহাজন ও বাকি হিসাব', href: '/suppliers/active', icon: Store },
    { label: 'দৈনিক রিপোর্ট (ইমেজ)', href: '/reports/daily-summary', icon: FileText },
]);

const mobileTopBarItems = computed(() => [
    { label: 'আজকের বাজার', href: '/daily-costs', icon: PlusCircle },
    { label: 'স্টাফ', href: '/employees', icon: Users, badge: unmarkedStaffCount.value > 0 ? unmarkedStaffCount.value : null },
    { label: 'বাকি খাতা', href: '/credit-parties', icon: ShoppingBag },
    { label: 'দৈনিক সেল', href: '/sales', icon: TrendingUp },
    { label: 'খরচ', href: '/expenses', icon: Receipt },
    { label: 'হিসাব', href: '/calculator', icon: Calculator },
    { label: 'মহাজন', href: '/suppliers/active', icon: Store },
    { label: 'স্টক', href: '/products', icon: Boxes },
    { label: 'রিপোর্ট', href: '/reports/daily-summary', icon: FileText },
]);

const moreGroups = computed(() => [
    {
        title: 'কিচেন ও স্টক',
        items: [
            { label: 'মালপত্র ও স্টক', href: '/products', icon: Boxes },
            { label: 'বাজার ও মাল কেনা', href: '/purchases', icon: Truck },
            { label: 'কিচেন খরচ (FIFO)', href: '/consumption', icon: Flame },
            { label: 'অন্যান্য সামগ্রী', href: '/consumables', icon: PackageCheck },
            { label: 'স্টক মেলানো', href: '/stock-counts', icon: ClipboardCheck },
            { label: 'নষ্ট মাল', href: '/wastage', icon: Trash2 },
            { label: 'স্টক আসা-যাওয়া', href: '/ledger', icon: Layers },
        ],
    },
    {
        title: 'স্টাফ ও মহাজন',
        items: [
            { label: 'স্টাফ তালিকা', href: '/employees', icon: Users },
            { label: 'আজকের হাজিরা', href: '/employees/attendance/bulk', icon: CalendarCheck },
            { label: 'বেতন ও কাজের রিপোর্ট', href: '/employees/payroll', icon: DollarSign },
            { label: 'বাকি খাতা (পার্টি)', href: '/credit-parties', icon: ShoppingBag },
            { label: 'মহাজন ও বাকি হিসাব', href: '/suppliers/active', icon: Store },
            { label: 'সব মহাজনের তালিকা', href: '/suppliers/directory', icon: Store },
        ],
    },
    {
        title: 'হিসাব ও সেটিংস',
        items: [
            { label: 'দৈনিক রিপোর্ট (ইমেজ)', href: '/reports/daily-summary', icon: FileText },
            { label: 'দৈনিক সেল', href: '/sales', icon: ShoppingBag },
            { label: 'ক্যাশ মিলানো', href: '/cash-reconciliation', icon: Calculator },
            { label: 'দোকান খরচ', href: '/expenses', icon: Receipt },
            { label: 'ক্যাশ ও ব্যাংক', href: '/accounts', icon: Landmark },
            { label: 'লাভ-ক্ষতি রিপোর্ট', href: '/reports/profit-loss', icon: TrendingUp },
            { label: 'খরচের হিস্টোরি', href: '/reports/transactions', icon: Receipt },
            { label: 'কাস্টম সেটিংস', href: '/settings', icon: Sliders },
            { label: 'অ্যাক্টিভিটি লগ', href: '/audit-logs', icon: ShieldCheck },
            { label: 'ডিলিট করা তথ্য', href: '/recycle-bin', icon: Archive },
            { label: 'ইউজার ও অ্যাক্সেস', href: '/users', icon: UserCog },
        ],
    },
]);

const isActive = (href) => {
    const url = page.url.split('?')[0];
    if (href === '/') return url === '/';
    return url === href || url.startsWith(href + '/');
};

const handleLogout = () => {
    router.post('/logout');
};
</script>

<template>
    <div class="min-h-screen bg-slate-950 text-slate-100 flex flex-col font-sans transition-colors duration-200">
        <!-- Single-Row Calm Top Bar -->
        <header class="sticky top-0 z-40 border-b border-slate-800 bg-slate-900/95 backdrop-blur-sm print:hidden">
            <div class="max-w-6xl mx-auto px-4 sm:px-6 h-14 sm:h-16 flex items-center justify-between gap-3">
                <!-- Quick Sidebar Trigger + Brand -->
                <div class="flex items-center gap-2 shrink-0">
                    <button
                        type="button"
                        @click="showQuickSidebar = true"
                        class="inline-flex items-center justify-center w-9 h-9 rounded-lg border border-slate-800 bg-slate-950 hover:bg-slate-800 text-slate-200 transition cursor-pointer relative"
                        title="কুইক সাইডবার খুলুন"
                        aria-label="কুইক সাইডবার খুলুন"
                    >
                        <PanelLeft class="w-4 h-4 text-amber-400" />
                        <span
                            v-if="unmarkedStaffCount > 0"
                            class="w-2 h-2 rounded-full bg-rose-500 absolute top-1.5 right-1.5"
                        ></span>
                    </button>
                    <Link href="/" class="flex items-center gap-2 shrink-0">
                        <div class="w-8 h-8 rounded-lg bg-amber-500 flex items-center justify-center">
                            <UtensilsCrossed class="w-4 h-4 text-slate-950" />
                        </div>
                        <span class="text-sm sm:text-base font-bold tracking-tight text-white">Royal Nest</span>
                    </Link>
                </div>

                <!-- Desktop Navigation (6 Core + 1 Single 'আরও' Dropdown) -->
                <nav class="hidden md:flex items-center gap-1 more-dropdown-container">
                    <Link
                        v-for="item in coreNav"
                        :key="item.href"
                        :href="item.href"
                        prefetch
                        :class="[
                            'px-3 py-1.5 rounded-lg text-xs font-medium transition flex items-center gap-1.5',
                            isActive(item.href)
                                ? 'bg-slate-800 text-white font-semibold'
                                : 'text-slate-400 hover:text-white hover:bg-slate-800/50'
                        ]"
                    >
                        <component :is="item.icon" class="w-3.5 h-3.5" />
                        <span>{{ item.label }}</span>
                        <span v-if="item.badge" class="ml-0.5 px-1.5 py-0.2 rounded-full text-[10px] font-semibold bg-rose-500/15 text-rose-400">
                            {{ $bn(item.badge) }}
                        </span>
                    </Link>

                    <div class="relative">
                        <button
                            type="button"
                            @click="showMoreDropdown = !showMoreDropdown"
                            :class="[
                                'px-3 py-1.5 rounded-lg text-xs font-medium transition flex items-center gap-1 cursor-pointer',
                                showMoreDropdown ? 'bg-slate-800 text-white' : 'text-slate-400 hover:text-white hover:bg-slate-800/50'
                            ]"
                        >
                            <span>আরও</span>
                            <ChevronDown class="w-3.5 h-3.5 transition-transform" :class="showMoreDropdown ? 'rotate-180' : ''" />
                        </button>

                        <div
                            v-if="showMoreDropdown"
                            class="absolute right-0 mt-2 w-[540px] max-w-[calc(100vw-2rem)] rounded-2xl bg-slate-900 border border-slate-800 shadow-lg p-4 grid grid-cols-3 gap-4 z-50"
                        >
                            <div v-for="group in moreGroups" :key="group.title" class="space-y-1">
                                <div class="text-[11px] font-semibold text-slate-400 px-2 pb-1">{{ group.title }}</div>
                                <Link
                                    v-for="it in group.items"
                                    :key="it.href"
                                    :href="it.href"
                                    @click="showMoreDropdown = false"
                                    :class="[
                                        'flex items-center gap-2 px-2 py-1.5 rounded-lg text-xs transition',
                                        isActive(it.href) ? 'bg-slate-800 text-white font-semibold' : 'text-slate-300 hover:bg-slate-800/60 hover:text-white'
                                    ]"
                                >
                                    <component :is="it.icon" class="w-3.5 h-3.5 text-slate-400 shrink-0" />
                                    <span class="truncate">{{ it.label }}</span>
                                </Link>
                            </div>
                        </div>
                    </div>
                </nav>

                <!-- Right Controls: Universal Voice Search + Theme Switcher + Logout -->
                <div class="flex items-center gap-1.5 sm:gap-2 shrink-0">
                    <button
                        type="button"
                        @click="openSearch(false)"
                        class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border border-slate-800 bg-slate-950 hover:bg-slate-800 text-xs font-medium text-slate-200 transition cursor-pointer"
                        title="সবকিছু খুঁজুন (Ctrl+K)"
                    >
                        <Search class="w-3.5 h-3.5 text-amber-400" />
                        <span class="hidden sm:inline">খুঁজুন...</span>
                    </button>
                    <button
                        type="button"
                        @click="openSearch(true)"
                        class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-600 text-white text-xs font-semibold transition cursor-pointer"
                        title="ভয়েস সার্চ (মুখে বলে যেকোনো সেকশন খুলুন)"
                    >
                        <Mic class="w-3.5 h-3.5" />
                        <span class="hidden sm:inline">ভয়েস</span>
                    </button>
                    <button
                        type="button"
                        @click="cycleTheme"
                        class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border border-slate-800 bg-slate-950 hover:bg-slate-800 text-xs font-medium text-slate-200 transition cursor-pointer"
                        :title="'থিম পরিবর্তন করুন: ' + activeThemeMeta().label"
                    >
                        <Moon v-if="currentTheme === 'soft-charcoal'" class="w-3.5 h-3.5 text-slate-400" />
                        <Sun v-else-if="currentTheme === 'soft-neutral'" class="w-3.5 h-3.5 text-amber-400" />
                        <Palette v-else class="w-3.5 h-3.5 text-amber-400" />
                        <span>{{ activeThemeMeta().labelBn }}</span>
                    </button>

                    <button
                        v-if="authUser"
                        type="button"
                        @click="handleLogout"
                        class="hidden sm:inline-flex p-2 rounded-lg text-slate-400 hover:text-rose-400 hover:bg-slate-800/60 transition cursor-pointer"
                        title="লগআউট"
                    >
                        <LogOut class="w-4 h-4" />
                    </button>
                </div>
            </div>

            <!-- Mobile Top Quick-Shortcut Bar (1-tap access to key sections) -->
            <div class="md:hidden border-t border-slate-800/80 bg-slate-900/90">
                <div class="flex items-center gap-1.5 px-3 py-2 overflow-x-auto no-scrollbar">
                    <Link
                        v-for="item in mobileTopBarItems"
                        :key="item.href"
                        :href="item.href"
                        prefetch
                        :class="[
                            'shrink-0 inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border text-xs font-medium transition',
                            isActive(item.href)
                                ? 'bg-amber-500 border-amber-500 text-white font-semibold'
                                : 'bg-slate-950 border-slate-800 text-slate-300 hover:bg-slate-800 hover:text-white'
                        ]"
                    >
                        <component :is="item.icon" class="w-3.5 h-3.5 shrink-0" />
                        <span>{{ item.label }}</span>
                        <span
                            v-if="item.badge"
                            :class="[
                                'px-1.5 py-0.2 rounded-full text-[10px] font-semibold',
                                isActive(item.href) ? 'bg-white/20 text-white' : 'bg-rose-500/15 text-rose-400'
                            ]"
                        >
                            {{ $bn(item.badge) }}
                        </span>
                    </Link>
                </div>
            </div>
        </header>

        <!-- Main Content Area -->
        <main class="flex-1 w-full max-w-6xl mx-auto px-4 sm:px-6 py-5 sm:py-7 pb-24 md:pb-10">
            <!-- Flash Notifications -->
            <div v-if="flash.success" class="mb-4 px-4 py-3 rounded-xl bg-emerald-950 border border-emerald-800 text-emerald-300 text-xs sm:text-sm flex items-center gap-2 print:hidden">
                <CheckCircle2 class="w-4 h-4 shrink-0" />
                <span>{{ flash.success }}</span>
            </div>
            <div v-if="flash.error" class="mb-4 px-4 py-3 rounded-xl bg-rose-950 border border-rose-800 text-rose-300 text-xs sm:text-sm flex items-center gap-2 print:hidden">
                <AlertCircle class="w-4 h-4 shrink-0" />
                <span>{{ flash.error }}</span>
            </div>
            <div v-else-if="firstValidationError" class="mb-4 px-4 py-3 rounded-xl bg-rose-950 border border-rose-800 text-rose-300 text-xs sm:text-sm flex items-center gap-2 print:hidden">
                <AlertCircle class="w-4 h-4 shrink-0" />
                <span>{{ firstValidationError }}</span>
            </div>
            <div v-if="flash.warning" class="mb-4 px-4 py-3 rounded-xl bg-amber-950 border border-amber-800 text-amber-300 text-xs sm:text-sm flex items-center gap-2 print:hidden">
                <AlertCircle class="w-4 h-4 shrink-0" />
                <span>{{ flash.warning }}</span>
            </div>

            <slot />
        </main>

        <!-- Calm Flat Mobile Bottom Navigation (5 Essential Items) -->
        <nav class="md:hidden fixed bottom-0 inset-x-0 z-40 bg-slate-900/95 backdrop-blur-sm border-t border-slate-800 pb-[env(safe-area-inset-bottom)] print:hidden">
            <div class="grid grid-cols-5 h-16 max-w-lg mx-auto">
                <Link
                    href="/"
                    prefetch
                    :class="['flex flex-col items-center justify-center gap-1 text-[11px] transition', isActive('/') ? 'text-amber-400 font-semibold' : 'text-slate-400']"
                >
                    <LayoutDashboard class="w-5 h-5" />
                    <span>হোম</span>
                </Link>
                <Link
                    href="/daily-costs"
                    prefetch
                    :class="['flex flex-col items-center justify-center gap-1 text-[11px] transition', isActive('/daily-costs') ? 'text-amber-400 font-semibold' : 'text-slate-400']"
                >
                    <PlusCircle class="w-5 h-5" />
                    <span>বাজার-খরচ</span>
                </Link>
                <Link
                    href="/calculator"
                    prefetch
                    :class="['flex flex-col items-center justify-center gap-1 text-[11px] transition', isActive('/calculator') ? 'text-amber-400 font-semibold' : 'text-slate-400']"
                >
                    <Calculator class="w-5 h-5" />
                    <span>লাভ-লস</span>
                </Link>
                <Link
                    href="/reports/daily-summary"
                    prefetch
                    :class="['flex flex-col items-center justify-center gap-1 text-[11px] transition', isActive('/reports/daily-summary') ? 'text-amber-400 font-semibold' : 'text-slate-400']"
                >
                    <FileText class="w-5 h-5" />
                    <span>রিপোর্ট</span>
                </Link>
                <button
                    type="button"
                    @click="showMobileMenu = true"
                    class="flex flex-col items-center justify-center gap-1 text-[11px] text-slate-400 relative cursor-pointer"
                >
                    <Menu class="w-5 h-5" />
                    <span>মেনু</span>
                    <span v-if="unmarkedStaffCount > 0" class="w-2 h-2 rounded-full bg-rose-500 absolute top-2.5 right-5"></span>
                </button>
            </div>
        </nav>

        <!-- Clean Slide-Up Mobile Drawer -->
        <div
            v-if="showMobileMenu"
            class="fixed inset-0 z-50 flex flex-col justify-end md:hidden bg-slate-950/80 backdrop-blur-xs"
            @click.self="showMobileMenu = false"
        >
            <div class="bg-slate-900 border-t border-slate-800 rounded-t-2xl max-h-[85vh] overflow-y-auto p-5 space-y-5 animate-slide-up">
                <div class="flex items-center justify-between pb-3 border-b border-slate-800">
                    <span class="text-sm font-bold text-white">সব মেনু</span>
                    <button type="button" @click="showMobileMenu = false" class="p-1.5 rounded-lg text-slate-400 hover:bg-slate-800 cursor-pointer">
                        <X class="w-5 h-5" />
                    </button>
                </div>

                <!-- 3-Theme Selector -->
                <div>
                    <div class="text-xs font-medium text-slate-400 mb-2">থিম</div>
                    <div class="grid grid-cols-3 gap-2">
                        <button
                            v-for="th in themes"
                            :key="th.id"
                            type="button"
                            @click="setTheme(th.id)"
                            :class="[
                                'p-2.5 rounded-xl border text-left transition flex items-center gap-2 cursor-pointer',
                                currentTheme === th.id ? 'bg-slate-800 border-amber-500/60 text-white font-semibold' : 'bg-slate-950 border-slate-800 text-slate-300'
                            ]"
                        >
                            <span class="w-3.5 h-3.5 rounded-full border border-slate-600 shrink-0" :style="{ backgroundColor: th.swatch }"></span>
                            <span class="text-xs">{{ th.labelBn }}</span>
                        </button>
                    </div>
                </div>

                <!-- Grouped Links -->
                <div v-for="group in moreGroups" :key="group.title" class="space-y-2">
                    <div class="text-xs font-semibold text-slate-400">{{ group.title }}</div>
                    <div class="grid grid-cols-2 gap-1.5">
                        <Link
                            v-for="it in group.items"
                            :key="it.href"
                            :href="it.href"
                            @click="showMobileMenu = false"
                            :class="[
                                'px-3 py-2.5 rounded-xl border text-xs flex items-center gap-2 transition',
                                isActive(it.href) ? 'bg-slate-800 border-slate-700 text-white font-semibold' : 'bg-slate-950 border-slate-800 text-slate-300'
                            ]"
                        >
                            <component :is="it.icon" class="w-4 h-4 text-slate-400 shrink-0" />
                            <span class="truncate">{{ it.label }}</span>
                        </Link>
                    </div>
                </div>

                <div v-if="authUser" class="pt-3 border-t border-slate-800 flex items-center justify-between">
                    <div>
                        <div class="text-xs font-semibold text-white">{{ authUser.name }}</div>
                        <div class="text-[11px] text-slate-400">{{ authUser.email }}</div>
                    </div>
                    <button
                        type="button"
                        @click="handleLogout"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-rose-800 bg-rose-950 text-rose-300 text-xs font-semibold cursor-pointer"
                    >
                        <LogOut class="w-3.5 h-3.5" />
                        <span>লগআউট</span>
                    </button>
                </div>
            </div>
        </div>
        <!-- Left Slide-Over Quick Sidebar -->
        <div
            v-if="showQuickSidebar"
            class="fixed inset-0 z-50 flex bg-slate-950/75 backdrop-blur-xs print:hidden"
            @click.self="showQuickSidebar = false"
        >
            <aside class="w-72 max-w-[84vw] h-full bg-slate-900 border-r border-slate-800 flex flex-col animate-slide-in-left shadow-2xl">
                <div class="flex items-center justify-between px-4 h-14 border-b border-slate-800 shrink-0">
                    <div class="flex items-center gap-2">
                        <div class="w-7 h-7 rounded-lg bg-amber-500 flex items-center justify-center">
                            <UtensilsCrossed class="w-3.5 h-3.5 text-slate-950" />
                        </div>
                        <div>
                            <div class="text-sm font-bold text-white leading-tight">কুইক শর্টকাট</div>
                            <div class="text-[10px] text-slate-400">Royal Nest মেনু</div>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="showQuickSidebar = false"
                        class="p-1.5 rounded-lg text-slate-400 hover:bg-slate-800 hover:text-white transition cursor-pointer"
                        aria-label="সাইডবার বন্ধ করুন"
                    >
                        <X class="w-5 h-5" />
                    </button>
                </div>

                <div class="flex-1 overflow-y-auto p-3 space-y-1">
                    <Link
                        v-for="item in quickSidebarItems"
                        :key="item.href"
                        :href="item.href"
                        prefetch
                        @click="showQuickSidebar = false"
                        :class="[
                            'flex items-center justify-between gap-2.5 px-3 py-2.5 rounded-xl text-xs sm:text-sm font-medium transition border',
                            isActive(item.href)
                                ? 'bg-amber-500 border-amber-500 text-white font-semibold'
                                : 'bg-slate-950/70 border-slate-800/80 text-slate-200 hover:bg-slate-800 hover:text-white'
                        ]"
                    >
                        <span class="flex items-center gap-2.5 min-w-0">
                            <component :is="item.icon" class="w-4 h-4 shrink-0" />
                            <span class="truncate">{{ item.label }}</span>
                        </span>
                        <span
                            v-if="item.badge"
                            :class="[
                                'px-2 py-0.5 rounded-full text-[10px] font-semibold shrink-0',
                                isActive(item.href) ? 'bg-white/20 text-white' : 'bg-rose-500/15 text-rose-400'
                            ]"
                        >
                            {{ $bn(item.badge) }}
                        </span>
                    </Link>
                </div>

                <div class="p-3 border-t border-slate-800 space-y-2.5 shrink-0">
                    <button
                        type="button"
                        @click="showQuickSidebar = false; showMobileMenu = true"
                        class="md:hidden w-full flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl border border-slate-800 bg-slate-950 hover:bg-slate-800 text-xs font-semibold text-slate-200 transition cursor-pointer"
                    >
                        <Menu class="w-3.5 h-3.5" />
                        <span>সব মেনু দেখুন</span>
                    </button>

                    <div class="grid grid-cols-3 gap-1.5">
                        <button
                            v-for="th in themes"
                            :key="th.id"
                            type="button"
                            @click="setTheme(th.id)"
                            :class="[
                                'px-2 py-1.5 rounded-lg border text-[11px] flex items-center justify-center gap-1.5 transition cursor-pointer',
                                currentTheme === th.id
                                    ? 'bg-slate-800 border-amber-500/60 text-white font-semibold'
                                    : 'bg-slate-950 border-slate-800 text-slate-300'
                            ]"
                        >
                            <span class="w-2.5 h-2.5 rounded-full border border-slate-600 shrink-0" :style="{ backgroundColor: th.swatch }"></span>
                            <span>{{ th.labelBn }}</span>
                        </button>
                    </div>

                    <div v-if="authUser" class="flex items-center justify-between pt-1">
                        <div class="min-w-0">
                            <div class="text-xs font-semibold text-white truncate">{{ authUser.name }}</div>
                            <div class="text-[10px] text-slate-400 truncate">{{ authUser.email }}</div>
                        </div>
                        <button
                            type="button"
                            @click="handleLogout"
                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-rose-800 bg-rose-950 text-rose-300 text-[11px] font-semibold cursor-pointer shrink-0"
                        >
                            <LogOut class="w-3.5 h-3.5" />
                            <span>লগআউট</span>
                        </button>
                    </div>
                </div>
            </aside>
        </div>

        <!-- Universal Instant Voice & Text Search Modal -->
        <UniversalSearchModal v-model="showUniversalSearch" :auto-voice="searchAutoVoice" />
    </div>
</template>
