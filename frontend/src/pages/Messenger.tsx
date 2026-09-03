import { useCallback, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import clsx from 'clsx';
import { messengerApi, type MessengerConversation, type MessengerMessage, type PresenceEntry, type SearchResult } from '@/api/messenger';
import { getSocket } from '@/api/socket';
import { Button } from '@/components/ui/Button';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { EmptyState } from '@/components/ui/EmptyState';
import { Skeleton } from '@/components/ui/Skeleton';
import { useToast } from '@/components/ui/Toast';
import { Icon } from '@/components/icons/Icon';
import { useAppSelector } from '@/store/hooks';
import { useDebounce } from '@/hooks/useDebounce';
import { Sidebar } from '@/components/messenger/Sidebar';
import { DetailsPanel } from '@/components/messenger/DetailsPanel';
import { Composer, type PendingFile } from '@/components/messenger/Composer';
import { MessageBubble, DeletedBubble } from '@/components/messenger/MessageBubble';
import { MediaViewer } from '@/components/messenger/MediaViewer';
import { NewChatModal, ForwardModal, ScheduleModal, PollModal, ReportModal, ReadByModal } from '@/components/messenger/Modals';
import {
  conversationSubtitle, conversationTitle, formatDateLabel, fullName,
  isAdminOf, isSameDay, lastSeenText, nextTempId,
} from '@/components/messenger/utils';

function errMsg(e: unknown): string {
  const m = (e as { response?: { data?: { message?: string } } })?.response?.data?.message;
  return m || 'خطا در انجام عملیات';
}

let audioCtx: AudioContext | null = null;
function playMessageSound() {
  try {
    if (!audioCtx) audioCtx = new (window.AudioContext || (window as unknown as { webkitAudioContext: typeof AudioContext }).webkitAudioContext)();
    if (audioCtx.state === 'suspended') audioCtx.resume();
    const osc = audioCtx.createOscillator();
    const gain = audioCtx.createGain();
    osc.frequency.value = 880;
    gain.gain.setValueAtTime(0.05, audioCtx.currentTime);
    gain.gain.exponentialRampToValueAtTime(0.001, audioCtx.currentTime + 0.18);
    osc.connect(gain).connect(audioCtx.destination);
    osc.start();
    osc.stop(audioCtx.currentTime + 0.2);
  } catch {
    /* autoplay restrictions or missing audio — silent */
  }
}

export default function Messenger() {
  const myId = useAppSelector((s) => s.auth.user?.id) ?? 0;
  const myRole = useAppSelector((s) => s.auth.user?.role) ?? '';
  const toast = useToast();
  // Stable ref so the socket effect doesn't re-subscribe on every toast.
  const toastRef = useRef(toast);
  toastRef.current = toast;
  const qc = useQueryClient();

  /* ---------------- UI state ---------------- */
  const [activeId, setActiveId] = useState<number | null>(null);
  const activeIdRef = useRef<number | null>(null);
  activeIdRef.current = activeId;
  const [mobileThread, setMobileThread] = useState(false);
  const [detailsOpen, setDetailsOpen] = useState(false);
  const [composeOpen, setComposeOpen] = useState(false);
  const [forwardOpen, setForwardOpen] = useState(false);
  const [scheduleOpen, setScheduleOpen] = useState(false);
  const [pollOpen, setPollOpen] = useState(false);
  const [reportMsg, setReportMsg] = useState<MessengerMessage | null>(null);
  const [readByMsg, setReadByMsg] = useState<MessengerMessage | null>(null);
  const [selectedIds, setSelectedIds] = useState<Set<number>>(new Set());
  const [pendingFiles, setPendingFiles] = useState<PendingFile[]>([]);
  const [replyTo, setReplyTo] = useState<MessengerMessage | null>(null);
  const [editing, setEditing] = useState<MessengerMessage | null>(null);
  const [draft, setDraft] = useState('');
  const [silent, setSilent] = useState(false);
  const [confirmDeleteMsg, setConfirmDeleteMsg] = useState<{ message: MessengerMessage; scope: 'me' | 'everyone' } | null>(null);
  const [confirmLeave, setConfirmLeave] = useState(false);
  const [confirmDeleteConv, setConfirmDeleteConv] = useState(false);
  const [mediaViewer, setMediaViewer] = useState<{ items: { id: number; url: string; name: string; sizeBytes?: number; mimeType?: string; type?: string }[]; index: number } | null>(null);
  const [newMsgPill, setNewMsgPill] = useState(0);
  const [chatSearch, setChatSearch] = useState<{ q: string; results: number[]; index: number } | null>(null);

  /* ---------------- realtime state ---------------- */
  const [connected, setConnected] = useState<'connecting' | 'connected' | 'reconnecting' | 'offline'>('connecting');
  const [presence, setPresence] = useState<Record<string, PresenceEntry>>({});
  const [typingMap, setTypingMap] = useState<Record<number, Record<number, number>>>({}); // convId -> userId -> timestamp

  /* ---------------- search ---------------- */
  const [q, setQ] = useState('');
  const debouncedQ = useDebounce(q, 300);
  const [searchResults, setSearchResults] = useState<SearchResult | null>(null);
  const [searching, setSearching] = useState(false);

  /* ---------------- queries ---------------- */
  const conversationsQuery = useQuery({ queryKey: ['conversations'], queryFn: messengerApi.conversations, refetchInterval: 30000 });
  const draftsQuery = useQuery({ queryKey: ['messengerDrafts'], queryFn: messengerApi.drafts });
  const schoolGroupsQuery = useQuery({ queryKey: ['schoolGroups'], queryFn: messengerApi.schoolGroups, enabled: composeOpen });
  const presenceQuery = useQuery({ queryKey: ['messengerPresence'], queryFn: messengerApi.presence, staleTime: 15000 });
  const messagesQuery = useQuery({
    queryKey: ['conversationMessages', activeId],
    queryFn: () => messengerApi.messages(activeId!, { limit: 50 }),
    enabled: !!activeId,
  });
  const sharedQuery = useQuery({
    queryKey: ['conversationShared', activeId],
    queryFn: () => messengerApi.shared(activeId!),
    enabled: !!activeId && detailsOpen,
  });

  const conversations = conversationsQuery.data?.data ?? [];
  const active = conversations.find((c) => c.id === activeId) ?? null;
  const messages = messagesQuery.data?.data ?? [];
  const draftsMap = useMemo(() => Object.fromEntries((draftsQuery.data?.data ?? []).map((d) => [d.conversationId, d.content])), [draftsQuery.data]);
  const [hasMore, setHasMore] = useState(true);
  const [loadingOlder, setLoadingOlder] = useState(false);

  /* ---------------- derived ---------------- */
  const myTypingNames = useMemo(() => {
    if (!activeId) return '';
    const map = typingMap[activeId] || {};
    const ids = Object.entries(map).filter(([, t]) => Date.now() - t < 6000).map(([id]) => Number(id)).filter((id) => id !== myId);
    if (!ids.length) return '';
    const names = ids.map((id) => fullName(active?.participants.find((p) => p.id === id) || null)).filter(Boolean);
    if (!names.length) return 'در حال نوشتن...';
    return names.length === 1 ? `${names[0]} در حال نوشتن...` : `${names.slice(0, 2).join(' و ')} در حال نوشتن...`;
  }, [typingMap, activeId, myId, active]);

  const isChannelActive = active?.type === 'channel';
  const canSendInActive = !!active && (active.type !== 'channel' || isAdminOf(active.myRole));
  const canAdminActive = !!active && (isAdminOf(active.myRole) || active.createdBy === myId);

  const unreadIndex = useMemo(() => {
    if (!active?.myState?.lastReadAt) return -1;
    return messages.findIndex((m) => new Date(m.createdAt) > new Date(active.myState!.lastReadAt!) && m.senderId !== myId);
  }, [messages, active, myId]);

  /* ---------------- global search ---------------- */
  useEffect(() => {
    if (debouncedQ.trim().length < 2) { setSearchResults(null); return; }
    let alive = true;
    setSearching(true);
    messengerApi.globalSearch(debouncedQ.trim())
      .then((r) => { if (alive) setSearchResults(r.data); })
      .catch(() => {})
      .finally(() => { if (alive) setSearching(false); });
    return () => { alive = false; };
  }, [debouncedQ]);

  /* ---------------- socket wiring ---------------- */
  useEffect(() => {
    if (!myId) return;
    const socket = getSocket();
    if (!socket) { setConnected('connecting'); return; }

    const mark = () => setConnected(socket.connected ? 'connected' : 'connecting');
    socket.on('connect', () => {
      setConnected('connected');
      // sync missed state after reconnect — refetch without a refresh
      qc.invalidateQueries({ queryKey: ['conversations'] });
      qc.invalidateQueries({ queryKey: ['messengerPresence'] });
      const aid = activeIdRef.current;
      if (aid) qc.invalidateQueries({ queryKey: ['conversationMessages', aid] });
      messengerApi.presence().then((r) => setPresence(r.data)).catch(() => {});
    });
    // socket.io auto-reconnects, so a disconnect always means "reconnecting"
    // (unless the socket was intentionally closed, e.g. logout).
    socket.on('disconnect', () => setConnected('reconnecting'));
    mark();

    const onNew = (msg: MessengerMessage) => {
      const convId = msg.conversationId;
      const isActive = String(convId) === String(activeIdRef.current);
      qc.setQueryData(['conversationMessages', convId], (old: unknown) => {
        const data = (old as { data?: MessengerMessage[] } | undefined)?.data ?? [];
        if (data.some((m) => m.id === msg.id)) return old;
        return { ...(old as object), data: [...data, msg] };
      });
      qc.invalidateQueries({ queryKey: ['conversations'] });

      // sound + pill
      if (isActive) {
        const conv = conversationsRef.current.find((c) => c.id === convId);
        if (!conv?.myState?.isMuted && !msg.silent && msg.senderId !== myId) playMessageSound();
        const listEl = listRef.current;
        if (listEl && listEl.scrollHeight - listEl.scrollTop - listEl.clientHeight < 160) {
          scrollToBottom(listEl);
        } else if (msg.senderId !== myId) {
          setNewMsgPill((n) => n + 1);
        }
      }
    };

    const onUpdated = (msg: MessengerMessage) => {
      const convId = msg.conversationId;
      qc.setQueryData(['conversationMessages', convId], (old: unknown) => {
        const data = (old as { data?: MessengerMessage[] } | undefined)?.data ?? [];
        return { ...(old as object), data: data.map((m) => (m.id === msg.id ? msg : m)) };
      });
      qc.invalidateQueries({ queryKey: ['conversations'] });
    };

    const onDeleted = (e: { id: number; conversationId: number; scope: string }) => {
      const convId = e.conversationId;
      qc.setQueryData(['conversationMessages', convId], (old: unknown) => {
        const data = (old as { data?: MessengerMessage[] } | undefined)?.data ?? [];
        return {
          ...(old as object),
          data: data.map((m) => (m.id === e.id ? { ...m, deletedAt: new Date().toISOString(), content: '', status: undefined } : m)),
        };
      });
      qc.invalidateQueries({ queryKey: ['conversations'] });
    };

    const onReacted = (e: { messageId: number; conversationId: number; userId: number; emoji: string }) => {
      qc.setQueryData(['conversationMessages', e.conversationId], (old: unknown) => {
        const data = (old as { data?: MessengerMessage[] } | undefined)?.data ?? [];
        return {
          ...(old as object),
          data: data.map((m) => {
            if (m.id !== e.messageId) return m;
            const counts = { ...(m.reactionCounts || {}) };
            const prev = counts[e.emoji] || [];
            if (!prev.includes(e.userId)) counts[e.emoji] = [...prev, e.userId];
            for (const [em, ids] of Object.entries(counts)) if (em !== e.emoji) counts[em] = ids.filter((id) => id !== e.userId);
            return { ...m, reactionCounts: counts };
          }),
        };
      });
    };

    const onUnreacted = (e: { messageId: number; conversationId: number; userId: number }) => {
      qc.setQueryData(['conversationMessages', e.conversationId], (old: unknown) => {
        const data = (old as { data?: MessengerMessage[] } | undefined)?.data ?? [];
        return {
          ...(old as object),
          data: data.map((m) => {
            if (m.id !== e.messageId) return m;
            const counts = { ...(m.reactionCounts || {}) };
            for (const [em, ids] of Object.entries(counts)) counts[em] = (ids as number[]).filter((id) => id !== e.userId);
            return { ...m, reactionCounts: counts };
          }),
        };
      });
    };

    const onTyping = (e: { conversationId: number; userId: number; isTyping: boolean }) => {
      setTypingMap((prev) => {
        const conv = { ...(prev[e.conversationId] || {}) };
        if (e.isTyping) conv[e.userId] = Date.now();
        else delete conv[e.userId];
        return { ...prev, [e.conversationId]: conv };
      });
    };

    const onPresence = (e: { userId: number; online: boolean; lastSeen?: string | null }) => {
      setPresence((prev) => ({ ...prev, [e.userId]: { online: e.online, lastSeen: e.lastSeen ?? prev[e.userId]?.lastSeen ?? null } }));
    };

    const onState = (e: { conversationId: number; state: Partial<NonNullable<MessengerConversation['myState']>> }) => {
      qc.setQueryData(['conversations'], (old: unknown) => {
        const list = (old as { data?: MessengerConversation[] } | undefined)?.data ?? [];
        return { ...(old as object), data: list.map((c) => (c.id === e.conversationId ? { ...c, myState: { ...(c.myState || {}), ...e.state } } : c)) };
      });
    };

    const onRemoved = (e: { conversationId: number }) => {
      qc.setQueryData(['conversations'], (old: unknown) => {
        const list = (old as { data?: MessengerConversation[] } | undefined)?.data ?? [];
        return { ...(old as object), data: list.filter((c) => c.id !== e.conversationId) };
      });
      if (String(e.conversationId) === String(activeIdRef.current)) { setActiveId(null); setMobileThread(false); }
      toast.show('از گفتگو خارج شدید', 'info');
    };

    const onDeletedConv = (e: { conversationId: number }) => {
      qc.setQueryData(['conversations'], (old: unknown) => {
        const list = (old as { data?: MessengerConversation[] } | undefined)?.data ?? [];
        return { ...(old as object), data: list.filter((c) => c.id !== e.conversationId) };
      });
      if (String(e.conversationId) === String(activeIdRef.current)) { setActiveId(null); setMobileThread(false); }
    };

    const onPoll = () => {
      const aid = activeIdRef.current;
      if (aid) qc.invalidateQueries({ queryKey: ['conversationMessages', aid] });
    };

    const onScheduledSent = (e: { scheduledId: number; messageId: number }) => {
      toast.show('پیام زمان‌بندی‌شده ارسال شد');
      void e;
    };

    // Read receipts: someone in this conversation read up to lastReadAt —
    // bump the read counter on my own messages so the check marks go blue
    // in realtime (single ✓ → double ✓✓), exactly like Telegram.
    const onRead = (e: { conversationId: number; userId: number; lastReadAt: string }) => {
      qc.setQueryData(['conversationMessages', e.conversationId], (old: unknown) => {
        const data = (old as { data?: MessengerMessage[] } | undefined)?.data ?? [];
        const at = new Date(e.lastReadAt).getTime();
        if (!Number.isFinite(at)) return old;
        let changed = false;
        const next = data.map((m) => {
          if (m.senderId !== myId || !m.createdAt || new Date(m.createdAt).getTime() > at) return m;
          const rc = m.recipientCount ?? 1;
          if (rc === 0) return m; // self/saved chats are always "read"
          const bumped = Math.min(rc, (m.readCount ?? 0) + 1);
          if (bumped === (m.readCount ?? 0)) return m;
          changed = true;
          return { ...m, readCount: bumped };
        });
        return changed ? { ...(old as object), data: next } : old;
      });
    };

    socket.on('message:new', onNew);
    socket.on('message:read', onRead);
    socket.on('message:updated', onUpdated);
    socket.on('message:deleted', onDeleted);
    socket.on('message:reacted', onReacted);
    socket.on('message:unreacted', onUnreacted);
    socket.on('typing', onTyping);
    socket.on('presence:update', onPresence);
    socket.on('conversation:state', onState);
    socket.on('conversation:updated', () => qc.invalidateQueries({ queryKey: ['conversations'] }));
    socket.on('conversation:membersChanged', () => { qc.invalidateQueries({ queryKey: ['conversations'] }); qc.invalidateQueries({ queryKey: ['conversationShared'] }); });
    socket.on('conversation:removed', onRemoved);
    socket.on('conversation:deleted', onDeletedConv);
    socket.on('poll:updated', onPoll);
    socket.on('scheduled:sent', onScheduledSent);

    return () => {
      socket.off('message:new', onNew);
      socket.off('message:read', onRead);
      socket.off('message:updated', onUpdated);
      socket.off('message:deleted', onDeleted);
      socket.off('message:reacted', onReacted);
      socket.off('message:unreacted', onUnreacted);
      socket.off('typing', onTyping);
      socket.off('presence:update', onPresence);
      socket.off('conversation:state', onState);
      socket.off('conversation:updated');
      socket.off('conversation:membersChanged');
      socket.off('conversation:removed', onRemoved);
      socket.off('conversation:deleted', onDeletedConv);
      socket.off('poll:updated', onPoll);
      socket.off('scheduled:sent', onScheduledSent);
    };
  }, [myId, qc]);

  // join/leave the active conversation's room so realtime events for
  // conversations created after connect still arrive (server verifies
  // membership before joining).
  useEffect(() => {
    const socket = getSocket();
    if (!socket || !activeId || !myId) return;
    socket.emit('conversation:join', { conversationId: activeId });
    return () => { socket.emit('conversation:leave', { conversationId: activeId }); };
  }, [activeId, myId]);

  // presence initial
  useEffect(() => {
    if (presenceQuery.data?.data) setPresence((prev) => ({ ...prev, ...presenceQuery.data!.data }));
  }, [presenceQuery.data]);

  // conversations ref for socket handlers
  const conversationsRef = useRef<MessengerConversation[]>([]);
  conversationsRef.current = conversations;

  /* ---------------- list refs & scrolling ---------------- */
  const listRef = useRef<HTMLDivElement>(null);
  const endRef = useRef<HTMLDivElement>(null);

  const scrollToBottom = useCallback((el: HTMLElement) => {
    el.scrollTo({ top: el.scrollHeight });
  }, []);

  useEffect(() => {
    if (endRef.current) endRef.current.scrollIntoView({ behavior: 'auto' });
    setNewMsgPill(0);
  }, [activeId, messages.length]);

  /* ---------------- mark read ---------------- */
  useEffect(() => {
    if (!activeId) return;
    const t = setTimeout(() => {
      messengerApi.markRead(activeId).catch(() => {});
      qc.invalidateQueries({ queryKey: ['conversations'] });
    }, 600);
    return () => clearTimeout(t);
  }, [activeId, messages.length, qc]);

  /* ---------------- older pagination ---------------- */
  const loadOlder = useCallback(async () => {
    if (!activeId || loadingOlder || !hasMore) return;
    setLoadingOlder(true);
    try {
      const firstId = messages[0]?.id;
      if (!firstId) return;
      const older = await messengerApi.messages(activeId, { before: firstId, limit: 50 });
      if (!older.data.length) { setHasMore(false); return; }
      setHasMore(older.data.length === 50);
      const listEl = listRef.current;
      const prevHeight = listEl?.scrollHeight ?? 0;
      qc.setQueryData(['conversationMessages', activeId], (old: unknown) => {
        const current = (old as { data?: MessengerMessage[] } | undefined)?.data ?? [];
        const merged = [...older.data, ...current];
        const seen = new Set<number>();
        return { ...(old as object), data: merged.filter((m) => (seen.has(m.id) ? false : (seen.add(m.id), true))) };
      });
      requestAnimationFrame(() => {
        if (listEl) listEl.scrollTop = listEl.scrollHeight - prevHeight;
      });
    } finally {
      setLoadingOlder(false);
    }
  }, [activeId, loadingOlder, hasMore, messages, qc]);

  const jumpToMessage = useCallback((id: number) => {
    if (!activeId) return;
    const el = document.getElementById(`msg-${id}`);
    if (el) { el.scrollIntoView({ behavior: 'smooth', block: 'center' }); el.classList.add('animate-[fadeUp_.4s_ease]'); }
    else {
      // message not loaded — load a window around it via after-cursor trick:
      // fetch messages after (id - 25) to get a page containing it.
      messengerApi.messages(activeId, { after: Math.max(0, id - 50), limit: 100 }).then((r) => {
        qc.setQueryData(['conversationMessages', activeId], (old: unknown) => {
          const current = (old as { data?: MessengerMessage[] } | undefined)?.data ?? [];
          const merged = [...r.data, ...current];
          const seen = new Set<number>();
          return { ...(old as object), data: merged.filter((m) => (seen.has(m.id) ? false : (seen.add(m.id), true))) };
        });
        setTimeout(() => {
          const el2 = document.getElementById(`msg-${id}`);
          if (el2) el2.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }, 150);
      }).catch(() => {});
    }
  }, [activeId, qc]);

  /* ---------------- drafts ---------------- */
  const draftTimer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const onDraftChange = useCallback((v: string) => {
    setDraft(v);
    if (draftTimer.current) clearTimeout(draftTimer.current);
    draftTimer.current = setTimeout(() => {
      if (activeIdRef.current) {
        if (v.trim()) messengerApi.saveDraft(activeIdRef.current, v).catch(() => {});
        else messengerApi.deleteDraft(activeIdRef.current).catch(() => {});
        qc.invalidateQueries({ queryKey: ['messengerDrafts'] });
      }
    }, 700);
  }, [qc]);

  // restore draft when opening a conversation
  useEffect(() => {
    setDraft(draftsMap[activeId ?? -1] ?? '');
    setPendingFiles([]);
    setReplyTo(null);
    setEditing(null);
    setNewMsgPill(0);
    setChatSearch(null);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [activeId]);

  /* ---------------- typing emit ---------------- */
  const emitTyping = useCallback((isTyping: boolean) => {
    const aid = activeIdRef.current;
    if (!aid) return;
    const socket = getSocket();
    if (socket?.connected) socket.emit('typing', { conversationId: aid, isTyping });
    else messengerApi.typing(aid, isTyping).catch(() => {});
  }, []);

  /* ---------------- optimistic send ---------------- */
  const tempMessages = useRef(new Map<number, MessengerMessage>());

  const appendTemp = useCallback((msg: MessengerMessage) => {
    const convId = msg.conversationId;
    qc.setQueryData(['conversationMessages', convId], (old: unknown) => {
      const data = (old as { data?: MessengerMessage[] } | undefined)?.data ?? [];
      return { ...(old as object), data: [...data, msg] };
    });
    tempMessages.current.set(msg.tempId!, msg);
  }, [qc]);

  const patchTemp = useCallback((tempId: number, patch: Partial<MessengerMessage>) => {
    const temp = tempMessages.current.get(tempId);
    if (!temp) return;
    qc.setQueryData(['conversationMessages', temp.conversationId], (old: unknown) => {
      const data = (old as { data?: MessengerMessage[] } | undefined)?.data ?? [];
      // The socket 'message:new' event can beat the HTTP response and append
      // the real message while the optimistic temp is still in the list — that
      // would leave two entries with the same id. Drop any copy that already
      // carries the real id before patching the temp in place.
      const next = data.filter((m) => m.tempId === tempId || !(patch.id && m.id === patch.id));
      return { ...(old as object), data: next.map((m) => (m.tempId === tempId ? { ...m, ...patch } : m)) };
    });
    if (patch.status === 'sent' || patch.id) tempMessages.current.delete(tempId);
  }, [qc]);

  const sendMutation = useMutation({
    mutationFn: (payload: { content?: string; replyToId?: number | null; files?: File[]; clientKey?: string; silent?: boolean; kind?: 'sticker' }) =>
      messengerApi.send(activeId!, payload),
  });

  const handleSend = useCallback(() => {
    if (!activeId || (!draft.trim() && !pendingFiles.length)) return;
    const clientKey = `c-${myId}-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;
    const tempId = nextTempId();
    const attachments = pendingFiles.map((f) => ({
      name: f.name,
      url: f.preview || '',
      sizeBytes: f.sizeBytes,
      mimeType: f.type,
      type: (f.type.startsWith('image/') ? 'image' : f.type.startsWith('video/') ? 'video' : 'document') as 'image' | 'video' | 'document',
    }));
    const hasImages = pendingFiles.some((f) => f.type.startsWith('image/'));
    const hasVideos = pendingFiles.some((f) => f.type.startsWith('video/'));
    const kind = pendingFiles.length === 1 && hasImages ? 'image' : pendingFiles.length === 1 && hasVideos ? 'video' : pendingFiles.length ? 'document' : 'text';

    const temp: MessengerMessage = {
      id: tempId,
      tempId,
      conversationId: activeId,
      senderId: myId,
      content: draft.trim(),
      attachments,
      kind,
      isEdited: false,
      silent,
      clientKey,
      createdAt: new Date().toISOString(),
      updatedAt: new Date().toISOString(),
      status: 'sending',
    };
    appendTemp(temp);

    const files = pendingFiles.map((f) => f.blob).filter((f): f is File => !!f);

    sendMutation.mutate(
      { content: draft.trim() || undefined, replyToId: replyTo?.id ?? null, files: files.length ? files : undefined, clientKey, silent },
      {
        onSuccess: (r) => {
          patchTemp(tempId, { ...r.data, status: 'sent' });
          setDraft('');
          setReplyTo(null);
          setPendingFiles([]);
          messengerApi.deleteDraft(activeId).catch(() => {});
          qc.invalidateQueries({ queryKey: ['conversations'] });
          if (activeIdRef.current) qc.invalidateQueries({ queryKey: ['conversationMessages', activeIdRef.current] });
        },
        onError: () => {
          patchTemp(tempId, { status: 'failed' });
          toast.show('ارسال پیام ناموفق بود', 'error');
        },
      },
    );
  }, [activeId, draft, pendingFiles, replyTo, silent, myId, appendTemp, patchTemp, sendMutation, toast, qc]);

  const retryMessage = useCallback((msg: MessengerMessage) => {
    if (!msg.clientKey) {
      // re-send from content if we still have it
      const key = `c-${myId}-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;
      msg = { ...msg, clientKey: key };
    }
    patchTemp(msg.tempId!, { status: 'sending' });
    const files: File[] = [];
    sendMutation.mutate(
      { content: msg.content || undefined, replyToId: msg.replyToId ?? null, files: files.length ? files : undefined, clientKey: msg.clientKey ?? undefined, silent: msg.silent },
      {
        onSuccess: (r) => { patchTemp(msg.tempId!, { ...r.data, status: 'sent' }); qc.invalidateQueries({ queryKey: ['conversations'] }); },
        onError: () => { patchTemp(msg.tempId!, { status: 'failed' }); },
      },
    );
  }, [myId, patchTemp, sendMutation, qc]);

  const handleSendVoice = useCallback((blob: Blob) => {
    const file = new File([blob], `voice-${Date.now()}.webm`, { type: 'audio/webm' });
    if (!activeId) return;
    const clientKey = `v-${myId}-${Date.now()}`;
    const tempId = nextTempId();
    const temp: MessengerMessage = {
      id: tempId, tempId, conversationId: activeId, senderId: myId, content: '',
      attachments: [{ name: file.name, url: '', sizeBytes: file.size, mimeType: 'audio/webm', type: 'document' }],
      kind: 'voice', isEdited: false, silent, createdAt: new Date().toISOString(), updatedAt: new Date().toISOString(), status: 'sending',
    };
    appendTemp(temp);
    sendMutation.mutate(
      { files: [file], clientKey, silent },
      {
        onSuccess: (r) => { patchTemp(tempId, { ...r.data, status: 'sent' }); qc.invalidateQueries({ queryKey: ['conversations'] }); },
        onError: () => { patchTemp(tempId, { status: 'failed' }); toast.show('ارسال پیام صوتی ناموفق بود', 'error'); },
      },
    );
  }, [activeId, myId, silent, appendTemp, patchTemp, sendMutation, toast, qc]);

  const handleSendSticker = useCallback((url: string) => {
    if (!activeId) return;
    const clientKey = `s-${myId}-${Date.now()}`;
    const tempId = nextTempId();
    const temp: MessengerMessage = {
      id: tempId, tempId, conversationId: activeId, senderId: myId, content: '',
      attachments: [{ name: 'sticker.webp', url, sizeBytes: 0, mimeType: 'image/webp', type: 'image' }],
      kind: 'sticker', isEdited: false, silent, createdAt: new Date().toISOString(), updatedAt: new Date().toISOString(), status: 'sending',
    };
    appendTemp(temp);
    fetch(url)
      .then((r) => r.blob())
      .then((blob) => {
        const file = new File([blob], 'sticker.webp', { type: 'image/webp' });
        sendMutation.mutate(
          { files: [file], clientKey, silent, kind: 'sticker' },
          {
            onSuccess: (r) => { patchTemp(tempId, { ...r.data, status: 'sent' }); qc.invalidateQueries({ queryKey: ['conversations'] }); },
            onError: () => { patchTemp(tempId, { status: 'failed' }); toast.show('ارسال استیکر ناموفق بود', 'error'); },
          },
        );
      })
      .catch(() => { patchTemp(tempId, { status: 'failed' }); toast.show('ارسال استیکر ناموفق بود', 'error'); });
  }, [activeId, myId, silent, appendTemp, patchTemp, sendMutation, toast, qc]);

  const handleAttach = useCallback((files: File[]) => {
    const next: PendingFile[] = files.map((f) => ({
      name: f.name,
      sizeBytes: f.size,
      type: f.type,
      preview: f.type.startsWith('image/') ? URL.createObjectURL(f) : undefined,
      blob: f,
    }));
    setPendingFiles((prev) => [...prev, ...next].slice(0, 10));
  }, []);

  /* ---------------- mutations (actions) ---------------- */
  const runAction = useCallback((fn: () => Promise<unknown>, okMsg: string) => {
    fn().then((r: unknown) => {
      const msg = (r as { message?: string })?.message;
      toast.show(msg || okMsg);
      qc.invalidateQueries({ queryKey: ['conversations'] });
    }).catch((e) => toast.show(errMsg(e), 'error'));
  }, [qc, toast]);

  const act = {
    toggleMute: () => active && runAction(() => (active.myState?.isMuted ? messengerApi.unmute(active.id) : messengerApi.mute(active.id)), active.myState?.isMuted ? 'صدا فعال شد' : 'بی‌صدا شد'),
    toggleArchive: () => active && runAction(() => (active.myState?.isArchived ? messengerApi.unarchive(active.id) : messengerApi.archive(active.id)), ''),
    togglePin: () => active && runAction(() => (active.myState?.isPinned ? messengerApi.unpin(active.id) : messengerApi.pin(active.id)), ''),
    markUnread: () => active && runAction(() => messengerApi.markUnread(active.id), 'خوانده‌نشده ثبت شد'),
    block: () => active?.other && runAction(() => messengerApi.block(active.other!.id), 'کاربر مسدود شد'),
    leave: () => active && runAction(() => messengerApi.leave(active.id), 'از گفتگو خارج شدید'),
    deleteConversation: () => active && runAction(() => messengerApi.removeConversation(active.id), 'گفتگو حذف شد'),
    syncSchoolGroup: () => active && runAction(() => messengerApi.syncSchoolGroup(active.id), ''),
    promote: (userId: number) => active && runAction(() => messengerApi.setMemberRole(active.id, userId, 'admin'), 'به مدیر ارتقا یافت'),
    demote: (userId: number) => active && runAction(() => messengerApi.setMemberRole(active.id, userId, 'member'), 'از مدیریت حذف شد'),
    removeMember: (userId: number) => active && runAction(() => messengerApi.removeMember(active.id, userId), 'عضو حذف شد'),
  };

  const onReact = useCallback((msg: MessengerMessage, emoji: string) => {
    const mine = (msg.reactionCounts?.[emoji] || []).includes(myId);
    const fn = mine ? messengerApi.unreact(msg.id) : messengerApi.react(msg.id, emoji);
    fn.then(() => {
      // optimistic local update
      qc.setQueryData(['conversationMessages', msg.conversationId], (old: unknown) => {
        const data = (old as { data?: MessengerMessage[] } | undefined)?.data ?? [];
        return {
          ...(old as object),
          data: data.map((m) => {
            if (m.id !== msg.id) return m;
            const counts = { ...(m.reactionCounts || {}) };
            for (const [em, ids] of Object.entries(counts)) counts[em] = (ids as number[]).filter((id) => id !== myId);
            if (!mine) counts[emoji] = [...(counts[emoji] || []), myId];
            return { ...m, reactionCounts: counts };
          }),
        };
      });
    }).catch((e) => toast.show(errMsg(e), 'error'));
  }, [myId, qc, toast]);

  const onCopy = useCallback((msg: MessengerMessage) => {
    navigator.clipboard?.writeText(msg.content || '').then(() => toast.show('متن کپی شد')).catch(() => toast.show('کپی ممکن نیست', 'error'));
  }, [toast]);

  const onVote = useCallback((msg: MessengerMessage, optionId: number) => {
    if (!msg.poll) return;
    messengerApi.votePoll(msg.poll.id, optionId).then(() => {
      qc.invalidateQueries({ queryKey: ['conversationMessages', msg.conversationId] });
    }).catch((e) => toast.show(errMsg(e), 'error'));
  }, [qc, toast]);

  const onClosePoll = useCallback((msg: MessengerMessage) => {
    if (!msg.poll) return;
    messengerApi.closePoll(msg.poll.id).then(() => {
      qc.invalidateQueries({ queryKey: ['conversationMessages', msg.conversationId] });
      toast.show('نظرخواهی بسته شد');
    }).catch((e) => toast.show(errMsg(e), 'error'));
  }, [qc, toast]);

  const onForward = useCallback((msg?: MessengerMessage) => {
    if (msg) { setSelectedIds(new Set([msg.id])); }
    setForwardOpen(true);
  }, []);

  const forwardMutation = useMutation({
    mutationFn: (ids: number[]) => messengerApi.forward([...selectedIds], ids),
    onSuccess: (r) => {
      toast.show(r?.message || 'ارسال مجدد انجام شد');
      setForwardOpen(false);
      setSelectedIds(new Set());
      qc.invalidateQueries({ queryKey: ['conversations'] });
    },
    onError: (e) => toast.show(errMsg(e), 'error'),
  });

  const onSearchInConversation = useCallback((term: string) => {
    if (!activeId) return;
    messengerApi.searchMessages(activeId, { q: term }).then((r) => {
      if (!r.data.length) { toast.show('پیامی یافت نشد', 'info'); return; }
      jumpToMessage(r.data[0].id);
    }).catch(() => toast.show('خطا در جست‌وجو', 'error'));
  }, [activeId, jumpToMessage, toast]);

  /* ---- in-thread search bar (Telegram-style: prev/next + count) ---- */
  const runChatSearch = useCallback((term: string) => {
    if (!activeId || !term.trim()) return;
    messengerApi.searchMessages(activeId, { q: term.trim(), limit: 200 }).then((r) => {
      const ids = r.data.map((m) => m.id);
      setChatSearch((s) => ({ q: term.trim(), results: ids, index: ids.length ? 0 : -1 }));
      if (ids.length) jumpToMessage(ids[0]);
      else toast.show('پیامی یافت نشد', 'info');
    }).catch(() => toast.show('خطا در جست‌وجو', 'error'));
  }, [activeId, jumpToMessage, toast]);

  const stepChatSearch = useCallback((dir: 1 | -1) => {
    setChatSearch((s) => {
      if (!s || s.results.length === 0) return s;
      const next = (s.index + dir + s.results.length) % s.results.length;
      jumpToMessage(s.results[next]);
      return { ...s, index: next };
    });
  }, [jumpToMessage]);

  const onHashtag = useCallback((tag: string) => {
    if (!activeId) return;
    messengerApi.searchMessages(activeId, { q: `#${tag}` }).then((r) => {
      if (r.data.length) jumpToMessage(r.data[0].id);
    }).catch(() => {});
  }, [activeId, jumpToMessage]);

  const onDeleteMessage = useCallback((msg: MessengerMessage, scope: 'me' | 'everyone') => {
    if (scope === 'everyone') setConfirmDeleteMsg({ message: msg, scope });
    else messengerApi.remove(msg.id, 'me').then(() => {
      qc.setQueryData(['conversationMessages', msg.conversationId], (old: unknown) => {
        const data = (old as { data?: MessengerMessage[] } | undefined)?.data ?? [];
        return { ...(old as object), data: data.map((m) => (m.id === msg.id ? { ...m, deletedAt: new Date().toISOString() } : m)) };
      });
      qc.invalidateQueries({ queryKey: ['conversations'] });
      toast.show('پیام برای شما حذف شد');
    }).catch((e) => toast.show(errMsg(e), 'error'));
  }, [qc, toast]);

  const confirmDeleteMutation = useMutation({
    mutationFn: () => messengerApi.remove(confirmDeleteMsg!.message.id, confirmDeleteMsg!.scope),
    onSuccess: () => {
      toast.show('پیام برای همه حذف شد');
      setConfirmDeleteMsg(null);
      qc.invalidateQueries({ queryKey: ['conversations'] });
    },
    onError: (e) => toast.show(errMsg(e), 'error'),
  });

  const onEdit = useCallback((msg: MessengerMessage) => {
    setEditing(msg);
    setDraft(msg.content);
  }, []);

  const editMutation = useMutation({
    mutationFn: (content: string) => messengerApi.edit(editing!.id, content),
    onSuccess: () => {
      toast.show('پیام ویرایش شد');
      setEditing(null);
      setDraft('');
      if (activeIdRef.current) qc.invalidateQueries({ queryKey: ['conversationMessages', activeIdRef.current] });
    },
    onError: (e) => toast.show(errMsg(e), 'error'),
  });

  const onPin = useCallback((msg: MessengerMessage) => {
    messengerApi.pinMessage(msg.id).then(() => {
      toast.show('پیام سنجاق شد');
      qc.invalidateQueries({ queryKey: ['conversations'] });
    }).catch((e) => toast.show(errMsg(e), 'error'));
  }, [qc, toast]);

  const onUnpin = useCallback((msg: MessengerMessage) => {
    messengerApi.unpinMessage(msg.id).then(() => {
      toast.show('از سنجاق خارج شد');
      qc.invalidateQueries({ queryKey: ['conversations'] });
    }).catch((e) => toast.show(errMsg(e), 'error'));
  }, [qc, toast]);

  const onReportSubmit = useCallback((reason: string) => {
    if (!reportMsg) return;
    messengerApi.reportMessage(reportMsg.id, reason).then((r) => {
      toast.show(r?.message || 'گزارش ثبت شد');
      setReportMsg(null);
    }).catch((e) => toast.show(errMsg(e), 'error'));
  }, [reportMsg, toast]);

  /* ---------------- modals wiring ---------------- */
  const [composeSearch, setComposeSearch] = useState('');
  const debouncedComposeSearch = useDebounce(composeSearch, 300);
  const userSearchQuery = useQuery({
    queryKey: ['messengerUsers', debouncedComposeSearch],
    queryFn: () => messengerApi.searchUsers(debouncedComposeSearch),
    enabled: composeOpen && debouncedComposeSearch.trim().length > 1,
  });

  const createConvMutation = useMutation({
    mutationFn: (payload: { type: 'direct' | 'group' | 'channel'; userId?: number; name?: string; description?: string; ids?: number[] }) =>
      payload.type === 'direct'
        ? messengerApi.createDirect(payload.userId!)
        : payload.type === 'group'
          ? messengerApi.createGroup(payload.name!, payload.ids || [])
          : messengerApi.createChannel(payload.name!, payload.description, payload.ids || []),
    onSuccess: (r) => {
      toast.show(r?.message || 'گفتگو ایجاد شد');
      setComposeOpen(false);
      setActiveId(r.data.id);
      setMobileThread(true);
      setDetailsOpen(false);
      qc.invalidateQueries({ queryKey: ['conversations'] });
      qc.invalidateQueries({ queryKey: ['schoolGroups'] });
    },
    onError: (e) => toast.show(errMsg(e), 'error'),
  });

  const joinSchoolGroupMutation = useMutation({
    mutationFn: (t: { sourceType: string; sourceId: number | null; name: string }) =>
      messengerApi.createSchoolGroup({ sourceType: t.sourceType, sourceId: t.sourceId, name: t.name }),
    onSuccess: (r) => {
      toast.show(r?.message || 'گروه مدرسه باز شد');
      setComposeOpen(false);
      setActiveId(r.data.id);
      setMobileThread(true);
      qc.invalidateQueries({ queryKey: ['conversations'] });
      qc.invalidateQueries({ queryKey: ['schoolGroups'] });
    },
    onError: (e) => toast.show(errMsg(e), 'error'),
  });

  const scheduleMutation = useMutation({
    mutationFn: (payload: { content: string; scheduledFor: string; silent: boolean; sendWhenOnline: boolean }) =>
      messengerApi.createScheduled(activeId!, payload),
    onSuccess: (r) => {
      toast.show(r?.message || 'پیام زمان‌بندی شد');
      setScheduleOpen(false);
      setDraft('');
      messengerApi.deleteDraft(activeId!).catch(() => {});
    },
    onError: (e) => toast.show(errMsg(e), 'error'),
  });

  const pollMutation = useMutation({
    mutationFn: (payload: { question: string; options: string[]; isAnonymous: boolean; multipleChoice: boolean }) =>
      messengerApi.createPoll(activeId!, payload),
    onSuccess: () => {
      toast.show('نظرخواهی ایجاد شد');
      setPollOpen(false);
      if (activeIdRef.current) qc.invalidateQueries({ queryKey: ['conversationMessages', activeIdRef.current] });
    },
    onError: (e) => toast.show(errMsg(e), 'error'),
  });

  /* ---------------- rendering helpers ---------------- */
  const openMedia = useCallback((msg: MessengerMessage, index: number) => {
    const items = (msg.attachments || [])
      .filter((a) => a.type === 'image' || a.type === 'video')
      .map((a) => ({ id: msg.id, url: a.url, name: a.name, sizeBytes: a.sizeBytes, mimeType: a.mimeType, type: a.type }));
    setMediaViewer({ items, index });
  }, []);

  const pinnedMessageIds = new Set((active?.pinnedMessages || []).map((p) => p.messageId));

  const renderMessages = () => {
    if (messagesQuery.isLoading) {
      return <div className="space-y-3">{Array.from({ length: 4 }).map((_, i) => <Skeleton key={i} className="h-14 w-2/3 rounded-xl" />)}</div>;
    }
    if (!messages.length) {
      return (
        <div className="pt-14">
          <EmptyState
            icon={<Icon name="communications" size={30} />}
            title={isChannelActive ? 'هنوز پستی ارسال نشده' : 'هنوز پیامی نیست'}
            description={isChannelActive ? 'اولین اطلاعیه را منتشر کنید' : 'اولین پیام را بفرستید'}
          />
        </div>
      );
    }
    const out: ReactNode[] = [];
    let prevDay: string | null = null;
    let unreadShown = false;
    messages.forEach((m, i) => {
      const day = formatDateLabel(m.createdAt);
      const showDay = prevDay !== day;
      const showUnread = !unreadShown && unreadIndex >= 0 && i === unreadIndex;
      if (showDay) {
        out.push(
          <div key={`d${m.id}`} className="my-3 flex items-center gap-3">
            <span className="h-px flex-1 bg-slate-200/70 dark:bg-white/10" />
            <span className="rounded-full bg-slate-200/60 px-3 py-1 text-[10px] font-extrabold text-slate-500 dark:bg-white/10 dark:text-slate-400">{day}</span>
            <span className="h-px flex-1 bg-slate-200/70 dark:bg-white/10" />
          </div>,
        );
        prevDay = day;
      }
      if (showUnread) {
        out.push(
          <div key={`u${m.id}`} className="my-3 flex items-center gap-3">
            <span className="h-px flex-1 bg-secondary/40" />
            <span className="rounded-full bg-secondary/10 px-3 py-1 text-[10px] font-extrabold text-secondary">پیام‌های جدید</span>
            <span className="h-px flex-1 bg-secondary/40" />
          </div>,
        );
        unreadShown = true;
      }
      const prev = messages[i - 1];
      const showSender = !m.senderId ? false : !(prev && prev.senderId === m.senderId && isSameDay(prev.createdAt, m.createdAt));
      const mine = m.senderId === myId;
      out.push(
        m.deletedAt ? (
          <div key={m.id} id={`msg-${m.id}`} className="py-0.5"><DeletedBubble mine={mine} /></div>
        ) : (
          <div key={m.id} id={`msg-${m.id}`} className="py-0.5">
            <MessageBubble
              message={m}
              mine={mine}
              myId={myId}
              conversation={active!}
              showSender={showSender && (active!.type === 'group' || active!.type === 'channel')}
              selectMode={selectedIds.size > 0}
              selected={selectedIds.has(m.id)}
              canAdmin={canAdminActive}
              canVote={active!.type !== 'channel'}
              isPinned={pinnedMessageIds.has(m.id)}
              onReply={(mm) => { setReplyTo(mm); setEditing(null); }}
              onForward={onForward}
              onEdit={onEdit}
              onDelete={onDeleteMessage}
              onReact={onReact}
              onPin={onPin}
              onUnpin={onUnpin}
              onReport={(mm) => setReportMsg(mm)}
              onCopy={onCopy}
              onSelectToggle={(mm) => setSelectedIds((s) => {
                const next = new Set(s);
                if (next.has(mm.id)) next.delete(mm.id); else next.add(mm.id);
                return next;
              })}
              onOpenMedia={openMedia}
              onScrollToMessage={jumpToMessage}
              onHashtag={onHashtag}
              onVote={onVote}
              onClosePoll={onClosePoll}
              onRetry={retryMessage}
              onShowReadBy={setReadByMsg}
            />
          </div>
        ),
      );
    });
    return out;
  };

  /* ---------------- multi-select toolbar ---------------- */
  const selectedMessages = messages.filter((m) => selectedIds.has(m.id));
  const showSelectBar = selectedIds.size > 0;

  const deleteSelectedForMe = () => {
    const ids = [...selectedIds];
    Promise.all(ids.map((id) => messengerApi.remove(id, 'me')))
      .then(() => { toast.show('پیام‌ها حذف شدند'); qc.invalidateQueries({ queryKey: ['conversations'] }); setSelectedIds(new Set()); })
      .catch(() => toast.show('خطا در حذف', 'error'));
  };

  /* ---------------- render ---------------- */
  return (
    <div className="flex h-[calc(100vh-8.5rem)] min-h-[480px] overflow-hidden rounded-2xl border border-slate-200/70 bg-white/70 shadow-e2 dark:border-white/10 dark:bg-slate-900/50">
      <Sidebar
        conversations={conversations}
        loading={conversationsQuery.isLoading}
        myId={myId}
        activeId={activeId}
        presence={presence}
        drafts={draftsMap}
        hideOnMobile={mobileThread}
        onOpen={(id) => { setActiveId(id); setMobileThread(true); setDetailsOpen(false); }}
        onNewChat={() => { setComposeOpen(true); setComposeSearch(''); }}
        onSaved={() => {
          messengerApi.saved().then((r) => {
            setActiveId(r.data.id);
            setMobileThread(true);
            qc.invalidateQueries({ queryKey: ['conversations'] });
          }).catch(() => {});
        }}
        searchQuery={q}
        searchResults={searchResults}
        searching={searching}
        onSearchChange={setQ}
        onSearchOpen={(id) => { setActiveId(id); setMobileThread(true); setQ(''); setDetailsOpen(false); }}
        onOpenUser={(userId) => createConvMutation.mutate({ type: 'direct', userId })}
      />

      {/* ================= thread ================= */}
      <section className={clsx('flex min-w-0 flex-1 flex-col', mobileThread ? 'flex thread-enter' : 'hidden md:flex')}>
        {!active ? (
          <div className="flex flex-1 flex-col items-center justify-center p-6">
            <EmptyState
              icon={<Icon name="communications" size={42} />}
              title="یک گفتگو انتخاب کنید"
              description="از فهرست سمت راست گفتگو را باز کنید یا گفتگوی جدیدی شروع کنید"
            />
          </div>
        ) : (
          <>
            {/* connection bar */}
            {connected !== 'connected' && (
              <div className="flex items-center justify-center gap-2 bg-amber-500/10 px-4 py-1.5 text-[11px] font-extrabold text-amber-600 dark:text-amber-400">
                {connected === 'connecting' && <span className="h-2 w-2 animate-pulse rounded-full bg-amber-500" />}
                {connected === 'reconnecting' && <Icon name="refresh" size={12} className="animate-spin" />}
                {connected === 'offline' && <Icon name="warning" size={12} />}
                {connected === 'connecting' ? 'در حال اتصال...' : connected === 'reconnecting' ? 'در حال اتصال مجدد...' : 'آفلاین — اتصال قطع شد'}
              </div>
            )}

            {/* header — Telegram-like: title block on the start, icon row at the end */}
            <div className="flex items-center gap-2 border-b border-slate-200/70 px-3 py-2 dark:border-white/10">
              <button onClick={() => setMobileThread(false)} aria-label="بازگشت به فهرست" className="rounded-full p-2 text-slate-500 hover:bg-slate-100 md:hidden dark:hover:bg-white/5"><Icon name="chevronRight" size={18} /></button>
              <button onClick={() => setDetailsOpen(true)} className="flex min-w-0 flex-1 items-center gap-3 text-right">
                <ThreadAvatar c={active} myId={myId} presence={active.type === 'direct' && active.other ? presence[active.other.id] : undefined} />
                <div className="min-w-0">
                  <p className="flex items-center gap-1.5 truncate text-[15px] font-extrabold">
                    {conversationTitle(active, myId)}
                    {active.myState?.isMuted && <Icon name="mute" size={13} className="text-slate-400" />}
                  </p>
                  <p className="truncate text-xs text-slate-400">
                    {myTypingNames || (active.type === 'direct' && active.other ? lastSeenText(presence[active.other.id]) : conversationSubtitle(active, myId))}
                  </p>
                </div>
              </button>
              {active.pinnedMessages && active.pinnedMessages.length > 0 && (
                <button onClick={() => active.pinnedMessages![0] && jumpToMessage(active.pinnedMessages![0].messageId)} title="پیام‌های سنجاق‌شده" className="relative rounded-full p-2.5 text-slate-400 hover:bg-slate-100 dark:hover:bg-white/5">
                  <Icon name="pin" size={17} />
                  <span className="num absolute -left-0.5 -top-0.5 flex h-4 w-4 items-center justify-center rounded-full bg-secondary text-[9px] font-black text-white">{active.pinnedMessages.length.toLocaleString('fa-IR')}</span>
                </button>
              )}
              {canSendInActive && (
                <button onClick={() => setPollOpen(true)} aria-label="نظرخواهی" title="نظرخواهی" className="rounded-full p-2.5 text-slate-400 hover:bg-slate-100 dark:hover:bg-white/5"><Icon name="poll" size={17} /></button>
              )}
              <button onClick={() => setChatSearch((s) => (s ? null : { q: '', results: [], index: -1 }))} aria-label="جست‌وجو در گفتگو" title="جست‌وجو در گفتگو" className={clsx('rounded-full p-2.5 hover:bg-slate-100 dark:hover:bg-white/5', chatSearch ? 'bg-secondary/10 text-secondary' : 'text-slate-400')}><Icon name="search" size={17} /></button>
              <button onClick={() => setDetailsOpen(true)} aria-label="جزئیات گفتگو" className="rounded-full p-2.5 text-slate-400 hover:bg-slate-100 dark:hover:bg-white/5"><Icon name="dots" size={17} /></button>
            </div>

            {/* in-thread search bar */}
            {chatSearch && (
              <div className="flex items-center gap-2 border-b border-slate-200/70 bg-white/60 px-3 py-1.5 dark:border-white/10 dark:bg-white/5">
                <Icon name="search" size={13} className="shrink-0 text-slate-400" />
                <input
                  autoFocus
                  value={chatSearch.q}
                  onChange={(e) => setChatSearch({ ...chatSearch, q: e.target.value })}
                  onKeyDown={(e) => { if (e.key === 'Enter') runChatSearch(chatSearch.q); }}
                  placeholder="جست‌وجو در گفتگو..."
                  className="min-w-0 flex-1 bg-transparent py-1 text-sm outline-none placeholder:text-slate-400"
                  aria-label="جست‌وجو در گفتگو"
                />
                <span className="num shrink-0 text-[11px] text-slate-400">
                  {chatSearch.results.length ? `${(chatSearch.index + 1).toLocaleString('fa-IR')} / ${chatSearch.results.length.toLocaleString('fa-IR')}` : ''}
                </span>
                <button onClick={() => stepChatSearch(-1)} disabled={chatSearch.results.length === 0} aria-label="نتیجه قبلی" className="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 disabled:opacity-30 dark:hover:bg-white/5"><Icon name="chevronUp" size={14} /></button>
                <button onClick={() => stepChatSearch(1)} disabled={chatSearch.results.length === 0} aria-label="نتیجه بعدی" className="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 disabled:opacity-30 dark:hover:bg-white/5"><Icon name="chevronDown" size={14} /></button>
                <button onClick={() => setChatSearch(null)} aria-label="بستن جست‌وجو" className="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-red-500 dark:hover:bg-white/5"><Icon name="x" size={14} /></button>
              </div>
            )}

            {/* select toolbar */}
            {showSelectBar && (
              <div className="flex items-center gap-1.5 border-b border-slate-200/70 bg-secondary/5 px-3 py-1.5 dark:border-white/10">
                <span className="num text-[11px] font-extrabold text-secondary">{selectedIds.size.toLocaleString('fa-IR')} انتخاب</span>
                <span className="flex-1" />
                <button onClick={() => { if (selectedMessages.length === 1) { setReplyTo(selectedMessages[0]); setSelectedIds(new Set()); } }} className="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 dark:hover:bg-white/5" title="پاسخ"><Icon name="reply" size={15} /></button>
                <button onClick={() => setForwardOpen(true)} className="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 dark:hover:bg-white/5" title="ارسال مجدد"><Icon name="forward" size={15} /></button>
                {selectedMessages.length === 1 && (
                  <button onClick={() => onCopy(selectedMessages[0])} className="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 dark:hover:bg-white/5" title="کپی"><Icon name="copy" size={15} /></button>
                )}
                <button onClick={deleteSelectedForMe} className="rounded-lg p-1.5 text-red-500 hover:bg-red-50 dark:hover:bg-red-500/10" title="حذف برای من"><Icon name="trash" size={15} /></button>
                <button onClick={() => setSelectedIds(new Set())} className="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 dark:hover:bg-white/5" title="انصراف"><Icon name="x" size={15} /></button>
              </div>
            )}

            {/* messages — subtle dot-textured backdrop like Telegram */}
            <div ref={listRef} className="chat-bg relative flex-1 overflow-y-auto px-4 py-3">
              {hasMore && messages.length >= 50 && (
                <div className="mb-2 flex justify-center">
                  <Button size="sm" variant="ghost" onClick={loadOlder} loading={loadingOlder}>
                    <Icon name="chevronsUp" size={13} className="ml-1" /> پیام‌های قدیمی‌تر
                  </Button>
                </div>
              )}
              <div className="mx-auto max-w-3xl space-y-1">{renderMessages()}</div>
              <div ref={endRef} />
              {newMsgPill > 0 && (
                <button
                  onClick={() => { if (listRef.current) scrollToBottom(listRef.current); setNewMsgPill(0); }}
                  className="absolute bottom-4 left-1/2 flex -translate-x-1/2 items-center gap-1.5 rounded-full bg-secondary px-3.5 py-2 text-[11px] font-extrabold text-white shadow-e3 transition-transform hover:scale-105"
                >
                  <Icon name="arrowDown" size={13} />
                  {newMsgPill.toLocaleString('fa-IR')} پیام جدید
                </button>
              )}
            </div>

            {/* composer */}
            {!isChannelActive || canSendInActive ? (
              <Composer
                value={draft}
                onChange={onDraftChange}
                onSend={handleSend}
                onSendVoice={handleSendVoice}
                onSendSticker={handleSendSticker}
                onAttach={handleAttach}
                onSchedule={() => setScheduleOpen(true)}
                onToggleSilent={() => setSilent((s) => !s)}
                silent={silent}
                canSchedule={true}
                replyTo={replyTo ? { id: replyTo.id, content: replyTo.content, senderName: replyTo.sender ? fullName(replyTo.sender) : 'پیام' } : null}
                editing={editing ? { id: editing.id, content: editing.content, senderName: 'ویرایش' } : null}
                onCancelReplyEdit={() => { setReplyTo(null); setEditing(null); setDraft(''); }}
                pendingFiles={pendingFiles}
                onRemoveFile={(i) => setPendingFiles((p) => p.filter((_, j) => j !== i))}
                sending={sendMutation.isPending}
                canSend={!!draft.trim() || pendingFiles.length > 0}
                onTypingChange={emitTyping}
              />
            ) : (
              <div className="flex items-center justify-center border-t border-slate-200/70 px-4 py-3 text-xs font-bold text-slate-400 dark:border-white/10">
                فقط مدیران کانال می‌توانند پست بفرستند
              </div>
            )}
          </>
        )}
      </section>

      {/* ================= details panel ================= */}
      {detailsOpen && active && (
        <>
          <button className="fixed inset-0 z-30 bg-slate-900/40 md:hidden" onClick={() => setDetailsOpen(false)} aria-label="بستن جزئیات" />
          <div className="fixed inset-y-0 left-0 z-40 w-[86vw] max-w-sm md:static md:z-auto md:max-w-none">
            <DetailsPanel
              conversation={active}
              myId={myId}
              presence={presence}
              shared={sharedQuery.data?.data ?? null}
              onClose={() => setDetailsOpen(false)}
              onOpenMedia={(url) => setMediaViewer({ items: [{ id: 0, url, name: '', type: 'image' }], index: 0 })}
              onToggleMute={act.toggleMute}
              onToggleArchive={act.toggleArchive}
              onTogglePin={act.togglePin}
              onMarkUnread={act.markUnread}
              onBlock={act.block}
              onReport={() => { setDetailsOpen(false); toast.show('برای گزارش پیام، روی آن کلیک راست کنید', 'info'); }}
              onLeave={() => setConfirmLeave(true)}
              onDeleteConversation={() => setConfirmDeleteConv(true)}
              onSyncSchoolGroup={act.syncSchoolGroup}
              onPromote={act.promote}
              onDemote={act.demote}
              onRemoveMember={act.removeMember}
              onSearchInConversation={onSearchInConversation}
            />
          </div>
        </>
      )}

      {/* ================= modals ================= */}
      <NewChatModal
        open={composeOpen}
        onClose={() => setComposeOpen(false)}
        myId={myId}
        myRole={myRole}
        onSearch={setComposeSearch}
        searchResults={userSearchQuery.data?.data ?? []}
        searching={userSearchQuery.isFetching}
        onCreateDirect={(uid) => createConvMutation.mutate({ type: 'direct', userId: uid })}
        onCreateGroup={(name, ids) => createConvMutation.mutate({ type: 'group', name, ids })}
        onCreateChannel={(name, description, ids) => createConvMutation.mutate({ type: 'channel', name, description, ids })}
        schoolGroups={schoolGroupsQuery.data?.data ?? []}
        onJoinSchoolGroup={(t) => joinSchoolGroupMutation.mutate(t)}
        existingConversationIds={conversations.map((c) => c.id)}
      />

      <ForwardModal
        open={forwardOpen}
        onClose={() => { setForwardOpen(false); setSelectedIds(new Set()); }}
        conversations={conversations}
        myId={myId}
        count={selectedIds.size || 1}
        onForward={(ids) => forwardMutation.mutate(ids)}
        loading={forwardMutation.isPending}
      />

      <ScheduleModal
        open={scheduleOpen}
        onClose={() => setScheduleOpen(false)}
        content={draft}
        onSchedule={(p) => scheduleMutation.mutate(p)}
        loading={scheduleMutation.isPending}
      />

      <PollModal
        open={pollOpen}
        onClose={() => setPollOpen(false)}
        onCreate={(p) => pollMutation.mutate(p)}
        loading={pollMutation.isPending}
      />

      <ReportModal
        open={reportMsg !== null}
        onClose={() => setReportMsg(null)}
        onSubmit={onReportSubmit}
        loading={false}
      />

      <ReadByModal
        open={readByMsg !== null}
        onClose={() => setReadByMsg(null)}
        messageId={readByMsg?.id ?? null}
      />

      <ConfirmDialog
        open={confirmDeleteMsg !== null}
        title="حذف پیام برای همه"
        description="این پیام برای همه‌ی اعضای گفتگو حذف خواهد شد و قابل بازگردانی نیست."
        confirmLabel="حذف"
        danger
        loading={confirmDeleteMutation.isPending}
        onConfirm={() => confirmDeleteMutation.mutate()}
        onCancel={() => setConfirmDeleteMsg(null)}
      />

      <ConfirmDialog
        open={confirmLeave}
        title="خروج از گفتگو"
        description="از این گفتگو خارج می‌شوید و دیگر پیام‌های آن را دریافت نخواهید کرد."
        confirmLabel="خروج"
        danger
        onConfirm={() => { setConfirmLeave(false); act.leave(); }}
        onCancel={() => setConfirmLeave(false)}
      />

      <ConfirmDialog
        open={confirmDeleteConv}
        title={active?.type === 'channel' ? 'حذف کانال' : 'حذف گروه'}
        description="این گفتگو برای همیشه حذف می‌شود. این عمل قابل بازگردانی نیست."
        confirmLabel="حذف"
        danger
        onConfirm={() => { setConfirmDeleteConv(false); act.deleteConversation(); }}
        onCancel={() => setConfirmDeleteConv(false)}
      />

      {mediaViewer && (
        <MediaViewer
          items={mediaViewer.items}
          index={mediaViewer.index}
          onClose={() => setMediaViewer(null)}
          onNavigate={(i) => setMediaViewer((v) => (v ? { ...v, index: i } : v))}
        />
      )}
    </div>
  );
}

/* ------------------------- thread avatar ------------------------- */
function ThreadAvatar({ c, myId, presence }: { c: MessengerConversation; myId: number; presence?: PresenceEntry }) {
  const other = c.other || c.participants.find((p) => p.id !== myId);
  const size = 40;
  if (c.avatarUrl) return <span className="relative shrink-0"><img src={c.avatarUrl} alt="" className="rounded-full object-cover" style={{ width: size, height: size }} /></span>;
  if (c.type === 'channel') return <span className="relative flex shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-accent to-emerald-600 text-white" style={{ width: size, height: size }}><Icon name="megaphone" size={18} /></span>;
  if (c.type === 'group') return <span className="relative flex shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-secondary to-accent text-white" style={{ width: size, height: size }}><Icon name="users" size={18} /></span>;
  if (c.type === 'saved') return <span className="relative flex shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-primary to-secondary text-white" style={{ width: size, height: size }}><Icon name="saved" size={18} /></span>;
  return (
    <span className="relative shrink-0">
      <span className="flex items-center justify-center rounded-full bg-gradient-to-br from-primary to-secondary-light text-sm font-extrabold text-white" style={{ width: size, height: size }}>
        {(other?.firstName || '؟').charAt(0)}
      </span>
      {presence?.online && <span className="absolute bottom-0 left-0 h-3 w-3 rounded-full border-2 border-white bg-emerald-500" />}
    </span>
  );
}
