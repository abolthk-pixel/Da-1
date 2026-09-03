@extends('layouts.app')

@section('title', 'گالری | مدرسان')

@section('content')
    <div class="animate-fade-in space-y-4">
        <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-xl font-extrabold text-primary">گالری تصاویر</h1>
                <p class="mt-1 text-sm text-slate-400 num">{{ number_format($stats['albums'], 0, '.', '') }} آلبوم • {{ number_format($stats['items'], 0, '.', '') }} تصویر</p>
            </div>
            <button id="ga-new" class="btn-primary">+ آلبوم جدید</button>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @forelse ($albums as $a)
                <div class="card overflow-hidden transition-shadow hover:shadow-e2" data-album="{{ $a->id }}" data-name="{{ $a->title }}">
                    <div class="relative flex h-40 items-center justify-center bg-gradient-to-br from-primary to-primary-light text-white">
                        @if ($a->cover_media_id && $a->cover)
                            <img src="{{ '/uploads/'.$a->cover->url }}" alt="{{ $a->title }}" class="h-full w-full object-cover" onerror="this.style.display='none'" />
                        @endif
                        <svg viewBox="0 0 24 24" class="h-10 w-10 opacity-40" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><path d="M3.5 4.5h17v15h-17zM3.5 16l4.5-4.5 3.5 3.5 4-4 5 5M16 8.5h.01"/></svg>
                        <span class="absolute left-3 top-3 rounded-full bg-black/40 px-2.5 py-1 text-[11px] font-bold text-white backdrop-blur">{{ number_format($a->media_count, 0, '.', '') }} تصویر</span>
                    </div>
                    <div class="flex items-center justify-between p-4">
                        <div>
                            <b class="block text-sm font-extrabold text-primary">{{ $a->title }}</b>
                            <span class="text-[11px] text-slate-400">{{ $a->created_at ? \Carbon\Carbon::parse($a->created_at)->format('Y/m/d') : '' }}</span>
                        </div>
                        <button data-del-album="{{ $a->id }}" class="rounded-md border border-slate-200 px-2 py-1 text-[11px] font-bold text-red-500 transition-colors hover:border-red-400">حذف</button>
                    </div>
                </div>
            @empty
                <div class="card p-10 text-center text-sm text-slate-400 sm:col-span-2 lg:col-span-3">آلبومی ثبت نشده</div>
            @endforelse
        </div>
    </div>

    {{-- ============ Album modal ============ --}}
    <div id="ga-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
        <div class="card w-full max-w-md animate-fade-in p-6">
            <h2 class="mb-4 text-sm font-extrabold text-primary">آلبوم جدید</h2>
            <div class="space-y-4">
                <label class="block text-xs font-bold text-slate-500">عنوان آلبوم<span class="text-red-500">*</span>
                    <input id="ga-title" class="input mt-1.5" placeholder="مثلاً اردوی علمی" />
                </label>
                <label class="block text-xs font-bold text-slate-500">توضیحات
                    <textarea id="ga-desc" rows="3" class="input mt-1.5 resize-none"></textarea>
                </label>
            </div>
            <div class="mt-6 flex justify-end gap-2 border-t border-slate-200/70 pt-4">
                <button class="btn-ghost" data-close="ga-modal">انصراف</button>
                <button id="ga-save" class="btn-primary">ثبت</button>
            </div>
        </div>
    </div>

    {{-- ============ Album detail modal ============ --}}
    <div id="gal-detail" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 p-4">
        <div class="card flex max-h-[90vh] w-full max-w-3xl animate-fade-in flex-col overflow-hidden">
            <div class="flex items-center justify-between border-b border-slate-200/70 p-4">
                <h2 id="gd-title" class="text-sm font-extrabold text-primary">آلبوم</h2>
                <div class="flex items-center gap-2">
                    <label class="cursor-pointer rounded-lg bg-secondary px-3 py-1.5 text-xs font-bold text-white hover:bg-secondary-light">
                        + افزودن تصویر
                        <input id="gd-upload" type="file" accept="image/*" multiple class="hidden" />
                    </label>
                    <button class="rounded-lg p-1.5 text-slate-400 hover:bg-surface-light" data-close="gal-detail">✕</button>
                </div>
            </div>
            <div id="gd-grid" class="scroll-thin grid flex-1 grid-cols-2 gap-3 overflow-y-auto p-4 sm:grid-cols-3">
                <p class="col-span-full px-3 py-10 text-center text-sm text-slate-400">در حال بارگذاری…</p>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
(function () {
    const token = document.querySelector('meta[name="web-token"]').content;
    const api = (path, opts = {}) => {
        opts.headers = Object.assign({ Authorization: 'Bearer ' + token }, opts.headers || {});
        if (opts.body && !(opts.body instanceof FormData)) {
            opts.headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(opts.body);
        }
        return fetch('/api' + path, opts).then(async r => {
            const j = await r.json().catch(() => ({}));
            if (!r.ok) throw new Error(j.message || 'خطا');
            return j;
        });
    };
    const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const openModal = id => document.getElementById(id).classList.remove('hidden');
    const closeModal = id => document.getElementById(id).classList.add('hidden');
    document.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', () => closeModal(b.dataset.close)));
    document.querySelectorAll('#ga-modal, #gal-detail').forEach(m => m.addEventListener('click', e => { if (e.target === m) m.classList.add('hidden'); }));

    /* create album */
    document.getElementById('ga-new').addEventListener('click', () => {
        document.getElementById('ga-title').value = '';
        document.getElementById('ga-desc').value = '';
        openModal('ga-modal');
    });
    document.getElementById('ga-save').addEventListener('click', async () => {
        const title = document.getElementById('ga-title').value.trim();
        if (!title) return alert('عنوان را وارد کنید');
        const btn = document.getElementById('ga-save');
        btn.disabled = true;
        btn.textContent = 'در حال ثبت…';
        try {
            await api('/gallery/albums', { method: 'POST', body: { title, description: document.getElementById('ga-desc').value.trim() } });
            alert('آلبوم ثبت شد');
            closeModal('ga-modal');
            setTimeout(() => location.reload(), 400);
        } catch (e) {
            alert(e.message || 'خطا');
        } finally {
            btn.disabled = false;
            btn.textContent = 'ثبت';
        }
    });

    /* delete album */
    document.querySelectorAll('[data-del-album]').forEach(b => b.addEventListener('click', async () => {
        if (!confirm('آلبوم و تمام تصاویر آن حذف می‌شود. مطمئن هستید؟')) return;
        try {
            await api('/gallery/albums/' + b.dataset.delAlbum, { method: 'DELETE' });
            alert('آلبوم حذف شد');
            location.reload();
        } catch (e) {
            alert(e.message || 'خطا');
        }
    }));

    /* album detail */
    let activeAlbum = null;
    document.querySelectorAll('[data-album]').forEach(card => card.addEventListener('click', e => {
        if (e.target.closest('[data-del-album]')) return;
        activeAlbum = card.dataset.album;
        document.getElementById('gd-title').textContent = card.dataset.name;
        openModal('gal-detail');
        loadMedia();
    }));
    async function loadMedia() {
        const grid = document.getElementById('gd-grid');
        grid.innerHTML = '<p class="col-span-full px-3 py-10 text-center text-sm text-slate-400">در حال بارگذاری…</p>';
        try {
            const res = await api('/gallery/media?albumId=' + activeAlbum + '&limit=200');
            const items = (res.data && res.data.data) || res.data || [];
            if (!items.length) {
                grid.innerHTML = '<p class="col-span-full px-3 py-10 text-center text-sm text-slate-400">تصویری در این آلبوم نیست — با دکمه «افزودن تصویر» شروع کنید</p>';
                return;
            }
            grid.innerHTML = items.map(m => `
                <div class="group relative overflow-hidden rounded-xl border border-slate-200/70 bg-surface-light">
                    <img src="${'/uploads/' + esc(m.url)}" alt="${esc(m.title || m.originalName || '')}" class="h-36 w-full object-cover" onerror="this.parentElement.innerHTML='<div class=\\'flex h-36 items-center justify-center text-[11px] text-slate-400\\'>خطا</div>'" />
                    <div class="absolute inset-x-0 bottom-0 flex items-center justify-between bg-gradient-to-t from-black/60 to-transparent p-2">
                        <span class="truncate text-[11px] font-bold text-white">${esc(m.title || m.originalName || '')}</span>
                        <button data-del-media="${m.id}" class="rounded-md bg-white/20 px-1.5 py-0.5 text-[10px] font-bold text-white hover:bg-red-500">حذف</button>
                    </div>
                </div>`).join('');
            grid.querySelectorAll('[data-del-media]').forEach(b => b.addEventListener('click', async () => {
                try {
                    await api('/gallery/media/' + b.dataset.delMedia, { method: 'DELETE' });
                    loadMedia();
                } catch (e) { alert(e.message || 'خطا'); }
            }));
        } catch (e) {
            grid.innerHTML = '<p class="col-span-full px-3 py-10 text-center text-sm text-red-500">' + esc(e.message) + '</p>';
        }
    }
    document.getElementById('gd-upload').addEventListener('change', async () => {
        const input = document.getElementById('gd-upload');
        if (!input.files.length) return;
        const form = new FormData();
        Array.from(input.files).forEach(f => form.append('files', f));
        if (activeAlbum) form.append('albumId', activeAlbum);
        try {
            await fetch('/api/gallery/media/upload', {
                method: 'POST',
                headers: { Authorization: 'Bearer ' + token },
                body: form,
            }).then(async r => { const j = await r.json(); if (!r.ok) throw new Error(j.message || 'خطا'); return j; });
            alert('تصاویر بارگذاری شد');
            loadMedia();
        } catch (e) {
            alert(e.message || 'خطا در بارگذاری');
        } finally {
            input.value = '';
        }
    });
})();
</script>
@endpush
