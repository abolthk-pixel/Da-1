@extends('layouts.app')

@section('title', 'پیام‌رسان | مدرسان')

@section('content')
    <meta name="web-me" content="{{ $me }}">

    <div class="grid gap-4 lg:grid-cols-[280px_1fr]">
        {{-- ============ Conversation list ============ --}}
        <div class="card flex max-h-[calc(100vh-8rem)] flex-col overflow-hidden">
            <div class="border-b border-slate-200/70 p-3">
                <div class="mb-2 flex items-center justify-between">
                    <h2 class="text-sm font-extrabold text-primary">پیام‌ها</h2>
                    <button id="new-chat-btn" class="rounded-lg bg-secondary/10 p-1.5 text-secondary transition-colors hover:bg-secondary/20" title="گفتگوی جدید">
                        <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
                    </button>
                </div>
                <input id="conv-search" type="text" placeholder="جست‌وجو…" class="input !py-2 text-xs" />
            </div>
            <div id="conv-list" class="scroll-thin flex-1 overflow-y-auto p-2">
                @forelse ($conversations as $c)
                    <button data-conv-id="{{ $c->id }}" data-conv-name="{{ $c->name }}"
                        class="conv-row flex w-full items-center gap-2.5 rounded-xl px-2.5 py-2 text-right transition-colors hover:bg-surface-light">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-secondary/10 text-xs font-extrabold text-secondary">{{ $c->initial }}</span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-xs font-bold text-primary">{{ $c->name }}</span>
                            @if ($c->lastMessage)
                                <span class="block truncate text-[10px] text-slate-400">
                                    @if ($c->lastMessage) شما: {{ $c->lastMessage }} @endif
                                </span>
                            @endif
                        </span>
                        @if ($c->lastAt)
                            <span class="num shrink-0 text-[10px] text-slate-400">{{ \Carbon\Carbon::parse($c->lastAt)->format('H:i') }}</span>
                        @endif
                    </button>
                @empty
                    <p class="px-3 py-8 text-center text-xs text-slate-400">هنوز گفتگویی ندارید</p>
                @endforelse
            </div>
        </div>

        {{-- ============ Chat pane ============ --}}
        <div class="card flex h-[calc(100vh-8rem)] flex-col overflow-hidden">
            {{-- header --}}
            <div class="flex items-center gap-3 border-b border-slate-200/70 px-4 py-3">
                <span class="flex h-9 w-9 items-center justify-center rounded-full bg-secondary/10 text-xs font-extrabold text-secondary" id="chat-avatar">?</span>
                <div class="flex-1">
                    <div id="chat-title" class="text-sm font-extrabold text-primary">یک گفتگو انتخاب کنید</div>
                    <div id="chat-status" class="text-[10px] text-slate-400">از فهرست سمت راست گفتگو را باز کنید</div>
                </div>
                <button id="poll-btn" class="hidden rounded-lg p-2 text-slate-400 hover:bg-surface-light hover:text-secondary" title="نظرخواهی">
                    <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 4h16v4H4zM4 12h10v4H4zM4 20h13v4H4z"/></svg>
                </button>
            </div>

            {{-- messages --}}
            <div id="messages-area" class="scroll-thin flex-1 space-y-2 overflow-y-auto bg-surface-light/60 p-4"
                 style="background-image: radial-gradient(circle, rgba(15,42,74,.05) 1px, transparent 1px); background-size: 18px 18px;">
                <div class="flex h-full items-center justify-center text-sm text-slate-400">یک گفتگو انتخاب کنید</div>
            </div>

            {{-- composer --}}
            <div class="border-t border-slate-200/70 bg-white p-3">
                <div id="attach-preview" class="mb-2 flex flex-wrap gap-2"></div>
                <div class="flex items-center gap-2">
                    <button id="attach-btn" class="rounded-full p-2 text-slate-400 hover:bg-surface-light" title="پیوست">
                        <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21.44 11.05-9.19 9.19a6 6 0 0 1-8.49-8.49l8.57-8.57A4 4 0 1 1 18 8.84l-8.59 8.57a2 2 0 0 1-2.83-2.83l8.49-8.48"/></svg>
                    </button>
                    <input id="attach-input" type="file" multiple class="hidden">
                    <textarea id="msg-input" rows="1" placeholder="پیام خود را بنویسید..."
                        class="input !rounded-2xl max-h-32 min-h-[44px] resize-none !py-2.5"></textarea>
                    <button id="send-btn" class="btn-primary !rounded-full !p-2.5 shrink-0" title="ارسال">
                        <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- ============ New chat modal ============ --}}
    <div id="new-chat-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/30 p-4 backdrop-blur-sm">
        <div class="card w-full max-w-md p-5 shadow-e4">
            <div class="mb-4 flex items-center justify-between">
                <h3 class="text-sm font-extrabold text-primary">گفتگوی جدید</h3>
                <button class="modal-close rounded-lg p-1 text-slate-400 hover:bg-surface-light">✕</button>
            </div>
            <input id="contact-search" type="text" placeholder="جست‌وجوی کاربر…" class="input mb-3" />
            <div id="contact-list" class="scroll-thin max-h-72 space-y-1 overflow-y-auto">
                @foreach ($contacts as $u)
                    <button data-user-id="{{ $u->id }}" data-user-name="{{ trim(($u->first_name ?? '').' '.($u->last_name ?? '')) }}"
                        class="contact-row flex w-full items-center gap-2.5 rounded-xl px-3 py-2 text-right transition-colors hover:bg-surface-light">
                        <span class="flex h-8 w-8 items-center justify-center rounded-full bg-accent/10 text-xs font-extrabold text-accent">{{ mb_substr($u->first_name ?? '?', 0, 1) }}</span>
                        <span class="text-xs font-bold text-primary">{{ trim(($u->first_name ?? '').' '.($u->last_name ?? '')) }}</span>
                    </button>
                @endforeach
            </div>
        </div>
    </div>

    {{-- ============ Poll modal ============ --}}
    <div id="poll-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/30 p-4 backdrop-blur-sm">
        <div class="card w-full max-w-md p-5 shadow-e4">
            <div class="mb-4 flex items-center justify-between">
                <h3 class="text-sm font-extrabold text-primary">نظرخواهی جدید</h3>
                <button class="modal-close rounded-lg p-1 text-slate-400 hover:bg-surface-light">✕</button>
            </div>
            <div class="space-y-3">
                <div>
                    <label class="mb-1 block text-xs font-bold text-slate-500">سؤال</label>
                    <input id="poll-question" type="text" class="input" placeholder="سؤال خود را بنویسید…" />
                </div>
                <div>
                    <label class="mb-1 block text-xs font-bold text-slate-500">گزینه‌ها</label>
                    <div id="poll-options" class="space-y-2">
                        <input type="text" class="input poll-opt" placeholder="گزینه ۱" />
                        <input type="text" class="input poll-opt" placeholder="گزینه ۲" />
                    </div>
                </div>
                <label class="flex items-center gap-2 text-xs font-semibold text-slate-500">
                    <input type="checkbox" id="poll-anon" class="h-4 w-4 rounded border-slate-300 text-secondary" /> رأی ناشناس
                </label>
                <div class="flex gap-2 pt-1">
                    <button id="poll-submit" class="btn-primary flex-1">ایجاد نظرخواهی</button>
                    <button class="btn-ghost modal-close">انصراف</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
(function () {
    const token = document.querySelector('meta[name="web-token"]').content;
    const me = parseInt(document.querySelector('meta[name="web-me"]').content, 10);
    const messagesArea = document.getElementById('messages-area');
    const msgInput = document.getElementById('msg-input');
    const sendBtn = document.getElementById('send-btn');
    const attachInput = document.getElementById('attach-input');
    const attachPreview = document.getElementById('attach-preview');
    const pollBtn = document.getElementById('poll-btn');
    const chatTitle = document.getElementById('chat-title');
    const chatStatus = document.getElementById('chat-status');
    const chatAvatar = document.getElementById('chat-avatar');
    let activeConv = null;
    let pendingFiles = [];
    let pollTimer = null;
    const faNum = n => n == null ? '' : Number(n).toLocaleString('fa-IR');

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
    const fmtTime = iso => {
        if (!iso) return '';
        const d = new Date(iso);
        return d.toLocaleTimeString('fa-IR', { hour: '2-digit', minute: '2-digit' });
    };

    /* ---------- conversations ---------- */
    document.querySelectorAll('.conv-row').forEach(row => {
        row.addEventListener('click', () => openConversation(parseInt(row.dataset.convId, 10), row.dataset.convName));
    });

    function openConversation(id, name) {
        activeConv = id;
        document.querySelectorAll('.conv-row').forEach(r => r.classList.remove('bg-secondary/10'));
        document.querySelector(`.conv-row[data-conv-id="${id}"]`)?.classList.add('bg-secondary/10');
        chatTitle.textContent = name;
        chatStatus.textContent = 'در حال بارگذاری…';
        chatAvatar.textContent = (name || '?').charAt(0);
        pollBtn.classList.remove('hidden');
        loadMessages(id);
    }

    function loadMessages(id) {
        api('/messenger/conversations/' + id + '/messages?limit=50').then(j => {
            const msgs = j.data || [];
            messagesArea.innerHTML = msgs.map(m => bubble(m)).join('') || '<div class="py-16 text-center text-sm text-slate-400">هنوز پیامی نیست — اولین پیام را بفرستید</div>';
            messagesArea.scrollTop = messagesArea.scrollHeight;
            chatStatus.textContent = msgs.length ? '' : 'هنوز پیامی نیست';
            api('/messenger/conversations/' + id + '/read').catch(() => {});
        }).catch(e => { chatStatus.textContent = e.message; });
    }

    /* ---------- message bubble ---------- */
    function bubble(m) {
        const mine = m.senderId === me;
        const align = mine ? 'justify-start flex-row-reverse' : 'justify-end';
        const color = mine ? 'bg-secondary text-white' : 'bg-white text-primary border border-slate-200/70';
        let body = esc(m.content);
        if (m.kind === 'poll' && m.poll) body = pollCard(m.poll);
        if (m.attachments && m.attachments.length) {
            body += m.attachments.map(a =>
                a.type === 'image'
                    ? `<a href="${esc(a.url)}" target="_blank" class="block overflow-hidden rounded-xl"><img src="${esc(a.url)}" alt="${esc(a.name)}" class="max-h-48 object-contain" /></a>`
                    : `<a href="${esc(a.url)}" download class="mt-1.5 flex items-center gap-2 rounded-xl border px-3 py-2 text-xs font-bold ${mine ? 'border-white/20 bg-white/10' : 'border-slate-200'}"><svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2.5H7A2.5 2.5 0 0 0 4.5 5v14A2.5 2.5 0 0 0 7 21.5h10a2.5 2.5 0 0 0 2.5-2.5V8.5L14 2.5ZM14 2.5v6h6M9 13.5h6M12 10.5v6"/></svg><span>${esc(a.name)}</span></a>`
            ).join('');
        }
        const reactions = m.reactionCounts && Object.keys(m.reactionCounts).length
            ? `<div class="mt-1.5 flex flex-wrap gap-1">${Object.entries(m.reactionCounts).map(([emoji, users]) =>
                `<button class="react-chip flex items-center gap-1 rounded-full border px-2 py-0.5 text-xs ${users.includes(me) ? 'border-secondary/40 bg-secondary/10' : 'border-slate-200/80 bg-white'}" data-msg="${m.id}" data-emoji="${esc(emoji)}"><span>${emoji}</span><span class="num text-[10px]">${faNum(users.length)}</span></button>`
              ).join('')}</div>` : '';
        return `<div class="animate-bubble-in group relative flex w-full ${align}">
            <div class="max-w-[75%] rounded-2xl px-3 py-2 shadow-e1 ${color}">
                ${body}
                <div class="mt-0.5 flex items-center gap-1 text-[10px] ${mine ? 'text-white/70' : 'text-slate-400'}">
                    <span class="num">${fmtTime(m.createdAt)}</span>
                </div>
                ${reactions}
                <div class="absolute -top-2.5 left-0 hidden gap-0.5 group-hover:flex">
                    <button class="react-open rounded-full bg-white px-1.5 py-0.5 text-xs shadow-e2" data-msg="${m.id}" title="واکنش">😊</button>
                </div>
            </div>
        </div>`;
    }

    function pollCard(p) {
        const total = p.totalVotes || 1;
        const closed = !!p.isClosed;
        const opts = (p.options || []).map(o => {
            const pct = Math.round((o.votes / total) * 100);
            const voted = (o.voters || []).includes(me);
            const row = `<div class="rounded-lg ${voted ? 'bg-secondary/10 border border-secondary/30' : 'bg-slate-100/80'}">
                <div class="flex items-center justify-between text-xs font-bold">
                    <span>${esc(o.text)}</span><span class="num text-[10px]">${pct}٪ (${faNum(o.votes)})</span>
                </div>
                <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-slate-200"><div class="h-full rounded-full bg-secondary" style="width:${pct}%"></div></div>
            </div>`;
            return closed || voted
                ? row
                : `<button data-poll-vote data-poll="${p.id}" data-option="${o.id}" class="w-full text-right">${row}</button>`;
        }).join('');
        return `<div class="min-w-[230px] rounded-xl border border-slate-200/60 bg-white/70 p-2.5">
            <p class="mb-2 text-xs font-extrabold">${esc(p.question)}</p>
            <div class="space-y-1.5">${opts}</div>
            ${closed ? '<p class="mt-2 text-[10px] font-bold text-slate-400">نظرخواهی بسته شده است</p>' : ''}
        </div>`;
    }

    function votePoll(pollId, optionId) {
        api('/messenger/polls/' + pollId + '/vote', { method: 'POST', body: { optionId } })
            .then(() => loadMessages(activeConv))
            .catch(e => alert(e.message));
    }
    document.addEventListener('click', e => {
        const btn = e.target.closest('[data-poll-vote]');
        if (btn) votePoll(parseInt(btn.dataset.poll, 10), parseInt(btn.dataset.option, 10));
    });

    /* ---------- send ---------- */
    function sendMessage() {
        if (!activeConv) return;
        const content = msgInput.value.trim();
        if (!content && !pendingFiles.length) return;
        const fd = new FormData();
        if (content) fd.append('content', content);
        pendingFiles.forEach(f => fd.append('files', f));
        sendBtn.disabled = true;
        api('/messenger/conversations/' + activeConv + '/messages', { method: 'POST', body: fd })
            .then(() => { msgInput.value = ''; pendingFiles = []; attachPreview.innerHTML = ''; loadMessages(activeConv); })
            .catch(e => alert(e.message))
            .finally(() => { sendBtn.disabled = false; });
    }
    sendBtn.addEventListener('click', sendMessage);
    msgInput.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendMessage(); } });
    msgInput.addEventListener('input', () => { msgInput.style.height = 'auto'; msgInput.style.height = Math.min(msgInput.scrollHeight, 128) + 'px'; });

    /* ---------- attachments ---------- */
    document.getElementById('attach-btn').addEventListener('click', () => attachInput.click());
    attachInput.addEventListener('change', () => {
        pendingFiles = [...attachInput.files];
        attachPreview.innerHTML = pendingFiles.map(f =>
            `<span class="flex items-center gap-1.5 rounded-lg bg-surface-light px-2 py-1 text-[10px] font-bold text-slate-500">📎 ${esc(f.name)}</span>`
        ).join('');
        attachInput.value = '';
    });

    /* ---------- poll ---------- */
    const pollModal = document.getElementById('poll-modal');
    pollBtn.addEventListener('click', () => pollModal.classList.remove('hidden'));
    document.getElementById('poll-submit').addEventListener('click', () => {
        const question = document.getElementById('poll-question').value.trim();
        const options = [...document.querySelectorAll('.poll-opt')].map(i => i.value.trim()).filter(Boolean);
        if (!question || options.length < 2) return alert('سؤال و حداقل دو گزینه وارد کنید.');
        api('/messenger/conversations/' + activeConv + '/polls', {
            method: 'POST',
            body: { question, options, isAnonymous: document.getElementById('poll-anon').checked, multipleChoice: false },
        }).then(() => { pollModal.classList.add('hidden'); loadMessages(activeConv); })
          .catch(e => alert(e.message));
    });

    /* ---------- new chat ---------- */
    const newChatModal = document.getElementById('new-chat-modal');
    document.getElementById('new-chat-btn').addEventListener('click', () => newChatModal.classList.remove('hidden'));
    document.querySelectorAll('.modal-close').forEach(b => b.addEventListener('click', () => b.closest('.fixed').classList.add('hidden')));
    document.getElementById('contact-search').addEventListener('input', e => {
        const q = e.target.value.trim();
        document.querySelectorAll('.contact-row').forEach(r => {
            r.style.display = r.dataset.userName.includes(q) ? '' : 'none';
        });
    });
    document.querySelectorAll('.contact-row').forEach(row => {
        row.addEventListener('click', () => {
            const uid = row.dataset.userId;
            api('/messenger/conversations', { method: 'POST', body: { type: 'direct', userId: parseInt(uid, 10) } })
                .then(j => {
                    newChatModal.classList.add('hidden');
                    location.reload();
                }).catch(e => alert(e.message));
        });
    });

    /* ---------- reactions (event delegation) ---------- */
    messagesArea.addEventListener('click', e => {
        const chip = e.target.closest('.react-chip');
        if (chip) {
            api('/messenger/messages/' + chip.dataset.msg + '/react', { method: 'POST', body: { emoji: chip.dataset.emoji } })
                .then(() => loadMessages(activeConv)).catch(() => {});
            return;
        }
        const opener = e.target.closest('.react-open');
        if (opener) {
            const emojis = ['👍', '❤️', '😂', '😮', '😢', '🎉', '🔥'];
            const bar = document.createElement('div');
            bar.className = 'absolute -top-10 left-0 z-20 flex gap-1 rounded-full bg-white p-1 shadow-e3 animate-pill-pop';
            bar.innerHTML = emojis.map(em => `<button class="px-1 text-sm hover:scale-125 transition-transform" data-msg="${opener.dataset.msg}" data-emoji="${em}">${em}</button>`).join('');
            opener.closest('.group').appendChild(bar);
            bar.querySelectorAll('button').forEach(b => b.addEventListener('click', () => {
                api('/messenger/messages/' + b.dataset.msg + '/react', { method: 'POST', body: { emoji: b.dataset.emoji } })
                    .then(() => loadMessages(activeConv)).catch(() => {});
            }));
            setTimeout(() => bar.remove(), 4000);
        }
    });

    /* ---------- poll auto-refresh ---------- */
    if (activeConv) {
        pollTimer = setInterval(() => { if (activeConv && document.visibilityState === 'visible') loadMessages(activeConv); }, 30000);
    }
    setInterval(() => { if (activeConv) loadMessages(activeConv); }, 30000);
})();
</script>
@endpush
