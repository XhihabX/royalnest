import { ref } from 'vue';

export const THEMES = [
    {
        id: 'warm-paper',
        label: 'Warm Paper',
        labelBn: 'ক্রিম',
        descBn: 'হালকা ক্রিম ও চোখ-আরামদায়ক',
        isDark: false,
        swatch: '#f5f0e6',
        metaColor: '#f5f0e6',
    },
    {
        id: 'soft-neutral',
        label: 'Soft Neutral',
        labelBn: 'সাদা',
        descBn: 'সাদামাটা সফট সাদা ও ধূসর',
        isDark: false,
        swatch: '#f4f5f7',
        metaColor: '#f4f5f7',
    },
    {
        id: 'soft-charcoal',
        label: 'Soft Charcoal',
        labelBn: 'ডার্ক',
        descBn: 'নরম গাঢ় ধূসর (কড়া কালো নয়)',
        isDark: true,
        swatch: '#1c1e21',
        metaColor: '#141517',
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
