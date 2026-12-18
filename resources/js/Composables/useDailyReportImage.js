/**
 * Pure HTML5 Canvas exporter for the Bangla Daily Summary Report.
 * Produces a crisp, lightweight JPEG (~90-220 KB) on a clean white background
 * with refined dark-slate charcoal text — zero external npm dependencies.
 */
const FONT_STACK = "'Noto Sans Bengali', 'Hind Siliguri', 'Nirmala UI', 'SolaimanLipi', system-ui, -apple-system, sans-serif";

const fmtTk = (val) => {
    const n = Math.round(Number(val || 0));
    const abs = Math.abs(n).toLocaleString('bn-BD');
    return (n < 0 ? '-৳' : '৳') + abs;
};

const toBnDate = (isoDate) => {
    if (!isoDate) return '';
    try {
        const d = new Date(isoDate + 'T00:00:00');
        return d.toLocaleDateString('bn-BD', { year: 'numeric', month: 'long', day: 'numeric', weekday: 'long' });
    } catch {
        return isoDate;
    }
};

export function useDailyReportImage() {
    const buildLines = ({ summary, buckets, totals }) => {
        const sections = [];

        // 1. Cash Purchases by category
        const cashItems = (buckets.cash_purchases || []).map((p) => ({
            left: `${p.category} — ${p.items.map((i) => `${i.name} (${i.qty} ${i.unit})`).join(', ') || p.supplier}`,
            right: fmtTk(p.total),
            sub: p.is_purchase_and_consume ? 'আজই শেষ' : '',
        }));
        sections.push({
            title: '১. নগদে কেনা (বাজার ও মাল)',
            accent: '#0f766e',
            rows: cashItems,
            subtotalLabel: 'মোট নগদে কেনা',
            subtotalValue: fmtTk(totals.cash_purchases),
        });

        // 2. Credit / Due Purchases
        const dueItems = (buckets.due_purchases || []).map((p) => ({
            left: `${p.category} — ${p.supplier} (${p.items.map((i) => i.name).join(', ')})`,
            right: fmtTk(p.total),
            sub: `নগদ ${fmtTk(p.paid)} | বাকি ${fmtTk(p.due)}`,
        }));
        sections.push({
            title: '২. বাকিতে কেনা / বিল বাকি',
            accent: '#be123c',
            rows: dueItems,
            subtotalLabel: `মোট বিল (বাকি ${fmtTk(totals.due_purchases_remaining)})`,
            subtotalValue: fmtTk(totals.due_purchases_total),
        });

        // 3. Old Supplier Due Paid
        const oldDue = (buckets.old_due_payments || []).map((sp) => ({
            left: `${sp.supplier}${sp.notes ? ' — ' + sp.notes : ''}`,
            right: fmtTk(sp.amount),
            sub: sp.account,
        }));
        sections.push({
            title: '৩. আগের পুরানো বিল শোধ',
            accent: '#1d4ed8',
            rows: oldDue,
            subtotalLabel: 'মোট পুরানো বিল শোধ',
            subtotalValue: fmtTk(totals.old_due_payments),
        });

        // 4. Other Expenses & Staff Payouts
        const otherRows = [
            ...(buckets.salary_payments || []).map((s) => ({
                left: `স্টাফ বেতন: ${s.employee}`,
                right: fmtTk(s.amount),
                sub: s.account,
            })),
            ...(buckets.staff_advances || []).map((a) => ({
                left: `স্টাফ অগ্রিম: ${a.employee}`,
                right: fmtTk(a.amount),
                sub: a.reason || a.account,
            })),
            ...(buckets.operating_expenses || []).map((e) => ({
                left: `${e.category}: ${e.label}`,
                right: fmtTk(e.amount),
                sub: e.account,
            })),
        ];
        sections.push({
            title: '৪. অন্যান্য খরচ ও স্টাফ প্রদান',
            accent: '#475569',
            rows: otherRows,
            subtotalLabel: 'মোট অন্যান্য ও স্টাফ',
            subtotalValue: fmtTk(totals.other_expenses_and_staff),
        });

        // 5. Stock Consumption (FIFO)
        if ((buckets.consumptions || []).length > 0) {
            sections.push({
                title: '৫. স্টক থেকে আজকের ব্যবহার (FIFO)',
                accent: '#92400e',
                rows: buckets.consumptions.map((c) => ({
                    left: `${c.name} (${c.qty} ${c.unit})`,
                    right: fmtTk(c.cost),
                    sub: '',
                })),
                subtotalLabel: 'মোট স্টক খরচ',
                subtotalValue: fmtTk(totals.stock_consumption_cost),
            });
        }

        // 6. Selected Presets & Extra Items (if saved closing)
        const presetRows = [
            ...(summary.closing_presets || []).map((p) => ({
                left: `প্রিসেট: ${p.name}`,
                right: fmtTk(p.amount),
                sub: '',
            })),
            ...(summary.closing_extra_items || []).map((x) => ({
                left: `অতিরিক্ত: ${x.name}`,
                right: fmtTk(x.amount),
                sub: '',
            })),
        ];
        if (presetRows.length > 0) {
            const pSum = [...(summary.closing_presets || []), ...(summary.closing_extra_items || [])]
                .reduce((a, b) => a + Number(b.amount || 0), 0);
            sections.push({
                title: '৬. দৈনিক প্রিসেট ও অতিরিক্ত খরচ',
                accent: '#334155',
                rows: presetRows,
                subtotalLabel: 'মোট প্রিসেট ও অতিরিক্ত',
                subtotalValue: fmtTk(pSum),
            });
        }

        return sections;
    };

    const truncateText = (ctx, text, maxWidth) => {
        if (!text) return '';
        if (ctx.measureText(text).width <= maxWidth) return text;
        let out = text;
        while (out.length > 3 && ctx.measureText(out + '…').width > maxWidth) {
            out = out.slice(0, -1);
        }
        return out + '…';
    };

    const downloadReportImage = async ({ date, restaurantName, summary, buckets, totals }) => {
        const width = 820;
        const pad = 40;
        const contentW = width - pad * 2;
        const sections = buildLines({ summary, buckets, totals });

        // Calculate exact canvas height
        let height = 215; // header + 4 KPI tiles
        for (const sec of sections) {
            height += 54; // section header + top gap
            height += sec.rows.length === 0 ? 30 : sec.rows.length * 38;
            height += 38; // subtotal row + bottom gap
        }
        height += 185; // final profit/loss box + footer

        const scale = 1.5; // Crisp on phone while keeping file ~100-220 KB
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(width * scale);
        canvas.height = Math.round(height * scale);
        const ctx = canvas.getContext('2d');
        ctx.scale(scale, scale);

        // Clean pure white background
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, width, height);

        // Subtle outer border frame
        ctx.strokeStyle = '#e2e8f0';
        ctx.lineWidth = 2;
        ctx.strokeRect(14, 14, width - 28, height - 28);

        // Header
        let y = 58;
        ctx.fillStyle = '#1e293b'; // Refined dark slate (softer than harsh #000)
        ctx.font = `700 26px ${FONT_STACK}`;
        ctx.textAlign = 'left';
        ctx.fillText(restaurantName || 'Royal Nest Café & Restaurant', pad, y);

        ctx.fillStyle = '#475569';
        ctx.font = `600 15px ${FONT_STACK}`;
        ctx.fillText(`দৈনিক হিসাব রিপোর্ট  •  ${toBnDate(date)}`, pad, y + 26);

        ctx.textAlign = 'right';
        ctx.fillStyle = '#64748b';
        ctx.font = `600 13px ${FONT_STACK}`;
        ctx.fillText(date, width - pad, y);

        // Divider
        y += 44;
        ctx.strokeStyle = '#cbd5e1';
        ctx.lineWidth = 1.5;
        ctx.beginPath();
        ctx.moveTo(pad, y);
        ctx.lineTo(width - pad, y);
        ctx.stroke();

        // Top 4 Key Cards: গতকালকের ক্যাশ | সেল | লাভ/লস | নগদ
        y += 18;
        const isProfit = Number(summary.net_profit || 0) >= 0;
        const kpis = [
            { label: 'গতকালকের ক্যাশ', value: fmtTk(summary.yesterday_cash), bg: '#f8fafc', border: '#cbd5e1', color: '#1e293b' },
            { label: 'সেল', value: fmtTk(summary.sales_total), bg: '#f0fdf4', border: '#bbf7d0', color: '#166534' },
            { label: isProfit ? 'লাভ' : 'লস', value: fmtTk(Math.abs(summary.net_profit || 0)), bg: isProfit ? '#ecfdf5' : '#fff1f2', border: isProfit ? '#6ee7b7' : '#fda4af', color: isProfit ? '#065f46' : '#9f1239' },
            { label: 'নগদ (বর্তমান)', value: fmtTk(summary.current_cash), bg: '#f8fafc', border: '#cbd5e1', color: '#0f172a' },
        ];
        const gap = 12;
        const cardW = (contentW - gap * 3) / 4;
        const cardH = 74;
        kpis.forEach((k, idx) => {
            const x = pad + idx * (cardW + gap);
            ctx.fillStyle = k.bg;
            ctx.strokeStyle = k.border;
            ctx.lineWidth = 1.5;
            ctx.beginPath();
            ctx.roundRect(x, y, cardW, cardH, 10);
            ctx.fill();
            ctx.stroke();

            ctx.textAlign = 'left';
            ctx.fillStyle = '#475569';
            ctx.font = `600 13px ${FONT_STACK}`;
            ctx.fillText(k.label, x + 12, y + 24);

            ctx.fillStyle = k.color;
            ctx.font = `700 20px ${FONT_STACK}`;
            ctx.fillText(k.value, x + 12, y + 54);
        });

        y += cardH + 22;

        // Render Each Bucket Section
        for (const sec of sections) {
            y += 10;
            // Section Title Bar
            ctx.fillStyle = '#f1f5f9';
            ctx.beginPath();
            ctx.roundRect(pad, y, contentW, 34, 6);
            ctx.fill();

            ctx.fillStyle = sec.accent;
            ctx.fillRect(pad, y + 6, 4, 22);

            ctx.textAlign = 'left';
            ctx.fillStyle = '#1e293b';
            ctx.font = `700 15px ${FONT_STACK}`;
            ctx.fillText(sec.title, pad + 14, y + 22);
            y += 44;

            if (sec.rows.length === 0) {
                ctx.fillStyle = '#94a3b8';
                ctx.font = `400 13px ${FONT_STACK}`;
                ctx.textAlign = 'left';
                ctx.fillText('— কোনো এন্ট্রি নেই', pad + 12, y + 10);
                y += 28;
            } else {
                for (const r of sec.rows) {
                    ctx.textAlign = 'left';
                    ctx.fillStyle = '#1e293b';
                    ctx.font = `500 14px ${FONT_STACK}`;
                    ctx.fillText(truncateText(ctx, r.left, contentW - 160), pad + 10, y + 12);

                    if (r.sub) {
                        ctx.fillStyle = '#64748b';
                        ctx.font = `400 11.5px ${FONT_STACK}`;
                        ctx.fillText(truncateText(ctx, r.sub, contentW - 160), pad + 10, y + 27);
                    }

                    ctx.textAlign = 'right';
                    ctx.fillStyle = '#0f172a';
                    ctx.font = `600 14px ${FONT_STACK}`;
                    ctx.fillText(r.right, width - pad - 10, y + 14);

                    ctx.strokeStyle = '#f1f5f9';
                    ctx.lineWidth = 1;
                    ctx.beginPath();
                    ctx.moveTo(pad + 8, y + 34);
                    ctx.lineTo(width - pad - 8, y + 34);
                    ctx.stroke();
                    y += 38;
                }
            }

            // Subtotal row
            ctx.textAlign = 'left';
            ctx.fillStyle = '#334155';
            ctx.font = `700 13.5px ${FONT_STACK}`;
            ctx.fillText(sec.subtotalLabel, pad + 10, y + 14);

            ctx.textAlign = 'right';
            ctx.fillStyle = sec.accent;
            ctx.font = `700 14.5px ${FONT_STACK}`;
            ctx.fillText(sec.subtotalValue, width - pad - 10, y + 14);
            y += 36;
        }

        // Final Summary Box
        y += 8;
        ctx.fillStyle = isProfit ? '#f0fdf4' : '#fff1f2';
        ctx.strokeStyle = isProfit ? '#86efac' : '#fecdd3';
        ctx.lineWidth = 2;
        ctx.beginPath();
        ctx.roundRect(pad, y, contentW, 118, 12);
        ctx.fill();
        ctx.stroke();

        const leftX = pad + 20;
        const rightX = width - pad - 20;
        ctx.textAlign = 'left';
        ctx.fillStyle = '#334155';
        ctx.font = `600 14px ${FONT_STACK}`;
        ctx.fillText(`মোট সেল: ${fmtTk(summary.sales_total)}   |   মোট লাভ-লসের খরচ: ${fmtTk(summary.pnl_cost)}`, leftX, y + 30);
        ctx.fillText(`আজকের মোট ক্যাশ বের হয়েছে: ${fmtTk(totals.today_cash_outflows)}   |   স্টাফ হাজিরা বিল: ${fmtTk(summary.staff_salary_accrued)}`, leftX, y + 54);
        ctx.fillStyle = '#0f172a';
        ctx.font = `700 16px ${FONT_STACK}`;
        ctx.fillText(`গতকালকের ক্যাশ: ${fmtTk(summary.yesterday_cash)}   →   নগদ: ${fmtTk(summary.current_cash)}`, leftX, y + 88);

        ctx.textAlign = 'right';
        ctx.fillStyle = isProfit ? '#065f46' : '#9f1239';
        ctx.font = `700 15px ${FONT_STACK}`;
        ctx.fillText(isProfit ? 'দিনের নিট লাভ' : 'দিনের নিট লস', rightX, y + 48);
        ctx.font = `700 28px ${FONT_STACK}`;
        ctx.fillText(fmtTk(Math.abs(summary.net_profit || 0)), rightX, y + 88);

        // Footer
        ctx.textAlign = 'center';
        ctx.fillStyle = '#94a3b8';
        ctx.font = `500 12px ${FONT_STACK}`;
        ctx.fillText('Royal Nest ERP — স্বয়ংক্রিয়ভাবে প্রস্তুতকৃত দৈনিক রিপোর্ট', width / 2, height - 26);

        // Export compact JPEG (~90-220 KB)
        return new Promise((resolve) => {
            canvas.toBlob(
                (blob) => {
                    if (!blob) {
                        resolve(0);
                        return;
                    }
                    const url = URL.createObjectURL(blob);
                    const a = document.createElement('a');
                    a.href = url;
                    a.download = `royalnest-report-${date}.jpg`;
                    document.body.appendChild(a);
                    a.click();
                    a.remove();
                    URL.revokeObjectURL(url);
                    resolve(Math.round(blob.size / 1024));
                },
                'image/jpeg',
                0.86
            );
        });
    };

    return { downloadReportImage };
}
