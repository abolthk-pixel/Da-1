import { useEffect, useState, type ChangeEvent, type InputHTMLAttributes } from 'react';

const FA_DIGITS = '۰۱۲۳۴۵۶۷۸۹';

/** Convert Persian/Arabic digits to Latin: «۱۲۳» → "123". */
export function faToEn(s: string): string {
  return s.replace(/[۰-۹]/g, (d) => String(FA_DIGITS.indexOf(d)));
}

/** Convert Latin digits to Persian: "123" → «۱۲۳». */
export function enToFa(s: string): string {
  return s.replace(/[0-9]/g, (d) => FA_DIGITS[Number(d)]);
}

interface NumInputProps extends Omit<InputHTMLAttributes<HTMLInputElement>, 'type' | 'value' | 'onChange'> {
  /** Numeric value — number, string, or null. Rendered as Persian digits. */
  value?: number | string | null;
  /**
   * Standard input change event, but `e.target.value` is the Latin-digit
   * string — so existing `Number(e.target.value)` handlers keep working.
   */
  onChange?: (e: ChangeEvent<HTMLInputElement>) => void;
}

/**
 * Numeric input that always shows Persian digits, keeps the mobile numeric
 * keyboard (inputMode="decimal"), and reports Latin digits through onChange.
 * Controlled mode (value != null): the field snaps to the normalized value on
 * blur / external changes. Uncontrolled mode (value == null): works like a
 * plain input with defaultValue. While editing, the field shows exactly what
 * the user types, converted to Persian digits.
 */
export function NumInput({ value, onChange, onFocus, onBlur, defaultValue, ...rest }: NumInputProps) {
  const controlled = value != null;
  const [text, setText] = useState<string>(() => enToFa(String(value ?? defaultValue ?? '')));
  const [focused, setFocused] = useState(false);

  // Sync from parent state unless the user is actively editing.
  useEffect(() => {
    if (!focused && controlled) setText(enToFa(String(value)));
  }, [value, focused, controlled]);

  return (
    <input
      type="text"
      inputMode="decimal"
      {...rest}
      value={text}
      onFocus={(e) => { setFocused(true); onFocus?.(e); }}
      onBlur={(e) => { setFocused(false); if (controlled) setText(enToFa(String(value))); onBlur?.(e); }}
      onChange={(e) => {
        // Allow digits (both digit sets), minus, and a single decimal point.
        const cleaned = e.target.value.replace(/[^0-9۰-۹.\-]/g, '');
        setText(enToFa(cleaned));
        // Present the change with Latin digits so Number(e.target.value) works.
        onChange?.({ ...e, target: { ...e.target, value: faToEn(cleaned) } });
      }}
    />
  );
}
