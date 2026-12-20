import { bnToEnDigits, normalizeSpokenNumbers } from './parseBulkVoiceText';

const MIC_SVG = `<svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2a3 3 0 0 0-3 3v7a3 3 0 0 0 6 0V5a3 3 0 0 0-3-3Z"/><path d="M19 10v2a7 7 0 0 1-14 0v-2"/><line x1="12" x2="12" y1="19" y2="22"/></svg>`;
const MIC_OFF_SVG = `<svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="2" x2="22" y1="2" y2="22"/><path d="M18.89 13.23A7.12 7.12 0 0 0 19 12v-2"/><path d="M5 10v2a7 7 0 0 0 12 5"/><path d="M15 9.34V5a3 3 0 0 0-5.68-1.33"/><path d="M9 9v3a3 3 0 0 0 5.12 2.12"/><line x1="12" x2="12" y1="19" y2="22"/></svg>`;

const ELIGIBLE_SELECTOR = [
    'input[type="text"]',
    'input:not([type])',
    'input[type="number"]',
    'input[type="search"]',
    'input[type="tel"]',
    'input[type="email"]',
    'textarea',
].join(', ');

const setNativeValue = (el, val) => {
    const proto = el.tagName === 'TEXTAREA'
        ? window.HTMLTextAreaElement.prototype
        : window.HTMLInputElement.prototype;
    const setter = Object.getOwnPropertyDescriptor(proto, 'value')?.set;
    if (setter) {
        setter.call(el, val);
    } else {
        el.value = val;
    }
    el.dispatchEvent(new Event('input', { bubbles: true }));
    el.dispatchEvent(new Event('change', { bubbles: true }));
};

const detectFieldMode = (el) => {
    const type = (el.getAttribute('type') || 'text').toLowerCase();
    if (type === 'number') return 'number';
    if (type === 'tel') return 'phone';
    const hint = `${el.name || ''} ${el.id || ''} ${el.placeholder || ''}`.toLowerCase();
    if (/phone|mobile|tel|01[3-9]|ফোন|মোবাইল|নম্বর/.test(hint)) {
        return 'phone';
    }
    return 'text';
};

const formatSpokenForField = (spoken, el, existingBeforeSpeech) => {
    const mode = detectFieldMode(el);
    if (mode === 'number') {
        const normalized = normalizeSpokenNumbers(spoken);
        const match = normalized.match(/-?\d+(?:\.\d+)?/);
        return match ? match[0] : '';
    }
    if (mode === 'phone') {
        const digits = bnToEnDigits(spoken).replace(/[^\d+]/g, '');
        return digits;
    }
    if (el.tagName === 'TEXTAREA' && existingBeforeSpeech && existingBeforeSpeech.trim()) {
        return `${existingBeforeSpeech.trim()} ${spoken.trim()}`;
    }
    return spoken.trim();
};

/**
 * Mounts an ultra-lightweight universal voice-input enhancer that automatically
 * places an inline mic icon inside the right edge of every eligible input/textarea
 * without reparenting Vue nodes.
 */
export function mountUniversalFieldVoice() {
    if (typeof window === 'undefined' || typeof document === 'undefined') {
        return () => {};
    }

    const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
    const tracked = new Map(); // inputEl -> btnEl

    let activeRecognition = null;
    let activeInput = null;
    let activeBtn = null;
    let baseValueBeforeSpeech = '';
    let rafId = null;

    const stopActive = () => {
        if (activeRecognition) {
            try {
                activeRecognition.onresult = null;
                activeRecognition.onerror = null;
                activeRecognition.onend = null;
                activeRecognition.stop();
            } catch {
                // ignore
            }
            activeRecognition = null;
        }
        if (activeBtn) {
            activeBtn.classList.remove('rn-voice-listening');
            activeBtn.innerHTML = MIC_SVG;
            activeBtn.title = 'মুখে বলুন';
        }
        activeInput = null;
        activeBtn = null;
    };

    const startForField = (input, btn) => {
        if (!SpeechRecognition) {
            alert('এই ব্রাউজারে সরাসরি ভয়েস সাপোর্ট নেই। Chrome ব্যবহার করুন অথবা কীবোর্ডের মাইক দিয়ে বলুন।');
            return;
        }

        if (activeInput === input) {
            stopActive();
            return;
        }

        stopActive();

        const rec = new SpeechRecognition();
        rec.lang = 'bn-BD';
        rec.continuous = false;
        rec.interimResults = true;
        rec.maxAlternatives = 1;

        activeRecognition = rec;
        activeInput = input;
        activeBtn = btn;
        baseValueBeforeSpeech = input.value || '';

        btn.classList.add('rn-voice-listening');
        btn.innerHTML = MIC_OFF_SVG;
        btn.title = 'শুনছি... বন্ধ করতে চাপ দিন';

        const mode = detectFieldMode(input);

        rec.onresult = (event) => {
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
            const candidate = (finalText || interimText).trim();
            if (!candidate) return;

            // For text fields, show live interim words; for number/phone, update as soon as digits parse
            const formatted = formatSpokenForField(candidate, input, baseValueBeforeSpeech);
            if (formatted !== '' || (mode === 'text' && candidate)) {
                setNativeValue(input, formatted || candidate);
            }
        };

        rec.onerror = () => {
            stopActive();
        };

        rec.onend = () => {
            stopActive();
        };

        try {
            input.focus({ preventScroll: true });
            rec.start();
        } catch {
            stopActive();
        }
    };

    const positionButton = (input, btn) => {
        if (!input.isConnected || !btn.isConnected) return;
        const w = input.offsetWidth;
        const h = input.offsetHeight;
        if (w < 68 || h < 20) {
            btn.style.display = 'none';
            return;
        }
        btn.style.display = 'inline-flex';
        const isTextarea = input.tagName === 'TEXTAREA';
        btn.style.left = `${Math.max(4, input.offsetLeft + w - 31)}px`;
        btn.style.top = isTextarea
            ? `${input.offsetTop + 7}px`
            : `${input.offsetTop + Math.round((h - 26) / 2)}px`;
        btn.style.right = 'auto';
        btn.style.transform = 'none';
    };

    const isEligible = (input) => {
        if (!input || !input.isConnected) return false;
        if (input.disabled || input.readOnly) return false;
        if (input.dataset.noVoice !== undefined) return false;
        if (input.closest('[data-no-voice]')) return false;
        // Skip if an explicit <VoiceField> button already sits in the immediate parent
        const parent = input.parentElement;
        if (!parent) return false;
        if (parent.querySelector('.rn-explicit-voice')) return false;
        // Skip login password/email page if not inside app main/modal
        if (!input.closest('#app')) return false;
        return true;
    };

    const attachToInput = (input) => {
        if (tracked.has(input) || !isEligible(input)) return;
        const offsetParent = input.offsetParent || input.parentElement;
        if (!offsetParent) return;

        // Ensure offsetParent can anchor our absolute button
        const parentPos = window.getComputedStyle(offsetParent).position;
        if (parentPos === 'static') {
            offsetParent.style.position = 'relative';
        }

        // Reserve room on the right edge inside the input so text never collides with mic
        const currentPr = parseFloat(window.getComputedStyle(input).paddingRight) || 0;
        if (currentPr < 34) {
            input.style.paddingRight = '36px';
        }

        const btn = document.createElement('button');
        btn.type = 'button';
        btn.tabIndex = -1;
        btn.className = `rn-voice-btn${input.tagName === 'TEXTAREA' ? ' rn-voice-textarea' : ''}`;
        btn.setAttribute('aria-label', 'মুখে বলুন');
        btn.title = 'মুখে বলুন';
        btn.innerHTML = MIC_SVG;

        btn.addEventListener('mousedown', (e) => {
            // Keep focus smooth without triggering blur-close handlers
            e.preventDefault();
        });
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            startForField(input, btn);
        });

        offsetParent.appendChild(btn);
        tracked.set(input, btn);
        positionButton(input, btn);
    };

    const syncAll = () => {
        // 1. Prune detached inputs
        for (const [input, btn] of tracked.entries()) {
            if (!input.isConnected || input.disabled || input.readOnly) {
                if (activeInput === input) stopActive();
                btn.remove();
                tracked.delete(input);
            } else {
                positionButton(input, btn);
            }
        }

        // 2. Attach to any new eligible inputs
        const nodes = document.querySelectorAll(ELIGIBLE_SELECTOR);
        for (const el of nodes) {
            attachToInput(el);
        }
    };

    const scheduleSync = () => {
        if (rafId) cancelAnimationFrame(rafId);
        rafId = requestAnimationFrame(() => {
            rafId = null;
            syncAll();
        });
    };

    const observer = new MutationObserver(scheduleSync);
    observer.observe(document.body, { childList: true, subtree: true });
    window.addEventListener('resize', scheduleSync, { passive: true });

    // Initial scan
    scheduleSync();

    return () => {
        stopActive();
        observer.disconnect();
        window.removeEventListener('resize', scheduleSync);
        if (rafId) cancelAnimationFrame(rafId);
        for (const btn of tracked.values()) {
            btn.remove();
        }
        tracked.clear();
    };
}
