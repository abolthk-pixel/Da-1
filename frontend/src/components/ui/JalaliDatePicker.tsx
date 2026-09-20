import { useEffect, useRef, useState } from 'react';
import clsx from 'clsx';
import { Icon } from '@/components/icons/Icon';
import {
  isoToJalali, jalaliToISO, jalaaliToday, jalaaliMonthLength, jalaaliWeekday,
  JALALI_MONTHS,
} from '@/utils/jalali';

const WEEKDAYS = ['ش', 'ی', 'د', 'س', 'چ', 'پ', 'ج'];

const HOURS = Array.from({ length: 24 }, (_, i) => String(i).padStart(2, '0'));
const MINUTES = Array.from({ length: 60 }, (_, i) => String(i).padStart(2, '0'));

/** Convert ASCII digits in a string to Persian digits (e.g. "09:30" → "۰۹:۳۰"). */
const toFa = (s: string) => s.replace(/\d/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[Number(d)]);

interface JalaliDatePickerProps {
  /** Gregorian ISO value ("YYYY-MM-DD") — same storage format the API uses. */
  value?: string | null;
  /** Called with the picked date as a Gregorian ISO string. Unused in `timeOnly` mode. */
  onChange?: (iso: string) => void;
  /**
   * Optional 24h time "HH:MM" — only relevant when `showTime` (or
   * `timeOnly`) is on. Kept separate from the date because the API stores
   * them as separate fields (e.g. assignment dueDate + dueTime).
   */
  time?: string | null;
  /** Called whenever the time part changes (hour/minute selects). */
  onTimeChange?: (time: string) => void;
  /** When true the popover also shows hour/minute selects and the picked
   *  day does not auto-close — an explicit «تأیید» closes it, so a user
   *  can set the date and the time in one visit. */
  showTime?: boolean;
  /** Pure time-of-day field (no date/calendar) — value/onChange are
   *  ignored; the component binds to `time`/`onTimeChange` only. */
  timeOnly?: boolean;
  placeholder?: string;
  className?: string;
  disabled?: boolean;
}

/**
 * Jalali (Persian) date picker, in three modes:
 *  - default        — date only (closes on day pick);
 *  - `showTime`     — date + hour/minute selects in one popover;
 *  - `timeOnly`     — a pure time-of-day field (no calendar).
 *
 * Drop-in replacement for `<input type="date">` / `<input type="time">`:
 * stored values stay Gregorian ISO ("YYYY-MM-DD") and/or "HH:MM"; only the
 * picker UI works in the Iranian calendar with Persian digits. Calendar
 * math lives in `utils/jalali.ts`.
 */
/* ------------------------------------------------------------------ */
/* DateTime field: binds a single "YYYY-MM-DD[THH:MM]" string (like the */
/* old <input type="datetime-local"> value) to a Jalali date+time picker.*/

function splitDateTime(v?: string | null) {
  const s = (v ?? '').trim();
  const withTime = /^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})/.exec(s);
  if (withTime) return { date: withTime[1], time: withTime[2] };
  const dateOnly = /^(\d{4}-\d{2}-\d{2})$/.exec(s);
  return { date: dateOnly ? dateOnly[1] : '', time: '' };
}

function joinDateTime(date: string, time: string) {
  if (!date) return '';
  return time ? `${date}T${time}` : date;
}

export interface JalaliDateTimeFieldProps {
  /** Full local datetime string: "YYYY-MM-DD" or "YYYY-MM-DDTHH:MM". */
  value?: string | null;
  /** Called with the same "YYYY-MM-DD[THH:MM]" format. */
  onChange: (dt: string) => void;
  className?: string;
  placeholder?: string;
}

/** One-field wrapper around the date+time picker for datetime strings. */
export function JalaliDateTimeField({ value, onChange, className, placeholder }: JalaliDateTimeFieldProps) {
  const { date, time } = splitDateTime(value);
  return (
    <JalaliDatePicker
      showTime
      className={className}
      placeholder={placeholder ?? 'انتخاب تاریخ و ساعت'}
      value={date}
      time={time}
      onChange={(d) => onChange(joinDateTime(d, time))}
      onTimeChange={(t) => onChange(joinDateTime(date, t))}
    />
  );
}

export default function JalaliDatePicker({
  value, onChange, time, onTimeChange, showTime = false, timeOnly = false,
  placeholder = 'انتخاب تاریخ', className, disabled,
}: JalaliDatePickerProps) {
  const [open, setOpen] = useState(false);
  // View state is the Jalali month currently shown in the popover.
  const [view, setView] = useState<{ jy: number; jm: number }>(() => {
    const t = jalaaliToday();
    return { jy: t.jy, jm: t.jm };
  });
  const rootRef = useRef<HTMLDivElement>(null);

  const selected = timeOnly ? null : isoToJalali(value ?? '');
  const today = jalaaliToday();
  const faNum = (n: number) => n.toLocaleString('fa-IR', { useGrouping: false });

  const timeParts = (time ?? '').match(/^(\d{1,2}):(\d{2})/);
  const curHour = timeParts ? timeParts[1].padStart(2, '0') : '';
  const curMinute = timeParts ? timeParts[2] : '';

  const stop = (e: React.SyntheticEvent) => e.stopPropagation();

  const openPicker = () => {
    if (disabled) return;
    if (open) return; // label re-activation shouldn't reset a month mid-navigation
    if (!timeOnly) {
      const base = selected ?? jalaaliToday();
      setView({ jy: base.jy, jm: base.jm });
    }
    setOpen(true);
  };

  const pickDay = (e: React.MouseEvent, jd: number) => {
    stop(e);
    onChange?.(jalaliToISO(view.jy, view.jm, jd));
    if (!showTime) setOpen(false);
  };

  const setTime = (e: React.ChangeEvent<HTMLSelectElement>, which: 'hour' | 'minute') => {
    const h = which === 'hour' ? e.target.value : (curHour || '00');
    const m = which === 'minute' ? e.target.value : (curMinute || '00');
    onTimeChange?.(`${h}:${m}`);
  };

  const go = (e: React.MouseEvent, delta: number) => {
    stop(e);
    setView((v) => {
      const jm = v.jm + delta;
      if (jm < 1) return { jy: v.jy - 1, jm: 12 };
      if (jm > 12) return { jy: v.jy + 1, jm: 1 };
      return { jy: v.jy, jm };
    });
  };

  const pickToday = (e: React.MouseEvent) => {
    stop(e);
    onChange?.(jalaliToISO(today.jy, today.jm, today.jd));
    const now = new Date();
    if ((showTime || timeOnly) && onTimeChange) {
      const p = (n: number) => String(n).padStart(2, '0');
      onTimeChange(`${p(now.getHours())}:${p(now.getMinutes())}`);
    }
    setOpen(false);
  };

  // Close on outside click / Escape.
  useEffect(() => {
    if (!open) return;
    const onDown = (e: MouseEvent | TouchEvent) => {
      if (rootRef.current && !rootRef.current.contains(e.target as Node)) setOpen(false);
    };
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') setOpen(false);
    };
    document.addEventListener('mousedown', onDown);
    document.addEventListener('touchstart', onDown);
    document.addEventListener('keydown', onKey);
    return () => {
      document.removeEventListener('mousedown', onDown);
      document.removeEventListener('touchstart', onDown);
      document.removeEventListener('keydown', onKey);
    };
  }, [open]);

  const firstWeekday = timeOnly ? 0 : jalaaliWeekday(view.jy, view.jm, 1); // 0 = Saturday
  const daysInMonth = timeOnly ? 0 : jalaaliMonthLength(view.jy, view.jm);
  const cells: (number | null)[] = timeOnly
    ? []
    : [
        ...Array.from({ length: firstWeekday }, () => null),
        ...Array.from({ length: daysInMonth }, (_, i) => i + 1),
      ];

  const dateText = !timeOnly && selected ? `${faNum(selected.jd)}/${faNum(selected.jm)}/${faNum(selected.jy)}` : '';
  const timeText = (showTime || timeOnly) && time ? toFa(time) : '';
  const emptyPlaceholder = timeOnly ? (placeholder === 'انتخاب تاریخ' ? 'انتخاب ساعت' : placeholder) : placeholder;

  // A value exists → show a clear (×) action instead of the calendar icon.
  const hasValue = !timeOnly ? !!selected : !!time;
  const canClear = hasValue && !disabled;

  const clear = (e: React.MouseEvent) => {
    e.preventDefault();
    e.stopPropagation();
    // Reset the time first so the single-string wrapper (JalaliDateTimeField)
    // can't resurrect the old date when it joins the cleared parts.
    if (timeOnly) {
      onTimeChange?.('');
    } else {
      if (showTime && onTimeChange) onTimeChange('');
      onChange?.('');
    }
    setOpen(false);
  };

  // Quick-jump options: a wide band around the viewed year so users can
  // jump decades without clicking through months.
  const yearOptions = Array.from({ length: 121 }, (_, i) => view.jy - 60 + i);

  return (
    <div ref={rootRef} className="relative">
      <div
        className={clsx(
          'input flex items-center gap-1',
          'focus-within:border-primary focus-within:ring-4 focus-within:ring-primary/15',
          disabled && 'opacity-60',
          className,
        )}
      >
        <button
          type="button"
          disabled={disabled}
          onClick={openPicker}
          aria-haspopup="dialog"
          aria-expanded={open}
          className="min-w-0 flex-1 text-right outline-none"
        >
          <span className={clsx('block truncate', !dateText && !timeText && 'text-slate-400')}>
            {dateText && (
              <>
                {dateText}
                {timeText && (
                  <>
                    <span className="mx-1 text-slate-400">—</span>
                    <span className="num">{timeText}</span>
                  </>
                )}
              </>
            )}
            {!dateText && timeText && <span className="num">{timeText}</span>}
            {!dateText && !timeText && emptyPlaceholder}
          </span>
        </button>
        {canClear ? (
          <button
            type="button"
            onClick={clear}
            aria-label={timeOnly ? 'پاک کردن ساعت' : 'پاک کردن تاریخ'}
            className="flex h-6 w-6 shrink-0 items-center justify-center rounded-md text-slate-400 transition-colors hover:bg-slate-100 hover:text-red-500 dark:hover:bg-white/10"
          >
            <Icon name="x" size={14} />
          </button>
        ) : (
          <span className="shrink-0 text-slate-400">
            <Icon name={timeOnly ? 'clock' : 'calendar'} size={15} />
          </span>
        )}
      </div>

      {open && (
        <div
          aria-label={timeOnly ? 'انتخاب ساعت' : 'انتخاب تاریخ شمسی'}
          onMouseDown={stop}
          onClick={stop}
          className="absolute right-0 top-[calc(100%+6px)] z-50 w-72 rounded-2xl border border-slate-200/80 bg-white p-3 shadow-xl dark:border-white/10 dark:bg-slate-900"
        >
          {!timeOnly && (
            <>
              {/* header: month/year quick jump + navigation */}
              <div className="mb-2 flex items-center justify-between gap-1">
                <button type="button" onClick={(e) => go(e, -1)} aria-label="ماه قبل"
                  className="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg text-slate-500 transition-colors hover:bg-slate-100 hover:text-slate-800 dark:hover:bg-white/10 dark:hover:text-white">
                  <Icon name="chevronRight" size={16} />
                </button>
                <div className="flex min-w-0 items-center gap-1">
                  <select
                    aria-label="ماه"
                    value={view.jm}
                    onChange={(e) => setView((v) => ({ ...v, jm: Number(e.target.value) }))}
                    className="input !w-auto !px-1.5 !py-0.5 cursor-pointer text-xs font-bold"
                  >
                    {JALALI_MONTHS.map((m, i) => <option key={m} value={i + 1}>{m}</option>)}
                  </select>
                  <select
                    aria-label="سال"
                    value={view.jy}
                    onChange={(e) => setView((v) => ({ ...v, jy: Number(e.target.value) }))}
                    className="num input !w-auto !px-1.5 !py-0.5 cursor-pointer text-xs font-bold"
                  >
                    {yearOptions.map((y) => <option key={y} value={y}>{faNum(y)}</option>)}
                  </select>
                </div>
                <button type="button" onClick={(e) => go(e, 1)} aria-label="ماه بعد"
                  className="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg text-slate-500 transition-colors hover:bg-slate-100 hover:text-slate-800 dark:hover:bg-white/10 dark:hover:text-white">
                  <Icon name="chevronLeft" size={16} />
                </button>
              </div>

              {/* weekday labels */}
              <div className="mb-1 grid grid-cols-7 text-center">
                {WEEKDAYS.map((w) => (
                  <span key={w} className="py-1 text-[11px] font-bold text-slate-400">{w}</span>
                ))}
              </div>

              {/* day grid */}
              <div className="grid grid-cols-7 gap-y-0.5 text-center">
                {cells.map((jd, i) =>
                  jd == null ? (
                    <span key={`b-${i}`} />
                  ) : (
                    <button
                      key={jd}
                      type="button"
                      onClick={(e) => pickDay(e, jd)}
                      aria-label={`${jd.toLocaleString('fa-IR')} ${JALALI_MONTHS[view.jm - 1]}`}
                      className={clsx(
                        'num mx-auto flex h-8 w-8 items-center justify-center rounded-lg text-xs transition-colors',
                        selected?.jy === view.jy && selected.jm === view.jm && selected.jd === jd
                          ? 'bg-primary font-bold text-white'
                          : 'text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-white/10',
                        today.jy === view.jy && today.jm === view.jm && today.jd === jd && !(selected?.jy === view.jy && selected.jm === view.jm && selected.jd === jd) &&
                          'ring-1 ring-inset ring-primary/70',
                      )}
                    >
                      {faNum(jd)}
                    </button>
                  ),
                )}
              </div>
            </>
          )}

          {/* time section (date+time or time-only) */}
          {(showTime || timeOnly) && (
            <div className={clsx('border-slate-100 dark:border-white/5', (!timeOnly ? 'mt-2 border-t pt-2' : ''))}>
              {timeOnly && <p className="mb-2 text-center text-xs font-bold text-slate-500">انتخاب ساعت (۲۴ ساعته)</p>}
              <div className="num flex items-center justify-center gap-1 text-sm">
                <select
                  aria-label="ساعت"
                  value={curHour || ''}
                  onChange={(e) => setTime(e, 'hour')}
                  className="input !w-auto !px-2 !py-1 text-center text-sm"
                >
                  {curHour === '' && <option value="">—</option>}
                  {HOURS.map((h) => <option key={h} value={h}>{toFa(h)}</option>)}
                </select>
                <span className="text-slate-400">:</span>
                <select
                  aria-label="دقیقه"
                  value={curMinute || ''}
                  onChange={(e) => setTime(e, 'minute')}
                  className="input !w-auto !px-2 !py-1 text-center text-sm"
                >
                  {curMinute === '' && <option value="">—</option>}
                  {MINUTES.map((m) => <option key={m} value={m}>{toFa(m)}</option>)}
                </select>
              </div>
            </div>
          )}

          {/* footer */}
          {!timeOnly && (
            <div className={clsx('mt-2 flex items-center border-t border-slate-100 pt-2 dark:border-white/5', showTime ? 'justify-between' : 'justify-end')}>
              <button
                type="button"
                onClick={pickToday}
                className="rounded-lg px-2 py-1 text-[11px] font-bold text-secondary transition-colors hover:bg-secondary/10"
              >
                امروز
              </button>
              {showTime && (
                <button
                  type="button"
                  onClick={(e) => { stop(e); setOpen(false); }}
                  className="rounded-lg bg-primary px-3 py-1 text-[11px] font-bold text-white transition-colors hover:opacity-90"
                >
                  تأیید
                </button>
              )}
            </div>
          )}
          {timeOnly && (
            <div className="mt-2 flex justify-end border-t border-slate-100 pt-2 dark:border-white/5">
              <button
                type="button"
                onClick={(e) => { stop(e); setOpen(false); }}
                className="rounded-lg bg-primary px-3 py-1 text-[11px] font-bold text-white transition-colors hover:opacity-90"
              >
                تأیید
              </button>
            </div>
          )}
        </div>
      )}
    </div>
  );
}

/* ------------------------------------------------------------------ */
/* JalaliDateRangePicker — start/end bound in one calendar popover.    */
/* Values stay Gregorian ISO "YYYY-MM-DD".                             */

export interface JalaliDateRangePickerProps {
  start?: string | null;
  end?: string | null;
  onChange: (start: string, end: string) => void;
  placeholder?: string;
  className?: string;
  disabled?: boolean;
}

/** ISO "YYYY-MM-DD" strings compare chronologically when zero-padded. */
const isoOf = (j: { jy: number; jm: number; jd: number } | null) => (j ? jalaliToISO(j.jy, j.jm, j.jd) : '');

function fmtJalali(j: { jy: number; jm: number; jd: number } | null) {
  if (!j) return '';
  const fa = (n: number) => n.toLocaleString('fa-IR', { useGrouping: false });
  return `${fa(j.jd)}/${fa(j.jm)}/${fa(j.jy)}`;
}

export function JalaliDateRangePicker({
  start, end, onChange, placeholder = 'انتخاب بازه', className, disabled,
}: JalaliDateRangePickerProps) {
  const [open, setOpen] = useState(false);
  const [phase, setPhase] = useState<'start' | 'end' | 'done'>('start');
  const [view, setView] = useState<{ jy: number; jm: number }>(() => {
    const t = jalaaliToday();
    return { jy: t.jy, jm: t.jm };
  });
  const rootRef = useRef<HTMLDivElement>(null);

  const startJ = isoToJalali(start ?? '');
  const endJ = isoToJalali(end ?? '');
  const startIso = isoOf(startJ);
  const endIso = isoOf(endJ);
  const today = jalaaliToday();
  const faNum = (n: number) => n.toLocaleString('fa-IR', { useGrouping: false });
  const stop = (e: React.SyntheticEvent) => e.stopPropagation();

  const canClear = (!!start || !!end) && !disabled;

  const openPicker = () => {
    if (disabled || open) return;
    const base = startJ ?? jalaaliToday();
    setView({ jy: base.jy, jm: base.jm });
    setPhase(startIso ? 'end' : 'start');
    setOpen(true);
  };

  const clear = (e: React.MouseEvent) => {
    e.preventDefault();
    e.stopPropagation();
    onChange('', '');
    setOpen(false);
  };

  const pickDay = (e: React.MouseEvent, jd: number) => {
    stop(e);
    const iso = jalaliToISO(view.jy, view.jm, jd);
    if (phase === 'start' || phase === 'done') {
      // Begin (or restart) the range: start = picked day, end cleared.
      onChange(iso, '');
      setPhase('end');
    } else if (iso >= startIso) {
      onChange(startIso, iso);
      setPhase('done');
    } else {
      // End before start — swap so the earlier day becomes the start.
      onChange(iso, startIso);
      setPhase('done');
    }
  };

  const go = (e: React.MouseEvent, delta: number) => {
    stop(e);
    setView((v) => {
      const jm = v.jm + delta;
      if (jm < 1) return { jy: v.jy - 1, jm: 12 };
      if (jm > 12) return { jy: v.jy + 1, jm: 1 };
      return { jy: v.jy, jm };
    });
  };

  // Close on outside click / Escape.
  useEffect(() => {
    if (!open) return;
    const onDown = (e: MouseEvent | TouchEvent) => {
      if (rootRef.current && !rootRef.current.contains(e.target as Node)) setOpen(false);
    };
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') setOpen(false);
    };
    document.addEventListener('mousedown', onDown);
    document.addEventListener('touchstart', onDown);
    document.addEventListener('keydown', onKey);
    return () => {
      document.removeEventListener('mousedown', onDown);
      document.removeEventListener('touchstart', onDown);
      document.removeEventListener('keydown', onKey);
    };
  }, [open]);

  const firstWeekday = jalaaliWeekday(view.jy, view.jm, 1); // 0 = Saturday
  const daysInMonth = jalaaliMonthLength(view.jy, view.jm);
  const cells: (number | null)[] = [
    ...Array.from({ length: firstWeekday }, () => null),
    ...Array.from({ length: daysInMonth }, (_, i) => i + 1),
  ];
  const yearOptions = Array.from({ length: 121 }, (_, i) => view.jy - 60 + i);

  const phaseHint = phase === 'start' ? 'انتخاب شروع' : phase === 'end' ? 'انتخاب پایان' : 'بازه کامل شد — برای بازهٔ جدید کلیک کنید';

  const displayStart = fmtJalali(startJ);
  const displayEnd = fmtJalali(endJ);

  return (
    <div ref={rootRef} className="relative">
      <div
        className={clsx(
          'input flex items-center gap-1',
          'focus-within:border-primary focus-within:ring-4 focus-within:ring-primary/15',
          disabled && 'opacity-60',
          className,
        )}
      >
        <button
          type="button"
          disabled={disabled}
          onClick={openPicker}
          aria-haspopup="dialog"
          aria-expanded={open}
          className="min-w-0 flex-1 text-right outline-none"
        >
          <span className={clsx('block truncate', !displayStart && !displayEnd && 'text-slate-400')}>
            {displayStart ? (
              <>
                <span className="num">{displayStart}</span>
                <span className="mx-1.5 text-slate-400">تا</span>
                <span className={clsx('num', !displayEnd && 'text-slate-400')}>{displayEnd || '…'}</span>
              </>
            ) : (
              placeholder
            )}
          </span>
        </button>
        {canClear ? (
          <button
            type="button"
            onClick={clear}
            aria-label="پاک کردن بازه"
            className="flex h-6 w-6 shrink-0 items-center justify-center rounded-md text-slate-400 transition-colors hover:bg-slate-100 hover:text-red-500 dark:hover:bg-white/10"
          >
            <Icon name="x" size={14} />
          </button>
        ) : (
          <span className="shrink-0 text-slate-400">
            <Icon name="calendar" size={15} />
          </span>
        )}
      </div>

      {open && (
        <div
          aria-label="انتخاب بازهٔ شمسی"
          onMouseDown={stop}
          onClick={stop}
          className="absolute right-0 top-[calc(100%+6px)] z-50 w-72 rounded-2xl border border-slate-200/80 bg-white p-3 shadow-xl dark:border-white/10 dark:bg-slate-900"
        >
          {/* header: month/year quick jump + navigation */}
          <div className="mb-1 flex items-center justify-between gap-1">
            <button type="button" onClick={(e) => go(e, -1)} aria-label="ماه قبل"
              className="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg text-slate-500 transition-colors hover:bg-slate-100 hover:text-slate-800 dark:hover:bg-white/10 dark:hover:text-white">
              <Icon name="chevronRight" size={16} />
            </button>
            <div className="flex min-w-0 items-center gap-1">
              <select
                aria-label="ماه"
                value={view.jm}
                onChange={(e) => setView((v) => ({ ...v, jm: Number(e.target.value) }))}
                className="input !w-auto !px-1.5 !py-0.5 cursor-pointer text-xs font-bold"
              >
                {JALALI_MONTHS.map((m, i) => <option key={m} value={i + 1}>{m}</option>)}
              </select>
              <select
                aria-label="سال"
                value={view.jy}
                onChange={(e) => setView((v) => ({ ...v, jy: Number(e.target.value) }))}
                className="num input !w-auto !px-1.5 !py-0.5 cursor-pointer text-xs font-bold"
              >
                {yearOptions.map((y) => <option key={y} value={y}>{faNum(y)}</option>)}
              </select>
            </div>
            <button type="button" onClick={(e) => go(e, 1)} aria-label="ماه بعد"
              className="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg text-slate-500 transition-colors hover:bg-slate-100 hover:text-slate-800 dark:hover:bg-white/10 dark:hover:text-white">
              <Icon name="chevronLeft" size={16} />
            </button>
          </div>

          {/* current phase hint */}
          <p className="mb-1.5 text-center text-[11px] font-bold text-secondary">{phaseHint}</p>

          {/* weekday labels */}
          <div className="mb-1 grid grid-cols-7 text-center">
            {WEEKDAYS.map((w) => (
              <span key={w} className="py-1 text-[11px] font-bold text-slate-400">{w}</span>
            ))}
          </div>

          {/* day grid with range shading */}
          <div className="grid grid-cols-7 gap-y-0.5 text-center">
            {cells.map((jd, i) => {
              if (jd == null) return <span key={`b-${i}`} />;
              const cellIso = jalaliToISO(view.jy, view.jm, jd);
              const isStart = startIso && cellIso === startIso;
              const isEnd = endIso && cellIso === endIso;
              const inRange = startIso && endIso && cellIso > startIso && cellIso < endIso;
              const isToday = today.jy === view.jy && today.jm === view.jm && today.jd === jd;
              return (
                <button
                  key={jd}
                  type="button"
                  onClick={(e) => pickDay(e, jd)}
                  aria-label={`${jd.toLocaleString('fa-IR')} ${JALALI_MONTHS[view.jm - 1]}`}
                  className={clsx(
                    'num relative mx-auto flex h-8 w-8 items-center justify-center rounded-lg text-xs transition-colors',
                    inRange && 'rounded-none bg-primary/10',
                    isStart && !isEnd && 'rounded-l-none bg-primary font-bold text-white',
                    isEnd && !isStart && 'rounded-r-none bg-primary font-bold text-white',
                    isStart && isEnd && 'bg-primary font-bold text-white',
                    !isStart && !isEnd && !inRange &&
                      'text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-white/10',
                    !isStart && !isEnd && isToday && 'ring-1 ring-inset ring-primary/70',
                  )}
                >
                  {faNum(jd)}
                </button>
              );
            })}
          </div>

          {/* footer */}
          <div className="mt-2 flex items-center justify-between border-t border-slate-100 pt-2 dark:border-white/5">
            <button
              type="button"
              onClick={(e) => {
                stop(e);
                const t = isoOf(today);
                onChange(t, t);
                setPhase('done');
                setOpen(false);
              }}
              className="rounded-lg px-2 py-1 text-[11px] font-bold text-secondary transition-colors hover:bg-secondary/10"
            >
              امروز
            </button>
            <button
              type="button"
              onClick={(e) => { stop(e); setOpen(false); }}
              className="rounded-lg bg-primary px-3 py-1 text-[11px] font-bold text-white transition-colors hover:opacity-90"
            >
              تأیید
            </button>
          </div>
        </div>
      )}
    </div>
  );
}
