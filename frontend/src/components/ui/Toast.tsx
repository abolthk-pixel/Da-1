import { createContext, useCallback, useContext, useRef, useState, type ReactNode } from 'react';
import { createPortal } from 'react-dom';

interface ToastItem { id: number; message: string; type: 'success' | 'error' | 'info'; }
interface ToastContextValue { show: (message: string, type?: ToastItem['type']) => void; }

const ToastContext = createContext<ToastContextValue | null>(null);

export function useToast() {
  const ctx = useContext(ToastContext);
  if (!ctx) throw new Error('useToast must be used within <ToastProvider>');
  return ctx;
}

/** role="status" + aria-live="polite" so screen readers announce toasts
 * without interrupting whatever the user is currently doing. */
export function ToastProvider({ children }: { children: ReactNode }) {
  const [items, setItems] = useState<ToastItem[]>([]);
  const idRef = useRef(0);

  const show = useCallback((message: string, type: ToastItem['type'] = 'success') => {
    const id = ++idRef.current;
    setItems((prev) => [...prev, { id, message, type }]);
    setTimeout(() => setItems((prev) => prev.filter((t) => t.id !== id)), 3000);
  }, []);

  return (
    <ToastContext.Provider value={{ show }}>
      {children}
      {createPortal(
        <div className="fixed bottom-6 left-6 z-[200] flex flex-col gap-2" role="status" aria-live="polite">
          {items.map((t) => (
            <div
              key={t.id}
              className={`min-w-[240px] rounded-xl px-4 py-3 text-sm font-bold shadow-lg backdrop-blur-md border animate-[fadeUp_.2s_ease] ${
                t.type === 'error'
                  ? 'bg-red-500/10 text-red-600 border-red-500/20'
                  : t.type === 'info'
                  ? 'bg-primary/10 text-primary border-primary/20'
                  : 'bg-emerald-500/10 text-emerald-600 border-emerald-500/20'
              }`}
            >
              {t.message}
            </div>
          ))}
        </div>,
        document.body
      )}
    </ToastContext.Provider>
  );
}
