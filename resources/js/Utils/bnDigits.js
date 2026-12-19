const BN_DIGITS = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];

/**
 * Replace ASCII digits 0-9 with Bengali digits ০-৯.
 * Never call on phone numbers or dates.
 */
export function toBnDigits(value) {
    if (value === null || value === undefined) {
        return '';
    }
    return String(value).replace(/\d/g, (d) => BN_DIGITS[Number(d)]);
}

/**
 * Format any numeric value in Bengali grouping & Bengali digits.
 */
export function formatBnNumber(value, decimals = null) {
    const n = Number(value ?? 0);
    if (!Number.isFinite(n)) {
        return '০';
    }
    const opts = decimals !== null
        ? { minimumFractionDigits: decimals, maximumFractionDigits: decimals }
        : { maximumFractionDigits: 2 };
    return toBnDigits(n.toLocaleString('bn-BD', opts));
}

/**
 * Format Taka amount in Bengali digits (e.g. ৳১,২৫০ or -৳৫০০).
 */
export function formatBnCurrency(value, decimals = null) {
    const n = Number(value ?? 0);
    if (!Number.isFinite(n)) {
        return '৳০';
    }
    const sign = n < 0 ? '-৳' : '৳';
    return sign + formatBnNumber(Math.abs(n), decimals);
}
