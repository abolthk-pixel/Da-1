/**
 * Consistent Persian date + time (hour:minute) formatting, used anywhere
 * a timestamp is shown — assignments due date, submissions, notifications,
 * messages. Previously several places only showed the date with no time
 * at all, which isn't precise enough for things like assignment deadlines.
 *
 * Rules:
 *  - null / empty input renders as an empty string.
 *  - Date-only strings like "2026-10-12" are parsed as LOCAL midnight so a
 *    UTC day-shift never happens (important before Jalali conversion).
 *  - Anything not parseable as a Gregorian date (e.g. an already-Jalali
 *    string from the API) is passed through unchanged.
 */

function toDate(value: string | Date | null | undefined): Date | null {
  if (value == null || value === '') return null;
  if (typeof value === 'string') {
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value.trim());
    if (m) return new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]));
  }
  const d = new Date(value);
  return isNaN(d.getTime()) ? null : d;
}

function format(value: string | Date | null | undefined, withTime: boolean): string {
  if (value == null || value === '') return '';
  const d = toDate(value);
  if (!d) return String(value); // e.g. an already-Jalali date string — show as-is
  const datePart = d.toLocaleDateString('fa-IR');
  if (!withTime) return datePart;
  const timePart = d.toLocaleTimeString('fa-IR', { hour: '2-digit', minute: '2-digit', hour12: false });
  return `${datePart} — ${timePart}`;
}

export function formatDateTime(value: string | Date | null | undefined): string {
  return format(value, true);
}

export function formatTime(value: string | Date | null | undefined): string {
  if (value == null || value === '') return '';
  const d = toDate(value);
  if (!d) return String(value);
  return d.toLocaleTimeString('fa-IR', { hour: '2-digit', minute: '2-digit', hour12: false });
}

export function formatDate(value: string | Date | null | undefined): string {
  return format(value, false);
}
