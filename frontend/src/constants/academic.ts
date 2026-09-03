/**
 * Client-side academic helpers.
 *
 * The Persian label maps that once lived here (assessment types, exam types,
 * grade basis, …) are GONE — the backend serializes the right label onto
 * every row (`assessmentTypeLabel`, `examTypeLabel`, `statusLabel`, …) and
 * `/api/settings/labels` serves the full grouped lookup for dropdowns and
 * filters via `useLookupLabels()` (hooks/useLabels.ts). Do NOT add label
 * text back here: extend `Constants::labelGroups()` in the backend instead.
 */

export const MAX_SCORE = 20;

/** Client-side guard mirroring the backend scale (0 <= score <= 20). */
export function scoreError(value: string | number | null | undefined): string | null {
  if (value === '' || value === null || value === undefined) return 'نمره الزامی است.';
  const n = typeof value === 'number' ? value : Number(value);
  if (!Number.isFinite(n)) return 'نمره باید یک عدد معتبر باشد.';
  if (n < 0 || n > MAX_SCORE) return `نمره باید بین ۰ و ${MAX_SCORE} باشد.`;
  return null;
}
