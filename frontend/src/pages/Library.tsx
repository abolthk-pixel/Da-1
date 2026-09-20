import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { formatDate } from '@/utils/formatDateTime';
import { libraryApi } from '@/api/library';
import { studentsApi } from '@/api/students';
import { PageHeader } from '@/components/ui/PageHeader';
import JalaliDatePicker from '@/components/ui/JalaliDatePicker';
import { StatCard } from '@/components/ui/StatCard';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Badge } from '@/components/ui/Badge';
import { Modal } from '@/components/ui/Modal';
import { NumInput } from '@/components/ui/NumInput';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { EmptyState } from '@/components/ui/EmptyState';
import { TableSkeleton } from '@/components/ui/Skeleton';
import { useToast } from '@/components/ui/Toast';
import { Icon } from '@/components/icons/Icon';
import { useAppSelector } from '@/store/hooks';
import type { Book, BookCopy } from '@/types';
import clsx from 'clsx';

const LOAN_STATUS: Record<string, { label: string; color: 'gray' | 'blue' | 'green' | 'red' | 'amber' }> = {
  borrowed: { label: 'در امانت', color: 'blue' },
  returned: { label: 'بازگشته', color: 'green' },
  overdue: { label: 'تأخیر', color: 'red' },
  lost: { label: 'گم‌شده', color: 'amber' },
};

const COPY_STATUS: Record<string, { label: string; color: 'green' | 'blue' | 'amber' | 'red' | 'gray' }> = {
  available: { label: 'موجود', color: 'green' },
  borrowed: { label: 'در امانت', color: 'blue' },
  reserved: { label: 'رزرو', color: 'amber' },
  lost: { label: 'گم‌شده', color: 'red' },
  damaged: { label: 'آسیب‌دیده', color: 'gray' },
};

function Tabs({ tabs, active, onChange }: { tabs: { key: string; label: string }[]; active: string; onChange: (k: string) => void }) {
  return (
    <div className="mb-5 flex gap-1 overflow-x-auto rounded-xl border border-slate-200/70 dark:border-white/10 bg-white/70 dark:bg-slate-900/50 p-1 backdrop-blur-md">
      {tabs.map((t) => (
        <button key={t.key} onClick={() => onChange(t.key)} className={clsx('whitespace-nowrap rounded-lg px-4 py-2 text-sm font-bold transition-colors', active === t.key ? 'bg-primary text-white shadow-e2' : 'text-slate-500 hover:bg-slate-100 dark:hover:bg-white/5')}>
          {t.label}
        </button>
      ))}
    </div>
  );
}

/* ---------------- Recommendations (students) ---------------- */
function RecommendedSection() {
  const { data, isLoading } = useQuery({ queryKey: ['libraryRecommendations'], queryFn: libraryApi.recommendations });
  const recs = data?.data ?? [];
  if (isLoading) return null;
  if (recs.length === 0) return null;
  return (
    <Card className="mb-5 overflow-hidden">
      <div className="flex items-center gap-2 border-b border-slate-100 px-4 py-3 dark:border-white/5">
        <Icon name="book" size={16} className="text-secondary" />
        <h2 className="text-sm font-extrabold">پیشنهاد برای شما</h2>
        <span className="text-[11px] text-slate-400">بر اساس امانت‌های قبلی شما</span>
      </div>
      <div className="flex gap-3 overflow-x-auto p-4">
        {recs.map((b) => (
          <div key={b.id} className="min-w-44 max-w-44 shrink-0 rounded-xl border border-slate-100 p-3 dark:border-white/10">
            <h3 className="text-xs font-extrabold leading-5">{b.title}</h3>
            <p className="mt-0.5 text-[11px] text-slate-400">{b.BookAuthor?.name ?? 'نویسنده نامشخص'}</p>
            <p className="mt-1.5">
              <Badge color={(b.availableCopies ?? 0) > 0 ? 'green' : 'red'}>{(b.availableCopies ?? 0).toLocaleString('fa-IR')} نسخه موجود</Badge>
            </p>
          </div>
        ))}
      </div>
    </Card>
  );
}

/* ---------------- Catalog ---------------- */
function CatalogTab() {
  const toast = useToast();
  const qc = useQueryClient();
  const [q, setQ] = useState('');
  const [catId, setCatId] = useState<number | ''>('');
  const [open, setOpen] = useState(false);
  const [delId, setDelId] = useState<number | null>(null);
  const [detailBook, setDetailBook] = useState<Book | null>(null);
  const [form, setForm] = useState<Partial<Book>>({});
  const { data, isLoading } = useQuery({ queryKey: ['books', q, catId], queryFn: () => libraryApi.books({ q: q || undefined, categoryId: catId || undefined, limit: 60 }) });
  const authorsQuery = useQuery({ queryKey: ['bookAuthors'], queryFn: libraryApi.authors });
  const catsQuery = useQuery({ queryKey: ['bookCategories'], queryFn: libraryApi.categories });
  const detailQuery = useQuery({ queryKey: ['bookDetail', detailBook?.id], queryFn: () => libraryApi.book(detailBook!.id), enabled: !!detailBook?.id });

  const save = useMutation({
    mutationFn: () => (form.id ? libraryApi.updateBook(form.id, form) : libraryApi.createBook(form)),
    onSuccess: () => { toast.show(form.id ? 'کتاب به‌روزرسانی شد' : 'کتاب ثبت شد'); setOpen(false); setForm({}); qc.invalidateQueries({ queryKey: ['books'] }); qc.invalidateQueries({ queryKey: ['libraryDashboard'] }); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });
  const remove = useMutation({ mutationFn: libraryApi.removeBook, onSuccess: () => { toast.show('کتاب حذف شد'); setDelId(null); qc.invalidateQueries({ queryKey: ['books'] }); }, onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error') });

  const rows = data?.data ?? [];
  const detail = detailQuery.data?.data;
  const role = useAppSelector((s) => s.auth.user?.role);
  return (
    <>
      {role === 'student' && <RecommendedSection />}
      <div className="mb-4 flex flex-wrap items-center gap-2">
        <div className="relative flex-1 min-w-40">
          <Icon name="search" size={15} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400" />
          <input className="input !pr-9" placeholder="جست‌وجوی عنوان، نویسنده، ناشر یا شابک..." value={q} onChange={(e) => setQ(e.target.value)} />
        </div>
        <select className="input !w-auto" value={catId} onChange={(e) => setCatId(e.target.value ? Number(e.target.value) : '')}>
          <option value="">همه دسته‌ها</option>
          {(catsQuery.data?.data ?? []).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
        </select>
        <Button size="sm" onClick={() => { setForm({}); setOpen(true); }}><Icon name="plus" size={15} />کتاب جدید</Button>
      </div>

      {isLoading ? <Card><TableSkeleton cols={6} /></Card> : rows.length === 0 ? (
        <Card><EmptyState icon={<Icon name="book" size={32} />} title="کتابی یافت نشد" /></Card>
      ) : (
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
          {rows.map((b) => (
            <Card key={b.id} className="cursor-pointer overflow-hidden transition-shadow hover:shadow-e2" onClick={() => setDetailBook(b)}>
              <div className="flex gap-3 p-4">
                {b.coverUrl ? (
                  <img src={b.coverUrl} alt="" className="h-28 w-20 shrink-0 rounded-lg object-cover" />
                ) : (
                  <span className="flex h-28 w-20 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-primary/10 to-secondary/10 text-primary/40"><Icon name="book" size={28} /></span>
                )}
                <div className="min-w-0">
                  <h3 className="text-sm font-extrabold leading-6">{b.title}</h3>
                  <p className="mt-0.5 text-xs text-slate-400">{b.BookAuthor?.name ?? 'نویسنده نامشخص'}{b.publishYear ? ` • ${b.publishYear.toLocaleString('fa-IR')}` : ''}</p>
                  <div className="mt-2 flex flex-wrap gap-1.5">
                    <Badge color={b.availableCopies && b.availableCopies > 0 ? 'green' : 'red'}>{b.availableCopies?.toLocaleString('fa-IR') ?? '۰'} نسخه موجود</Badge>
                    {b.BookCategory && <Badge color="navy">{b.BookCategory.name}</Badge>}
                    {b.isDigital && <Badge color="blue">دیجیتال</Badge>}
                  </div>
                </div>
              </div>
              <div className="flex items-center justify-between border-t border-slate-100 px-4 py-2.5 dark:border-white/5">
                <span className="num text-[11px] text-slate-400">{b.isbn ? `شابک: ${b.isbn}` : b.shelf ? `قفسه: ${b.shelf}` : '—'}</span>
                <div className="flex gap-1" onClick={(e) => e.stopPropagation()}>
                  <Button size="sm" variant="ghost" onClick={() => { setForm(b); setOpen(true); }}><Icon name="edit" size={14} /></Button>
                  <Button size="sm" variant="ghost" onClick={() => setDelId(b.id)}><Icon name="trash" size={14} /></Button>
                </div>
              </div>
            </Card>
          ))}
        </div>
      )}

      {/* Book detail — copies management */}
      <Modal open={detailBook !== null} onClose={() => setDetailBook(null)} title={detail?.title ?? ''} size="lg">
        {detail && (
          <BookDetailBody book={detail} onChanged={() => { qc.invalidateQueries({ queryKey: ['bookDetail'] }); qc.invalidateQueries({ queryKey: ['books'] }); qc.invalidateQueries({ queryKey: ['loans'] }); }} />
        )}
      </Modal>

      <Modal open={open} onClose={() => setOpen(false)} title={form.id ? 'ویرایش کتاب' : 'کتاب جدید'} size="lg">
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <label className="block text-xs font-bold text-slate-500 sm:col-span-2">عنوان<span className="text-red-500">*</span><input className="input mt-1.5" value={form.title ?? ''} onChange={(e) => setForm({ ...form, title: e.target.value })} /></label>
          <label className="block text-xs font-bold text-slate-500">نویسنده
            <select className="input mt-1.5" value={form.authorId ?? ''} onChange={(e) => setForm({ ...form, authorId: e.target.value ? Number(e.target.value) : null })}>
              <option value="">—</option>
              {(authorsQuery.data?.data ?? []).map((a) => <option key={a.id} value={a.id}>{a.name}</option>)}
            </select></label>
          <label className="block text-xs font-bold text-slate-500">دسته‌بندی
            <select className="input mt-1.5" value={form.categoryId ?? ''} onChange={(e) => setForm({ ...form, categoryId: e.target.value ? Number(e.target.value) : null })}>
              <option value="">—</option>
              {(catsQuery.data?.data ?? []).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
            </select></label>
          <label className="block text-xs font-bold text-slate-500">شابک<input className="input mt-1.5" value={form.isbn ?? ''} onChange={(e) => setForm({ ...form, isbn: e.target.value })} /></label>
          <label className="block text-xs font-bold text-slate-500">تعداد نسخه<NumInput className="input mt-1.5" value={form.totalCopies ?? 1} onChange={(e) => setForm({ ...form, totalCopies: Number(e.target.value) })} /></label>
          <label className="block text-xs font-bold text-slate-500">ناشر<input className="input mt-1.5" value={form.publisher ?? ''} onChange={(e) => setForm({ ...form, publisher: e.target.value })} /></label>
          <label className="block text-xs font-bold text-slate-500">قفسه<input className="input mt-1.5" value={form.shelf ?? ''} onChange={(e) => setForm({ ...form, shelf: e.target.value })} /></label>
        </div>
        <div className="mt-6 flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
          <Button variant="secondary" onClick={() => setOpen(false)}>انصراف</Button>
          <Button onClick={() => save.mutate()} loading={save.isPending} disabled={!form.title?.trim()}>ذخیره</Button>
        </div>
      </Modal>
      <ConfirmDialog open={delId !== null} title="حذف کتاب" description="کتاب و تمام نسخه‌های آن حذف خواهند شد." confirmLabel="حذف" danger loading={remove.isPending} onConfirm={() => delId && remove.mutate(delId)} onCancel={() => setDelId(null)} />
    </>
  );
}

/* ---------------- Book detail body (copies) ---------------- */
function BookDetailBody({ book, onChanged }: { book: Book; onChanged: () => void }) {
  const toast = useToast();
  const qc = useQueryClient();
  const [addOpen, setAddOpen] = useState(false);
  const [addCode, setAddCode] = useState('');
  const [borrowCopy, setBorrowCopy] = useState<BookCopy | null>(null);
  const [borrowStudent, setBorrowStudent] = useState('');
  const [borrowDue, setBorrowDue] = useState(new Date(Date.now() + 14 * 86400000).toISOString().slice(0, 10));
  const studentsQuery = useQuery({ queryKey: ['studentOptions'], queryFn: () => studentsApi.options() });
  const copiesQuery = useQuery({ queryKey: ['bookCopies', book.id], queryFn: () => libraryApi.copies(book.id) });

  const addCopy = useMutation({
    mutationFn: () => libraryApi.addCopy(book.id, { copyCode: addCode || undefined }),
    onSuccess: () => { toast.show('نسخه اضافه شد'); setAddOpen(false); setAddCode(''); copiesQuery.refetch(); qc.invalidateQueries({ queryKey: ['books'] }); onChanged(); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });
  const setStatus = useMutation({
    mutationFn: (payload: { copyId: number; status: BookCopy['status'] }) => libraryApi.updateCopy(payload.copyId, { status: payload.status }),
    onSuccess: () => { toast.show('وضعیت نسخه به‌روزرسانی شد'); copiesQuery.refetch(); onChanged(); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });
  const borrowMut = useMutation({
    mutationFn: () => libraryApi.borrow({ copyId: borrowCopy!.id, studentId: Number(borrowStudent), dueDate: borrowDue }),
    onSuccess: () => { toast.show('امانت ثبت شد'); setBorrowCopy(null); setBorrowStudent(''); copiesQuery.refetch(); qc.invalidateQueries({ queryKey: ['loans'] }); onChanged(); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });

  const copies = copiesQuery.data?.data ?? [];
  return (
    <div className="space-y-4">
      <div className="flex flex-wrap gap-3 text-sm">
        <span className="text-xs text-slate-400">{book.BookAuthor?.name ?? 'نویسنده نامشخص'} {book.publishYear ? `• ${book.publishYear.toLocaleString('fa-IR')}` : ''}</span>
        {book.isbn && <span className="num text-xs text-slate-400">شابک: {book.isbn}</span>}
        {book.shelf && <span className="text-xs text-slate-400">قفسه: {book.shelf}</span>}
        <span className="text-xs text-slate-400">موجود: <b className="num">{book.availableCopies ?? 0}</b> از <b className="num">{book.totalCopies}</b></span>
      </div>
      {book.description && <p className="text-xs leading-6 text-slate-500">{book.description}</p>}

      <div>
        <div className="mb-2 flex items-center justify-between">
          <h3 className="text-sm font-extrabold">نسخه‌ها ({copies.length.toLocaleString('fa-IR')})</h3>
          <Button size="sm" variant="secondary" onClick={() => setAddOpen(true)}><Icon name="plus" size={14} />نسخه جدید</Button>
        </div>
        {copies.length === 0 ? <p className="text-xs text-slate-400">نسخه‌ای ثبت نشده است.</p> : (
          <table className="w-full text-right text-sm">
            <thead><tr>{['کد نسخه', 'وضعیت', 'در دست', ''].map((h) => <th key={h} className="border-b border-slate-200 px-3 py-2 text-[11px] font-bold text-slate-400 dark:border-white/10">{h}</th>)}</tr></thead>
            <tbody>
              {copies.map((c) => {
                const st = COPY_STATUS[c.status] || COPY_STATUS.available;
                const holder = (c.Loans ?? [])[0]?.Student?.User;
                return (
                  <tr key={c.id} className="border-b border-slate-100 dark:border-white/5 last:border-none">
                    <td className="num px-3 py-2 text-xs text-slate-500">{c.copyCode}</td>
                    <td className="px-3 py-2"><Badge color={st.color}>{st.label}</Badge></td>
                    <td className="px-3 py-2 text-xs text-slate-400">{holder ? `${holder.firstName} ${holder.lastName}` : '—'}</td>
                    <td className="px-3 py-2 text-left">
                      <div className="flex items-center justify-end gap-2">
                        {c.status === 'available' && <Button size="sm" variant="secondary" onClick={() => { setBorrowCopy(c); setBorrowStudent(''); }}>امانت</Button>}
                        {['available', 'lost', 'damaged'].includes(c.status) && (
                          <select
                            className="input !w-auto !py-1 text-[11px]"
                            value={c.status}
                            onChange={(e) => setStatus.mutate({ copyId: c.id, status: e.target.value as BookCopy['status'] })}
                          >
                            <option value="available">موجود</option>
                            <option value="lost">گم‌شده</option>
                            <option value="damaged">آسیب‌دیده</option>
                          </select>
                        )}
                      </div>
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        )}
      </div>

      <Modal open={addOpen} onClose={() => setAddOpen(false)} title="نسخه جدید">
        <label className="block text-xs font-bold text-slate-500">کد نسخه (برای بارکد/QR آماده است)
          <input className="input mt-1.5" value={addCode} onChange={(e) => setAddCode(e.target.value)} placeholder={book.isbn ? `مثلاً ${book.isbn}-C1` : 'خالی = خودکار'} /></label>
        <div className="mt-6 flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
          <Button variant="secondary" onClick={() => setAddOpen(false)}>انصراف</Button>
          <Button onClick={() => addCopy.mutate()} loading={addCopy.isPending}>افزودن</Button>
        </div>
      </Modal>

      <Modal open={borrowCopy !== null} onClose={() => setBorrowCopy(null)} title={`امانت — ${book.title} (${borrowCopy?.copyCode ?? ''})`}>
        <div className="space-y-4">
          <label className="block text-xs font-bold text-slate-500">دانش‌آموز<span className="text-red-500">*</span>
            <select className="input mt-1.5" value={borrowStudent} onChange={(e) => setBorrowStudent(e.target.value)}>
              <option value="">انتخاب کنید</option>
              {(studentsQuery.data?.data ?? []).map((s) => <option key={s.id} value={s.id}>{s.User?.firstName} {s.User?.lastName} — {s.Class?.className}</option>)}
            </select></label>
          <label className="block text-xs font-bold text-slate-500">سررسید<JalaliDatePicker className="mt-1.5" value={borrowDue} onChange={setBorrowDue} /></label>
          <div className="flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
            <Button variant="secondary" onClick={() => setBorrowCopy(null)}>انصراف</Button>
            <Button onClick={() => borrowMut.mutate()} loading={borrowMut.isPending} disabled={!borrowStudent}>ثبت امانت</Button>
          </div>
        </div>
      </Modal>
    </div>
  );
}

/* ---------------- Authors & categories ---------------- */
function ManageTab() {
  const toast = useToast();
  const qc = useQueryClient();
  const [authorForm, setAuthorForm] = useState<any>({});
  const [catForm, setCatForm] = useState<any>({});
  const [authorOpen, setAuthorOpen] = useState(false);
  const [catOpen, setCatOpen] = useState(false);
  const authorsQuery = useQuery({ queryKey: ['bookAuthors'], queryFn: libraryApi.authors });
  const catsQuery = useQuery({ queryKey: ['bookCategories'], queryFn: libraryApi.categories });

  const saveAuthor = useMutation({
    mutationFn: () => (authorForm.id ? libraryApi.updateAuthor(authorForm.id, authorForm) : libraryApi.createAuthor(authorForm)),
    onSuccess: () => { toast.show('نویسنده ثبت شد'); setAuthorOpen(false); setAuthorForm({}); qc.invalidateQueries({ queryKey: ['bookAuthors'] }); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });
  const delAuthor = useMutation({ mutationFn: libraryApi.removeAuthor, onSuccess: () => { toast.show('نویسنده حذف شد'); qc.invalidateQueries({ queryKey: ['bookAuthors'] }); }, onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error') });
  const saveCat = useMutation({
    mutationFn: () => (catForm.id ? libraryApi.updateCategory(catForm.id, catForm) : libraryApi.createCategory(catForm)),
    onSuccess: () => { toast.show('دسته‌بندی ثبت شد'); setCatOpen(false); setCatForm({}); qc.invalidateQueries({ queryKey: ['bookCategories'] }); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });
  const delCat = useMutation({ mutationFn: libraryApi.removeCategory, onSuccess: () => { toast.show('دسته‌بندی حذف شد'); qc.invalidateQueries({ queryKey: ['bookCategories'] }); }, onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error') });

  return (
    <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
      <Card className="overflow-hidden">
        <div className="flex items-center justify-between border-b border-slate-200 p-4 dark:border-white/10">
          <h3 className="font-extrabold">نویسندگان</h3>
          <Button size="sm" variant="secondary" onClick={() => { setAuthorForm({}); setAuthorOpen(true); }}><Icon name="plus" size={14} />نویسنده جدید</Button>
        </div>
        <table className="w-full text-right">
          <tbody>
            {(authorsQuery.data?.data ?? []).map((a) => (
              <tr key={a.id} className="border-b border-slate-100 dark:border-white/5 last:border-none">
                <td className="px-4 py-3 text-sm font-bold">{a.name}</td>
                <td className="px-4 py-3 text-xs text-slate-400">{a.bio ?? '—'}</td>
                <td className="px-4 py-3 text-left">
                  <div className="flex gap-1">
                    <Button size="sm" variant="ghost" onClick={() => { setAuthorForm(a); setAuthorOpen(true); }}><Icon name="edit" size={14} /></Button>
                    <Button size="sm" variant="ghost" onClick={() => delAuthor.mutate(a.id)}><Icon name="trash" size={14} /></Button>
                  </div>
                </td>
              </tr>
            ))}
            {(authorsQuery.data?.data ?? []).length === 0 && <tr><td className="p-10 text-center text-sm text-slate-400">نویسنده‌ای ثبت نشده</td></tr>}
          </tbody>
        </table>
      </Card>
      <Card className="overflow-hidden">
        <div className="flex items-center justify-between border-b border-slate-200 p-4 dark:border-white/10">
          <h3 className="font-extrabold">دسته‌بندی‌ها</h3>
          <Button size="sm" variant="secondary" onClick={() => { setCatForm({}); setCatOpen(true); }}><Icon name="plus" size={14} />دسته جدید</Button>
        </div>
        <table className="w-full text-right">
          <tbody>
            {(catsQuery.data?.data ?? []).map((c) => (
              <tr key={c.id} className="border-b border-slate-100 dark:border-white/5 last:border-none">
                <td className="px-4 py-3 text-sm font-bold">{c.name}</td>
                <td className="px-4 py-3 text-xs text-slate-400">{c.description ?? '—'}</td>
                <td className="px-4 py-3 text-left">
                  <div className="flex gap-1">
                    <Button size="sm" variant="ghost" onClick={() => { setCatForm(c); setCatOpen(true); }}><Icon name="edit" size={14} /></Button>
                    <Button size="sm" variant="ghost" onClick={() => delCat.mutate(c.id)}><Icon name="trash" size={14} /></Button>
                  </div>
                </td>
              </tr>
            ))}
            {(catsQuery.data?.data ?? []).length === 0 && <tr><td className="p-10 text-center text-sm text-slate-400">دسته‌ای ثبت نشده</td></tr>}
          </tbody>
        </table>
      </Card>

      <Modal open={authorOpen} onClose={() => setAuthorOpen(false)} title={authorForm.id ? 'ویرایش نویسنده' : 'نویسنده جدید'}>
        <div className="space-y-4">
          <label className="block text-xs font-bold text-slate-500">نام<input className="input mt-1.5" value={authorForm.name ?? ''} onChange={(e) => setAuthorForm({ ...authorForm, name: e.target.value })} /></label>
          <label className="block text-xs font-bold text-slate-500">درباره<input className="input mt-1.5" value={authorForm.bio ?? ''} onChange={(e) => setAuthorForm({ ...authorForm, bio: e.target.value })} /></label>
          <div className="flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
            <Button variant="secondary" onClick={() => setAuthorOpen(false)}>انصراف</Button>
            <Button onClick={() => saveAuthor.mutate()} loading={saveAuthor.isPending} disabled={!authorForm.name?.trim()}>ذخیره</Button>
          </div>
        </div>
      </Modal>
      <Modal open={catOpen} onClose={() => setCatOpen(false)} title={catForm.id ? 'ویرایش دسته‌بندی' : 'دسته‌بندی جدید'}>
        <div className="space-y-4">
          <label className="block text-xs font-bold text-slate-500">نام<input className="input mt-1.5" value={catForm.name ?? ''} onChange={(e) => setCatForm({ ...catForm, name: e.target.value })} /></label>
          <label className="block text-xs font-bold text-slate-500">توضیح<input className="input mt-1.5" value={catForm.description ?? ''} onChange={(e) => setCatForm({ ...catForm, description: e.target.value })} /></label>
          <div className="flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
            <Button variant="secondary" onClick={() => setCatOpen(false)}>انصراف</Button>
            <Button onClick={() => saveCat.mutate()} loading={saveCat.isPending} disabled={!catForm.name?.trim()}>ذخیره</Button>
          </div>
        </div>
      </Modal>
    </div>
  );
}

/* ---------------- Loans ---------------- */
function LoansTab() {
  const toast = useToast();
  const qc = useQueryClient();
  const [status, setStatus] = useState('');
  const [borrowOpen, setBorrowOpen] = useState(false);
  const [borrow, setBorrow] = useState<any>({ copyId: '', studentId: '' });
  const [copyForBook, setCopyForBook] = useState<any>(null);
  const { data, isLoading } = useQuery({ queryKey: ['loans', status], queryFn: () => libraryApi.loans({ status: status || undefined, limit: 100 }) });
  const studentsQuery = useQuery({ queryKey: ['studentOptions'], queryFn: () => studentsApi.options() });
  const booksQuery = useQuery({ queryKey: ['books', 'all'], queryFn: () => libraryApi.books({ limit: 100 }) });

  const borrowMut = useMutation({
    mutationFn: () => libraryApi.borrow({ copyId: Number(borrow.copyId), studentId: Number(borrow.studentId), dueDate: borrow.dueDate || new Date(Date.now() + 14 * 86400000).toISOString().slice(0, 10) }),
    onSuccess: () => { toast.show('امانت ثبت شد'); setBorrowOpen(false); setBorrow({ copyId: '', studentId: '' }); qc.invalidateQueries({ queryKey: ['loans'] }); qc.invalidateQueries({ queryKey: ['books'] }); qc.invalidateQueries({ queryKey: ['libraryDashboard'] }); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });
  const returnMut = useMutation({ mutationFn: libraryApi.returnBook, onSuccess: () => { toast.show('کتاب بازگردانده شد'); qc.invalidateQueries({ queryKey: ['loans'] }); qc.invalidateQueries({ queryKey: ['books'] }); qc.invalidateQueries({ queryKey: ['fines'] }); qc.invalidateQueries({ queryKey: ['libraryDashboard'] }); }, onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error') });
  const renewMut = useMutation({ mutationFn: libraryApi.renew, onSuccess: () => { toast.show('امانت تمدید شد'); qc.invalidateQueries({ queryKey: ['loans'] }); }, onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error') });
  const refresh = useMutation({ mutationFn: libraryApi.refreshOverdue, onSuccess: () => { toast.show('وضعیت تأخیرها به‌روزرسانی شد'); qc.invalidateQueries({ queryKey: ['loans'] }); qc.invalidateQueries({ queryKey: ['fines'] }); }, onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error') });

  const rows = data?.data ?? [];
  const availableBooks = (booksQuery.data?.data ?? []).filter((b) => (b.availableCopies ?? 0) > 0);

  return (
    <>
      <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
        <div className="flex gap-2 overflow-x-auto">
          {['', 'borrowed', 'overdue', 'returned'].map((s) => (
            <button key={s} onClick={() => setStatus(s)} className={clsx('rounded-lg px-3 py-1.5 text-xs font-bold', status === s ? 'bg-primary text-white' : 'bg-white/70 dark:bg-white/5 border border-slate-200 dark:border-white/10 text-slate-500')}>
              {s === '' ? 'همه' : LOAN_STATUS[s]?.label}
            </button>
          ))}
        </div>
        <div className="flex gap-2">
          <Button size="sm" variant="secondary" onClick={() => refresh.mutate()} loading={refresh.isPending}><Icon name="refresh" size={14} />به‌روزرسانی تأخیرها</Button>
          <Button size="sm" onClick={() => setBorrowOpen(true)}><Icon name="plus" size={15} />امانت جدید</Button>
        </div>
      </div>

      <Card className="overflow-hidden">
        {isLoading ? <TableSkeleton cols={6} /> : rows.length === 0 ? <EmptyState icon={<Icon name="book" size={32} />} title="امانتی ثبت نشده" /> : (
          <div className="overflow-x-auto">
            <table className="w-full text-right">
              <thead><tr>{['کتاب', 'دانش‌آموز', 'تاریخ امانت', 'سررسید', 'وضعیت', 'عملیات'].map((h) => <th key={h} scope="col" className="whitespace-nowrap border-b border-slate-200 dark:border-white/10 px-4 py-3 text-[11px] font-bold text-slate-400">{h}</th>)}</tr></thead>
              <tbody>
                {rows.map((l) => {
                  const st = LOAN_STATUS[l.status] || LOAN_STATUS.borrowed;
                  return (
                    <tr key={l.id} className="border-b border-slate-100 dark:border-white/5 last:border-none hover:bg-slate-50 dark:hover:bg-white/5">
                      <td className="px-4 py-3 text-sm font-bold">{l.BookCopy?.Book?.title ?? '—'}</td>
                      <td className="px-4 py-3 text-sm">{l.Student?.User ? `${l.Student.User.firstName} ${l.Student.User.lastName}` : '—'}</td>
                      <td className="num px-4 py-3 text-xs text-slate-400">{formatDate(l.loanDate)}</td>
                      <td className="num px-4 py-3 text-xs">{formatDate(l.dueDate)}</td>
                      <td className="px-4 py-3"><Badge color={st.color}>{st.label}</Badge>{l.fineAmount > 0 && <span className="num mr-1 text-[10px] text-red-500">جریمه {l.fineAmount.toLocaleString('fa-IR')}</span>}</td>
                      <td className="px-4 py-3">
                        <div className="flex gap-1">
                          {l.status === 'borrowed' && <Button size="sm" variant="secondary" onClick={() => returnMut.mutate(l.id)}>بازگشت</Button>}
                          {l.status === 'overdue' && <Button size="sm" variant="secondary" onClick={() => returnMut.mutate(l.id)}>بازگشت</Button>}
                          {l.status === 'borrowed' && <Button size="sm" variant="ghost" onClick={() => renewMut.mutate(l.id)}><Icon name="refresh" size={14} /></Button>}
                        </div>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        )}
      </Card>

      <Modal open={borrowOpen} onClose={() => setBorrowOpen(false)} title="امانت جدید">
        <div className="space-y-4">
          <label className="block text-xs font-bold text-slate-500">کتاب
            <select className="input mt-1.5" value={copyForBook?.id ?? ''} onChange={(e) => {
              const book = availableBooks.find((b) => b.id === Number(e.target.value));
              setCopyForBook(book);
              setBorrow({ ...borrow, copyId: '' });
            }}>
              <option value="">انتخاب کنید</option>
              {availableBooks.map((b) => <option key={b.id} value={b.id}>{b.title} ({b.availableCopies?.toLocaleString('fa-IR')} نسخه)</option>)}
            </select></label>
          {copyForBook && (
            <label className="block text-xs font-bold text-slate-500">نسخه
              <select className="input mt-1.5" value={borrow.copyId} onChange={(e) => setBorrow({ ...borrow, copyId: e.target.value })}>
                <option value="">انتخاب کنید</option>
                {(copyForBook.BookCopies ?? []).filter((c: any) => c.status === 'available').map((c: any) => <option key={c.id} value={c.id}>{c.copyCode}</option>)}
              </select></label>
          )}
          <label className="block text-xs font-bold text-slate-500">دانش‌آموز
            <select className="input mt-1.5" value={borrow.studentId} onChange={(e) => setBorrow({ ...borrow, studentId: e.target.value })}>
              <option value="">انتخاب کنید</option>
              {(studentsQuery.data?.data ?? []).map((s) => <option key={s.id} value={s.id}>{s.User?.firstName} {s.User?.lastName} — {s.Class?.className}</option>)}
            </select></label>
          <label className="block text-xs font-bold text-slate-500">سررسید<JalaliDatePicker className="mt-1.5" value={borrow.dueDate ?? new Date(Date.now() + 14 * 86400000).toISOString().slice(0, 10)} onChange={(v) => setBorrow({ ...borrow, dueDate: v })} /></label>
          <div className="flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
            <Button variant="secondary" onClick={() => setBorrowOpen(false)}>انصراف</Button>
            <Button onClick={() => borrowMut.mutate()} loading={borrowMut.isPending} disabled={!borrow.copyId || !borrow.studentId}>ثبت امانت</Button>
          </div>
        </div>
      </Modal>
    </>
  );
}

/* ---------------- Fines & reservations ---------------- */
function FinesTab() {
  const toast = useToast();
  const qc = useQueryClient();
  const [reserveOpen, setReserveOpen] = useState(false);
  const [reserve, setReserve] = useState<any>({ bookId: '', studentId: '' });
  const { data: fines } = useQuery({ queryKey: ['fines'], queryFn: libraryApi.fines });
  const { data: reservations } = useQuery({ queryKey: ['reservations'], queryFn: libraryApi.reservations });
  const booksQuery = useQuery({ queryKey: ['books', 'all'], queryFn: () => libraryApi.books({ limit: 100 }) });
  const studentsQuery = useQuery({ queryKey: ['studentOptions'], queryFn: () => studentsApi.options() });
  const markPaid = useMutation({ mutationFn: libraryApi.markFinePaid, onSuccess: () => { toast.show('جریمه تسویه شد'); qc.invalidateQueries({ queryKey: ['fines'] }); } });
  const cancel = useMutation({ mutationFn: libraryApi.cancelReservation, onSuccess: () => { toast.show('رزرو لغو شد'); qc.invalidateQueries({ queryKey: ['reservations'] }); } });
  const reserveMut = useMutation({
    mutationFn: () => libraryApi.reserve({ bookId: Number(reserve.bookId), studentId: Number(reserve.studentId) }),
    onSuccess: () => { toast.show('رزرو ثبت شد'); setReserveOpen(false); setReserve({ bookId: '', studentId: '' }); qc.invalidateQueries({ queryKey: ['reservations'] }); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });

  return (
    <div className="space-y-4">
      <div className="flex justify-end">
        <Button size="sm" onClick={() => setReserveOpen(true)}><Icon name="plus" size={15} />رزرو کتاب</Button>
      </div>
      <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <Card className="overflow-hidden">
          <div className="border-b border-slate-200 dark:border-white/10 p-4 font-extrabold">جریمه‌ها</div>
          <table className="w-full text-right">
            <tbody>
              {(fines?.data ?? []).map((f) => (
                <tr key={f.id} className="border-b border-slate-100 dark:border-white/5 last:border-none">
                  <td className="px-4 py-3 text-sm font-bold">{f.Student?.User ? `${f.Student.User.firstName} ${f.Student.User.lastName}` : '—'}</td>
                  <td className="px-4 py-3 text-xs text-slate-400">{f.Loan?.BookCopy?.Book?.title ? `«${f.Loan.BookCopy.Book.title}» — ` : ''}{f.reason ?? 'جریمه'}</td>
                  <td className="num px-4 py-3 text-sm font-extrabold text-red-500">{f.amount.toLocaleString('fa-IR')}</td>
                  <td className="px-4 py-3">{f.isPaid ? <Badge color="green">تسویه‌شده</Badge> : <Button size="sm" variant="secondary" onClick={() => markPaid.mutate(f.id)}>تسویه</Button>}</td>
                </tr>
              ))}
              {(fines?.data ?? []).length === 0 && <tr><td className="p-10 text-center text-sm text-slate-400">جریمه‌ای ثبت نشده</td></tr>}
            </tbody>
          </table>
        </Card>
        <Card className="overflow-hidden">
          <div className="border-b border-slate-200 dark:border-white/10 p-4 font-extrabold">رزروها</div>
          <table className="w-full text-right">
            <tbody>
              {(reservations?.data ?? []).map((r) => (
                <tr key={r.id} className="border-b border-slate-100 dark:border-white/5 last:border-none">
                  <td className="px-4 py-3 text-sm font-bold">{r.Book?.title ?? '—'}</td>
                  <td className="px-4 py-3 text-xs text-slate-400">{r.Student?.User ? `${r.Student.User.firstName} ${r.Student.User.lastName}` : '—'}</td>
                  <td className="px-4 py-3"><Badge color={r.status === 'waiting' ? 'amber' : r.status === 'fulfilled' ? 'green' : 'gray'}>{r.status === 'waiting' ? 'در انتظار' : r.status === 'fulfilled' ? 'تکمیل‌شده' : 'لغوشده'}</Badge></td>
                  <td className="px-4 py-3">{r.status === 'waiting' && <Button size="sm" variant="ghost" onClick={() => cancel.mutate(r.id)}><Icon name="x" size={14} /></Button>}</td>
                </tr>
              ))}
              {(reservations?.data ?? []).length === 0 && <tr><td className="p-10 text-center text-sm text-slate-400">رزروی ثبت نشده</td></tr>}
            </tbody>
          </table>
        </Card>
      </div>
      <Modal open={reserveOpen} onClose={() => setReserveOpen(false)} title="رزرو کتاب">
        <div className="space-y-4">
          <label className="block text-xs font-bold text-slate-500">کتاب
            <select className="input mt-1.5" value={reserve.bookId} onChange={(e) => setReserve({ ...reserve, bookId: e.target.value })}>
              <option value="">انتخاب کنید</option>
              {(booksQuery.data?.data ?? []).map((b) => <option key={b.id} value={b.id}>{b.title}</option>)}
            </select></label>
          <label className="block text-xs font-bold text-slate-500">دانش‌آموز
            <select className="input mt-1.5" value={reserve.studentId} onChange={(e) => setReserve({ ...reserve, studentId: e.target.value })}>
              <option value="">انتخاب کنید</option>
              {(studentsQuery.data?.data ?? []).map((s) => <option key={s.id} value={s.id}>{s.User?.firstName} {s.User?.lastName} — {s.Class?.className}</option>)}
            </select></label>
          <div className="flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
            <Button variant="secondary" onClick={() => setReserveOpen(false)}>انصراف</Button>
            <Button onClick={() => reserveMut.mutate()} loading={reserveMut.isPending} disabled={!reserve.bookId || !reserve.studentId}>ثبت رزرو</Button>
          </div>
        </div>
      </Modal>
    </div>
  );
}

/* ---------------- Members & analytics ---------------- */
function MembersTab() {
  const [q, setQ] = useState('');
  const { data } = useQuery({ queryKey: ['libMembers', q], queryFn: () => libraryApi.members({ q: q || undefined, limit: 50 }) });
  const { data: reports } = useQuery({ queryKey: ['libraryReports'], queryFn: libraryApi.reports });
  const r = reports?.data;
  return (
    <div className="space-y-4">
      {r && (
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
          <Card className="p-4">
            <h3 className="mb-2 text-xs font-bold text-slate-400">پرامانت‌ترین کتاب‌ها</h3>
            {(r.topBooks ?? []).length === 0 ? <p className="text-xs text-slate-400">داده‌ای نیست</p> : (
              <ul className="space-y-1.5 text-sm">{r.topBooks.map((b, i) => <li key={i} className="flex justify-between"><span className="font-bold">{b.title}</span><span className="num text-slate-400">{b.times} بار</span></li>)}</ul>
            )}
          </Card>
          <Card className="p-4">
            <h3 className="mb-2 text-xs font-bold text-slate-400">موجودی به تفکیک دسته</h3>                            <ul className="space-y-1.5 text-sm">{(r.categories ?? []).map((c) => <li key={c.category} className="flex justify-between"><span className="font-bold">{c.category}</span><span className="num text-slate-400">{c.count.toLocaleString('fa-IR')}</span></li>)}</ul>
          </Card>
          <Card className="p-4">
            <h3 className="mb-2 text-xs font-bold text-slate-400">شاخص‌ها</h3>
            <div className="space-y-2 text-sm">
              <p className="flex justify-between"><span>جریمه‌های وصول‌شده</span><b className="num text-emerald-600">{Math.round(r.finesCollected ?? 0).toLocaleString('fa-IR')}</b></p>
              <p className="flex justify-between"><span>امانت‌های تأخیردار</span><b className="num text-red-500">{(r.overdueCount ?? 0).toLocaleString('fa-IR')}</b></p>
            </div>
          </Card>
        </div>
      )}
      <div className="relative">
        <Icon name="search" size={15} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400" />
        <input className="input !pr-9" placeholder="جست‌وجوی عضو..." value={q} onChange={(e) => setQ(e.target.value)} />
      </div>
      <Card className="overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full text-right">
            <thead><tr>{['عضو', 'شماره دانش‌آموزی', 'امانت فعال', 'جریمه پرداخت‌نشده'].map((h) => <th key={h} scope="col" className="border-b border-slate-200 px-4 py-3 text-[11px] font-bold text-slate-400 dark:border-white/10">{h}</th>)}</tr></thead>
            <tbody>
              {(data?.data ?? []).map((m) => (
                <tr key={m.id} className="border-b border-slate-100 dark:border-white/5 last:border-none">
                  <td className="px-4 py-3 text-sm font-bold">{m.User?.firstName} {m.User?.lastName}</td>
                  <td className="num px-4 py-3 text-xs text-slate-400">{m.studentId}</td>
                  <td className="num px-4 py-3 text-sm">{(m.activeLoans ?? 0).toLocaleString('fa-IR')}</td>
                  <td className="num px-4 py-3 text-sm">{m.unpaidFines > 0 ? <span className="font-extrabold text-red-500">{m.unpaidFines.toLocaleString('fa-IR')}</span> : '—'}</td>
                </tr>
              ))}
              {(data?.data ?? []).length === 0 && <tr><td className="p-10 text-center text-sm text-slate-400">عضوی یافت نشد</td></tr>}
            </tbody>
          </table>
        </div>
      </Card>
    </div>
  );
}

export default function Library() {
  const role = useAppSelector((s) => s.auth.user?.role);
  const isAdmin = role === 'admin';
  const [tab, setTab] = useState('catalog');
  const { data: dash } = useQuery({ queryKey: ['libraryDashboard'], queryFn: libraryApi.dashboard });
  const d = dash?.data;
  return (
    <div>
      <PageHeader title="کتابخانه" subtitle="کاتالوگ کتاب، امانت‌ها و منابع دیجیتال" />
      {isAdmin && (
        <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-5">
          <StatCard label="کتاب‌ها" value={(d?.books ?? 0).toLocaleString('fa-IR')} icon={<Icon name="book" size={18} />} loading={!d} />
          <StatCard label="نسخه‌ها" value={(d?.copies ?? 0).toLocaleString('fa-IR')} icon={<Icon name="copy" size={18} />} loading={!d} />
          <StatCard label="در امانت" value={(d?.borrowed ?? 0).toLocaleString('fa-IR')} icon={<Icon name="clock" size={18} />} loading={!d} tone="blue" />
          <StatCard label="تأخیر" value={(d?.overdue ?? 0).toLocaleString('fa-IR')} icon={<Icon name="warning" size={18} />} loading={!d} tone="red" />
          <StatCard label="اعضا" value={(d?.members ?? 0).toLocaleString('fa-IR')} icon={<Icon name="users" size={18} />} loading={!d} tone="green" />
        </div>
      )}
      <Tabs
        tabs={[
          { key: 'catalog', label: 'کاتالوگ' },
          ...(isAdmin ? [
            { key: 'loans', label: 'امانت‌ها' },
            { key: 'fines', label: 'جریمه و رزرو' },
            { key: 'members', label: 'اعضا و آمار' },
            { key: 'manage', label: 'نویسندگان و دسته‌ها' },
          ] : []),
        ]}
        active={tab}
        onChange={setTab}
      />
      {tab === 'catalog' && <CatalogTab />}
      {tab === 'loans' && <LoansTab />}
      {tab === 'fines' && <FinesTab />}
      {tab === 'members' && <MembersTab />}
      {tab === 'manage' && <ManageTab />}
    </div>
  );
}
