import { useEffect, useRef, type ReactNode } from 'react';
import { Icon } from '@/components/icons/Icon';
import { createPortal } from 'react-dom';

interface ModalProps {
  open: boolean;
  onClose: () => void;
  title: string;
  children: ReactNode;
  size?: 'md' | 'lg';
  /** On small screens slide up from the bottom like a native sheet. */
  bottomSheetOnMobile?: boolean;
}

/**
 * Accessible modal: role="dialog" + aria-modal, Escape closes, focus moves
 * into the dialog on open and returns to the trigger element on close
 * (screen-reader and keyboard-only users otherwise lose their place).
 * Body scroll is locked while open so background content can't scroll
 * underneath on touch devices.
 */
export function Modal({ open, onClose, title, children, size = 'md', bottomSheetOnMobile = false }: ModalProps) {
  const dialogRef = useRef<HTMLDivElement>(null);
  const previouslyFocused = useRef<HTMLElement | null>(null);
  // Keep the latest onClose in a ref instead of the effect's dependency
  // array. onClose is almost always an inline arrow function re-created on
  // every parent render (e.g. `onClose={() => setModalOpen(false)}`), and
  // any state update inside the modal (typing in a field) re-renders the
  // parent too. If onClose were a dependency, the effect would tear down
  // and re-run on every keystroke — including its `dialogRef.current?.focus()`
  // call, which yanks focus away from whatever input the user is typing
  // into after a single character. This was the actual cause of the
  // "only one letter shows up" bug in every modal form in the app.
  const onCloseRef = useRef(onClose);
  useEffect(() => {
    onCloseRef.current = onClose;
  }, [onClose]);

  useEffect(() => {
    if (!open) return;
    previouslyFocused.current = document.activeElement as HTMLElement;
    dialogRef.current?.focus();
    document.body.style.overflow = 'hidden';

    const onKeyDown = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onCloseRef.current();
      if (e.key === 'Tab' && dialogRef.current) {
        const focusables = dialogRef.current.querySelectorAll<HTMLElement>(
          'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])'
        );
        if (!focusables.length) return;
        const first = focusables[0];
        const last = focusables[focusables.length - 1];
        if (e.shiftKey && document.activeElement === first) {
          e.preventDefault();
          last.focus();
        } else if (!e.shiftKey && document.activeElement === last) {
          e.preventDefault();
          first.focus();
        }
      }
    };
    document.addEventListener('keydown', onKeyDown);
    return () => {
      document.removeEventListener('keydown', onKeyDown);
      document.body.style.overflow = '';
      previouslyFocused.current?.focus();
    };
    // Deliberately only [open]: re-running this on every onClose identity
    // change is exactly the bug described above. onCloseRef.current always
    // has the latest callback regardless.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open]);

  if (!open) return null;

  return createPortal(
    <div
      className={`fixed inset-0 z-[100] flex justify-center bg-slate-900/50 backdrop-blur-sm ${bottomSheetOnMobile ? 'items-end sm:items-center p-0 sm:p-4' : 'items-center p-4'}`}
      onMouseDown={(e) => e.target === e.currentTarget && onClose()}
    >
      <div
        ref={dialogRef}
        role="dialog"
        aria-modal="true"
        aria-labelledby="modal-title"
        tabIndex={-1}
        className={`w-full ${size === 'lg' ? 'max-w-2xl' : 'max-w-lg'} overflow-y-auto shadow-2xl outline-none animate-[fadeUp_.2s_ease] ${bottomSheetOnMobile
          ? 'max-h-[92vh] rounded-t-3xl border-x border-t border-slate-200/70 bg-white/95 p-5 pb-7 dark:border-white/10 dark:bg-slate-900/95 sm:max-h-[88vh] sm:rounded-2xl sm:border sm:p-6 backdrop-blur-md'
          : 'max-h-[88vh] rounded-2xl border border-slate-200/70 bg-white/95 p-6 dark:border-white/10 dark:bg-slate-900/95 backdrop-blur-md'}`}
      >
        <div className="mb-5 flex items-center justify-between">
          <h3 id="modal-title" className="text-lg font-extrabold">{title}</h3>
          <button
            onClick={onClose}
            aria-label="بستن پنجره"
            className="flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200 dark:border-white/10 text-slate-500 hover:text-red-500 hover:border-red-400 hover:bg-red-50 dark:hover:bg-red-500/10 transition-all hover:scale-110"
          >
            <Icon name="x" size={16} />
          </button>
        </div>
        {children}
      </div>
    </div>,
    document.body
  );
}
