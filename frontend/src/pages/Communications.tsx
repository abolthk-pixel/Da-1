import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { communicationsApi } from '@/api/communications';
import { classesApi } from '@/api/classes';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Badge } from '@/components/ui/Badge';
import { Modal } from '@/components/ui/Modal';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { EmptyState } from '@/components/ui/EmptyState';
import { Skeleton } from '@/components/ui/Skeleton';
import { useToast } from '@/components/ui/Toast';
import { Icon } from '@/components/icons/Icon';
import { useAppSelector } from '@/store/hooks';
import { can } from '@/constants/roles';
import { formatDateTime } from '@/utils/formatDateTime';
import { useDebounce } from '@/hooks/useDebounce';
import type { Announcement } from '@/types';

const AUDIENCE_LABEL: Record<string, string> = { all: 'همه', grade: 'یک پایه', class: 'یک کلاس', individual: 'یک نفر' };
const ROLE_LABEL: Record<string, string> = { admin: 'مدیر', teacher: 'معلم', student: 'دانش‌آموز', parent: 'والدین' };
const EMPTY_ANN_FORM = { title: '', content: '', targetAudience: 'all', targetGrade: '', targetClassId: '', targetUserId: '' };

export default function Communications() {
  const role = useAppSelector((s) => s.auth.user?.role) ?? null;
  const toast = useToast();
  const qc = useQueryClient();
  const [tab, setTab] = useState<'announcements' | 'messages'>('announcements');
  const [messageFolder, setMessageFolder] = useState<'inbox' | 'sent'>('inbox');

  const [modalOpen, setModalOpen] = useState(false);
  const [editingAnn, setEditingAnn] = useState<Announcement | null>(null);
  const [deletingAnn, setDeletingAnn] = useState<Announcement | null>(null);
  const [form, setForm] = useState(EMPTY_ANN_FORM);
  const [personQuery, setPersonQuery] = useState('');
  const debouncedPersonQuery = useDebounce(personQuery, 300);

  const [composeOpen, setComposeOpen] = useState(false);
  const [composeForm, setComposeForm] = useState({ recipientId: '', subject: '', content: '' });
  const [composeQuery, setComposeQuery] = useState('');
  const debouncedComposeQuery = useDebounce(composeQuery, 300);

  const announcementsQuery = useQuery({ queryKey: ['announcements'], queryFn: communicationsApi.announcements });
  // Folder is now part of the query key, so switching the tab after sending
  // a message (see sendMessageMutation below) actually shows the new
  // message — previously this always queried 'inbox', so a message you
  // just sent (which by definition never lands in YOUR OWN inbox) never
  // appeared anywhere, making "ارسال شد" feel like a no-op.
  const messagesQuery = useQuery({ queryKey: ['messages', messageFolder], queryFn: () => communicationsApi.messages(messageFolder) });
  const classesQuery = useQuery({ queryKey: ['classes'], queryFn: classesApi.list, enabled: modalOpen && form.targetAudience === 'class' });
  const personSearchQuery = useQuery({
    queryKey: ['recipients', 'announcement', debouncedPersonQuery],
    queryFn: () => communicationsApi.searchRecipients(debouncedPersonQuery),
    enabled: modalOpen && form.targetAudience === 'individual',
  });
  const composeSearchQuery = useQuery({
    queryKey: ['recipients', 'compose', debouncedComposeQuery],
    queryFn: () => communicationsApi.searchRecipients(debouncedComposeQuery),
    enabled: composeOpen,
  });

  const saveAnnMutation = useMutation({
    mutationFn: () => {
      const payload: any = { title: form.title, content: form.content, targetAudience: form.targetAudience };
      if (form.targetAudience === 'grade') payload.targetGrade = Number(form.targetGrade);
      if (form.targetAudience === 'class') payload.targetClassId = Number(form.targetClassId);
      if (form.targetAudience === 'individual') payload.targetUserId = Number(form.targetUserId);
      return editingAnn ? communicationsApi.updateAnnouncement(editingAnn.id, payload) : communicationsApi.createAnnouncement(payload);
    },
    onSuccess: () => {
      toast.show(editingAnn ? 'اطلاعیه به‌روزرسانی شد' : 'اطلاعیه با موفقیت منتشر شد و برای مخاطبان اعلان ارسال شد');
      qc.invalidateQueries({ queryKey: ['announcements'] });
      setModalOpen(false);
    },
    onError: (err: any) => toast.show(err?.response?.data?.message || 'خطا در ذخیره‌سازی اطلاعیه', 'error'),
  });

  const deleteAnnMutation = useMutation({
    mutationFn: (id: number) => communicationsApi.removeAnnouncement(id),
    onSuccess: () => {
      toast.show('اطلاعیه حذف شد');
      qc.invalidateQueries({ queryKey: ['announcements'] });
      setDeletingAnn(null);
    },
    onError: (err: any) => toast.show(err?.response?.data?.message || 'خطا در حذف', 'error'),
  });

  const sendMessageMutation = useMutation({
    mutationFn: () => communicationsApi.sendMessage({ recipientId: Number(composeForm.recipientId), subject: composeForm.subject, content: composeForm.content }),
    onSuccess: () => {
      toast.show('پیام ارسال شد');
      qc.invalidateQueries({ queryKey: ['messages'] });
      setComposeOpen(false);
      setComposeForm({ recipientId: '', subject: '', content: '' });
      setComposeQuery('');
      // Switch to the "sent" folder so the person can actually see the
      // message they just sent — it will never appear in their own inbox.
      setTab('messages');
      setMessageFolder('sent');
    },
    onError: (err: any) => toast.show(err?.response?.data?.message || 'خطا در ارسال پیام', 'error'),
  });

  const announcements = announcementsQuery.data?.data ?? [];
  const messages = (messagesQuery.data as any)?.data ?? [];
  const selectedRecipient = composeSearchQuery.data?.data.find((p) => String(p.id) === composeForm.recipientId);
  const selectedPerson = personSearchQuery.data?.data.find((p) => String(p.id) === form.targetUserId);

  function openCreateAnn() {
    setEditingAnn(null);
    setForm(EMPTY_ANN_FORM);
    setPersonQuery('');
    setModalOpen(true);
  }
  function openEditAnn(a: Announcement) {
    setEditingAnn(a);
    setForm({
      title: a.title, content: a.content, targetAudience: a.targetAudience,
      targetGrade: a.targetGrade ? String(a.targetGrade) : '',
      targetClassId: a.targetClassId ? String(a.targetClassId) : '',
      targetUserId: a.targetUserId ? String(a.targetUserId) : '',
    });
    setPersonQuery('');
    setModalOpen(true);
  }

  const canSubmitAnn = form.title.trim() && form.content.trim()
    && (form.targetAudience !== 'grade' || form.targetGrade)
    && (form.targetAudience !== 'class' || form.targetClassId)
    && (form.targetAudience !== 'individual' || form.targetUserId);

  return (
    <div>
      <div className="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="text-xl font-extrabold text-slate-800 dark:text-white">ارتباطات</h1>
          <p className="mt-1 text-sm text-slate-400">اطلاعیه‌ها و پیام‌های مدرسه</p>
        </div>
        {tab === 'announcements' && can('announcements', 'create', role) && (
          <Button onClick={openCreateAnn}><Icon name="plus" size={16} /> اطلاعیه جدید</Button>
        )}
        {tab === 'messages' && (
          <Button onClick={() => setComposeOpen(true)}><Icon name="send" size={16} /> پیام جدید</Button>
        )}
      </div>

      <div className="mb-5 flex gap-1 rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 p-1 w-fit">
        {(['announcements', 'messages'] as const).map((t) => (
          <button
            key={t}
            onClick={() => setTab(t)}
            className={`rounded-md px-4 py-2 text-xs font-bold transition-colors ${tab === t ? 'bg-primary text-white' : 'text-slate-500'}`}
          >
            {t === 'announcements' ? 'اطلاعیه‌ها' : 'پیام‌ها'}
          </button>
        ))}
      </div>

      {tab === 'announcements' ? (
        announcementsQuery.isLoading ? (
          <div className="space-y-3">{Array.from({ length: 3 }).map((_, i) => <Skeleton key={i} className="h-24 rounded-xl" />)}</div>
        ) : announcements.length === 0 ? (
          <Card><EmptyState icon={<Icon name="megaphone" size={32} />} title="اطلاعیه‌ای منتشر نشده" /></Card>
        ) : (
          <div className="space-y-3">
            {announcements.map((a) => (
              <Card key={a.id} className="p-5">
                <div className="flex items-start justify-between">
                  <b className="text-sm font-extrabold text-slate-800 dark:text-white">{a.title}</b>
                  <div className="flex items-center gap-2">
                    <Badge color="blue">
                      {AUDIENCE_LABEL[a.targetAudience]}
                      {a.targetAudience === 'grade' && a.targetGrade ? ` ${a.targetGrade.toLocaleString('fa-IR')}` : ''}
                    </Badge>
                    {can('announcements', 'update', role) && (
                      <button onClick={() => openEditAnn(a)} aria-label="ویرایش" className="h-7 w-7 rounded-md border border-slate-200 dark:border-white/10 hover:border-secondary hover:text-secondary flex items-center justify-center"><Icon name="edit" size={12} /></button>
                    )}
                    {can('announcements', 'delete', role) && (
                      <button onClick={() => setDeletingAnn(a)} aria-label="حذف" className="h-7 w-7 rounded-md border border-slate-200 dark:border-white/10 hover:border-red-400 hover:text-red-500 flex items-center justify-center"><Icon name="trash" size={12} /></button>
                    )}
                  </div>
                </div>
                <p className="mt-2 text-xs leading-7 text-slate-500 dark:text-slate-400">{a.content}</p>
                <div className="mt-3 num text-[11px] text-slate-400">{formatDateTime(a.publishDate)}</div>
              </Card>
            ))}
          </div>
        )
      ) : (
        <>
          <div className="mb-4 flex gap-1 rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 p-1 w-fit">
            {(['inbox', 'sent'] as const).map((f) => (
              <button
                key={f}
                onClick={() => setMessageFolder(f)}
                className={`rounded-md px-3.5 py-1.5 text-[11px] font-bold transition-colors ${messageFolder === f ? 'bg-secondary text-white' : 'text-slate-500'}`}
              >
                {f === 'inbox' ? 'دریافتی' : 'ارسال‌شده'}
              </button>
            ))}
          </div>
          {messagesQuery.isLoading ? (
            <div className="space-y-3">{Array.from({ length: 3 }).map((_, i) => <Skeleton key={i} className="h-16 rounded-xl" />)}</div>
          ) : messages.length === 0 ? (
            <Card><EmptyState icon={<Icon name="inbox" size={32} />} title={messageFolder === 'inbox' ? 'پیامی دریافت نشده' : 'پیامی ارسال نشده'} /></Card>
          ) : (
            <Card className="divide-y divide-slate-100 dark:divide-white/5">
              {messages.map((m: any) => {
                const person = messageFolder === 'inbox' ? m.sender : m.recipient;
                return (
                  <div key={m.id} className="flex items-center justify-between p-4">
                    <div>
                      <b className="text-xs font-bold">
                        <span className="text-slate-400 font-normal">{messageFolder === 'inbox' ? 'از: ' : 'به: '}</span>
                        {person?.firstName} {person?.lastName}
                      </b>
                      <p className="mt-0.5 text-xs text-slate-400">{m.subject || m.content}</p>
                    </div>
                    <div className="flex items-center gap-2">
                      <span className="num text-[11px] text-slate-300">{formatDateTime(m.createdAt)}</span>
                      {messageFolder === 'inbox' && !m.isRead && <span className="h-2 w-2 rounded-full bg-secondary" />}
                    </div>
                  </div>
                );
              })}
            </Card>
          )}
        </>
      )}

      {/* ---------------- Create/Edit Announcement ---------------- */}
      <Modal open={modalOpen} onClose={() => setModalOpen(false)} title={editingAnn ? 'ویرایش اطلاعیه' : 'اطلاعیه جدید'}>
        <div className="grid grid-cols-1 gap-4">
          <label className="block text-xs font-bold text-slate-500">عنوان
            <input className="input mt-1.5" value={form.title} onChange={(e) => setForm((f) => ({ ...f, title: e.target.value }))} />
          </label>
          <label className="block text-xs font-bold text-slate-500">متن اطلاعیه
            <textarea rows={4} className="input mt-1.5 resize-none" value={form.content} onChange={(e) => setForm((f) => ({ ...f, content: e.target.value }))} />
          </label>
          <label className="block text-xs font-bold text-slate-500">مخاطب
            <select
              className="input mt-1.5"
              value={form.targetAudience}
              onChange={(e) => setForm((f) => ({ ...f, targetAudience: e.target.value, targetGrade: '', targetClassId: '', targetUserId: '' }))}
            >
              <option value="all">همه</option>
              <option value="grade">یک پایه</option>
              <option value="class">یک کلاس</option>
              <option value="individual">یک نفر</option>
            </select>
          </label>

          {form.targetAudience === 'grade' && (
            <label className="block text-xs font-bold text-slate-500">کدام پایه؟
              <select className="input mt-1.5" value={form.targetGrade} onChange={(e) => setForm((f) => ({ ...f, targetGrade: e.target.value }))}>
                <option value="">انتخاب کنید</option>
                <option value="10">پایه ۱۰</option>
                <option value="11">پایه ۱۱</option>
                <option value="12">پایه ۱۲</option>
              </select>
            </label>
          )}

          {form.targetAudience === 'class' && (
            <label className="block text-xs font-bold text-slate-500">کدام کلاس؟
              <select className="input mt-1.5" value={form.targetClassId} onChange={(e) => setForm((f) => ({ ...f, targetClassId: e.target.value }))}>
                <option value="">انتخاب کنید</option>
                {classesQuery.data?.data.map((c) => <option key={c.id} value={c.id}>{c.className}</option>)}
              </select>
            </label>
          )}

          {form.targetAudience === 'individual' && (
            <div>
              <label className="block text-xs font-bold text-slate-500 mb-1.5">جست‌وجوی شخص</label>
              <input className="input" placeholder="نام را تایپ کنید…" value={personQuery} onChange={(e) => { setPersonQuery(e.target.value); setForm((f) => ({ ...f, targetUserId: '' })); }} />
              {selectedPerson ? (
                <div className="mt-2 flex items-center justify-between rounded-lg bg-secondary/10 px-3 py-2 text-xs">
                  <span><b>{selectedPerson.firstName} {selectedPerson.lastName}</b> <span className="text-slate-400">({ROLE_LABEL[selectedPerson.role]})</span></span>
                  <button onClick={() => setForm((f) => ({ ...f, targetUserId: '' }))} className="text-red-500"><Icon name="x" size={13} /></button>
                </div>
              ) : (
                <div className="mt-2 max-h-36 overflow-y-auto rounded-lg border border-slate-100 dark:border-white/10">
                  {personSearchQuery.isFetching ? (
                    <p className="p-3 text-center text-[11px] text-slate-400">در حال جست‌وجو…</p>
                  ) : personSearchQuery.data?.data.length ? personSearchQuery.data.data.map((p) => (
                    <button key={p.id} onClick={() => setForm((f) => ({ ...f, targetUserId: String(p.id) }))} className="flex w-full items-center justify-between px-3 py-2 text-xs hover:bg-slate-50 dark:hover:bg-white/5 text-right">
                      <span>{p.firstName} {p.lastName}</span>
                      <span className="text-slate-400">{ROLE_LABEL[p.role]}</span>
                    </button>
                  )) : <p className="p-3 text-center text-[11px] text-slate-400">نتیجه‌ای یافت نشد</p>}
                </div>
              )}
            </div>
          )}
        </div>
        <div className="mt-6 flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
          <Button variant="secondary" onClick={() => setModalOpen(false)}>انصراف</Button>
          <Button onClick={() => saveAnnMutation.mutate()} loading={saveAnnMutation.isPending} disabled={!canSubmitAnn}>{editingAnn ? 'ذخیره تغییرات' : 'انتشار'}</Button>
        </div>
      </Modal>

      <ConfirmDialog
        open={!!deletingAnn}
        title="حذف اطلاعیه"
        description={`آیا از حذف «${deletingAnn?.title}» مطمئن هستید؟`}
        danger
        loading={deleteAnnMutation.isPending}
        onConfirm={() => deletingAnn && deleteAnnMutation.mutate(deletingAnn.id)}
        onCancel={() => setDeletingAnn(null)}
      />

      {/* ---------------- Compose Message ---------------- */}
      <Modal open={composeOpen} onClose={() => setComposeOpen(false)} title="پیام جدید">
        <div className="grid grid-cols-1 gap-4">
          <div>
            <label className="block text-xs font-bold text-slate-500 mb-1.5">گیرنده</label>
            {selectedRecipient ? (
              <div className="flex items-center justify-between rounded-lg bg-secondary/10 px-3 py-2 text-xs">
                <span><b>{selectedRecipient.firstName} {selectedRecipient.lastName}</b> <span className="text-slate-400">({ROLE_LABEL[selectedRecipient.role]})</span></span>
                <button onClick={() => setComposeForm((f) => ({ ...f, recipientId: '' }))} className="text-red-500"><Icon name="x" size={13} /></button>
              </div>
            ) : (
              <>
                <input className="input" placeholder="نام گیرنده را تایپ کنید…" value={composeQuery} onChange={(e) => setComposeQuery(e.target.value)} />
                {(role === 'student' || role === 'parent') && (
                  <p className="mt-1.5 text-[10px] text-slate-400">فقط معلمان و مدیر مدرسه قابل‌جست‌وجو هستند.</p>
                )}
                <div className="mt-2 max-h-36 overflow-y-auto rounded-lg border border-slate-100 dark:border-white/10">
                  {composeSearchQuery.isFetching ? (
                    <p className="p-3 text-center text-[11px] text-slate-400">در حال جست‌وجو…</p>
                  ) : composeSearchQuery.data?.data.length ? composeSearchQuery.data.data.map((p) => (
                    <button key={p.id} onClick={() => setComposeForm((f) => ({ ...f, recipientId: String(p.id) }))} className="flex w-full items-center justify-between px-3 py-2 text-xs hover:bg-slate-50 dark:hover:bg-white/5 text-right">
                      <span>{p.firstName} {p.lastName}</span>
                      <span className="text-slate-400">{ROLE_LABEL[p.role]}</span>
                    </button>
                  )) : <p className="p-3 text-center text-[11px] text-slate-400">نتیجه‌ای یافت نشد</p>}
                </div>
              </>
            )}
          </div>
          <label className="block text-xs font-bold text-slate-500">موضوع
            <input className="input mt-1.5" value={composeForm.subject} onChange={(e) => setComposeForm((f) => ({ ...f, subject: e.target.value }))} />
          </label>
          <label className="block text-xs font-bold text-slate-500">متن پیام
            <textarea rows={4} className="input mt-1.5 resize-none" value={composeForm.content} onChange={(e) => setComposeForm((f) => ({ ...f, content: e.target.value }))} />
          </label>
        </div>
        <div className="mt-6 flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
          <Button variant="secondary" onClick={() => setComposeOpen(false)}>انصراف</Button>
          <Button onClick={() => sendMessageMutation.mutate()} loading={sendMessageMutation.isPending} disabled={!composeForm.recipientId || !composeForm.content.trim()}>
            <Icon name="send" size={14} /> ارسال
          </Button>
        </div>
      </Modal>
    </div>
  );
}
