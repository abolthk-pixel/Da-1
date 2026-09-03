import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import clsx from 'clsx';
import { Icon } from '@/components/icons/Icon';
import { enToFa } from '@/components/ui/NumInput';

/**
 * Telegram-style voice message player. Replaces the native <audio controls>
 * with: a round play/pause button, a waveform whose played portion is
 * highlighted, click-to-seek on the waveform, and an mm:ss timer.
 *
 * The waveform is computed from the real audio when possible (decodeAudioData)
 * and falls back to a deterministic pseudo-waveform so the UI never breaks.
 * Only one voice message plays at a time across the whole app — starting a
 * new one pauses the previous, exactly like Telegram.
 */

/* ---------- single-global-player ---------- */
let globalPlaying: HTMLAudioElement | null = null;
function adoptAudio(el: HTMLAudioElement) {
  if (globalPlaying && globalPlaying !== el) {
    try { globalPlaying.pause(); } catch { /* noop */ }
  }
  globalPlaying = el;
}
function releaseAudio(el: HTMLAudioElement) {
  if (globalPlaying === el) globalPlaying = null;
}

/* ---------- waveform ---------- */
const BARS = 44;

function seededBars(seedStr: string): number[] {
  let seed = 0;
  for (let i = 0; i < seedStr.length; i++) seed = (seed * 31 + seedStr.charCodeAt(i)) >>> 0;
  const rand = () => { seed = (seed * 1664525 + 1013904223) >>> 0; return seed / 4294967296; };
  return Array.from({ length: BARS }, () => 0.18 + rand() * 0.82);
}

async function realBars(url: string): Promise<number[] | null> {
  try {
    const res = await fetch(url);
    if (!res.ok) return null;
    const buf = await res.arrayBuffer();
    const Ctx = window.AudioContext || (window as unknown as { webkitAudioContext: typeof AudioContext }).webkitAudioContext;
    const ctx = new Ctx();
    try {
      const decoded = await ctx.decodeAudioData(buf);
      const data = decoded.getChannelData(0);
      const block = Math.max(1, Math.floor(data.length / BARS));
      const out: number[] = [];
      for (let i = 0; i < BARS; i++) {
        let sum = 0;
        const start = i * block;
        const end = Math.min(data.length, start + block);
        for (let j = start; j < end; j++) sum += Math.abs(data[j]);
        out.push(sum / Math.max(1, end - start));
      }
      const max = Math.max(...out, 1e-9);
      return out.map((v) => Math.max(0.14, v / max));
    } finally {
      ctx.close().catch(() => {});
    }
  } catch {
    return null;
  }
}

function fmt(sec: number) {
  if (!Number.isFinite(sec) || sec < 0) return '۰:۰۰';
  const s = Math.floor(sec);
  const m = Math.floor(s / 60);
  return `${m.toLocaleString('fa-IR')}:${enToFa(String(s % 60).padStart(2, '0'))}`;
}

interface VoicePlayerProps {
  src: string;
  mine: boolean;
}

export function VoicePlayer({ src, mine }: VoicePlayerProps) {
  const audioRef = useRef<HTMLAudioElement | null>(null);
  const [playing, setPlaying] = useState(false);
  const [current, setCurrent] = useState(0);
  const [duration, setDuration] = useState(0);
  const [ready, setReady] = useState(false);
  const [bars, setBars] = useState<number[]>(() => seededBars(src));

  // Some encoders produce files whose duration metadata is missing or
  // non-finite (e.g. an empty webm from a denied microphone) — the player
  // must still render a sane timer instead of "Infinity:NaN".
  const knownDuration = Number.isFinite(duration) && duration > 0 ? duration : 0;

  useEffect(() => {
    let alive = true;
    realBars(src).then((real) => { if (alive && real) setBars(real); });
    return () => { alive = false; };
  }, [src]);

  const audio = useMemo(() => {
    const el = new Audio(src);
    el.preload = 'metadata';
    return el;
  }, [src]);

  useEffect(() => {
    audioRef.current = audio;
    const onMeta = () => { setDuration(Number.isFinite(audio.duration) && audio.duration > 0 ? audio.duration : 0); setReady(true); };
    const onTime = () => setCurrent(audio.currentTime);
    const onEnd = () => { setPlaying(false); releaseAudio(audio); setCurrent(0); };
    audio.addEventListener('loadedmetadata', onMeta);
    audio.addEventListener('durationchange', onMeta);
    audio.addEventListener('timeupdate', onTime);
    audio.addEventListener('ended', onEnd);
    return () => {
      audio.pause();
      releaseAudio(audio);
      audio.removeEventListener('loadedmetadata', onMeta);
      audio.removeEventListener('durationchange', onMeta);
      audio.removeEventListener('timeupdate', onTime);
      audio.removeEventListener('ended', onEnd);
    };
  }, [audio]);

  const toggle = useCallback(() => {
    if (!audio) return;
    if (playing) { audio.pause(); releaseAudio(audio); setPlaying(false); return; }
    adoptAudio(audio);
    audio.play().then(() => setPlaying(true)).catch(() => setPlaying(false));
  }, [audio, playing]);

  const seek = useCallback((e: React.MouseEvent<HTMLDivElement>) => {
    if (!audio || !duration) return;
    const rect = e.currentTarget.getBoundingClientRect();
    const ratio = Math.min(1, Math.max(0, (e.clientX - rect.left) / rect.width));
    audio.currentTime = ratio * duration;
    setCurrent(audio.currentTime);
  }, [audio, duration]);

  const progress = knownDuration ? current / knownDuration : 0;
  const playedCount = Math.round(progress * BARS);
  const totalLabel = ready ? (knownDuration ? fmt(knownDuration) : '…') : '…';

  return (
    <div className={clsx('mt-1 flex w-60 max-w-full items-center gap-2.5', mine ? 'flex-row' : 'flex-row')}>
      {/* play / pause */}
      <button
        onClick={toggle}
        aria-label={playing ? 'توقف' : 'پخش'}
        className={clsx(
          'flex h-10 w-10 shrink-0 items-center justify-center rounded-full transition-all active:scale-90',
          mine
            ? 'bg-secondary text-white shadow-md shadow-secondary/30 hover:bg-secondary-light'
            : 'bg-secondary text-white shadow-md shadow-secondary/20 hover:bg-secondary-light'
        )}
      >
        <Icon name={playing ? 'pause' : 'play'} size={16} className={clsx(playing && 'fill-current')} />
      </button>

      {/* waveform + seek */}
      <div className="min-w-0 flex-1 cursor-pointer select-none" onClick={seek} role="slider" aria-label="نوار پخش صدا" aria-valuenow={Math.round(progress * 100)}>
        <div className="flex h-9 items-center gap-[2px]" dir="ltr">
          {bars.map((h, i) => {
            const animating = playing && i < playedCount;
            return (
              <span
                key={i}
                className={clsx(
                  'w-[3px] rounded-full transition-colors duration-100',
                  i < playedCount
                    ? 'bg-secondary'
                    : mine ? 'bg-secondary/30 dark:bg-white/40' : 'bg-slate-300 dark:bg-white/25',
                  animating && 'wave-bar-active'
                )}
                style={{
                  height: `${Math.round(h * 34)}px`,
                  // delay travels via a CSS variable so React never diffs
                  // animation longhands inline (avoids shorthand warnings)
                  ['--wave-delay' as string]: `${(i % 8) * 60}ms`,
                }}
              />
            );
          })}
        </div>
        {/* progress line */}
        <div className="mt-1 h-[3px] w-full overflow-hidden rounded-full bg-slate-200/70 dark:bg-white/15" dir="ltr">
          <div className="relative h-full rounded-full bg-secondary transition-[width] duration-150" style={{ width: `${progress * 100}%` }}>
            <span className="absolute -right-1 -top-[2.5px] h-2 w-2 rounded-full bg-secondary shadow" />
          </div>
        </div>
      </div>

      {/* timer */}
      <span className={clsx('num shrink-0 text-[11px] font-bold', mine ? 'text-slate-400/90 dark:text-white/60' : 'text-slate-400')} dir="ltr">
        {ready ? fmt(current) : '0:00'} / {totalLabel}
      </span>
    </div>
  );
}
