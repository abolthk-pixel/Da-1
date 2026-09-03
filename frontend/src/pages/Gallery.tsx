import { useRef, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { galleryApi } from '@/api/gallery';
import { ZoomableImageViewer } from '@/components/gallery/ZoomableImageViewer';
import { PageHeader } from '@/components/ui/PageHeader';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Modal } from '@/components/ui/Modal';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { EmptyState } from '@/components/ui/EmptyState';
import { Skeleton } from '@/components/ui/Skeleton';
import { useToast } from '@/components/ui/Toast';
import { Icon } from '@/components/icons/Icon';
import { useAppSelector } from '@/store/hooks';
import type { Album, MediaItem } from '@/types';
import clsx from 'clsx';

function formatBytes(bytes: number) {
  if (!bytes) return '0';
  const units = ['بایت', 'KB', 'MB', 'GB'];
  let i = 0; let v = bytes;
  while (v >= 1024 && i < units.length - 1) { v /= 1024; i++; }
  return `${Number(v.toFixed(v >= 100 ? 0 : 1)).toLocaleString('fa-IR')} ${units[i]}`;
}

/** Short Persian date, e.g. «۲۹ مرداد». */
function formatDate(iso?: string | null) {
  if (!iso) return '';
  return new Date(iso).toLocaleDateString('fa-IR', { day: 'numeric', month: 'long' });
}

const uploaderName = (m: MediaItem) => (m.uploader ? `${m.uploader.firstName} ${m.uploader.lastName}` : '');

/* ---------------- Fullscreen viewer (zoomable) ---------------- */
function Viewer({ items, index, onClose, onNavigate }: { items: MediaItem[]; index: number; onClose: () => void; onNavigate: (i: number) => void }) {
  const toast = useToast();
  const qc = useQueryClient();
  const item = items[index];
  const [comment, setComment] = useState('');
  const [commentsOpen, setCommentsOpen] = useState(false);
  const { data: comments } = useQuery({ queryKey: ['mediaComments', item.id], queryFn: () => galleryApi.comments(item.id), enabled: !!item?.id });

  const fav = useMutation({
    mutationFn: (mediaId: number) => galleryApi.toggleFavorite(mediaId),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['galleryMedia'] }); qc.invalidateQueries({ queryKey: ['galleryStats'] }); },
  });
  const addComment = useMutation({
    mutationFn: () => galleryApi.addComment(item.id, comment),
    onSuccess: () => { setComment(''); qc.invalidateQueries({ queryKey: ['mediaComments', item.id] }); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });

  if (!item) return null;

  const commentCount = comments?.data?.length ?? 0;

  return (
    <>
      <ZoomableImageViewer
        items={items}
        index={index}
        onClose={onClose}
        onNavigate={onNavigate}
        onToggleFavorite={(id) => fav.mutate(id)}
        onDownload={(it) => { const a = document.createElement('a'); a.href = it.url; a.download = it.title || 'image'; a.click(); }}
      />
      {/* details + comments — part of the same dark surface so it never feels like a separate sheet */}
      <div className="fixed inset-x-0 bottom-0 z-[121] border-t border-white/10 bg-slate-900/95 text-white backdrop-blur-md">
        <div className="mx-auto max-w-2xl px-4 py-3">
          <div className="flex items-start justify-between gap-3">
            <div className="min-w-0">
              <h3 className="truncate text-sm font-extrabold">{item.title || 'بدون عنوان'}</h3>
              <p className="mt-0.5 text-[11px] text-slate-400">
                {uploaderName(item)}
                {item.sizeBytes ? ` • ${formatBytes(item.sizeBytes)}` : ''}
                {item.createdAt ? ` • ${formatDate(item.createdAt)}` : ''}
              </p>
              {item.description && <p className="mt-1.5 text-xs leading-5 text-slate-300">{item.description}</p>}
            </div>
            <button
              onClick={() => setCommentsOpen((o) => !o)}
              aria-label="نظرات"
              className={clsx('flex shrink-0 items-center gap-1.5 rounded-full px-3 py-1.5 text-[11px] font-bold transition-colors', commentsOpen ? 'bg-secondary text-white' : 'bg-white/10 text-slate-200 hover:bg-white/20')}
            >
              <Icon name="send" size={12} />
              {commentCount.toLocaleString('fa-IR')} نظر
            </button>
          </div>

          {commentsOpen && (
            <>
              <div className="mt-3 flex gap-2">
                <input
                  value={comment}
                  onChange={(e) => setComment(e.target.value)}
                  placeholder="نظر شما..."
                  className="input flex-1 !border-white/15 !bg-white/10 !text-white placeholder:text-slate-400"
                />
                <Button size="sm" onClick={() => addComment.mutate()} disabled={!comment.trim()} loading={addComment.isPending}>ارسال</Button>
              </div>
              <div className="mt-3 max-h-44 space-y-2 overflow-y-auto pl-1">
                {commentCount === 0 && <p className="py-2 text-center text-xs text-slate-500">هنوز نظری ثبت نشده است.</p>}
                {(comments?.data ?? []).map((c: any) => (
                  <div key={c.id} className="rounded-xl bg-white/5 px-3 py-2 text-xs">
                    <p className="flex items-center justify-between gap-2">
                      <b className="text-slate-100">{c.mediaCommenter ? `${c.mediaCommenter.firstName} ${c.mediaCommenter.lastName}` : 'کاربر'}</b>
                      <span className="num text-[10px] text-slate-500">{formatDate(c.createdAt)}</span>
                    </p>
                    <p className="mt-1 text-slate-300">{c.content}</p>
                  </div>
                ))}
              </div>
            </>
          )}
        </div>
      </div>
    </>
  );
}

/* ---------------- single media tile ---------------- */
function MediaTile({ m, onOpen, onFav, onDownload, onDelete, canEdit }: {
  m: MediaItem;
  onOpen: () => void;
  onFav: () => void;
  onDownload: () => void;
  onDelete: () => void;
  canEdit: boolean;
}) {
  return (
    <div className="group relative mb-3 break-inside-avoid overflow-hidden rounded-2xl bg-white shadow-e2 dark:bg-white/5">
      <button onClick={onOpen} className="block w-full" aria-label={`باز کردن ${m.title || 'مورد'}`}>
        {m.type === 'image' ? (
          <img src={m.url} alt={m.title || ''} loading="lazy" className="w-full object-contain transition-transform duration-300 group-hover:scale-[1.03]" />
        ) : m.type === 'video' ? (
          <div className="relative w-full">
            {m.thumbnailUrl ? (
              <img src={m.thumbnailUrl} alt={m.title || ''} loading="lazy" className="w-full object-cover transition-transform duration-300 group-hover:scale-[1.03]" />
            ) : (
              <video src={m.url} muted preload="metadata" className="w-full object-contain" />
            )}
            <span className="absolute inset-0 flex items-center justify-center">
              <span className="flex h-11 w-11 items-center justify-center rounded-full bg-black/45 text-white backdrop-blur-sm transition-transform duration-200 group-hover:scale-110">
                <Icon name="play" size={18} className="translate-x-[1px]" />
              </span>
            </span>
            <span className="absolute bottom-2 right-2 flex items-center gap-1 rounded-md bg-black/50 px-1.5 py-0.5 text-[10px] font-bold text-white backdrop-blur-sm"><Icon name="video" size={11} />ویدیو</span>
          </div>
        ) : (
          <div className="flex aspect-[4/3] w-full flex-col items-center justify-center gap-1.5 bg-slate-50 p-3 dark:bg-white/5">
            <span className="flex h-12 w-12 items-center justify-center rounded-2xl bg-secondary/10 text-secondary"><Icon name="file" size={22} /></span>
            <span className="mt-1 w-full truncate px-2 text-center text-xs font-bold">{m.title || 'فایل'}</span>
            <span className="num text-[10px] text-slate-400">{formatBytes(m.sizeBytes)}</span>
          </div>
        )}
      </button>

      {/* overlay — always visible on touch, on hover on desktop */}
      <div className="absolute inset-x-0 bottom-0 flex items-end justify-between gap-2 bg-gradient-to-t from-black/75 via-black/30 to-transparent p-2.5 pt-10 text-white transition-opacity duration-200 md:opacity-0 md:group-hover:opacity-100">
        <div className="min-w-0">
          {m.title && <p className="truncate text-[11px] font-bold drop-shadow">{m.title}</p>}
          <p className="num text-[10px] text-white/75">{formatDate(m.createdAt)}</p>
        </div>
        <div className="flex shrink-0 items-center gap-0.5">
          <button onClick={onFav} aria-label="علاقه‌مندی" className={clsx('rounded-full p-1.5 transition-transform hover:scale-110', m.isFavorite ? 'text-amber-400' : 'text-white')}><Icon name="heart" size={14} className={m.isFavorite ? 'fill-current' : undefined} /></button>
          <button onClick={onDownload} aria-label="دانلود" className="rounded-full p-1.5 text-white transition-transform hover:scale-110"><Icon name="download" size={14} /></button>
          {canEdit && <button onClick={onDelete} aria-label="حذف" className="rounded-full p-1.5 text-white transition-transform hover:scale-110 hover:text-red-300"><Icon name="trash" size={14} /></button>}
        </div>
      </div>
    </div>
  );
}

/* ---------------- Main ---------------- */
type GalleryView = { kind: 'all' } | { kind: 'album'; id: number } | { kind: 'favorites' };

export default function Gallery() {
  const toast = useToast();
  const qc = useQueryClient();
  const role = useAppSelector((s) => s.auth.user?.role);
  const canEdit = role === 'admin' || role === 'teacher';
  const fileRef = useRef<HTMLInputElement>(null);
  const [view, setView] = useState<GalleryView>({ kind: 'all' });
  const [albumOpen, setAlbumOpen] = useState(false);
  const [albumForm, setAlbumForm] = useState({ title: '', description: '' });
  const [uploadAlbum, setUploadAlbum] = useState<number | null>(null);
  const [albumPickerOpen, setAlbumPickerOpen] = useState(false);
  const [viewer, setViewer] = useState<{ items: MediaItem[]; index: number } | null>(null);
  const [delAlbum, setDelAlbum] = useState<number | null>(null);
  const [delMedia, setDelMedia] = useState<number | null>(null);

  const albumsQuery = useQuery({ queryKey: ['albums'], queryFn: galleryApi.albums });
  const mediaQuery = useQuery({
    queryKey: ['galleryMedia', view],
    queryFn: async (): Promise<{ items: MediaItem[]; total: number }> => {
      if (view.kind === 'favorites') {
        const r = await galleryApi.myFavorites();
        return { items: r.data, total: r.data.length };
      }
      const r = await galleryApi.media({ albumId: view.kind === 'album' ? view.id : undefined, limit: 200 });
      return { items: r.data, total: r.pagination?.total ?? r.data.length };
    },
  });
  const statsQuery = useQuery({ queryKey: ['galleryStats'], queryFn: galleryApi.stats, enabled: canEdit });

  const createAlbum = useMutation({
    mutationFn: galleryApi.createAlbum,
    onSuccess: () => { toast.show('آلبوم ایجاد شد'); setAlbumOpen(false); setAlbumForm({ title: '', description: '' }); qc.invalidateQueries({ queryKey: ['albums'] }); qc.invalidateQueries({ queryKey: ['galleryStats'] }); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });
  const upload = useMutation({
    mutationFn: (files: File[]) => galleryApi.upload(files, uploadAlbum || undefined),
    onSuccess: (r: any) => { toast.show(r?.message || 'آپلود شد'); setUploadAlbum(null); qc.invalidateQueries({ queryKey: ['galleryMedia'] }); qc.invalidateQueries({ queryKey: ['albums'] }); qc.invalidateQueries({ queryKey: ['galleryStats'] }); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });
  const removeAlbum = useMutation({ mutationFn: galleryApi.deleteAlbum, onSuccess: () => { toast.show('آلبوم حذف شد'); setDelAlbum(null); qc.invalidateQueries({ queryKey: ['albums'] }); qc.invalidateQueries({ queryKey: ['galleryMedia'] }); }, onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error') });
  const removeMedia = useMutation({ mutationFn: galleryApi.deleteMedia, onSuccess: () => { toast.show('مورد حذف شد'); setDelMedia(null); qc.invalidateQueries({ queryKey: ['galleryMedia'] }); qc.invalidateQueries({ queryKey: ['galleryStats'] }); }, onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error') });
  const toggleFav = useMutation({
    mutationFn: (id: number) => galleryApi.toggleFavorite(id),
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['galleryMedia'] }); qc.invalidateQueries({ queryKey: ['galleryStats'] }); },
  });

  const media = mediaQuery.data?.items ?? [];
  const albums = albumsQuery.data?.data ?? [];

  function startUpload() {
    if (albums.length) setAlbumPickerOpen(true);
    else fileRef.current?.click();
  }
  function handleFiles(list: FileList | null) {
    if (!list?.length) return;
    upload.mutate(Array.from(list));
  }

  const cardView = (c: (typeof albumCards)[number]): GalleryView => c.kind === 'all' ? { kind: 'all' } : c.kind === 'favorites' ? { kind: 'favorites' } : { kind: 'album', id: c.albumId! };

  const isActive = (v: GalleryView) => view.kind === v.kind && (v.kind !== 'album' || view.kind === 'album' && (view as { id: number }).id === (v as { id: number }).id);

  const albumCards: ({ key: string; title: string; count: number; cover: string | null; kind: 'all' | 'favorites' | 'album'; albumId?: number })[] = [
    { key: 'all', title: 'همه', count: mediaQuery.data?.total ?? 0, cover: null, kind: 'all' },
    ...albums.map((a: Album) => ({ key: `album-${a.id}`, title: a.title, count: a.mediaCount ?? 0, cover: a.cover?.url ?? null, kind: 'album' as const, albumId: a.id })),
    { key: 'fav', title: 'علاقه‌مندی‌ها', count: statsQuery.data?.data.favorites ?? 0, cover: null, kind: 'favorites' },
  ];

  return (
    <div>
      <PageHeader
        title="گالری"
        subtitle="آلبوم‌ها و تصاویر مدرسه"
        actions={
          canEdit && (
            <div className="flex gap-2">
              <Button size="sm" variant="secondary" onClick={() => setAlbumOpen(true)}><Icon name="plus" size={15} />آلبوم</Button>
              <Button size="sm" onClick={startUpload} loading={upload.isPending}><Icon name="upload" size={15} />آپلود</Button>
              <input ref={fileRef} type="file" multiple accept="image/*,video/*,application/pdf" className="hidden" onChange={(e) => handleFiles(e.target.files)} />
            </div>
          )
        }
      />

      {canEdit && statsQuery.data && (
        <div className="mb-5 grid grid-cols-4 gap-2 sm:gap-3">
          {[
            { label: 'آلبوم‌ها', value: statsQuery.data.data.albums ?? 0, icon: 'folder' },
            { label: 'رسانه‌ها', value: statsQuery.data.data.items ?? 0, icon: 'gallery' },
            { label: 'فضا', value: formatBytes(statsQuery.data.data.storageBytes), icon: 'files', small: true },
            { label: 'علاقه‌مندی', value: statsQuery.data.data.favorites ?? 0, icon: 'heart' },
          ].map((s) => (
            <Card key={s.label} className="flex items-center gap-2.5 p-3">
              <span className="hidden h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-secondary/10 text-secondary sm:flex"><Icon name={s.icon as any} size={16} /></span>
              <div className="min-w-0">
                <p className="truncate text-[10px] text-slate-400">{s.label}</p>
                <p className={clsx('num truncate font-extrabold', s.small ? 'text-sm' : 'text-lg')}>{typeof s.value === 'number' ? s.value.toLocaleString('fa-IR') : s.value}</p>
              </div>
            </Card>
          ))}
        </div>
      )}

      {/* album / view buttons */}
      <div className="mb-5 flex flex-wrap gap-2">
        {albumCards.map((c) => (
          <button
            key={c.key}
            onClick={() => setView(cardView(c))}
            className={clsx(
              'flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-bold transition-all',
              isActive(cardView(c))
                ? 'bg-secondary text-white shadow-md shadow-secondary/25'
                : 'bg-white text-slate-600 shadow-e1 hover:bg-slate-50 dark:bg-white/5 dark:text-slate-300 dark:hover:bg-white/10'
            )}
          >
            <Icon name={c.kind === 'favorites' ? 'heart' : c.kind === 'album' ? 'folder' : 'gallery'} size={15} />
            {c.title}
            <span className={clsx('num rounded-full px-2 py-0.5 text-[11px] font-extrabold', isActive(cardView(c)) ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-500 dark:bg-white/10 dark:text-slate-400')}>
              {c.count.toLocaleString('fa-IR')}
            </span>
          </button>
        ))}
      </div>

      {mediaQuery.isLoading ? (
        <div className="columns-2 gap-3 sm:columns-3 lg:columns-4">
          {Array.from({ length: 8 }).map((_, i) => <Skeleton key={i} className="mb-3 h-40 break-inside-avoid" />)}
        </div>
      ) : mediaQuery.isError ? (
        <Card>
          <EmptyState icon={<Icon name="warning" size={32} />} title="خطا در بارگذاری گالری" description="امکان اتصال به سرور وجود ندارد. مطمئن شوید سرور روشن است و دوباره تلاش کنید." />
          <div className="pb-6 text-center">
            <Button variant="secondary" size="sm" onClick={() => { mediaQuery.refetch(); albumsQuery.refetch(); statsQuery.refetch(); }}>تلاش دوباره</Button>
          </div>
        </Card>
      ) : media.length === 0 ? (
        <Card><EmptyState icon={<Icon name={view.kind === 'favorites' ? 'heart' : 'gallery'} size={32} />}          title={view.kind === 'favorites' ? 'هنوز موردی به علاقه‌مندی اضافه نشده' : view.kind === 'album' ? 'این آلبوم خالی است' : 'هنوز تصویری آپلود نشده'} /></Card>
      ) : (
        <div className="columns-2 gap-3 sm:columns-3 lg:columns-4">
          {media.map((m, i) => (
            <MediaTile
              key={m.id}
              m={m}
              canEdit={canEdit}
              onOpen={() => setViewer({ items: media, index: i })}
              onFav={() => toggleFav.mutate(m.id)}
              onDownload={() => { const a = document.createElement('a'); a.href = m.url; a.download = m.title || 'download'; a.click(); }}
              onDelete={() => setDelMedia(m.id)}
            />
          ))}
        </div>
      )}

      {/* upload target select — opened by the upload button when albums exist */}
      {canEdit && (
        <Modal open={albumPickerOpen} onClose={() => setAlbumPickerOpen(false)} title="انتخاب آلبوم">
          <p className="mb-3 text-sm text-slate-500">فایل‌ها به کدام آلبوم اضافه شوند؟</p>
          <div className="grid grid-cols-1 gap-2">
            <button onClick={() => { setUploadAlbum(null); setAlbumPickerOpen(false); fileRef.current?.click(); }} className="rounded-xl border border-slate-200 p-3 text-right text-sm font-bold transition-colors hover:border-secondary dark:border-white/10">بدون آلبوم</button>
            {albums.map((a) => (
              <button key={a.id} onClick={() => { setUploadAlbum(a.id); setAlbumPickerOpen(false); fileRef.current?.click(); }} className="rounded-xl border border-slate-200 p-3 text-right text-sm font-bold transition-colors hover:border-secondary dark:border-white/10">{a.title}</button>
            ))}
          </div>
        </Modal>
      )}

      <Modal open={albumOpen} onClose={() => setAlbumOpen(false)} title="آلبوم جدید">
        <div className="space-y-4">
          <label className="block text-xs font-bold text-slate-500">عنوان<input className="input mt-1.5" value={albumForm.title} onChange={(e) => setAlbumForm({ ...albumForm, title: e.target.value })} /></label>
          <label className="block text-xs font-bold text-slate-500">توضیحات<textarea className="input mt-1.5" rows={2} value={albumForm.description} onChange={(e) => setAlbumForm({ ...albumForm, description: e.target.value })} /></label>
          <div className="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-white/10">
            <Button variant="secondary" onClick={() => setAlbumOpen(false)}>انصراف</Button>
            <Button onClick={() => createAlbum.mutate(albumForm as any)} loading={createAlbum.isPending} disabled={!albumForm.title.trim()}>ایجاد</Button>
          </div>
        </div>
      </Modal>

      {viewer && <Viewer items={viewer.items} index={viewer.index} onClose={() => setViewer(null)} onNavigate={(i) => setViewer({ ...viewer, index: i })} />}
      <ConfirmDialog open={delAlbum !== null} title="حذف آلبوم" description="آلبوم و تمام محتوای آن حذف خواهد شد." confirmLabel="حذف" danger loading={removeAlbum.isPending} onConfirm={() => delAlbum && removeAlbum.mutate(delAlbum)} onCancel={() => setDelAlbum(null)} />
      <ConfirmDialog open={delMedia !== null} title="حذف مورد" description="این تصویر برای همیشه حذف خواهد شد." confirmLabel="حذف" danger loading={removeMedia.isPending} onConfirm={() => delMedia && removeMedia.mutate(delMedia)} onCancel={() => setDelMedia(null)} />
    </div>
  );
}
