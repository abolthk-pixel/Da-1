import { Modal } from './Modal';
import { Button } from './Button';

interface ConfirmDialogProps {
  open: boolean;
  title: string;
  description: string;
  confirmLabel?: string;
  danger?: boolean;
  loading?: boolean;
  onConfirm: () => void;
  onCancel: () => void;
}

/** Centralized "are you sure?" dialog — every destructive action in the
 * app routes through this ONE component so behavior (Escape, focus,
 * loading state during the actual request) never has to be re-implemented
 * per-page and can't drift out of sync. */
export function ConfirmDialog({ open, title, description, confirmLabel = 'تأیید', danger, loading, onConfirm, onCancel }: ConfirmDialogProps) {
  return (
    <Modal open={open} onClose={onCancel} title={title}>
      <p className="text-sm leading-8 text-slate-500 dark:text-slate-400">{description}</p>
      <div className="mt-6 flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
        <Button variant="secondary" onClick={onCancel} disabled={loading}>انصراف</Button>
        <Button variant={danger ? 'danger' : 'primary'} onClick={onConfirm} loading={loading}>{confirmLabel}</Button>
      </div>
    </Modal>
  );
}
