import { useEffect, useRef, useState } from 'react';
import { Icon } from '@/components/icons/Icon';
import { enToFa } from '@/components/ui/NumInput';

interface VoiceRecorderProps {
  onSend: (blob: Blob) => void;
  onCancel: () => void;
}

/**
 * Voice message recording («پیام صوتی») with MediaRecorder.
 * Handles microphone-permission denial with a clear Persian message.
 */
export function VoiceRecorder({ onSend, onCancel }: VoiceRecorderProps) {
  const [state, setState] = useState<'requesting' | 'recording' | 'error'>('requesting');
  const [seconds, setSeconds] = useState(0);
  const [error, setError] = useState('');
  const recorderRef = useRef<MediaRecorder | null>(null);
  const chunksRef = useRef<Blob[]>([]);
  const timerRef = useRef<ReturnType<typeof setInterval> | null>(null);

  useEffect(() => {
    let cancelled = false;
    (async () => {
      try {
        const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
        if (cancelled) { stream.getTracks().forEach((t) => t.stop()); return; }
        const rec = new MediaRecorder(stream);
        chunksRef.current = [];
        rec.ondataavailable = (e) => { if (e.data.size) chunksRef.current.push(e.data); };
        rec.onstop = () => stream.getTracks().forEach((t) => t.stop());
        rec.start();
        recorderRef.current = rec;
        setState('recording');
        timerRef.current = setInterval(() => setSeconds((s) => s + 1), 1000);
      } catch {
        if (!cancelled) {
          setState('error');
          setError('دسترسی به میکروفون ممکن نیست. لطفاً در تنظیمات مرورگر اجازه‌ی میکروفون را بدهید.');
        }
      }
    })();
    return () => {
      cancelled = true;
      if (timerRef.current) clearInterval(timerRef.current);
      recorderRef.current?.stream?.getTracks().forEach((t) => t.stop());
      if (recorderRef.current?.state !== 'inactive') recorderRef.current?.stop();
    };
  }, []);

  const finish = (send: boolean) => {
    if (timerRef.current) clearInterval(timerRef.current);
    const rec = recorderRef.current;
    if (!rec || rec.state === 'inactive') {
      // The stream can end on its own (e.g. no live audio device), which
      // auto-stops the recorder — then 'onstop' never fires again and a
      // plain stop() would hang the UI forever. Resolve immediately instead.
      if (send && chunksRef.current.length) {
        onSend(new Blob(chunksRef.current, { type: 'audio/webm' }));
      } else {
        onCancel();
      }
      return;
    }
    rec.onstop = () => {
      if (send && chunksRef.current.length) {
        const blob = new Blob(chunksRef.current, { type: 'audio/webm' });
        onSend(blob);
      } else {
        onCancel();
      }
    };
    rec.stop();
  };

  const mmss = `${Math.floor(seconds / 60).toLocaleString('fa-IR')}:${enToFa(String(seconds % 60).padStart(2, '0'))}`;

  return (
    <div className="flex items-center gap-3 rounded-2xl border border-slate-200/70 bg-white/95 px-4 py-2.5 shadow-e2 dark:border-white/10 dark:bg-slate-800">
      {state === 'error' ? (
        <>
          <span className="text-red-500"><Icon name="warning" size={18} /></span>
          <p className="flex-1 text-xs font-bold text-red-500">{error}</p>
          <button onClick={onCancel} className="rounded-lg px-3 py-1.5 text-xs font-bold text-slate-400 hover:text-slate-600">بستن</button>
        </>
      ) : state === 'requesting' ? (
        <>
          <span className="animate-pulse text-secondary"><Icon name="mic" size={18} /></span>
          <p className="flex-1 text-xs font-bold text-slate-500">درخواست دسترسی به میکروفون...</p>
          <button onClick={onCancel} className="rounded-lg px-3 py-1.5 text-xs font-bold text-slate-400 hover:text-slate-600">انصراف</button>
        </>
      ) : (
        <>
          <span className="relative flex h-2.5 w-2.5">
            <span className="absolute inline-flex h-full w-full animate-ping rounded-full bg-red-500 opacity-75" />
            <span className="relative inline-flex h-2.5 w-2.5 rounded-full bg-red-500" />
          </span>
          <span className="num text-sm font-black text-slate-700 dark:text-slate-200" dir="ltr">{mmss}</span>
          <span className="flex-1 text-xs text-slate-400">در حال ضبط...</span>
          <button onClick={() => finish(false)} aria-label="انصراف از ضبط" className="flex h-9 w-9 items-center justify-center rounded-full text-slate-400 hover:bg-slate-100 dark:hover:bg-white/10"><Icon name="x" size={16} /></button>
          <button onClick={() => finish(true)} aria-label="ارسال پیام صوتی" className="flex h-10 w-10 items-center justify-center rounded-full bg-emerald-500 text-white hover:bg-emerald-600"><Icon name="send" size={16} /></button>
        </>
      )}
    </div>
  );
}
