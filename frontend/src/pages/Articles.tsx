import { useEffect, useRef, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { articlesApi } from '@/api/articles';
import { PageHeader } from '@/components/ui/PageHeader';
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
import { useLookupLabels } from '@/hooks/useLabels';
import type { Article, ArticleBlock } from '@/types';
import clsx from 'clsx';

// Badge color + filter-tab labels per article status. The Persian label for
// each ARTICLE row itself comes from the backend (`a.statusLabel`); only the
// filter tabs and badge colors stay client-side (pure UI concerns).
const STATUS_COLOR: Record<string, 'gray' | 'blue' | 'green' | 'amber'> = {
  draft: 'gray',
  published: 'green',
  scheduled: 'amber',
  archived: 'gray',
};

const STATUS_FILTERS: { value: string; label: string }[] = [
  { value: '', label: 'همه' },
  { value: 'draft', label: 'پیش‌نویس' },
  { value: 'published', label: 'منتشرشده' },
  { value: 'scheduled', label: 'زمان‌بندی‌شده' },
  { value: 'archived', label: 'بایگانی' },
];

const BLOCK_TYPES: { value: ArticleBlock['type']; label: string }[] = [
  { value: 'paragraph', label: 'پاراگراف' },
  { value: 'heading', label: 'تیتر' },
  { value: 'quote', label: 'نقل‌قول' },
  { value: 'image', label: 'تصویر' },
  { value: 'list', label: 'فهرست' },
  { value: 'callout', label: 'جعبه یادداشت' },
  { value: 'table', label: 'جدول' },
  { value: 'video', label: 'ویدیو' },
  { value: 'divider', label: 'جداکننده' },
];

const REACTIONS: { key: string; label: string; icon: any }[] = [
  { key: 'like', label: 'پسندیدم', icon: 'check' },
  { key: 'love', label: 'عالی', icon: 'heart' },
  { key: 'useful', label: 'مفید', icon: 'award' },
  { key: 'wow', label: 'وای', icon: 'star' },
];

function readingTimeMin(blocks: ArticleBlock[]) {
  const text = blocks.map((b) => b.text || (b.items || []).join(' ') || '').join(' ');
  return Math.max(1, Math.round(text.split(/\s+/).filter(Boolean).length / 200));
}

/* ---------------- Block renderer ---------------- */
function BlockView({ block }: { block: ArticleBlock }) {
  switch (block.type) {
    case 'heading':
      return <h3 className="mt-4 mb-2 text-lg font-extrabold text-slate-800 dark:text-white">{block.text}</h3>;
    case 'quote':
      return <blockquote className="mt-3 border-r-4 border-secondary bg-secondary/5 px-4 py-3 text-sm italic leading-8 text-slate-600 dark:text-slate-300">{block.text}</blockquote>;
    case 'image':
      return block.url ? (
        <figure className="mt-3">
          <img src={block.url} alt={block.caption || ''} className="max-h-80 w-full rounded-xl object-cover" loading="lazy" />
          {block.caption && <figcaption className="mt-1 text-center text-xs text-slate-400">{block.caption}</figcaption>}
        </figure>
      ) : null;
    case 'video':
      return block.url ? (
        <div className="mt-3 overflow-hidden rounded-xl">
          <video src={block.url} controls className="max-h-80 w-full" preload="metadata" />
        </div>
      ) : null;
    case 'list':
      return (
        <ul className="mt-3 list-inside space-y-1 text-sm leading-7 text-slate-600 dark:text-slate-300">
          {(block.items || []).map((it, i) => <li key={i} className="flex gap-2"><span className="text-secondary">•</span>{it}</li>)}
        </ul>
      );
    case 'callout':
      return (
        <div className={clsx('mt-3 rounded-xl border px-4 py-3 text-sm font-semibold leading-7', block.tone === 'warning' ? 'border-amber-300 bg-amber-50 text-amber-800 dark:bg-amber-500/10 dark:text-amber-300' : block.tone === 'success' ? 'border-emerald-300 bg-emerald-50 text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-300' : 'border-secondary/30 bg-secondary/5 text-slate-600 dark:text-slate-300')}>
          {block.text}
        </div>
      );
    case 'table':
      return block.rows?.length ? (
        <div className="mt-3 overflow-x-auto rounded-xl border border-slate-200 dark:border-white/10">
          <table className="w-full text-right text-sm">
            <tbody>
              {block.rows.map((row, ri) => (
                <tr key={ri} className={ri === 0 ? 'bg-slate-50 font-extrabold dark:bg-white/5' : 'border-t border-slate-100 dark:border-white/5'}>
                  {row.map((cell, ci) => <td key={ci} className="px-3 py-2">{cell}</td>)}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      ) : null;
    case 'divider':
      return <hr className="my-4 border-slate-200 dark:border-white/10" />;
    default:
      return <p className="mt-2 text-sm leading-8 text-slate-600 dark:text-slate-300">{block.text}</p>;
  }
}

/* ---------------- Reader ---------------- */
function ReaderModal({ article, onClose }: { article: Article; onClose: () => void }) {
  const toast = useToast();
  const qc = useQueryClient();
  const role = useAppSelector((s) => s.auth.user?.role);
  const contentRef = useRef<HTMLDivElement>(null);
  const [comment, setComment] = useState('');
  const [bookmarked, setBookmarked] = useState(!!article.bookmarked);
  const [progress, setProgress] = useState(0);
  const [myReaction, setMyReaction] = useState<string | null>(article.myReaction ?? null);
  const [reactionCounts, setReactionCounts] = useState<Record<string, number>>(article.reactionCounts ?? {});
  const { data: comments } = useQuery({ queryKey: ['articleComments', article.id], queryFn: () => articlesApi.comments(article.id) });
  const { data: related } = useQuery({ queryKey: ['articleRelated', article.id], queryFn: () => articlesApi.related(article.id) });
  const { data: authorProfile } = useQuery({ queryKey: ['articleAuthor', article.authorId], queryFn: () => articlesApi.author(article.authorId!), enabled: !!article.authorId });

  // Reading progress bar — % of the article scrolled into view.
  useEffect(() => {
    const el = contentRef.current;
    if (!el) return;
    const onScroll = () => {
      const rect = el.getBoundingClientRect();
      const total = rect.height - window.innerHeight + 120;
      if (total <= 0) return;
      const scrolled = Math.max(0, Math.min(1, (window.innerHeight - rect.top) / total));
      setProgress(Math.round(scrolled * 100));
    };
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();
    return () => window.removeEventListener('scroll', onScroll);
  }, [article.id]);

  const bookmark = useMutation({
    mutationFn: () => articlesApi.toggleBookmark(article.id),
    onSuccess: (r: any) => { setBookmarked(r?.data?.bookmarked); qc.invalidateQueries({ queryKey: ['articles'] }); },
  });
  const react = useMutation({
    mutationFn: (reaction: string) => articlesApi.react(article.id, reaction),
    onSuccess: (r: any) => {
      const prev = myReaction;
      const next = r?.data?.reaction ?? null;
      if (prev && prev !== next) setReactionCounts((c) => ({ ...c, [prev]: Math.max(0, (c[prev] || 1) - 1) }));
      if (next) setReactionCounts((c) => ({ ...c, [next]: (c[next] || 0) + 1 }));
      setMyReaction(next);
    },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });
  const addComment = useMutation({
    mutationFn: () => articlesApi.addComment(article.id, comment),
    onSuccess: () => { setComment(''); qc.invalidateQueries({ queryKey: ['articleComments', article.id] }); toast.show('نظر ثبت شد'); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });
  const removeComment = useMutation({
    mutationFn: articlesApi.deleteComment,
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['articleComments', article.id] }); },
  });

  const canModerate = role === 'admin';
  return (
    <Modal open onClose={onClose} title="" size="lg">
      {/* reading progress */}
      <div className="fixed inset-x-0 top-0 z-[200] h-1 bg-slate-100 dark:bg-white/10">
        <div className="h-full bg-secondary transition-all" style={{ width: `${progress}%` }} />
      </div>
      <div className="-m-6 mb-4 overflow-hidden rounded-t-2xl">
        {article.coverImage ? <img src={article.coverImage} alt="" className="h-44 w-full object-cover" /> : <div className="h-24 bg-gradient-to-l from-primary to-secondary" />}
      </div>
      <div className="flex items-start justify-between gap-3">
        <div>
          <div className="mb-1 flex flex-wrap gap-2">
            {article.ArticleCategory && <Badge color="navy">{article.ArticleCategory.name}</Badge>}
            {article.status === 'published' && <Badge color="green">منتشرشده</Badge>}
            <Badge color="gray">{article.readingTime || readingTimeMin(article.content)} دقیقه مطالعه</Badge>
          </div>
          <h2 className="text-xl font-extrabold leading-9 text-slate-800 dark:text-white">{article.title}</h2>
          <p className="mt-1 text-xs text-slate-400">
            {article.author ? `${article.author.firstName} ${article.author.lastName}` : '—'} • {(article.viewCount ?? 0).toLocaleString('fa-IR')} بازدید
          </p>
        </div>
        <div className="flex shrink-0 items-center gap-1">
          <button onClick={() => bookmark.mutate()} aria-label="نشان کردن" className={clsx('rounded-lg p-2 transition-colors', bookmarked ? 'text-amber-500' : 'text-slate-400 hover:bg-slate-100 dark:hover:bg-white/5')}>
            <Icon name="bookmark" size={20} />
          </button>
          <button
            onClick={() => { navigator.clipboard?.writeText(window.location.href); toast.show('لینک کپی شد'); }}
            aria-label="اشتراک‌گذاری"
            className="rounded-lg p-2 text-slate-400 hover:bg-slate-100 dark:hover:bg-white/5"
          >
            <Icon name="link" size={18} />
          </button>
        </div>
      </div>

      {/* reactions */}
      <div className="mt-3 flex flex-wrap gap-2">
        {REACTIONS.map((r) => {
          const active = myReaction === r.key;
          return (
            <button
              key={r.key}
              onClick={() => react.mutate(r.key)}
              className={clsx('flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-xs font-bold transition-colors', active ? 'border-secondary bg-secondary/10 text-secondary' : 'border-slate-200 text-slate-500 hover:border-secondary/40 dark:border-white/10')}
            >
              <Icon name={r.icon as any} size={13} />
              {r.label}
              <span className="num opacity-70">{((reactionCounts[r.key] ?? 0) || 0).toLocaleString('fa-IR')}</span>
            </button>
          );
        })}
      </div>

      {article.excerpt && <p className="mt-3 rounded-xl bg-slate-50 px-4 py-3 text-sm font-semibold leading-7 text-slate-500 dark:bg-white/5">{article.excerpt}</p>}
      <div ref={contentRef} className="mt-3">
        {(article.content ?? []).map((b, i) => <BlockView key={i} block={b} />)}
      </div>

      {/* author card */}
      {authorProfile?.data?.author && (
        <div className="mt-6 flex items-center gap-3 rounded-2xl border border-slate-200 p-4 dark:border-white/10">
          <span className="flex h-12 w-12 items-center justify-center rounded-full bg-primary text-lg font-extrabold text-white">
            {authorProfile.data.author.firstName.charAt(0)}
          </span>
          <div className="flex-1">
            <p className="text-sm font-extrabold">{authorProfile.data.author.firstName} {authorProfile.data.author.lastName}</p>
            <p className="text-xs text-slate-400">
              {(authorProfile.data.articleCount ?? 0).toLocaleString('fa-IR')} مقاله • {(authorProfile.data.totalViews ?? 0).toLocaleString('fa-IR')} بازدید
            </p>
          </div>
        </div>
      )}

      {/* related */}
      {(related?.data ?? []).length > 0 && (
        <div className="mt-6">
          <h3 className="mb-3 font-extrabold">مقالات مرتبط</h3>
          <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
            {(related?.data ?? []).slice(0, 4).map((a) => (
              <button key={a.id} onClick={() => { onClose(); window.location.hash = ''; setTimeout(() => document.dispatchEvent(new CustomEvent('openArticle', { detail: a })), 0); }} className="rounded-xl border border-slate-200 p-3 text-right hover:border-secondary dark:border-white/10">
                <p className="line-clamp-2 text-sm font-bold hover:text-secondary">{a.title}</p>
                <p className="mt-1 text-[11px] text-slate-400">{a.author ? `${a.author.firstName} ${a.author.lastName}` : ''} • {(a.viewCount ?? 0).toLocaleString('fa-IR')} بازدید</p>
              </button>
            ))}
          </div>
        </div>
      )}

      <div className="mt-6 border-t border-slate-200 pt-4 dark:border-white/10">
        <h3 className="mb-3 font-extrabold">نظرات</h3>
        {article.isCommentable && (
          <div className="mb-4 flex gap-2">
            <input className="input flex-1" value={comment} onChange={(e) => setComment(e.target.value)} placeholder="دیدگاه خود را بنویسید..." />
            <Button size="sm" onClick={() => addComment.mutate()} loading={addComment.isPending} disabled={!comment.trim()}><Icon name="send" size={14} /></Button>
          </div>
        )}
        <div className="space-y-3">
          {(comments?.data ?? []).map((c) => (
            <div key={c.id} className="flex items-start justify-between gap-2 rounded-xl bg-slate-50 px-3 py-2.5 dark:bg-white/5">
              <div>
                <p className="text-xs font-extrabold text-slate-600 dark:text-slate-300">{c.commenter ? `${c.commenter.firstName} ${c.commenter.lastName}` : 'کاربر'}</p>
                <p className="mt-0.5 text-sm leading-6 text-slate-500 dark:text-slate-400">{c.content}</p>
              </div>
              {canModerate && <Button size="sm" variant="ghost" onClick={() => removeComment.mutate(c.id)}><Icon name="trash" size={14} /></Button>}
            </div>
          ))}
          {(comments?.data ?? []).length === 0 && <p className="text-center text-xs text-slate-400">هنوز نظری ثبت نشده</p>}
        </div>
      </div>
    </Modal>
  );
}

/* ---------------- Editor ---------------- */
function EditorModal({ article, onClose }: { article: Article | null; onClose: () => void }) {
  const toast = useToast();
  const qc = useQueryClient();
  const labels = useLookupLabels();
  const [title, setTitle] = useState(article?.title ?? '');
  const [excerpt, setExcerpt] = useState(article?.excerpt ?? '');
  const [categoryId, setCategoryId] = useState<number | ''>(article?.categoryId ?? '');
  const [coverImage, setCoverImage] = useState(article?.coverImage ?? '');
  const [status, setStatus] = useState(article?.status ?? 'draft');
  const [scheduledAt, setScheduledAt] = useState(article?.scheduledAt?.slice(0, 16) ?? '');
  const [blocks, setBlocks] = useState<ArticleBlock[]>(article?.content?.length ? article.content : [{ type: 'paragraph', text: '' }]);
  const [suggestions, setSuggestions] = useState<{ suggestedTitle: string; suggestedTags: string[]; suggestedExcerpt: string } | null>(null);

  const { data: categories } = useQuery({ queryKey: ['articleCategories'], queryFn: articlesApi.categories });
  const { data: tags } = useQuery({ queryKey: ['articleTags'], queryFn: articlesApi.tags });
  const [tagIds, setTagIds] = useState<number[]>(article?.ArticleTags?.map((t) => t.id) ?? []);

  const suggest = useMutation({
    mutationFn: () => articlesApi.suggest({ title, content: blocks }),
    onSuccess: (r: any) => {
      setSuggestions(r?.data ?? null);
      if (!title.trim()) setTitle(r?.data?.suggestedTitle ?? '');
      if (!excerpt.trim()) setExcerpt(r?.data?.suggestedExcerpt ?? '');
      toast.show('پیشنهادها آماده شد');
    },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });

  const save = useMutation({
    mutationFn: () => {
      const payload: any = {
        title, excerpt, categoryId: categoryId || null, coverImage, content: blocks,
        status, tagIds,
      };
      if (status === 'scheduled') payload.scheduledAt = scheduledAt || null;
      return article ? articlesApi.update(article.id, payload) : articlesApi.create(payload);
    },
    onSuccess: () => {
      toast.show(article ? 'مقاله به‌روزرسانی شد' : 'مقاله ایجاد شد');
      qc.invalidateQueries({ queryKey: ['articles'] });
      onClose();
    },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });

  function updateBlock(i: number, patch: Partial<ArticleBlock>) {
    setBlocks((prev) => prev.map((b, idx) => (idx === i ? { ...b, ...patch } : b)));
  }
  function addBlock() {
    setBlocks((prev) => [...prev, { type: 'paragraph', text: '' }]);
  }
  function removeBlock(i: number) {
    setBlocks((prev) => prev.filter((_, idx) => idx !== i));
  }

  return (
    <Modal open onClose={onClose} title={article ? 'ویرایش مقاله' : 'مقاله جدید'} size="lg">
      <div className="space-y-3">
        <input className="input w-full text-lg font-extrabold" value={title} onChange={(e) => setTitle(e.target.value)} placeholder="عنوان مقاله" />
        <div className="grid grid-cols-2 gap-3">
          <label className="block text-xs font-bold text-slate-500">دسته‌بندی
            <select className="input mt-1.5" value={categoryId} onChange={(e) => setCategoryId(e.target.value ? Number(e.target.value) : '')}>
              <option value="">بدون دسته</option>
              {(categories?.data ?? []).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
            </select></label>
          <label className="block text-xs font-bold text-slate-500">وضعیت
            <select className="input mt-1.5" value={status} onChange={(e) => setStatus(e.target.value as any)}>
              {Object.entries(labels?.articleStatuses ?? {}).map(([v, l]) => <option key={v} value={v}>{l}</option>)}
            </select></label>
        </div>
        {status === 'scheduled' && (
          <label className="block text-xs font-bold text-slate-500">زمان انتشار
            <input type="datetime-local" className="input mt-1.5" value={scheduledAt} onChange={(e) => setScheduledAt(e.target.value)} />
          </label>
        )}
        <input className="input w-full" value={coverImage} onChange={(e) => setCoverImage(e.target.value)} placeholder="آدرس تصویر جلد (اختیاری)" />
        <textarea className="input w-full" rows={2} value={excerpt} onChange={(e) => setExcerpt(e.target.value)} placeholder="خلاصه مقاله (اختیاری)" />

        {/* intelligent suggestions */}
        <Button size="sm" variant="secondary" onClick={() => suggest.mutate()} loading={suggest.isPending}>
          <Icon name="star" size={14} />پیشنهاد عنوان و برچسب
        </Button>
        {suggestions && (
          <div className="rounded-xl border border-secondary/30 bg-secondary/5 p-3 text-xs">
            <p><b>عنوان پیشنهادی:</b> {suggestions.suggestedTitle || '—'}</p>
            <p className="mt-1"><b>برچسب‌ها:</b> {suggestions.suggestedTags.length ? suggestions.suggestedTags.join('، ') : '—'}</p>
            <p className="mt-1"><b>خلاصه:</b> {suggestions.suggestedExcerpt || '—'}</p>
          </div>
        )}

        {/* tags */}
        <div className="flex flex-wrap gap-1.5">
          {(tags?.data ?? []).map((t) => {
            const active = tagIds.includes(t.id);
            return (
              <button key={t.id} onClick={() => setTagIds((ids) => (active ? ids.filter((x) => x !== t.id) : [...ids, t.id]))} className={clsx('rounded-full border px-2.5 py-1 text-[11px] font-bold', active ? 'border-secondary bg-secondary/10 text-secondary' : 'border-slate-200 text-slate-500 dark:border-white/10')}>
                {t.name}
              </button>
            );
          })}
        </div>

        <div className="space-y-2">
          {blocks.map((b, i) => (
            <div key={i} className="rounded-xl border border-slate-200 bg-slate-50/60 p-2 dark:border-white/10 dark:bg-white/5">
              <div className="flex items-center gap-1.5">
                <select className="input !w-auto !py-1 text-xs" value={b.type} onChange={(e) => updateBlock(i, { type: e.target.value as ArticleBlock['type'] })}>
                  {BLOCK_TYPES.map((t) => <option key={t.value} value={t.value}>{t.label}</option>)}
                </select>
                <button onClick={() => removeBlock(i)} aria-label="حذف بلوک" className="mr-auto rounded p-1 text-slate-400 hover:text-red-500"><Icon name="trash" size={14} /></button>
              </div>
              {b.type === 'image' || b.type === 'video' ? (
                <div className="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2">
                  <input className="input" value={b.url ?? ''} onChange={(e) => updateBlock(i, { url: e.target.value })} placeholder={b.type === 'image' ? 'آدرس تصویر' : 'آدرس ویدیو'} />
                  <input className="input" value={b.caption ?? ''} onChange={(e) => updateBlock(i, { caption: e.target.value })} placeholder="توضیح (اختیاری)" />
                </div>
              ) : b.type === 'list' ? (
                <textarea
                  className="input mt-2 w-full"
                  rows={2}
                  value={(b.items || []).join('\n')}
                  onChange={(e) => updateBlock(i, { items: e.target.value.split('\n').filter(Boolean) })}
                  placeholder={'هر گزینه در یک خط'}
                />
              ) : b.type === 'table' ? (
                <div className="mt-2">
                  <textarea
                    className="input w-full"
                    rows={3}
                    value={(b.rows || []).map((r) => r.join('\t')).join('\n')}
                    onChange={(e) => updateBlock(i, { rows: e.target.value.split('\n').map((line) => line.split('\t')) })}
                    placeholder={'سلول‌ها را با Tab جدا کنید (خط اول = سربرگ)\nردیف ۱\tردیف ۲\tردیف ۳'}
                  />
                </div>
              ) : b.type === 'callout' ? (
                <div className="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-[1fr_auto]">
                  <input className="input" value={b.text ?? ''} onChange={(e) => updateBlock(i, { text: e.target.value })} placeholder="متن جعبه" />
                  <select className="input !w-auto" value={b.tone ?? 'info'} onChange={(e) => updateBlock(i, { tone: e.target.value as any })}>
                    <option value="info">اطلاع</option><option value="warning">هشدار</option><option value="success">موفقیت</option>
                  </select>
                </div>
              ) : (
                <textarea
                  className="input mt-2 w-full"
                  rows={b.type === 'heading' ? 1 : 2}
                  value={b.text ?? ''}
                  onChange={(e) => updateBlock(i, { text: e.target.value })}
                  placeholder="متن..."
                />
              )}
            </div>
          ))}
        </div>
        <Button size="sm" variant="secondary" onClick={addBlock}><Icon name="plus" size={14} />افزودن بلوک</Button>
      </div>
      <div className="mt-6 flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-white/10">
        <Button variant="secondary" onClick={onClose}>انصراف</Button>
        <Button onClick={() => save.mutate()} loading={save.isPending} disabled={!title.trim()}>{status === 'published' ? 'ذخیره و انتشار' : 'ذخیره'}</Button>
      </div>
    </Modal>
  );
}

/* ---------------- Main page ---------------- */
export default function Articles() {
  const toast = useToast();
  const qc = useQueryClient();
  const role = useAppSelector((s) => s.auth.user?.role);
  const canWrite = role === 'admin' || role === 'teacher';
  const [view, setView] = useState<'read' | 'manage'>('read');
  const [tab, setTab] = useState<'latest' | 'trending' | 'bookmarks'>('latest');
  const [filter, setFilter] = useState('');
  const [categoryFilter, setCategoryFilter] = useState<number | ''>('');
  const [q, setQ] = useState('');
  const [reading, setReading] = useState<Article | null>(null);
  const [editing, setEditing] = useState<Article | null | 'new'>(null);
  const [delId, setDelId] = useState<number | null>(null);

  const { data, isLoading } = useQuery({
    queryKey: ['articles', view, filter, tab, categoryFilter, q],
    queryFn: () => {
      if (view === 'read') {
        if (tab === 'bookmarks') return articlesApi.myBookmarks().then((r) => ({ data: r.data, pagination: { total: r.data.length } } as any));
        return articlesApi.list({ sort: tab === 'trending' ? 'trending' : undefined, categoryId: categoryFilter || undefined, q: q || undefined, limit: 30 });
      }
      return articlesApi.list({ status: filter || undefined, limit: 50 });
    },
  });
  const featuredQuery = useQuery({ queryKey: ['articles', 'featured'], queryFn: () => articlesApi.list({ featured: true, limit: 4 }), enabled: view === 'read' });
  const categoriesQuery = useQuery({ queryKey: ['articleCategories'], queryFn: articlesApi.categories });

  // Open related articles (dispatched from reader).
  useEffect(() => {
    const handler = (e: any) => setReading(e.detail);
    document.addEventListener('openArticle', handler);
    return () => document.removeEventListener('openArticle', handler);
  }, []);

  const publish = useMutation({ mutationFn: articlesApi.publish, onSuccess: () => { toast.show('مقاله منتشر شد'); qc.invalidateQueries({ queryKey: ['articles'] }); }, onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error') });
  const remove = useMutation({ mutationFn: articlesApi.remove, onSuccess: () => { toast.show('مقاله حذف شد'); setDelId(null); qc.invalidateQueries({ queryKey: ['articles'] }); }, onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error') });

  const rows: Article[] = data?.data ?? [];
  const featured: Article[] = featuredQuery.data?.data ?? [];

  return (
    <div>
      <PageHeader
        title="مرکز دانش"
        subtitle="مقاله‌ها، راهنماها و دانستنی‌های مدرسه"
        actions={
          canWrite && (
            <div className="flex gap-2">
              <Button size="sm" variant={view === 'read' ? 'secondary' : 'primary'} onClick={() => setView(view === 'read' ? 'manage' : 'read')}>
                {view === 'read' ? 'مدیریت مقالات' : 'نمای خواننده'}
              </Button>
              <Button size="sm" onClick={() => setEditing('new')}><Icon name="plus" size={15} />مقاله جدید</Button>
            </div>
          )
        }
      />

      {view === 'read' ? (
        <>
          {featured.length > 0 && (
            <div className="mb-6">
              <h2 className="mb-3 flex items-center gap-2 text-sm font-extrabold text-slate-500"><Icon name="star" size={16} className="text-amber-500" />ویژه</h2>
              <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                {featured.slice(0, 2).map((a) => (
                  <button key={a.id} onClick={() => setReading(a)} className="group overflow-hidden rounded-2xl border border-slate-200/70 bg-white/70 text-right shadow-e2 transition-shadow hover:shadow-e3 dark:border-white/10 dark:bg-slate-900/50">
                    {a.coverImage && <img src={a.coverImage} alt="" className="h-40 w-full object-cover" />}
                    <div className="p-4">
                      <h3 className="font-extrabold leading-7 group-hover:text-secondary">{a.title}</h3>
                      <p className="mt-1 line-clamp-2 text-xs leading-6 text-slate-400">{a.excerpt}</p>
                    </div>
                  </button>
                ))}
              </div>
            </div>
          )}

          {/* filters */}
          <div className="mb-4 flex flex-wrap items-center gap-2">
            {([['latest', 'جدیدترین'], ['trending', 'پرطرفدارترین'], ['bookmarks', 'نشان‌شده']] as const).map(([k, l]) => (
              <button key={k} onClick={() => setTab(k)} className={clsx('rounded-lg px-3 py-1.5 text-xs font-bold', tab === k ? 'bg-primary text-white' : 'bg-white/70 border border-slate-200 text-slate-500 dark:bg-white/5 dark:border-white/10')}>{l}</button>
            ))}
            <select className="input !w-auto !py-1 text-[11px]" value={categoryFilter} onChange={(e) => setCategoryFilter(e.target.value ? Number(e.target.value) : '')}>
              <option value="">همه‌ی دسته‌ها</option>
              {(categoriesQuery.data?.data ?? []).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
            </select>
            <div className="relative mr-auto">
              <Icon name="search" size={14} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400" />
              <input className="input !pr-9 !py-1.5 text-xs" placeholder="جست‌وجو..." value={q} onChange={(e) => setQ(e.target.value)} />
            </div>
          </div>

          {isLoading ? (
            <div className="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
              {Array.from({ length: 6 }).map((_, i) => <Skeleton key={i} className="h-44" />)}
            </div>
          ) : rows.length === 0 ? (
            <Card><EmptyState icon={<Icon name="article" size={32} />} title="مقاله‌ای منتشر نشده" /></Card>
          ) : (
            <div className="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
              {rows.map((a) => (
                <button key={a.id} onClick={() => setReading(a)} className="group overflow-hidden rounded-2xl border border-slate-200/70 bg-white/70 text-right shadow-e2 transition-shadow hover:shadow-e3 dark:border-white/10 dark:bg-slate-900/50">
                  {a.coverImage ? <img src={a.coverImage} alt="" className="h-36 w-full object-cover" /> : <div className="flex h-36 items-center justify-center bg-gradient-to-br from-primary/5 to-secondary/10 text-primary/40"><Icon name="article" size={40} /></div>}
                  <div className="p-4">
                    <div className="mb-1.5 flex flex-wrap gap-1.5">
                      {a.ArticleCategory && <Badge color="navy">{a.ArticleCategory.name}</Badge>}
                      <Badge color="gray">{a.readingTime} دقیقه</Badge>
                    </div>
                    <h3 className="text-sm font-extrabold leading-6 group-hover:text-secondary">{a.title}</h3>
                    <p className="mt-1 line-clamp-2 text-xs leading-6 text-slate-400">{a.excerpt}</p>
                    <p className="mt-2 text-[11px] text-slate-400">{a.author ? `${a.author.firstName} ${a.author.lastName}` : '—'} • {(a.viewCount ?? 0).toLocaleString('fa-IR')} بازدید</p>
                  </div>
                </button>
              ))}
            </div>
          )}
        </>
      ) : (
        <Card className="overflow-hidden">
          <div className="flex flex-wrap gap-2 border-b border-slate-200 p-3 dark:border-white/10">
            {STATUS_FILTERS.map((f) => (
              <button key={f.value} onClick={() => setFilter(f.value)} className={clsx('rounded-lg px-3 py-1.5 text-xs font-bold', filter === f.value ? 'bg-primary text-white' : 'bg-slate-100 text-slate-500 dark:bg-white/5')}>
                {f.label}
              </button>
            ))}
          </div>
          <table className="w-full text-right">
            <thead><tr>{['عنوان', 'دسته', 'بازدید', 'وضعیت', 'عملیات'].map((h) => <th key={h} scope="col" className="border-b border-slate-200 px-4 py-3 text-[11px] font-bold text-slate-400 dark:border-white/10">{h}</th>)}</tr></thead>
            <tbody>
              {rows.map((a) => {
                const st = { label: a.statusLabel ?? a.status, color: STATUS_COLOR[a.status] ?? 'gray' };
                return (
                  <tr key={a.id} className="border-b border-slate-100 last:border-none dark:border-white/5">
                    <td className="max-w-[280px] truncate px-4 py-3 text-sm font-bold">{a.title}</td>
                    <td className="px-4 py-3 text-xs text-slate-400">{a.ArticleCategory?.name ?? '—'}</td>
                    <td className="num px-4 py-3 text-sm">{(a.viewCount ?? 0).toLocaleString('fa-IR')}</td>
                    <td className="px-4 py-3"><Badge color={st.color}>{st.label}</Badge></td>
                    <td className="px-4 py-3">
                      <div className="flex gap-1">
                        {a.status === 'draft' && <Button size="sm" variant="secondary" onClick={() => publish.mutate(a.id)}>انتشار</Button>}
                        <Button size="sm" variant="ghost" onClick={() => setEditing(a)}><Icon name="edit" size={14} /></Button>
                        <Button size="sm" variant="ghost" onClick={() => setDelId(a.id)}><Icon name="trash" size={14} /></Button>
                      </div>
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
          {rows.length === 0 && <EmptyState icon={<Icon name="article" size={32} />} title="مقاله‌ای یافت نشد" />}
        </Card>
      )}

      {reading && <ReaderModal article={reading} onClose={() => setReading(null)} />}
      {editing && <EditorModal article={editing === 'new' ? null : editing} onClose={() => setEditing(null)} />}
      <ConfirmDialog open={delId !== null} title="حذف مقاله" description="مقاله برای همیشه حذف خواهد شد." confirmLabel="حذف" danger loading={remove.isPending} onConfirm={() => delId && remove.mutate(delId)} onCancel={() => setDelId(null)} />
    </div>
  );
}
