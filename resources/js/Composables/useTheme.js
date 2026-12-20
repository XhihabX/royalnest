import { ref } from 'vue';

export const THEMES = [
    {
        id: 'warm-paper',
        label: 'Warm Paper',
        labelBn: 'ক্রিম',
        descBn: 'ক্রিম ও ডার্ক ইমারেল্ড গ্রিন',
        isDark: false,
        swatch: '#0d5c46',
        metaColor: '#f4efe4',
    },
    {
        id: 'soft-neutral',
        label: 'Soft Neutral',
        labelBn: 'সাদা',
        descBn: 'সাদা ও ডার্ক ইমারেল্ড গ্রিন',
        isDark: false,
        swatch: '#ffffff',
        metaColor: '#f5f7f6',
    },
    {
        id: 'soft-charcoal',
        label: 'Soft Charcoal',
        labelBn: 'ডার্ক',
        descBn: 'নরম চারকোল ও সফট ইমারেল্ড',
        isDark: true,
        swatch: '#191d1c',
        metaColor: '#121514',
    },
];

const STORAGE_KEY = 'royalnest_theme';
const DEFAULT_THEME = 'warm-paper';

const getInitialTheme = () => {
    if (typeof window === 'undefined') {
        return DEFAULT_THEME;
    }
    const saved = window.localStorage.getItem(STORAGE_KEY);
    if (saved && THEMES.some((t) => t.id === saved)) {
        return saved;
    }
    return DEFAULT_THEME;
};

const currentTheme = ref(getInitialTheme());

const applyThemeToDom = (themeId) => {
    if (typeof document === 'undefined') {
        return;
    }
    const def = THEMES.find((t) => t.id === themeId) || THEMES[0];
    document.documentElement.setAttribute('data-theme', def.id);
    document.documentElement.classList.toggle('dark', def.isDark);
    const meta = document.querySelector('meta[name="theme-color"]');
    if (meta) {
        meta.setAttribute('content', def.metaColor);
    }
};

// Apply immediately when composable is first imported on client
applyThemeToDom(currentTheme.value);

export function useTheme() {
    const setTheme = (themeId) => {
        if (!THEMES.some((t) => t.id === themeId)) {
            return;
        }
        currentTheme.value = themeId;
        if (typeof window !== 'undefined') {
            window.localStorage.setItem(STORAGE_KEY, themeId);
        }
        applyThemeToDom(themeId);
    };

    const cycleTheme = () => {
        const idx = THEMES.findIndex((t) => t.id === currentTheme.value);
        const next = THEMES[(idx + 1) % THEMES.length];
        setTheme(next.id);
    };

    const activeThemeMeta = () => THEMES.find((t) => t.id === currentTheme.value) || THEMES[0];

    return {
        themes: THEMES,
        currentTheme,
        setTheme,
        cycleTheme,
        activeThemeMeta,
    };
}
