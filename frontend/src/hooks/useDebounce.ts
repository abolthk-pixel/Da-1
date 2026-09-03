import { useEffect, useState } from 'react';

/** Delays updating the returned value until the input stops changing for
 * `delay` ms — used on every search box so we don't fire a network request
 * (or a full table re-render) on every single keystroke. */
export function useDebounce<T>(value: T, delay = 350): T {
  const [debounced, setDebounced] = useState(value);
  useEffect(() => {
    const timer = setTimeout(() => setDebounced(value), delay);
    return () => clearTimeout(timer);
  }, [value, delay]);
  return debounced;
}
