/**
 * Consistent Persian date + time (hour:minute) formatting, used anywhere
 * a timestamp is shown — assignments due date, submissions, notifications,
 * messages. Previously several places only showed the date with no time
 * at all, which isn't precise enough for things like assignment deadlines.
 */
export function formatDateTime(value: string | Date): string {
  const d = new Date(value);
  if (isNaN(d.getTime())) return String(value);
  const datePart = d.toLocaleDateString('fa-IR');
  const timePart = d.toLocaleTimeString('fa-IR', { hour: '2-digit', minute: '2-digit', hour12: false });
  return `${datePart} — ${timePart}`;
}

export function formatTime(value: string | Date): string {
  const d = new Date(value);
  if (isNaN(d.getTime())) return String(value);
  return d.toLocaleTimeString('fa-IR', { hour: '2-digit', minute: '2-digit', hour12: false });
}

export function formatDate(value: string | Date): string {
  const d = new Date(value);
  if (isNaN(d.getTime())) return String(value);
  return d.toLocaleDateString('fa-IR');
}
