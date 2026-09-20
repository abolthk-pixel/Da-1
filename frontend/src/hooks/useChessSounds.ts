import { useCallback, useRef, useState } from 'react';

/**
 * Subtle chess sound effects, synthesized with the Web Audio API — no audio
 * files, no network. Sounds are short, quiet and pleasant: a soft wooden tap
 * for moves, a deeper clack for captures, a light two-tone chime for check,
 * and gentle variants for castling, promotion, checkmate and game end.
 *
 * The mute preference persists in localStorage (`sms_chess_sound`).
 */

export type ChessSoundKind = 'move' | 'capture' | 'castle' | 'promote' | 'check' | 'checkmate' | 'end';

const STORAGE_KEY = 'sms_chess_sound';

function readMuted(): boolean {
  try {
    return localStorage.getItem(STORAGE_KEY) === '0';
  } catch {
    return false;
  }
}

let ctx: AudioContext | null = null;

function audio(): AudioContext | null {
  if (typeof window === 'undefined') return null;
  const AC = window.AudioContext ?? (window as unknown as { webkitAudioContext?: typeof AudioContext }).webkitAudioContext;
  if (!AC) return null;
  if (!ctx) ctx = new AC();
  if (ctx.state === 'suspended') void ctx.resume();
  return ctx;
}

/** short percussive tone with a fast attack and natural pitch drop */
function tap(c: AudioContext, at: number, freq: number, dur: number, gain: number, type: OscillatorType = 'sine') {
  const t0 = c.currentTime + at;
  const osc = c.createOscillator();
  const g = c.createGain();
  osc.type = type;
  osc.frequency.setValueAtTime(freq, t0);
  osc.frequency.exponentialRampToValueAtTime(Math.max(40, freq * 0.5), t0 + dur);
  g.gain.setValueAtTime(0.0001, t0);
  g.gain.exponentialRampToValueAtTime(gain, t0 + 0.008);
  g.gain.exponentialRampToValueAtTime(0.0001, t0 + dur);
  osc.connect(g);
  g.connect(c.destination);
  osc.start(t0);
  osc.stop(t0 + dur + 0.03);
}

/** short filtered noise burst — the "wooden contact" of a piece */
function clack(c: AudioContext, at: number, gain: number) {
  const t0 = c.currentTime + at;
  const len = 0.05;
  const size = Math.max(1, Math.floor(c.sampleRate * len));
  const buf = c.createBuffer(1, size, c.sampleRate);
  const data = buf.getChannelData(0);
  for (let i = 0; i < size; i++) data[i] = (Math.random() * 2 - 1) * Math.pow(1 - i / size, 1.8);
  const src = c.createBufferSource();
  src.buffer = buf;
  const filter = c.createBiquadFilter();
  filter.type = 'bandpass';
  filter.frequency.value = 2400;
  filter.Q.value = 0.7;
  const g = c.createGain();
  g.gain.value = gain;
  src.connect(filter);
  filter.connect(g);
  g.connect(c.destination);
  src.start(t0);
}

function playKind(kind: ChessSoundKind) {
  const c = audio();
  if (!c) return;
  switch (kind) {
    case 'move':
      clack(c, 0, 0.16);
      tap(c, 0.002, 175, 0.1, 0.15);
      break;
    case 'capture':
      tap(c, 0, 135, 0.11, 0.2);
      clack(c, 0.005, 0.18);
      tap(c, 0.06, 110, 0.09, 0.12);
      break;
    case 'castle':
      clack(c, 0, 0.16);
      tap(c, 0.002, 175, 0.1, 0.15);
      clack(c, 0.11, 0.16);
      tap(c, 0.112, 185, 0.1, 0.15);
      break;
    case 'promote':
      tap(c, 0, 392, 0.09, 0.09, 'triangle');
      tap(c, 0.1, 523, 0.12, 0.1, 'triangle');
      break;
    case 'check':
      tap(c, 0, 660, 0.08, 0.08, 'triangle');
      tap(c, 0.12, 880, 0.1, 0.08, 'triangle');
      break;
    case 'checkmate':
      tap(c, 0, 523, 0.09, 0.09, 'triangle');
      tap(c, 0.11, 659, 0.09, 0.09, 'triangle');
      tap(c, 0.22, 784, 0.16, 0.1, 'triangle');
      break;
    case 'end':
      tap(c, 0, 330, 0.16, 0.1, 'triangle');
      tap(c, 0.16, 262, 0.22, 0.1, 'triangle');
      break;
  }
}

/**
 * @returns {muted, toggle, play, playMove}
 *  - play(kind)  — play one sound kind directly
 *  - playMove(m) — pick the right sound from a persisted move (capture/check/…)
 */
export function useChessSounds() {
  const [muted, setMuted] = useState(readMuted);
  const mutedRef = useRef(muted);
  mutedRef.current = muted;

  const play = useCallback((kind: ChessSoundKind) => {
    if (mutedRef.current) return;
    playKind(kind);
  }, []);

  const playMove = useCallback(
    (m: { san?: string | null; captured?: string | null; promotion?: string | null; check?: boolean; checkmate?: boolean }) => {
      if (mutedRef.current) return;
      const capture = !!m.captured;
      const castle = !capture && !!m.san?.startsWith('O-O');
      const promo = !capture && !!m.promotion;
      if (capture) play('capture');
      else if (castle) play('castle');
      else if (promo) play('promote');
      else play('move');
      // a capture+check should feel like both: chime right after the clack
      if (m.checkmate) window.setTimeout(() => play('checkmate'), capture ? 200 : 100);
      else if (m.check) window.setTimeout(() => play('check'), capture ? 180 : 100);
    },
    [play]
  );

  const toggle = useCallback(() => {
    setMuted((m) => {
      const next = !m;
      try {
        localStorage.setItem(STORAGE_KEY, next ? '0' : '1');
      } catch {
        /* storage unavailable — keep in-memory state */
      }
      return next;
    });
  }, []);

  return { muted, toggle, play, playMove };
}