/**
 * High-accuracy Bangla & English Bulk Voice/Text Parser for Royal Nest.
 * Handles:
 *  - Bengali digits (০-৯) and comma-formatted numbers (১,২০০)
 *  - Bengali & English spoken word numbers (দশ, পাঁচশো, বারোশো, দেড়, আড়াই, সাড়ে তিন, এক হাজার দুইশো, etc.)
 *  - Comma-less continuous speech (auto-splits right after "টাকা" + optional trailing tags)
 *  - Per-unit pricing ("১০ কেজি ১২০ টাকা করে" -> total 1200)
 *  - Unicode-normalized Bangla fuzzy matching + common kitchen spelling aliases
 */

const BN_DIGIT_MAP = { '০': '0', '১': '1', '২': '2', '৩': '3', '৪': '4', '৫': '5', '৬': '6', '৭': '7', '৮': '8', '৯': '9' };

export const normalizeBnUnicode = (str) =>
    String(str || '')
        .normalize('NFC')
        .replace(/য়/g, 'য়')
        .replace(/ড়/g, 'ড়')
        .replace(/ঢ়/g, 'ঢ়')
        .replace(/\u200c|\u200d/g, '')
        .trim();

export const bnToEnDigits = (str) =>
    normalizeBnUnicode(str).replace(/[০-৯]/g, (d) => BN_DIGIT_MAP[d]);

// Spoken word numbers (ordered longest-first when replacing)
const COMPOUND_WORD_NUMBERS = [
    ['উনিশশো', 1900], ['উনিশশ', 1900], ['উনিশ শ', 1900],
    ['আঠারোশো', 1800], ['আঠারশো', 1800], ['আঠারশ', 1800],
    ['সতেরোশো', 1700], ['সতেরশো', 1700], ['সতেরশ', 1700],
    ['ষোলশো', 1600], ['ষোলশ', 1600],
    ['পনেরোশো', 1500], ['পনেরশো', 1500], ['পনেরশ', 1500],
    ['চৌদ্দশো', 1400], ['চৌদ্দশ', 1400],
    ['তেরোশো', 1300], ['তেরশো', 1300], ['তেরশ', 1300],
    ['বারোশো', 1200], ['বারশো', 1200], ['বারশ', 1200],
    ['এগারোশো', 1100], ['এগারশো', 1100], ['এগারশ', 1100],
    ['নয়শো', 900], ['নয়শ', 900],
    ['আটশো', 800], ['আটশ', 800],
    ['সাতশো', 700], ['সাতশ', 700],
    ['ছয়শো', 600], ['ছয়শ', 600],
    ['পাঁচশো', 500], ['পাঁচশ', 500], ['পাচশো', 500], ['পাচশ', 500],
    ['চারশো', 400], ['চারশ', 400],
    ['তিনশো', 300], ['তিনশ', 300],
    ['আড়াইশো', 250], ['আড়াইশ', 250],
    ['দুইশো', 200], ['দুইশ', 200], ['দুশো', 200], ['দুশ', 200],
    ['দেড়শো', 150], ['দেড়শ', 150],
    ['একশো', 100], ['একশ', 100],
    ['সাড়ে দশ', 10.5], ['সাড়ে নয়', 9.5], ['সাড়ে আট', 8.5], ['সাড়ে সাত', 7.5],
    ['সাড়ে ছয়', 6.5], ['সাড়ে পাঁচ', 5.5], ['সাড়ে চার', 4.5], ['সাড়ে তিন', 3.5],
    ['পৌনে পাঁচ', 4.75], ['পৌনে চার', 3.75], ['পৌনে তিন', 2.75], ['পৌনে দুই', 1.75],
    ['পোনে দুই', 1.75], ['আধা', 0.5], ['হাফ', 0.5],
    ['আড়াই', 2.5], ['দেড়', 1.5],
    ['নব্বই', 90], ['পঁচাশি', 85], ['আশি', 80], ['পঁচাত্তর', 75], ['সত্তর', 70],
    ['পঁয়ষট্টি', 65], ['ষাট', 60], ['পঞ্চান্ন', 55], ['পঞ্চাশ', 50],
    ['পঁয়তাল্লিশ', 45], ['চল্লিশ', 40], ['পঁয়ত্রিশ', 35], ['ত্রিশ', 30],
    ['পঁচিশ', 25], ['চব্বিশ', 24], ['বিশ', 20], ['উনিশ', 19], ['আঠারো', 18],
    ['সতেরো', 17], ['ষোল', 16], ['পনেরো', 15], ['চৌদ্দ', 14], ['তেরো', 13],
    ['বারো', 12], ['এগারো', 11], ['দশ', 10], ['নয়', 9], ['আট', 8], ['সাত', 7],
    ['ছয়', 6], ['পাঁচ', 5], ['পাচ', 5], ['চার', 4], ['তিন', 3], ['দুই', 2], ['এক', 1],
    // English common words
    ['ninety', 90], ['eighty', 80], ['seventy', 70], ['sixty', 60], ['fifty', 50],
    ['forty', 40], ['thirty', 30], ['twenty', 20], ['fifteen', 15], ['twelve', 12],
    ['ten', 10], ['nine', 9], ['eight', 8], ['seven', 7], ['six', 6],
    ['five', 5], ['four', 4], ['three', 3], ['two', 2], ['one', 1], ['half', 0.5],
];

export const normalizeSpokenNumbers = (raw) => {
    let text = bnToEnDigits(raw)
        .replace(/(\d),(\d{3})/g, '$1$2')
        .replace(/(\d),(\d{2})/g, '$1$2');

    // Replace compound & single spoken words with digits (bounded by whitespace or start/end)
    for (const [word, num] of COMPOUND_WORD_NUMBERS) {
        const isAscii = /^[a-z]+$/i.test(word);
        const re = isAscii
            ? new RegExp(`\\b${word}\\b`, 'gi')
            : new RegExp(`(?<=^|[\\s,।;])(${word})(?=$|[\\s,।;])`, 'gu');
        text = text.replace(re, String(num));
    }

    // Handle multipliers: "2 হাজার" -> "2000", "2.5 হাজার" -> "2500", "3 শ/শো" -> "300"
    // Note: JS \b is ASCII-only, so use (?=$|[\s,।;]) for Bengali boundaries.
    text = text
        .replace(/(\d+(?:\.\d+)?)\s*(?:হাজার|thousand)(?=$|[\s,।;])/giu, (_, n) => String(parseFloat(n) * 1000))
        .replace(/(\d+(?:\.\d+)?)\s*(?:লাখ|লক্ষ|lakh)(?=$|[\s,।;])/giu, (_, n) => String(parseFloat(n) * 100000))
        .replace(/(\d+(?:\.\d+)?)\s*(?:শো|শ|hundred)(?=$|[\s,।;])/giu, (_, n) => String(parseFloat(n) * 100));

    // Combine adjacent descending numbers: "1000 200" -> "1200", "300 60" -> "360", "1200 50" -> "1250"
    // Only combine when first is >= 100 and second is strictly smaller than first (avoid merging qty + price!)
    for (let pass = 0; pass < 2; pass++) {
        text = text.replace(/(\d+)\s+(\d+)(?=\s*(?:টাকা|taka|tk|\d|$|[,।;]))/gi, (m, a, b) => {
            const na = parseInt(a, 10);
            const nb = parseInt(b, 10);
            if (na >= 100 && na % 10 === 0 && nb < na && ((na >= 1000 && nb < 1000) || (na < 1000 && nb < 100))) {
                return String(na + nb);
            }
            return m;
        });
    }

    // Handle "সাড়ে 4" if a digit followed সাড়ে
    text = text.replace(/সাড়ে\s+(\d+)/gu, (_, n) => String(parseFloat(n) + 0.5));
    text = text.replace(/(?:পৌনে|পোনে)\s+(\d+)/gu, (_, n) => String(Math.max(0.25, parseFloat(n) - 0.25)));

    return text;
};

const fuzzyKey = (str) =>
    normalizeBnUnicode(str)
        .toLowerCase()
        .replace(/ী/g, 'ি')
        .replace(/ূ/g, 'ু')
        .replace(/ঁ/g, '')
        .replace(/চাউল|\brice\b/g, 'চাল')
        .replace(/পিয়াজ|পেয়াজ|প্যাঁজ|\bonion\b/g, 'পেয়াজ')
        .replace(/লবণ|\bsalt\b/g, 'লবন')
        .replace(/মুরগি|চিকেন|\bchicken\b/g, 'মুরগি')
        .replace(/সয়াবিন তেল|সয়াবিন|\boil\b/g, 'তেল')
        .replace(/\btissue\b/g, 'টিস্যু')
        .replace(/\bsugar\b/g, 'চিনি')
        .replace(/\begg\b/g, 'ডিম')
        .replace(/\bmilk\b/g, 'দুধ')
        .replace(/\bpotato\b/g, 'আলু')
        .replace(/[^\p{L}\p{N}\s]/gu, ' ')
        .replace(/\s+/g, ' ')
        .trim();

const findBestMatch = (text, list) => {
    const norm = fuzzyKey(text);
    const words = norm.split(' ').filter(w => w.length >= 2);
    const sorted = [...(list || [])].sort((a, b) => (b.name?.length || 0) - (a.name?.length || 0));

    for (const item of sorted) {
        const key = fuzzyKey(item.name || '');
        if (key.length >= 2 && norm.includes(key)) {
            return item;
        }
    }
    for (const item of sorted) {
        const keyWords = fuzzyKey(item.name || '').split(' ').filter(w => w.length >= 2);
        if (keyWords.some(kw => words.includes(kw))) {
            return item;
        }
    }
    return null;
};

const detectExpenseCategory = (text) => {
    const t = fuzzyKey(text);
    if (/গ্যাস|সিলিন্ডার|gas/.test(t)) return 'gas';
    if (/বিদ্যুৎ|কারেন্ট|electric|bill/.test(t)) return 'electricity';
    if (/পানি|water/.test(t)) return 'water';
    if (/দোকান ভাড়া|বাড়ি ভাড়া|rent/.test(t)) return 'rent';
    if (/রিকশা|ভ্যান|সিএনজি|গাড়ি|ভাড়া|যাতায়াত|transport|auto/.test(t)) return 'transport';
    if (/মেরামত|মিস্ত্রি|repair/.test(t)) return 'repairs';
    if (/পরিষ্কার|সাবান|হারপিক|clean/.test(t)) return 'cleaning';
    return 'other';
};

const UNIT_PATTERNS = [
    { re: /(\d+(?:\.\d+)?)\s*(কেজি|kg|kilo)/iu, unit: 'kg' },
    { re: /(\d+(?:\.\d+)?)\s*(গ্রাম|gm|gram|g\b)/iu, unit: 'g' },
    { re: /(\d+(?:\.\d+)?)\s*(লিটার|ltr|liter|litre|l\b)/iu, unit: 'L' },
    { re: /(\d+(?:\.\d+)?)\s*(মিলি|ml\b)/iu, unit: 'ml' },
    { re: /(\d+(?:\.\d+)?)\s*(বস্তা|sack|bag)/iu, unit: 'sack' },
    { re: /(\d+(?:\.\d+)?)\s*(প্যাকেট|pkt|pack)/iu, unit: 'pkt' },
    { re: /(\d+(?:\.\d+)?)\s*(বক্স|box|কার্টন|carton)/iu, unit: 'box' },
    { re: /(\d+(?:\.\d+)?)\s*(ডজন|dozen)/iu, unit: 'dozen' },
    { re: /(\d+(?:\.\d+)?)\s*(বোতল|bottle)/iu, unit: 'bottle' },
    { re: /(\d+(?:\.\d+)?)\s*(পিস|pcs|pc|টা|টি)(?=$|[\s,।;])/iu, unit: 'pcs' },
];

const TRAILING_QUALIFIER_RE = /^(?:করে|দরে|প্রতি|বাকিতে|বাকি শোধ|বিল শোধ|বাকি|নগদে|নগদ|ক্যাশে|ক্যাশ|বেতন|হাজিরা|অগ্রিম|আজই শেষ|due|cash|salary|advance)(?:\s+(?:করে|দরে|প্রতি|বাকিতে|বাকি শোধ|বিল শোধ|বাকি|নগদে|নগদ|ক্যাশে|ক্যাশ|বেতন|হাজিরা|অগ্রিম|আজই শেষ|due|cash|salary|advance))*$/iu;

const splitIntoClauses = (normalized) => {
    // Auto-insert separator after "টাকা" (+ any trailing qualifiers) when followed by a new item
    const segmented = normalized.replace(
        /(\d+(?:\.\d+)?\s*(?:টাকা|taka|tk)(?=$|[\s,।;])(?:\s+(?:করে|দরে|প্রতি|বাকিতে|বাকি শোধ|বিল শোধ|বাকি|নগদে|নগদ|ক্যাশে|ক্যাশ|বেতন|হাজিরা|অগ্রিম|আজই শেষ|due|cash|salary|advance)(?=$|[\s,।;]))*)\s+(?=\S)/giu,
        '$1\n'
    );

    const rawParts = segmented
        .split(/(?:[,\u060C।;\n]+|\s+(?:এবং|আর|তারপর|প্লাস|plus|and)\s+)/iu)
        .map(s => s.trim())
        .filter(s => s.length >= 2);

    // Merge any standalone trailing qualifier ("বেতন", "বাকি", "অগ্রিম", "বিল শোধ") back onto previous clause
    const merged = [];
    for (const part of rawParts) {
        if (merged.length > 0 && TRAILING_QUALIFIER_RE.test(part)) {
            merged[merged.length - 1] = `${merged[merged.length - 1]} ${part}`;
        } else {
            merged.push(part);
        }
    }
    return merged;
};

export const parseSingleVoiceItem = (rawText, context = {}) => {
    if (!rawText || !String(rawText).trim()) return null;
    const normalized = normalizeSpokenNumbers(rawText).replace(/[\r\n]+/g, ' ').trim();
    if (normalized.length < 2) return null;
    const rows = parseBulkVoiceText(normalized.replace(/[,\u060C।;]+/g, ' '), context);
    if (!rows.length) return null;
    return { ...rows[0], raw_spoken: String(rawText).trim() };
};

export const parseBulkVoiceText = (rawText, { products = [], employees = [], suppliers = [] } = {}) => {
    if (!rawText || !String(rawText).trim()) return [];
    const normalized = normalizeSpokenNumbers(rawText);
    const clauses = splitIntoClauses(normalized);

    return clauses.map((clean) => {
        const isPerUnit = /টাকা\s*(?:করে|দরে)|(?:করে|দরে|প্রতি|each|per)\s*(?:টাকা)?/iu.test(clean);
        const isDue = /বাকি|বাকিতে|বকেয়া|\bdue\b|\bcredit\b/iu.test(clean);
        const isOldDuePay = /বিল শোধ|বাকি শোধ|মহাজন|due pay/iu.test(clean);
        const isAdvance = /অগ্রিম|এডভান্স|advance/iu.test(clean);
        const isSalary = /বেতন|হাজিরা|স্যালারি|salary|wage/iu.test(clean);
        const isConsumeNow = /আজই শেষ|আজকের রান্না|consume/iu.test(clean);

        let qty = 1;
        let unit = 'kg';
        let hasQty = false;
        let working = clean;

        for (const u of UNIT_PATTERNS) {
            const m = working.match(u.re);
            if (m) {
                qty = parseFloat(m[1]) || 1;
                unit = u.unit;
                hasQty = true;
                working = working.replace(m[0], ' ');
                break;
            }
        }

        let amount = 0;
        const tkMatch = working.match(/(?:৳\s*)?(\d+(?:\.\d+)?)\s*(?:টাকা|taka|tk\b)/iu)
            || working.match(/৳\s*(\d+(?:\.\d+)?)/u);
        if (tkMatch) {
            amount = parseFloat(tkMatch[1]) || 0;
        } else {
            const nums = [...working.matchAll(/\d+(?:\.\d+)?/g)].map(m => parseFloat(m[0]));
            if (nums.length > 0) amount = nums[nums.length - 1] || 0;
        }

        if (isPerUnit && hasQty && amount > 0) {
            amount = Math.round(amount * qty * 100) / 100;
        }

        let type = 'expense';
        let product = null;
        let employee = null;
        let supplier = null;

        if (isOldDuePay) {
            type = 'supplier_payment';
            supplier = findBestMatch(clean, suppliers);
        } else if (isAdvance) {
            type = 'salary_advance';
            employee = findBestMatch(clean, employees);
        } else if (isSalary) {
            type = 'salary_payment';
            employee = findBestMatch(clean, employees);
        } else {
            product = findBestMatch(clean, products);
            if (product) {
                type = 'purchase';
                if (!hasQty) unit = product.purchase_unit || product.base_unit || 'kg';
                if (amount <= 0 && Number(product.cost_price || 0) > 0) {
                    amount = Math.round(qty * Number(product.cost_price));
                }
            } else {
                const empMaybe = findBestMatch(clean, employees);
                if (empMaybe && !hasQty && !/ভাড়া|গ্যাস|বিদ্যুৎ|পানি|রিকশা|মেরামত/.test(clean)) {
                    type = 'salary_payment';
                    employee = empMaybe;
                }
            }
        }

        const labelText = working
            .replace(/(?:৳\s*)?\d+(?:\.\d+)?\s*(?:টাকা|taka|tk\b)?/giu, ' ')
            .replace(/করে|দরে|প্রতি|বাকিতে|বাকি শোধ|বিল শোধ|বাকি|নগদে|নগদ|ক্যাশে|ক্যাশ|বেতন|হাজিরা|অগ্রিম|আজই শেষ|\bdue\b|\bcash\b|\bcredit\b/giu, ' ')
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
    });
};
