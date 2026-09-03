import { useCallback, useRef, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { filesApi } from '@/api/files';
import { apiClient } from '@/api/client';
import { PageHeader } from '@/components/ui/PageHeader';
import { StatCard } from '@/components/ui/StatCard';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Badge } from '@/components/ui/Badge';
import { Modal } from '@/components/ui/Modal';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { EmptyState } from '@/components/ui/EmptyState';
import { TableSkeleton } from '@/components/ui/Skeleton';
import { useToast } from '@/components/ui/Toast';
import { Icon } from '@/components/icons/Icon';
import type { FileFolder, FileItem } from '@/types';
import clsx from 'clsx';

function formatBytes(bytes: number) {
  if (!bytes) return '0';
  const units = ['بایت', 'KB', 'MB', 'GB'];
  let i = 0; let v = bytes;
  while (v >= 1024 && i < units.length - 1) { v /= 1024; i++; }
  return `${Number(v.toFixed(v >= 100 ? 0 : 1)).toLocaleString('fa-IR')} ${units[i]}`;
}

function fileIcon(mime?: string | null) {
  if (!mime) return 'file';
  if (mime.startsWith('image/')) return 'image';
  if (mime.startsWith('video/')) return 'video';
  if (mime.includes('pdf')) return 'article';
  if (mime.includes('zip')) return 'files';
  return 'file';
}

/** Small image/pdf preview modal. */
function PreviewModal({ file, onClose }: { file: FileItem; onClose: () => void }) {
  const isImage = file.mimeType?.startsWith('image/');
  const isPdf = file.mimeType?.includes('pdf');
  return (
    <Modal open onClose={onClose} title={file.name} size="lg">
      <div className="flex flex-col items-center">
        {isImage ? (
          <img src={file.url} alt={file.name} className="max-h-[60vh] w-auto rounded-xl object-contain" />
        ) : isPdf ? (
          <iframe src={file.url} title={file.name} className="h-[60vh] w-full rounded-xl border border-slate-200 dark:border-white/10" />
        ) : (
          <div className="flex h-48 w-full flex-col items-center justify-center gap-3 rounded-xl bg-slate-50 dark:bg-white/5">
            <Icon name={fileIcon(file.mimeType) as any} size={48} className="text-slate-400" />
            <p className="text-sm font-bold">{file.name}</p>
            <p className="num text-xs text-slate-400">{formatBytes(file.sizeBytes)}</p>
          </div>
        )}
        <div className="mt-4 flex gap-2">
          <Button size="sm" variant="secondary" onClick={onClose}>بستن</Button>
          <a href={file.url} download><Button size="sm"><Icon name="download" size={14} />دانلود</Button></a>
        </div>
      </div>
    </Modal>
  );
}

export default function Files() {
  const toast = useToast();
  const qc = useQueryClient();
  const fileRef = useRef<HTMLInputElement>(null);
  const [path, setPath] = useState<FileFolder[]>([]);
  const [view, setView] = useState<'drive' | 'recent' | 'favorites' | 'trash' | 'shared'>('drive');
  const [q, setQ] = useState('');
  const [sort, setSort] = useState<'newest' | 'name' | 'size' | 'updated'>('newest');
  const [dragOver, setDragOver] = useState(false);
  const [uploadProgress, setUploadProgress] = useState<number | null>(null);
  const currentFolderId = path.length ? path[path.length - 1].id : undefined;

  const foldersQuery = useQuery({
    queryKey: ['folders', currentFolderId],
    queryFn: () => filesApi.folders({ parentId: currentFolderId }),
    enabled: view === 'drive',
  });
  const filesQuery = useQuery({
    queryKey: ['files', currentFolderId, view, sort],
    queryFn: () => {
      if (view === 'trash') return filesApi.files({ trash: true, limit: 200, sort });
      if (view === 'favorites') return filesApi.files({ favorites: true, limit: 200, sort });
      if (view === 'recent') return filesApi.files({ sort: 'updated', limit: 200 });
      return filesApi.files({ folderId: currentFolderId, limit: 200, sort });
    },
  });
  const storageQuery = useQuery({ queryKey: ['fileStorage'], queryFn: filesApi.storage });
  const sharesQuery = useQuery({ queryKey: ['fileShares'], queryFn: filesApi.shares, enabled: view === 'shared' });
  const searchQuery = useQuery({
    queryKey: ['fileSearch', q],
    queryFn: () => filesApi.search(q),
    enabled: q.trim().length > 1,
  });
  const folderOptionsQuery = useQuery({
    queryKey: ['allFolders'],
    queryFn: () => filesApi.folders({ root: true }),
    enabled: false, // fetched on demand in move/copy dialog
  });

  const [folderOpen, setFolderOpen] = useState(false);
  const [folderName, setFolderName] = useState('');
  const [renameTarget, setRenameTarget] = useState<{ id: number; name: string; isFolder: boolean } | null>(null);
  const [renameName, setRenameName] = useState('');
  const [moveTarget, setMoveTarget] = useState<{ id: number; name: string } | null>(null);
  const [moveTo, setMoveTo] = useState<string>(''); // '' = root, 'folder:<id>'
  const [preview, setPreview] = useState<FileItem | null>(null);
  const [shareFile, setShareFile] = useState<FileItem | null>(null);
  const [shareText, setShareText] = useState('');
  const [delId, setDelId] = useState<number | null>(null);
  const [delFolderId, setDelFolderId] = useState<number | null>(null);

  const invalidateDrive = () => {
    qc.invalidateQueries({ queryKey: ['folders'] });
    qc.invalidateQueries({ queryKey: ['files'] });
    qc.invalidateQueries({ queryKey: ['fileStorage'] });
  };

  const createFolder = useMutation({
    mutationFn: () => filesApi.createFolder({ name: folderName, parentId: currentFolderId ?? null }),
    onSuccess: () => { toast.show('پوشه ایجاد شد'); setFolderOpen(false); setFolderName(''); invalidateDrive(); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });

  // Upload with progress reporting (files land in the CURRENT folder —
  // the folderId is bound at mutation time from `currentFolderId`, so
  // uploading inside Folder A always creates rows with folderId = A).
  const upload = useMutation({
    mutationFn: async (files: File[]) => {
      const form = new FormData();
      files.forEach((f) => form.append('files', f));
      if (currentFolderId) form.append('folderId', String(currentFolderId));
      const { data } = await apiClient.post('/files/upload', form, {
        headers: { 'Content-Type': 'multipart/form-data' },
        onUploadProgress: (e: any) => {
          if (e.total) setUploadProgress(Math.round((e.loaded / e.total) * 100));
        },
      });
      return data;
    },
    onSuccess: (r: any) => {
      toast.show(r?.message || 'آپلود شد');
      setUploadProgress(null);
      invalidateDrive();
    },
    onError: (e: any) => { toast.show(e?.response?.data?.message || 'خطا', 'error'); setUploadProgress(null); },
  });

  const rename = useMutation({
    mutationFn: () => renameTarget!.isFolder
      ? filesApi.renameFolder(renameTarget!.id, { name: renameName.trim() })
      : filesApi.rename(renameTarget!.id, { name: renameName.trim() }),
    onSuccess: () => { toast.show('نام تغییر کرد'); setRenameTarget(null); invalidateDrive(); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });

  const move = useMutation({
    mutationFn: () => filesApi.move(moveTarget!.id, moveTo ? Number(moveTo.replace('folder:', '')) : null),
    onSuccess: () => { toast.show('فایل منتقل شد'); setMoveTarget(null); invalidateDrive(); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });

  const copy = useMutation({
    mutationFn: () => filesApi.copy(moveTarget!.id, moveTo ? Number(moveTo.replace('folder:', '')) : null),
    onSuccess: () => { toast.show('کپی فایل ساخته شد'); setMoveTarget(null); invalidateDrive(); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });

  const favorite = useMutation({
    mutationFn: filesApi.favorite,
    onSuccess: () => { invalidateDrive(); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });

  const trash = useMutation({ mutationFn: filesApi.trash, onSuccess: () => { toast.show('به سطل زباله منتقل شد'); invalidateDrive(); }, onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error') });
  const restore = useMutation({ mutationFn: filesApi.restore, onSuccess: () => { toast.show('بازیابی شد'); invalidateDrive(); } });
  const remove = useMutation({ mutationFn: filesApi.remove, onSuccess: () => { toast.show('برای همیشه حذف شد'); setDelId(null); invalidateDrive(); } });
  const trashFolder = useMutation({ mutationFn: filesApi.trashFolder, onSuccess: () => { toast.show('پوشه به سطل زباله منتقل شد'); setDelFolderId(null); invalidateDrive(); } });
  const createShare = useMutation({
    mutationFn: () => filesApi.createShare(shareFile!.id, { sharedWithUserId: null, permission: 'view' }),
    onSuccess: (r: any) => {
      const token = r?.data?.token;
      setShareText(`${window.location.origin}/uploads/share/${token}`);
      toast.show('لینک اشتراک ساخته شد');
      qc.invalidateQueries({ queryKey: ['fileShares'] });
    },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });
  const revokeShare = useMutation({ mutationFn: filesApi.revokeShare, onSuccess: () => { toast.show('اشتراک لغو شد'); qc.invalidateQueries({ queryKey: ['fileShares'] }); } });

  const folders = foldersQuery.data?.data ?? [];
  const files = filesQuery.data?.data ?? [];
  const searching = q.trim().length > 1;

  const handleFiles = useCallback((list: FileList | null) => {
    if (!list?.length) return;
    upload.mutate(Array.from(list));
  }, [upload]);

  // Drag & drop anywhere on the drive surface.
  const onDrop = (e: React.DragEvent) => {
    e.preventDefault();
    setDragOver(false);
    handleFiles(e.dataTransfer.files);
  };

  function openMoveDialog(file: FileItem, action: 'move' | 'copy') {
    setMoveTarget(file);
    setMoveTo(file.folderId ? `folder:${file.folderId}` : '');
    folderOptionsQuery.refetch().catch(() => {});
  }

  const allFolders = folderOptionsQuery.data?.data ?? [];

  return (
    <div onDragOver={(e) => { e.preventDefault(); setDragOver(true); }} onDragLeave={() => setDragOver(false)} onDrop={onDrop}>
      <PageHeader
        title="مدیریت فایل‌ها"
        subtitle="اسناد، پوشه‌ها و فایل‌های اشتراکی مدرسه"
        actions={
          <div className="flex gap-2">
            <div className="relative">
              <Icon name="search" size={15} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400" />
              <input className="input !pr-9" placeholder="جست‌وجوی فایل..." value={q} onChange={(e) => setQ(e.target.value)} />
            </div>
            <Button size="sm" variant="secondary" onClick={() => setFolderOpen(true)}><Icon name="folder" size={15} />پوشه</Button>
            <Button size="sm" onClick={() => fileRef.current?.click()} loading={upload.isPending}><Icon name="upload" size={15} />آپلود</Button>
            <input ref={fileRef} type="file" multiple className="hidden" onChange={(e) => handleFiles(e.target.files)} />
          </div>
        }
      />

      {uploadProgress !== null && (
        <div className="mb-4 rounded-xl border border-secondary/30 bg-secondary/5 p-3">
          <div className="mb-1 flex justify-between text-xs font-bold">
            <span>در حال آپلود…</span><span className="num">{uploadProgress.toLocaleString('fa-IR')}٪</span>
          </div>
          <div className="h-2 overflow-hidden rounded-full bg-slate-200 dark:bg-white/10">
            <div className="h-full rounded-full bg-secondary transition-all" style={{ width: `${uploadProgress}%` }} />
          </div>
        </div>
      )}

      <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <StatCard label="فایل‌ها" value={(storageQuery.data?.data.totalFiles ?? 0).toLocaleString('fa-IR')} icon={<Icon name="file" size={18} />} loading={storageQuery.isLoading} />
        <StatCard label="فضای مصرفی" value={formatBytes(storageQuery.data?.data.totalSize ?? 0)} icon={<Icon name="database" size={18} />} loading={storageQuery.isLoading} tone="blue" />
        <StatCard label="پوشه‌ها" value={(storageQuery.data?.data.totalFolders ?? 0).toLocaleString('fa-IR')} icon={<Icon name="folder" size={18} />} loading={storageQuery.isLoading} />
        <StatCard label="اشتراک‌ها" value={(storageQuery.data?.data.sharedFiles ?? 0).toLocaleString('fa-IR')} icon={<Icon name="link" size={18} />} loading={storageQuery.isLoading} tone="green" />
      </div>

      <div className="mb-4 flex gap-1 rounded-xl border border-slate-200/70 dark:border-white/10 bg-white/70 p-1 dark:bg-slate-900/50">
        {([['drive', 'درایو'], ['recent', 'اخیر'], ['favorites', 'علاقه‌مندی‌ها'], ['shared', 'اشتراک‌گذاری‌شده'], ['trash', 'سطل زباله']] as const).map(([k, l]) => (
          <button key={k} onClick={() => setView(k)} className={clsx('flex-1 rounded-lg px-3 py-2 text-sm font-bold transition-colors', view === k ? 'bg-primary text-white' : 'text-slate-500 hover:bg-slate-100 dark:hover:bg-white/5')}>
            {l}
          </button>
        ))}
      </div>

      {dragOver && (
        <div className="pointer-events-none fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 backdrop-blur-sm">
          <div className="rounded-2xl border-2 border-dashed border-secondary bg-white p-10 text-center dark:bg-slate-900">
            <Icon name="upload" size={40} className="mx-auto text-secondary" />
            <p className="mt-3 font-extrabold">فایل‌ها را رها کنید</p>
            <p className="text-xs text-slate-400">آن‌ها در پوشه‌ی فعلی آپلود می‌شوند</p>
          </div>
        </div>
      )}

      {view === 'drive' && (
        <>
          <nav className="mb-3 flex flex-wrap items-center gap-1 text-xs" aria-label="مسیر پوشه">
            <button onClick={() => setPath([])} className="rounded-lg px-2 py-1 font-bold text-slate-500 hover:bg-slate-100 dark:hover:bg-white/5">ریشه</button>
            {path.map((f, i) => (
              <span key={f.id} className="flex items-center gap-1">
                <span className="text-slate-300">/</span>
                <button onClick={() => setPath(path.slice(0, i + 1))} className="rounded-lg px-2 py-1 font-bold text-slate-500 hover:bg-slate-100 dark:hover:bg-white/5">{f.name}</button>
              </span>
            ))}
            <span className="mr-auto flex items-center gap-1">
              <Icon name="filter" size={12} className="text-slate-400" />
              <select className="input !w-auto !py-1 text-[11px]" value={sort} onChange={(e) => setSort(e.target.value as any)}>
                <option value="newest">جدیدترین</option>
                <option value="updated">آخرین ویرایش</option>
                <option value="name">نام</option>
                <option value="size">حجم</option>
              </select>
            </span>
          </nav>

          {searching ? (
            <Card className="p-4">
              <h3 className="mb-3 text-sm font-extrabold">نتایج جست‌وجو</h3>
              <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                {searchQuery.data?.data.files.map((f) => (
                  <div key={f.id} className="flex items-center gap-3 rounded-xl border border-slate-200 dark:border-white/10 p-3">
                    <button onClick={() => setPreview(f)} className="text-slate-400 hover:text-secondary"><Icon name={fileIcon(f.mimeType) as any} size={20} /></button>
                    <div className="min-w-0 flex-1">
                      <button onClick={() => setPreview(f)} className="block w-full truncate text-left text-sm font-bold hover:text-secondary">{f.name}</button>
                      <p className="num text-[11px] text-slate-400">{formatBytes(f.sizeBytes)}</p>
                    </div>
                    <Button size="sm" variant="ghost" onClick={() => favorite.mutate(f.id)}><Icon name="heart" size={14} className={f.isFavorite ? 'text-red-500' : ''} /></Button>
                  </div>
                ))}
                {searchQuery.data?.data.folders.map((f) => (
                  <button key={f.id} onClick={() => setPath([f])} className="flex items-center gap-3 rounded-xl border border-slate-200 dark:border-white/10 p-3 text-right hover:border-secondary">
                    <span className="text-amber-500"><Icon name="folder" size={20} /></span><p className="text-sm font-bold">{f.name}</p>
                  </button>
                ))}
                {searchQuery.data && searchQuery.data.data.files.length === 0 && searchQuery.data.data.folders.length === 0 && <p className="text-sm text-slate-400">نتیجه‌ای یافت نشد</p>}
              </div>
            </Card>
          ) : (
            <Card className={clsx('overflow-hidden', dragOver && 'ring-2 ring-secondary')}>
              {filesQuery.isLoading ? <TableSkeleton cols={4} /> : folders.length === 0 && files.length === 0 ? (
                <div onClick={() => fileRef.current?.click()} className="cursor-pointer">
                  <EmptyState icon={<Icon name="files" size={32} />} title="این پوشه خالی است" description="فایل را اینجا رها کنید یا روی «آپلود» بزنید" />
                </div>
              ) : (
                <div className="overflow-x-auto">
                  <table className="w-full text-right">
                    <thead><tr>{['نام', 'حجم', 'نسخه', 'آپلودکننده', 'عملیات'].map((h) => <th key={h} scope="col" className="border-b border-slate-200 dark:border-white/10 px-4 py-3 text-[11px] font-bold text-slate-400">{h}</th>)}</tr></thead>
                    <tbody>
                      {folders.map((f) => (
                        <tr key={f.id} className="border-b border-slate-100 dark:border-white/5 last:border-none hover:bg-slate-50 dark:hover:bg-white/5">
                          <td className="px-4 py-3">
                            <div className="flex items-center gap-2">
                              <button onClick={() => setPath([...path, f])} className="flex items-center gap-2 text-sm font-bold hover:text-secondary">
                                <span className="text-amber-500"><Icon name="folder" size={18} /></span>{f.name}
                              </button>
                              <Button size="sm" variant="ghost" onClick={() => { setRenameTarget({ id: f.id, name: f.name, isFolder: true }); setRenameName(f.name); }}><Icon name="edit" size={13} /></Button>
                            </div>
                          </td>
                          <td className="px-4 py-3 text-xs text-slate-400">—</td>
                          <td className="px-4 py-3 text-xs text-slate-400">—</td>
                          <td className="px-4 py-3 text-xs text-slate-400">—</td>
                          <td className="px-4 py-3"><Button size="sm" variant="ghost" onClick={() => setDelFolderId(f.id)}><Icon name="trash" size={14} /></Button></td>
                        </tr>
                      ))}
                      {files.map((f) => (
                        <tr key={f.id} className="border-b border-slate-100 dark:border-white/5 last:border-none hover:bg-slate-50 dark:hover:bg-white/5">
                          <td className="px-4 py-3">
                            <div className="flex items-center gap-2">
                              <button onClick={() => setPreview(f)} className="text-slate-400 hover:text-secondary"><Icon name={fileIcon(f.mimeType) as any} size={18} /></button>
                              <button onClick={() => setPreview(f)} className="text-sm font-bold hover:text-secondary">{f.name}</button>
                              <button onClick={() => favorite.mutate(f.id)} aria-label="علاقه‌مندی" className={f.isFavorite ? 'text-red-500' : 'text-slate-300 hover:text-red-400'}><Icon name="heart" size={13} /></button>
                            </div>
                          </td>
                          <td className="num px-4 py-3 text-xs text-slate-400">{formatBytes(f.sizeBytes)}</td>
                          <td className="num px-4 py-3 text-xs">{f.version.toLocaleString('fa-IR')}</td>
                          <td className="px-4 py-3 text-xs text-slate-400">{f.fileUploader ? `${f.fileUploader.firstName} ${f.fileUploader.lastName}` : '—'}</td>
                          <td className="px-4 py-3">
                            <div className="flex gap-0.5">
                              <Button size="sm" variant="ghost" onClick={() => { setRenameTarget({ id: f.id, name: f.name, isFolder: false }); setRenameName(f.name); }} aria-label="تغییر نام"><Icon name="edit" size={13} /></Button>
                              <Button size="sm" variant="ghost" onClick={() => openMoveDialog(f, 'move')} aria-label="انتقال"><Icon name="copy" size={13} /></Button>
                              <Button size="sm" variant="ghost" onClick={() => { setShareFile(f); setShareText(''); }} aria-label="اشتراک"><Icon name="link" size={13} /></Button>
                              <Button size="sm" variant="ghost" onClick={() => trash.mutate(f.id)} aria-label="حذف"><Icon name="trash" size={13} /></Button>
                            </div>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </Card>
          )}
        </>
      )}

      {view === 'recent' && (
        <Card className="overflow-hidden">
          <div className="border-b border-slate-200 p-4 font-extrabold dark:border-white/10">فایل‌های اخیر</div>
          {files.length === 0 ? <EmptyState icon={<Icon name="clock" size={32} />} title="فایلی یافت نشد" /> : (
            <div className="grid grid-cols-1 gap-2 p-4 sm:grid-cols-2 lg:grid-cols-3">
              {files.map((f) => (
                <div key={f.id} className="flex items-center gap-3 rounded-xl border border-slate-200 dark:border-white/10 p-3">
                  <button onClick={() => setPreview(f)} className="text-slate-400"><Icon name={fileIcon(f.mimeType) as any} size={20} /></button>
                  <div className="min-w-0 flex-1">
                    <button onClick={() => setPreview(f)} className="block w-full truncate text-left text-sm font-bold hover:text-secondary">{f.name}</button>
                    <p className="num text-[11px] text-slate-400">{new Date(f.createdAt).toLocaleDateString('fa-IR')}</p>
                  </div>
                </div>
              ))}
            </div>
          )}
        </Card>
      )}

      {view === 'favorites' && (
        <Card className="overflow-hidden">
          <div className="border-b border-slate-200 p-4 font-extrabold dark:border-white/10">علاقه‌مندی‌ها</div>
          {files.length === 0 ? <EmptyState icon={<Icon name="heart" size={32} />} title="فایل موردعلاقه‌ای نیست" description="روی قلب کنار هر فایل بزنید" /> : (
            <table className="w-full text-right">
              <thead><tr>{['نام', 'حجم', ''].map((h) => <th key={h} scope="col" className="border-b border-slate-200 dark:border-white/10 px-4 py-3 text-[11px] font-bold text-slate-400">{h}</th>)}</tr></thead>
              <tbody>
                {files.map((f) => (
                  <tr key={f.id} className="border-b border-slate-100 dark:border-white/5 last:border-none">
                    <td className="px-4 py-3 text-sm font-bold">{f.name}</td>
                    <td className="num px-4 py-3 text-xs text-slate-400">{formatBytes(f.sizeBytes)}</td>
                    <td className="px-4 py-3 text-left"><Button size="sm" variant="ghost" onClick={() => favorite.mutate(f.id)}><Icon name="heart" size={14} className="text-red-500" /></Button></td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </Card>
      )}

      {view === 'trash' && (
        <Card className="overflow-hidden">
          {files.length === 0 ? <EmptyState icon={<Icon name="trash" size={32} />} title="سطل زباله خالی است" /> : (
            <table className="w-full text-right">
              <thead><tr>{['نام', 'حجم', ''].map((h) => <th key={h} scope="col" className="border-b border-slate-200 dark:border-white/10 px-4 py-3 text-[11px] font-bold text-slate-400">{h}</th>)}</tr></thead>
              <tbody>
                {files.map((f) => (
                  <tr key={f.id} className="border-b border-slate-100 dark:border-white/5 last:border-none">
                    <td className="px-4 py-3 text-sm font-bold">{f.name}</td>
                    <td className="num px-4 py-3 text-xs text-slate-400">{formatBytes(f.sizeBytes)}</td>
                    <td className="px-4 py-3 text-left">
                      <div className="flex justify-end gap-1">
                        <Button size="sm" variant="secondary" onClick={() => restore.mutate(f.id)}>بازیابی</Button>
                        <Button size="sm" variant="danger" onClick={() => setDelId(f.id)}>حذف دائمی</Button>
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </Card>
      )}

      {view === 'shared' && (
        <Card className="overflow-hidden">
          <div className="border-b border-slate-200 p-4 font-extrabold dark:border-white/10">لینک‌های اشتراک</div>
          {(sharesQuery.data?.data ?? []).length === 0 ? (
            <EmptyState icon={<Icon name="link" size={32} />} title="اشتراکی ایجاد نشده" description="از هر فایلی می‌توانید لینک اشتراک بسازید" />
          ) : (
            <table className="w-full text-right">
              <thead><tr>{['فایل', 'دسترسی', 'ساخته‌شده توسط', ''].map((h) => <th key={h} scope="col" className="border-b border-slate-200 dark:border-white/10 px-4 py-3 text-[11px] font-bold text-slate-400">{h}</th>)}</tr></thead>
              <tbody>
                {(sharesQuery.data?.data ?? []).map((s) => (
                  <tr key={s.id} className="border-b border-slate-100 dark:border-white/5 last:border-none">
                    <td className="px-4 py-3 text-sm font-bold">{s.FileItem?.name ?? '—'}</td>
                    <td className="px-4 py-3"><Badge color={s.permission === 'edit' ? 'amber' : 'blue'}>{s.permission === 'edit' ? 'ویرایش' : 'مشاهده'}</Badge></td>
                    <td className="px-4 py-3 text-xs text-slate-400">{s.shareCreator ? `${s.shareCreator.firstName} ${s.shareCreator.lastName}` : '—'}</td>
                    <td className="px-4 py-3 text-left"><Button size="sm" variant="ghost" onClick={() => revokeShare.mutate(s.id)}><Icon name="x" size={14} /></Button></td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </Card>
      )}

      {/* ---------- Modals ---------- */}
      <Modal open={folderOpen} onClose={() => setFolderOpen(false)} title="پوشه جدید">
        <label className="block text-xs font-bold text-slate-500">نام پوشه<input className="input mt-1.5" value={folderName} onChange={(e) => setFolderName(e.target.value)} autoFocus /></label>
        <div className="mt-6 flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-white/10">
          <Button variant="secondary" onClick={() => setFolderOpen(false)}>انصراف</Button>
          <Button onClick={() => createFolder.mutate()} loading={createFolder.isPending} disabled={!folderName.trim()}>ایجاد</Button>
        </div>
      </Modal>

      <Modal open={renameTarget !== null} onClose={() => setRenameTarget(null)} title="تغییر نام">
        <label className="block text-xs font-bold text-slate-500">{renameTarget?.isFolder ? 'نام پوشه' : 'نام فایل'}
          <input className="input mt-1.5" value={renameName} onChange={(e) => setRenameName(e.target.value)} autoFocus />
        </label>
        <div className="mt-6 flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-white/10">
          <Button variant="secondary" onClick={() => setRenameTarget(null)}>انصراف</Button>
          <Button onClick={() => rename.mutate()} loading={rename.isPending} disabled={!renameName.trim()}>ذخیره</Button>
        </div>
      </Modal>

      <Modal open={moveTarget !== null} onClose={() => setMoveTarget(null)} title={`انتقال — ${moveTarget?.name ?? ''}`}>
        <p className="mb-3 text-xs text-slate-400">مقصد جدید را انتخاب کنید (ریشه = خارج از همه‌ی پوشه‌ها).</p>
        <label className="block text-xs font-bold text-slate-500">مقصد
          <select className="input mt-1.5" value={moveTo} onChange={(e) => setMoveTo(e.target.value)}>
            <option value="">ریشه (بدون پوشه)</option>
            {allFolders.filter((f) => f.id !== moveTarget?.id).map((f) => (
              <option key={f.id} value={`folder:${f.id}`}>{f.name}</option>
            ))}
          </select>
        </label>
        <div className="mt-6 flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-white/10">
          <Button variant="secondary" onClick={() => setMoveTarget(null)}>انصراف</Button>
          <Button variant="secondary" onClick={() => copy.mutate()} loading={copy.isPending}><Icon name="copy" size={14} />کپی</Button>
          <Button onClick={() => move.mutate()} loading={move.isPending}><Icon name="check" size={14} />انتقال</Button>
        </div>
      </Modal>

      <Modal open={shareFile !== null} onClose={() => setShareFile(null)} title={`اشتراک‌گذاری — ${shareFile?.name ?? ''}`}>
        <p className="mb-3 text-xs text-slate-400">یک لینک عمومی بسازید و آن را با هر کس که باید فایل را ببیند به اشتراک بگذارید. در هر زمان می‌توانید لینک را لغو کنید.</p>
        {shareText ? (
          <div className="flex items-center gap-2">
            <input className="input flex-1" value={shareText} readOnly onFocus={(e) => e.target.select()} />
            <Button size="sm" variant="secondary" onClick={() => { navigator.clipboard?.writeText(shareText); toast.show('لینک کپی شد'); }}>کپی</Button>
          </div>
        ) : (
          <div className="flex justify-end">
            <Button onClick={() => createShare.mutate()} loading={createShare.isPending}><Icon name="link" size={15} />ساخت لینک</Button>
          </div>
        )}
      </Modal>

      {preview && <PreviewModal file={preview} onClose={() => setPreview(null)} />}

      <ConfirmDialog open={delId !== null} title="حذف دائمی فایل" description="این فایل و تمام نسخه‌های آن برای همیشه حذف می‌شوند. قابل بازگشت نیست." confirmLabel="حذف دائمی" danger loading={remove.isPending} onConfirm={() => delId && remove.mutate(delId)} onCancel={() => setDelId(null)} />
      <ConfirmDialog open={delFolderId !== null} title="انتقال پوشه به سطل زباله" description="پوشه و محتوای آن به سطل زباله منتقل می‌شود." confirmLabel="انتقال" danger loading={trashFolder.isPending} onConfirm={() => delFolderId && trashFolder.mutate(delFolderId)} onCancel={() => setDelFolderId(null)} />
    </div>
  );
}
