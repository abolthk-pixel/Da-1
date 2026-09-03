/** Shared chart helpers — one source of truth for tick formatting and styling across all pages. */

/** Persian digits for plain-number axes (attendance, grades, counts): 80 → «۸۰». */
export function faNum(v: number): string {
  return v.toLocaleString('fa-IR', { maximumFractionDigits: 1, useGrouping: false });
}

/** Compact Persian money tick: ۲۵٬۰۰۰٬۰۰۰ → «۲۵ میلیون», ۱٬۰۰۰٬۰۰۰٬۰۰۰ → «۱ میلیارد». */
export function fmtAxis(v: number): string {
  const abs = Math.abs(v);
  if (abs >= 1e9) return `${(v / 1e9).toLocaleString('fa-IR', { maximumFractionDigits: 1 })} میلیارد`;
  if (abs >= 1e6) return `${(v / 1e6).toLocaleString('fa-IR', { maximumFractionDigits: 1 })} میلیون`;
  if (abs >= 1e3) return `${(v / 1e3).toLocaleString('fa-IR', { maximumFractionDigits: 0 })} هزار`;
  return v.toLocaleString('fa-IR');
}

/**
 * Unified Y-axis tick style: Vazirmatn, 10px, and textAnchor 'start' so RTL labels
 * stay inside the axis gutter instead of extending rightward over the plot.
 */
export const yTickStyle = { fontSize: 10, fontFamily: 'Vazirmatn', textAnchor: 'start' as const };

/** Unified X-axis tick style: Vazirmatn, 11px. */
export const xTickStyle = { fontSize: 11, fontFamily: 'Vazirmatn' };

/** Unified tooltip body style (RTL-friendly). */
export const tooltipStyle = { fontFamily: 'Vazirmatn', borderRadius: 10, direction: 'rtl' as const };
