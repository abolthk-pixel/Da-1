import { useEffect, useMemo, useState } from 'react';
import clsx from 'clsx';
import { Icon } from '@/components/icons/Icon';
import { Modal } from '@/components/ui/Modal';
import { JalaliDateTimeField } from '@/components/ui/JalaliDatePicker';
import { Button } from '@/components/ui/Button';
import { messengerApi, type MessengerConversation, type MessengerParticipant, type SchoolGroupTemplate } from '@/api/messenger';
import { conversationTitle, formatFullTime, fullName, initials, ROLE_LABEL } from './utils';

/* ===================== Read-by (read receipts) ===================== */

interface ReadByModalProps {
  open: boolean;
  onClose: () => void;
  messageId: number | null;
}

interface ReaderEntry {
  id: number;
  firstName: string;
  lastName: string;
  username?: string | null;
  role?: string;
  avatarUrl?: string | null;
  readAt?: string;
}

/**
 * Telegram-style info view for a message: exactly who has read it and who
 * hasn't, with the time each reader opened the conversation.
 */
export function ReadByModal({ open, onClose, messageId }: ReadByModalProps) {
  const [data, setData] = useState<{ read: ReaderEntry[]; notRead: ReaderEntry[] } | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => {
    if (!open || !messageId) return;
    let alive = true;
    setLoading(true);
    setError('');
    setData(null);
    messengerApi.readers(messageId)
      .then((r) => { if (alive) setData(r.data); })
      .catch(() => { if (alive) setError('دریافت وضعیت خواندن ناموفق بود.'); })
      .finally(() => { if (alive) setLoading(false); });
    return () => { alive = false; };
  }, [open, messageId]);

  const read = data?.read || [];
  const notRead = data?.notRead || [];

  const Row = ({ p }: { p: ReaderEntry }) => (
    <div className="flex items-center gap-2.5 rounded-xl px-2 py-2 transition-colors hover:bg-slate-50 dark:hover:bg-white/5">
      <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-primary to-secondary-light text-xs font-bold text-white shadow-sm shadow-primary/15">{initials(p)}</span>
      <div className="min-w-0 flex-1">
        <p className="truncate text-sm font-bold">{fullName(p)}</p>
        <p className="text-[10px] text-slate-400">{p.role ? ROLE_LABEL[p.role] || p.role : ''}</p>
      </div>
      {p.readAt && (
        <span className="flex shrink-0 items-center gap-1 text-[10px] font-bold text-emerald-500">
          <Icon name="checks" size={12} />
          {formatFullTime(p.readAt)}
        </span>
      )}
    </div>
  );

  return (
    <Modal open={open} onClose={onClose} title="خوانده‌شده توسط" size="md" bottomSheetOnMobile>
      <div className="-m-2 max-h-[60vh] overflow-y-auto p-2">
        {loading && <p className="p-6 text-center text-xs text-slate-400">در حال دریافت...</p>}
        {error && <p className="p-6 text-center text-xs font-bold text-red-500">{error}</p>}
        {!loading && !error && (
          <div className="space-y-4">
            {read.length === 0 && notRead.length === 0 ? (
              <p className="p-6 text-center text-xs text-slate-400">مخاطبی برای این پیام وجود ندارد.</p>
            ) : (
              <>
                <section>
                  <p className="mb-1.5 flex items-center gap-1.5 px-2 text-[11px] font-extrabold text-slate-400">
                    <Icon name="checks" size={13} className="text-secondary" />
                    خوانده‌شده ({read.length.toLocaleString('fa-IR')})
                  </p>
                  {read.length === 0 ? (
                    <p className="px-2 py-2 text-xs text-slate-400">هنوز کسی این پیام را نخوانده است.</p>
                  ) : (
                    <div className="space-y-0.5">{read.map((p) => <Row key={p.id} p={p} />)}</div>
                  )}
                </section>
                {notRead.length > 0 && (
                  <section className="border-t border-slate-100 pt-3 dark:border-white/5">
                    <p className="mb-1.5 flex items-center gap-1.5 px-2 text-[11px] font-extrabold text-slate-400">
                      <Icon name="clock" size={13} />
                      هنوز نخوانده‌اند ({notRead.length.toLocaleString('fa-IR')})
                    </p>
                    <div className="space-y-0.5">{notRead.map((p) => <Row key={p.id} p={p} />)}</div>
                  </section>
                )}
              </>
            )}
          </div>
        )}
      </div>
      <div className="mt-3 flex justify-end border-t border-slate-200 pt-3 dark:border-white/10">
        <Button variant="secondary" onClick={onClose}>بستن</Button>
      </div>
    </Modal>
  );
}


/* ===================== New Chat ===================== */

interface NewChatModalProps {
  open: boolean;
  onClose: () => void;
  myId: number;
  myRole: string;
  onSearch: (q: string) => void;
  searchResults: MessengerParticipant[];
  searching: boolean;
  onCreateDirect: (userId: number) => void;
  onCreateGroup: (name: string, ids: number[]) => void;
  onCreateChannel: (name: string, description: string, ids: number[]) => void;
  schoolGroups: SchoolGroupTemplate[];
  onJoinSchoolGroup: (t: SchoolGroupTemplate) => void;
  existingConversationIds: number[];
}

export function NewChatModal(props: NewChatModalProps) {
  const {
    open, onClose, myId, myRole, onSearch, searchResults, searching,
    onCreateDirect, onCreateGroup, onCreateChannel, schoolGroups, onJoinSchoolGroup,
    existingConversationIds,
  } = props;

  const [tab, setTab] = useState<'direct' | 'group' | 'channel'>('direct');
  const [q, setQ] = useState('');
  const [selected, setSelected] = useState<MessengerParticipant[]>([]);
  const [name, setName] = useState('');
  const [description, setDescription] = useState('');
  const [schoolTab, setSchoolTab] = useState(false);

  useEffect(() => {
    if (open) {
      setQ('');
      setSelected([]);
      setName('');
      setDescription('');
      setSchoolTab(false);
    }
  }, [open]);

  const canChannel = myRole === 'admin' || myRole === 'teacher';
  useEffect(() => { if (!canChannel && tab === 'channel') setTab('direct'); }, [canChannel, tab]);

  const debouncedQ = useMemo(() => q.trim(), [q]);
  useEffect(() => {
    if (debouncedQ.length > 1) onSearch(debouncedQ);
  }, [debouncedQ, onSearch]);

  const toggle = (p: MessengerParticipant) => {
    if (tab === 'direct') setSelected([p]);
    else setSelected((s) => (s.some((x) => x.id === p.id) ? s.filter((x) => x.id !== p.id) : [...s, p]));
  };

  const canCreate = tab === 'direct' ? selected.length === 1 : selected.length >= 1 && name.trim().length > 0;

  const submit = () => {
    if (tab === 'direct') onCreateDirect(selected[0].id);
    else if (tab === 'group') onCreateGroup(name.trim(), selected.map((s) => s.id));
    else onCreateChannel(name.trim(), description.trim(), selected.map((s) => s.id));
  };

  return (
    <Modal open={open} onClose={onClose} title={tab === 'channel' ? 'کانال جدید' : tab === 'group' ? 'گروه جدید' : 'گفتگوی جدید'} size="lg" bottomSheetOnMobile>
      <div className="space-y-4">
        <div className="flex gap-1 rounded-lg border border-slate-200 p-1 dark:border-white/10">
          {([['direct', 'گفتگو'], ['group', 'گروه'], ['channel', 'کانال']] as const).filter(([k]) => k !== 'channel' || canChannel).map(([k, label]) => (
            <button key={k} onClick={() => setTab(k)} className={clsx('flex-1 rounded-md px-3 py-1.5 text-xs font-bold transition-colors', tab === k ? 'bg-primary text-white' : 'text-slate-500 hover:text-slate-700')}>
              {label}
            </button>
          ))}
        </div>

        {!schoolTab && (
          <>
            {tab !== 'direct' && (
              <>
                <label className="block text-xs font-bold text-slate-500">
                  نام {tab === 'channel' ? 'کانال' : 'گروه'}
                  <input className="input mt-1.5" value={name} onChange={(e) => setName(e.target.value)} placeholder={tab === 'channel' ? 'مثلاً اطلاعیه‌های مدرسه' : 'مثلاً گروه پایه دهم'} />
                </label>
                {tab === 'channel' && (
                  <label className="block text-xs font-bold text-slate-500">
                    توضیحات
                    <textarea className="input mt-1.5 min-h-[60px] resize-none" value={description} onChange={(e) => setDescription(e.target.value)} placeholder="درباره‌ی کانال..." />
                  </label>
                )}
              </>
            )}

            <div>
              <div className="mb-2 flex items-center justify-between">
                <label className="text-xs font-bold text-slate-500">اعضا</label>
                <span className="text-[10px] text-slate-400">{selected.length.toLocaleString('fa-IR')} انتخاب</span>
              </div>
              {selected.length > 0 && (
                <div className="mb-2 flex flex-wrap gap-1.5">
                  {selected.map((p) => (
                    <span key={p.id} className="flex items-center gap-1 rounded-lg bg-secondary/10 px-2 py-1 text-[11px] font-bold">
                      {fullName(p)}
                      <button onClick={() => setSelected((s) => s.filter((x) => x.id !== p.id))} className="text-slate-400 hover:text-red-500"><Icon name="x" size={11} /></button>
                    </span>
                  ))}
                </div>
              )}
              <input className="input" placeholder="جست‌وجوی نام یا نام کاربری..." value={q} onChange={(e) => setQ(e.target.value)} />
              {q.trim().length > 1 && (
                <div className="mt-2 max-h-44 overflow-y-auto rounded-xl border border-slate-200 dark:border-white/10">
                  {searching ? (
                    <p className="p-3 text-center text-xs text-slate-400">در حال جست‌وجو…</p>
                  ) : searchResults.length ? searchResults.map((p) => {
                    const chosen = selected.some((x) => x.id === p.id);
                    return (
                      <button key={p.id} onClick={() => toggle(p)} className={clsx('flex w-full items-center justify-between px-3 py-2 text-right text-xs hover:bg-slate-50 dark:hover:bg-white/5', chosen && 'bg-secondary/5')}>
                        <span className="flex items-center gap-2">
                          <span className="flex h-7 w-7 items-center justify-center rounded-full bg-primary text-[10px] font-bold text-white">{initials(p)}</span>
                          <span className="font-bold">{fullName(p)}</span>
                        </span>
                        <span className="flex items-center gap-2">
                          <span className="text-slate-400">{ROLE_LABEL[p.role]}</span>
                          {chosen && <Icon name="check" size={13} className="text-secondary" />}
                        </span>
                      </button>
                    );
                  }) : <p className="p-3 text-center text-xs text-slate-400">نتیجه‌ای یافت نشد</p>}
                </div>
              )}
            </div>
          </>
        )}

        {schoolTab && (
          <div>
            <h4 className="mb-2 text-xs font-extrabold text-slate-400">گروه‌های مدرسه</h4>
            <div className="max-h-64 space-y-1.5 overflow-y-auto">
              {schoolGroups.length === 0 && <p className="p-3 text-center text-xs text-slate-400">گروه مدرسه‌ای برای شما تعریف نشده است</p>}
              {schoolGroups.map((t) => {
                const exists = existingConversationIds.includes(t.conversationId as number) || t.conversationId != null;
                return (
                  <button
                    key={`${t.sourceType}-${t.sourceId}`}
                    disabled={exists}
                    onClick={() => onJoinSchoolGroup(t)}
                    className={clsx('flex w-full items-center gap-2.5 rounded-xl border border-slate-200 px-3 py-2.5 text-right dark:border-white/10', !exists && 'hover:bg-slate-50 dark:hover:bg-white/5')}
                  >
                    <span className="flex h-9 w-9 items-center justify-center rounded-lg bg-secondary/10 text-secondary"><Icon name="building" size={16} /></span>
                    <span className="min-w-0 flex-1">
                      <span className="block truncate text-sm font-bold">{t.name}</span>
                      <span className="text-[10px] text-slate-400">{t.kind === 'teachers' ? 'همه‌ی معلمان' : t.kind === 'parents' ? 'والدین' : 'بر اساس ساختار مدرسه'}</span>
                    </span>
                    {exists ? <span className="text-[10px] font-bold text-emerald-500">موجود</span> : <Icon name="plus" size={14} className="text-secondary" />}
                  </button>
                );
              })}
            </div>
          </div>
        )}

        <div className="flex items-center justify-between border-t border-slate-200 pt-4 dark:border-white/10">
          <button onClick={() => setSchoolTab((s) => !s)} className="text-[11px] font-bold text-secondary hover:underline">
            {schoolTab ? '← انتخاب دستی' : 'گروه‌های مدرسه ←'}
          </button>
          <div className="flex gap-2">
            <Button variant="secondary" onClick={onClose}>انصراف</Button>
            {!schoolTab && (
              <Button onClick={submit} disabled={!canCreate}>
                {tab === 'direct' ? 'شروع گفتگو' : tab === 'channel' ? 'ایجاد کانال' : 'ایجاد گروه'}
              </Button>
            )}
          </div>
        </div>
      </div>
    </Modal>
  );
}

/* ===================== Forward ===================== */

interface ForwardModalProps {
  open: boolean;
  onClose: () => void;
  conversations: MessengerConversation[];
  myId: number;
  count: number;
  onForward: (conversationIds: number[]) => void;
  loading: boolean;
}

export function ForwardModal({ open, onClose, conversations, myId, count, onForward, loading }: ForwardModalProps) {
  const [targets, setTargets] = useState<number[]>([]);
  useEffect(() => { if (open) setTargets([]); }, [open]);
  const list = conversations.filter((c) => c.type !== 'saved');

  return (
    <Modal open={open} onClose={onClose} title={`ارسال مجدد ${count.toLocaleString('fa-IR')} پیام`} bottomSheetOnMobile>
      <p className="mb-3 text-xs text-slate-500 dark:text-slate-400">مقصد ارسال مجدد را انتخاب کنید:</p>
      <div className="max-h-72 space-y-1 overflow-y-auto">
        {list.map((c) => {
          const on = targets.includes(c.id);
          return (
            <button
              key={c.id}
              onClick={() => setTargets((t) => (on ? t.filter((x) => x !== c.id) : [...t, c.id]))}
              className={clsx('flex w-full items-center gap-2.5 rounded-xl border px-3 py-2.5 text-right transition-colors', on ? 'border-secondary bg-secondary/5' : 'border-slate-200 dark:border-white/10 hover:bg-slate-50 dark:hover:bg-white/5')}
            >
              <span className={clsx('flex h-5 w-5 shrink-0 items-center justify-center rounded-full border-2', on ? 'border-secondary bg-secondary text-white' : 'border-slate-300 dark:border-white/20')}>
                {on && <Icon name="check" size={11} />}
              </span>
              <span className="flex h-9 w-9 items-center justify-center rounded-full bg-primary/10 text-primary"><Icon name={c.type === 'channel' ? 'megaphone' : c.type === 'group' ? 'users' : 'mail'} size={15} /></span>
              <span className="min-w-0 flex-1 truncate text-sm font-bold">{conversationTitle(c, myId)}</span>
            </button>
          );
        })}
        {list.length === 0 && <p className="p-4 text-center text-xs text-slate-400">گفتگویی برای ارسال مجدد ندارید</p>}
      </div>
      <div className="mt-5 flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-white/10">
        <Button variant="secondary" onClick={onClose}>انصراف</Button>
        <Button onClick={() => onForward(targets)} disabled={!targets.length} loading={loading}>ارسال مجدد</Button>
      </div>
    </Modal>
  );
}

/* ===================== Schedule ===================== */

interface ScheduleModalProps {
  open: boolean;
  onClose: () => void;
  content: string;
  onSchedule: (payload: { content: string; scheduledFor: string; silent: boolean; sendWhenOnline: boolean }) => void;
  loading: boolean;
}

export function ScheduleModal({ open, onClose, content, onSchedule, loading }: ScheduleModalProps) {
  const [when, setWhen] = useState('');
  const [silent, setSilent] = useState(false);
  const [whenOnline, setWhenOnline] = useState(false);

  useEffect(() => {
    if (open) {
      const d = new Date(Date.now() + 60 * 60 * 1000);
      const local = new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
      setWhen(local);
      setSilent(false);
      setWhenOnline(false);
    }
  }, [open]);

  const submit = () => {
    if (!when) return;
    onSchedule({ content, scheduledFor: new Date(when).toISOString(), silent, sendWhenOnline: whenOnline });
  };

  return (
    <Modal open={open} onClose={onClose} title="زمان‌بندی پیام" bottomSheetOnMobile>
      <div className="space-y-4">
        <div className="rounded-xl bg-slate-50 px-3 py-2.5 dark:bg-white/5">
          <p className="mb-1 text-[10px] font-extrabold text-slate-400">متن پیام</p>
          <p className="max-h-20 overflow-y-auto text-sm leading-6">{content || '—'}</p>
        </div>
        <label className="block text-xs font-bold text-slate-500">
          زمان ارسال
          <JalaliDateTimeField className="mt-1.5" value={when} onChange={setWhen} />
        </label>
        <div className="space-y-2">
          <label className="flex cursor-pointer items-center gap-2.5 text-xs font-bold">
            <input type="checkbox" checked={silent} onChange={(e) => setSilent(e.target.checked)} className="h-4 w-4 accent-secondary" />
            ارسال بی‌صدا (بدون اعلان صوتی)
          </label>
          <label className="flex cursor-pointer items-center gap-2.5 text-xs font-bold">
            <input type="checkbox" checked={whenOnline} onChange={(e) => setWhenOnline(e.target.checked)} className="h-4 w-4 accent-secondary" />
            ارسال هنگام آنلاین شدن مخاطب
          </label>
        </div>
        <div className="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-white/10">
          <Button variant="secondary" onClick={onClose}>انصراف</Button>
          <Button onClick={submit} disabled={!when} loading={loading}>زمان‌بندی</Button>
        </div>
      </div>
    </Modal>
  );
}

/* ===================== Poll ===================== */

interface PollModalProps {
  open: boolean;
  onClose: () => void;
  onCreate: (payload: { question: string; options: string[]; isAnonymous: boolean; multipleChoice: boolean }) => void;
  loading: boolean;
}

export function PollModal({ open, onClose, onCreate, loading }: PollModalProps) {
  const [question, setQuestion] = useState('');
  const [options, setOptions] = useState(['', '']);
  const [isAnonymous, setAnonymous] = useState(false);
  const [multiple, setMultiple] = useState(false);

  useEffect(() => {
    if (open) { setQuestion(''); setOptions(['', '']); setAnonymous(false); setMultiple(false); }
  }, [open]);

  const valid = question.trim().length > 0 && options.filter((o) => o.trim()).length >= 2;
  const submit = () => {
    if (!valid) return;
    onCreate({
      question: question.trim(),
      options: options.map((o) => o.trim()).filter(Boolean),
      isAnonymous,
      multipleChoice: multiple,
    });
  };

  return (
    <Modal open={open} onClose={onClose} title="نظرخواهی جدید" bottomSheetOnMobile>
      <div className="space-y-4">
        <label className="block text-xs font-bold text-slate-500">
          سؤال
          <input className="input mt-1.5" value={question} onChange={(e) => setQuestion(e.target.value)} placeholder="مثلاً کدام گزینه را ترجیح می‌دهید؟" />
        </label>
        <div>
          <div className="mb-1.5 flex items-center justify-between">
            <label className="text-xs font-bold text-slate-500">گزینه‌ها</label>
            {options.length < 10 && (
              <button onClick={() => setOptions((o) => [...o, ''])} className="flex items-center gap-1 text-[11px] font-bold text-secondary hover:underline">
                <Icon name="plus" size={12} /> افزودن گزینه
              </button>
            )}
          </div>
          <div className="space-y-2">
            {options.map((o, i) => (
              <div key={i} className="flex items-center gap-2">
                <input
                  className="input"
                  value={o}
                  onChange={(e) => setOptions((arr) => arr.map((x, j) => (j === i ? e.target.value : x)))}
                  placeholder={`گزینه ${(i + 1).toLocaleString('fa-IR')}`}
                />
                {options.length > 2 && (
                  <button onClick={() => setOptions((arr) => arr.filter((_, j) => j !== i))} className="shrink-0 rounded-lg p-2 text-slate-400 hover:text-red-500" aria-label="حذف گزینه"><Icon name="x" size={14} /></button>
                )}
              </div>
            ))}
          </div>
        </div>
        <div className="space-y-2">
          <label className="flex cursor-pointer items-center gap-2.5 text-xs font-bold">
            <input type="checkbox" checked={isAnonymous} onChange={(e) => setAnonymous(e.target.checked)} className="h-4 w-4 accent-secondary" />
            رأی ناشناس
          </label>
          <label className="flex cursor-pointer items-center gap-2.5 text-xs font-bold">
            <input type="checkbox" checked={multiple} onChange={(e) => setMultiple(e.target.checked)} className="h-4 w-4 accent-secondary" />
            انتخاب چندگزینه‌ای
          </label>
        </div>
        <div className="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-white/10">
          <Button variant="secondary" onClick={onClose}>انصراف</Button>
          <Button onClick={submit} disabled={!valid} loading={loading}>ایجاد نظرخواهی</Button>
        </div>
      </div>
    </Modal>
  );
}

/* ===================== Report ===================== */

interface ReportModalProps {
  open: boolean;
  onClose: () => void;
  onSubmit: (reason: string) => void;
  loading: boolean;
}

const REASONS = ['محتوای نامناسب', 'آزار و اذیت', 'هرزنامه', 'اطلاعات نادرست', 'سایر'];

export function ReportModal({ open, onClose, onSubmit, loading }: ReportModalProps) {
  const [reason, setReason] = useState('');
  const [custom, setCustom] = useState('');
  useEffect(() => { if (open) { setReason(''); setCustom(''); } }, [open]);
  const finalReason = reason === 'سایر' ? custom : reason;

  return (
    <Modal open={open} onClose={onClose} title="گزارش پیام" bottomSheetOnMobile>
      <div className="space-y-3">
        <p className="text-xs leading-6 text-slate-500 dark:text-slate-400">گزارش شما توسط مدیریت بررسی می‌شود.</p>
        <div className="grid grid-cols-2 gap-2">
          {REASONS.map((r) => (
            <button key={r} onClick={() => setReason(r)} className={clsx('rounded-xl border px-3 py-2.5 text-xs font-bold transition-colors', reason === r ? 'border-secondary bg-secondary/10 text-secondary' : 'border-slate-200 text-slate-500 dark:border-white/10 hover:bg-slate-50 dark:hover:bg-white/5')}>
              {r}
            </button>
          ))}
        </div>
        {reason === 'سایر' && <input className="input" value={custom} onChange={(e) => setCustom(e.target.value)} placeholder="توضیح بیشتر..." />}
        <div className="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-white/10">
          <Button variant="secondary" onClick={onClose}>انصراف</Button>
          <Button variant="danger" onClick={() => finalReason && onSubmit(finalReason)} disabled={!finalReason} loading={loading}>ثبت گزارش</Button>
        </div>
      </div>
    </Modal>
  );
}
