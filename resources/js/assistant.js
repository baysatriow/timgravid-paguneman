document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-assistant-chat]').forEach((root) => {
        const enabled = root.dataset.enabled === 'true';
        const form = root.querySelector('[data-chat-form]');
        const input = root.querySelector('[data-message-input]');
        const sendButton = root.querySelector('[data-send-button]');
        const sendLabel = root.querySelector('[data-send-label]');
        const transcript = root.querySelector('[data-transcript]');
        const transcriptScroll = root.querySelector('[data-transcript-scroll]') ?? transcript;
        const historyList = root.querySelector('[data-history-list]');
        const historyEmpty = root.querySelector('[data-history-empty]');
        const historyCount = root.querySelector('[data-history-count]');
        const clearButton = root.querySelector('[data-clear-chat]');
        const clearAllHistoryButton = root.querySelector('[data-clear-all-history]');
        const status = root.querySelector('[data-assistant-status]');
        const statusDot = root.querySelector('[data-status-dot]');
        const errorBox = root.querySelector('[data-error]');
        const characterCount = root.querySelector('[data-character-count]');
        const newChatButton = root.querySelector('[data-new-chat]');
        const promptsBox = root.querySelector('[data-prompts]');
        const promptsToggle = root.querySelector('[data-prompts-toggle]');
        const promptsToggleBtn = root.querySelector('[data-prompts-toggle-btn]');
        const promptsChevron = root.querySelector('[data-prompts-chevron]');
        let promptsAllowed = true;
        let mobilePromptsOpen = false;
        const chatTitleEl = root.querySelector('[data-chat-title]');
        const chatTitleDisplay = root.querySelector('[data-chat-title-display]');
        const editChatTitleBtn = root.querySelector('[data-edit-chat-title]');
        const chatTitleForm = root.querySelector('[data-chat-title-form]');
        const chatTitleInput = root.querySelector('[data-chat-title-input]');
        const chatTitleCancelBtn = root.querySelector('[data-chat-title-cancel]');
        const historyToggle = root.querySelector('[data-history-toggle]');
        const publicHistory = root.querySelector('[data-public-history]');
        const historyBackdrop = root.querySelector('[data-history-backdrop]');
        const historyClose = root.querySelector('[data-history-close]');
        let conversationId = null;
        let conversationTitle = '';
        let busy = false;
        let viewToken = 0;

        function invalidateView() {
            viewToken += 1;
            busy = false;
            setSendingState(false);
        }

        const publicPage = root.closest('[data-public-assistant-page]');
        if (publicPage && window.visualViewport) {
            const fitVisibleViewport = () => {
                if (!form.contains(document.activeElement)) return;
                publicPage.style.height = `${window.visualViewport.height}px`;
                const formBounds = form.getBoundingClientRect();
                if (formBounds.bottom > window.visualViewport.offsetTop + window.visualViewport.height) {
                    form.scrollIntoView({ block: 'end' });
                }
            };
            form.addEventListener('focusin', fitVisibleViewport);
            form.addEventListener('focusout', (event) => {
                if (!form.contains(event.relatedTarget)) publicPage.style.removeProperty('height');
            });
            window.visualViewport.addEventListener('resize', fitVisibleViewport);
        }

        if (historyToggle && publicHistory && historyBackdrop && historyClose) {
            const closeHistory = (restoreFocus = false) => {
                publicHistory.classList.add('hidden');
                publicHistory.classList.remove('flex');
                historyBackdrop.classList.add('hidden');
                historyToggle.setAttribute('aria-expanded', 'false');
                if (restoreFocus) historyToggle.focus();
            };
            historyToggle.addEventListener('click', () => {
                publicHistory.classList.remove('hidden');
                publicHistory.classList.add('flex');
                historyBackdrop.classList.remove('hidden');
                historyToggle.setAttribute('aria-expanded', 'true');
                historyClose.focus();
            });
            historyClose.addEventListener('click', () => closeHistory(true));
            historyBackdrop.addEventListener('click', () => closeHistory(true));
            window.addEventListener('close-assistant-mobile-sidebar', () => closeHistory());
            root.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && historyToggle.getAttribute('aria-expanded') === 'true') {
                    closeHistory(true);
                }
            });
        }

        const welcomeMarkup = transcript.querySelector('[data-welcome]')?.cloneNode(true) ?? null;

        const ACTIVE_ITEM_CLASSES = ['bg-white', 'shadow-2xs', 'border-slate-200/90', 'text-slate-900', 'font-semibold'];
        const INACTIVE_ITEM_CLASSES = ['border-transparent', 'hover:bg-white/70', 'hover:border-slate-200/60'];

        function updateChatTitleHeader(title = '', active = false) {
            conversationTitle = active ? (title || 'Percakapan tanpa judul') : '';
            if (chatTitleEl) {
                const display = active ? conversationTitle : 'Percakapan Baru';
                chatTitleEl.textContent = display;
                chatTitleEl.title = display;
            }
            if (editChatTitleBtn) {
                editChatTitleBtn.classList.toggle('hidden', !active);
            }
            closeInlineTitleEdit();
        }

        function openInlineTitleEdit() {
            if (!conversationId || !chatTitleForm || !chatTitleDisplay || !chatTitleInput) return;
            chatTitleDisplay.classList.add('hidden');
            chatTitleForm.classList.remove('hidden');
            chatTitleInput.value = conversationTitle;
            chatTitleInput.focus();
            chatTitleInput.select();
        }

        function closeInlineTitleEdit() {
            if (!chatTitleForm || !chatTitleDisplay) return;
            chatTitleForm.classList.add('hidden');
            chatTitleDisplay.classList.remove('hidden');
        }

        function syncPromptsDisplay() {
            const isDesktop = window.innerWidth >= 640;
            if (promptsToggle) {
                promptsToggle.classList.toggle('hidden', !promptsAllowed);
            }
            if (promptsBox) {
                const show = promptsAllowed && (isDesktop || mobilePromptsOpen);
                promptsBox.classList.toggle('hidden', !show);
            }
            if (promptsToggleBtn) {
                promptsToggleBtn.setAttribute('aria-expanded', String(mobilePromptsOpen));
            }
            if (promptsChevron) {
                promptsChevron.classList.toggle('rotate-180', mobilePromptsOpen);
            }
        }

        function setPromptsVisible(visible) {
            promptsAllowed = visible;
            if (!visible) mobilePromptsOpen = false;
            syncPromptsDisplay();
        }

        promptsToggleBtn?.addEventListener('click', () => {
            mobilePromptsOpen = !mobilePromptsOpen;
            syncPromptsDisplay();
        });

        window.addEventListener('resize', syncPromptsDisplay);
        syncPromptsDisplay();

        function resizeInput() {
            input.style.height = 'auto';
            input.style.height = `${Math.min(input.scrollHeight, 128)}px`;
        }

        function setStatus(label, tone = 'ready') {
            if (!status || !statusDot) return;
            const fullLabelEl = status.querySelector('[data-status-label]');
            const shortLabelEl = status.querySelector('[data-status-label-short]');
            const shortMap = {
                ready: 'Siap',
                busy: 'Mencari...',
                offline: 'Nonaktif',
            };
            if (fullLabelEl) {
                fullLabelEl.textContent = label;
            } else if (status.lastChild) {
                status.lastChild.textContent = ` ${label}`;
            }
            if (shortLabelEl) {
                shortLabelEl.textContent = shortMap[tone] || 'Siap';
            }
            const colors = {
                ready: ['bg-emerald-50 border-emerald-200/80 text-[#274636]', 'bg-[#4c8b5e]'],
                offline: ['bg-rose-50 border-rose-200/80 text-[#8d3d35]', 'bg-[#b9685d]'],
                busy: ['bg-amber-50 border-amber-200/80 text-[#8b6b31]', 'bg-[#c49a4d] animate-pulse'],
            };
            status.className = `shrink-0 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full border text-xs font-semibold whitespace-nowrap ${colors[tone][0]}`;
            statusDot.className = `w-2 h-2 shrink-0 rounded-full ${colors[tone][1]}`;
        }

        function setSendingState(isSending) {
            sendButton.disabled = isSending || !enabled;
            if (sendLabel) {
                sendLabel.textContent = isSending ? 'Mengirim…' : 'Kirim';
            }
        }

        function clearError() {
            errorBox.textContent = '';
            errorBox.classList.add('hidden');
        }

        function showError(message) {
            errorBox.textContent = message;
            errorBox.classList.remove('hidden');
        }

        function scrollToLatest() {
            transcriptScroll.scrollTop = transcriptScroll.scrollHeight;
        }

        function setActiveHistoryItem(activeId) {
            historyList.querySelectorAll('[data-conversation-item]').forEach((item) => {
                const isActive = Boolean(activeId) && item.dataset.conversationItem === activeId;
                item.classList.remove(...ACTIVE_ITEM_CLASSES, ...INACTIVE_ITEM_CLASSES);
                item.classList.add(...(isActive ? ACTIVE_ITEM_CLASSES : INACTIVE_ITEM_CLASSES));

                const icon = item.querySelector('[data-conv-icon]');
                if (icon) {
                    icon.classList.toggle('text-[#274636]', isActive);
                    icon.classList.toggle('text-slate-400', !isActive);
                }
            });
        }

        function makeSourceList(sources) {
            if (!Array.isArray(sources) || sources.length === 0) return null;

            const section = document.createElement('section');
            section.className = 'mt-3.5 pt-3 border-t border-slate-100';
            const heading = document.createElement('p');
            heading.className = 'text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-2';
            heading.textContent = 'Sumber rujukan';
            section.append(heading);

            const list = document.createElement('ul');
            list.className = 'space-y-1.5';
            sources.forEach((source, index) => {
                if (!source || typeof source.title !== 'string') return;
                const item = document.createElement('li');
                item.className = 'min-w-0 [overflow-wrap:anywhere] rounded-lg bg-slate-50/90 border border-slate-200/70 px-3 py-2 text-xs leading-relaxed text-slate-600';
                const link = document.createElement('a');
                link.className = 'inline-flex items-center min-h-11 min-w-11 font-semibold text-[#274636] hover:underline decoration-[#b48f58] underline-offset-2';
                link.textContent = `[${index + 1}] ${source.title}`;
                try {
                    const url = new URL(source.url, window.location.origin);
                    if (url.origin === window.location.origin) {
                        link.href = url.href;
                    } else {
                        link.removeAttribute('href');
                    }
                } catch {
                    link.removeAttribute('href');
                }
                item.append(link);

                if (typeof source.excerpt === 'string' && source.excerpt.trim()) {
                    const excerpt = document.createElement('p');
                    excerpt.className = 'mt-0.5 text-[11px] text-slate-500 line-clamp-2';
                    excerpt.textContent = source.excerpt;
                    item.append(excerpt);
                }

                list.append(item);
            });
            section.append(list);
            return section;
        }

        function normalizeAssistantText(raw) {
            if (typeof raw !== 'string') return '';
            return raw
                .replace(/<(?:think|thinking|reasoning)>[\s\S]*?<\/(?:think|thinking|reasoning)>/gi, '')
                .replace(/[\u0000-\u0008\u000B\u000C\u000E-\u001F\u007F]/g, '')
                .replace(/\r\n?/g, '\n')
                .replace(/\n{3,}/g, '\n\n')
                .trim();
        }

        function appendInlineFormatted(parent, text) {
            const tokenRegex = /(`[^`\n]+`|\*\*[^*\n]+?\*\*|__[^_\n]+?__|\*(?!\s)[^*\n]+?(?<!\s)\*|\[\d{1,2}\])/g;
            let lastIndex = 0;
            let match;

            while ((match = tokenRegex.exec(text)) !== null) {
                if (match.index > lastIndex) {
                    parent.append(document.createTextNode(text.slice(lastIndex, match.index)));
                }

                const token = match[0];
                if (token.startsWith('`') && token.endsWith('`')) {
                    const code = document.createElement('code');
                    code.className = 'px-1.5 py-0.5 rounded bg-slate-100 text-slate-800 font-mono text-[12px] border border-slate-200/80';
                    code.textContent = token.slice(1, -1);
                    parent.append(code);
                } else if ((token.startsWith('**') && token.endsWith('**')) || (token.startsWith('__') && token.endsWith('__'))) {
                    const strong = document.createElement('strong');
                    strong.className = 'font-semibold text-slate-900';
                    strong.textContent = token.slice(2, -2);
                    parent.append(strong);
                } else if (token.startsWith('*') && token.endsWith('*')) {
                    const em = document.createElement('em');
                    em.className = 'italic';
                    em.textContent = token.slice(1, -1);
                    parent.append(em);
                } else if (/^\[\d{1,2}\]$/.test(token)) {
                    const badge = document.createElement('span');
                    badge.className = 'inline-flex items-center justify-center align-baseline mx-0.5 px-1.5 rounded-full text-[10px] font-bold bg-emerald-50 text-[#274636] border border-emerald-200/80';
                    badge.textContent = token;
                    parent.append(badge);
                } else {
                    parent.append(document.createTextNode(token));
                }

                lastIndex = tokenRegex.lastIndex;
            }

            if (lastIndex < text.length) {
                parent.append(document.createTextNode(text.slice(lastIndex)));
            }
        }

        function renderFormattedAssistantBody(rawText) {
            const container = document.createElement('div');
            container.className = 'space-y-2 text-sm leading-relaxed text-slate-700 [overflow-wrap:anywhere]';

            const cleaned = normalizeAssistantText(rawText);
            if (!cleaned) {
                const emptyP = document.createElement('p');
                emptyP.textContent = 'Maaf, belum ada jawaban yang dapat ditampilkan.';
                container.append(emptyP);
                return container;
            }

            const lines = cleaned.split('\n');
            let i = 0;

            while (i < lines.length) {
                const line = lines[i];
                const trimmed = line.trim();

                if (trimmed === '') {
                    i++;
                    continue;
                }

                // Fenced code block (safe even if unclosed)
                if (trimmed.startsWith('```')) {
                    const codeLines = [];
                    i++;
                    while (i < lines.length && !lines[i].trim().startsWith('```')) {
                        codeLines.push(lines[i]);
                        i++;
                    }
                    if (i < lines.length && lines[i].trim().startsWith('```')) {
                        i++;
                    }
                    const pre = document.createElement('pre');
                    pre.className = 'rounded-xl bg-slate-900 text-slate-100 p-3 text-xs font-mono overflow-x-auto leading-relaxed';
                    const code = document.createElement('code');
                    code.textContent = codeLines.join('\n');
                    pre.append(code);
                    container.append(pre);
                    continue;
                }

                // Heading (# / ## / ### / ####)
                const headingMatch = trimmed.match(/^#{1,4}\s+(.+)$/);
                if (headingMatch) {
                    const heading = document.createElement('p');
                    heading.className = 'font-bold text-slate-900 pt-1';
                    appendInlineFormatted(heading, headingMatch[1]);
                    container.append(heading);
                    i++;
                    continue;
                }

                // Blockquote (> ...)
                if (trimmed.startsWith('>')) {
                    const quoteLines = [];
                    while (i < lines.length && lines[i].trim().startsWith('>')) {
                        quoteLines.push(lines[i].trim().replace(/^>\s?/, ''));
                        i++;
                    }
                    const quote = document.createElement('blockquote');
                    quote.className = 'border-l-2 border-[#b48f58] pl-3 text-slate-600 italic space-y-1';
                    quoteLines.forEach((ql) => {
                        const p = document.createElement('p');
                        appendInlineFormatted(p, ql);
                        quote.append(p);
                    });
                    container.append(quote);
                    continue;
                }

                // Unordered list (- / * / •)
                if (/^(?:[-*•])\s+/.test(trimmed)) {
                    const ul = document.createElement('ul');
                    ul.className = 'list-disc pl-5 space-y-1';
                    while (i < lines.length && /^(?:[-*•])\s+/.test(lines[i].trim())) {
                        const li = document.createElement('li');
                        appendInlineFormatted(li, lines[i].trim().replace(/^(?:[-*•])\s+/, ''));
                        ul.append(li);
                        i++;
                    }
                    container.append(ul);
                    continue;
                }

                // Ordered list (1. / 1))
                if (/^\d+[.)]\s+/.test(trimmed)) {
                    const ol = document.createElement('ol');
                    ol.className = 'list-decimal pl-5 space-y-1';
                    while (i < lines.length && /^\d+[.)]\s+/.test(lines[i].trim())) {
                        const li = document.createElement('li');
                        appendInlineFormatted(li, lines[i].trim().replace(/^\d+[.)]\s+/, ''));
                        ol.append(li);
                        i++;
                    }
                    container.append(ol);
                    continue;
                }

                // Regular paragraph (group consecutive plain lines)
                const paraLines = [];
                while (
                    i < lines.length &&
                    lines[i].trim() !== '' &&
                    !lines[i].trim().startsWith('```') &&
                    !/^#{1,4}\s+/.test(lines[i].trim()) &&
                    !lines[i].trim().startsWith('>') &&
                    !/^(?:[-*•])\s+/.test(lines[i].trim()) &&
                    !/^\d+[.)]\s+/.test(lines[i].trim())
                ) {
                    paraLines.push(lines[i].trim());
                    i++;
                }

                const p = document.createElement('p');
                paraLines.forEach((pl, idx) => {
                    if (idx > 0) p.append(document.createElement('br'));
                    appendInlineFormatted(p, pl);
                });
                container.append(p);
            }

            return container;
        }

        function renderMessage(role, content, sources = [], { pending = false } = {}) {
            const article = document.createElement('article');
            article.className = role === 'user' ? 'ml-auto max-w-[88%] sm:max-w-[78%] lg:max-w-[70%]' : 'w-full max-w-full';
            article.dataset.role = role;

            const row = document.createElement('div');
            row.className = role === 'user' ? 'flex flex-row-reverse gap-2.5 items-start' : 'flex gap-3 items-start';

            const mark = document.createElement('span');
            mark.className = role === 'user'
                ? 'shrink-0 w-8 h-8 flex items-center justify-center bg-[#e7e1d4] text-[#31563b] font-semibold text-xs'
                : 'shrink-0 w-8 h-8 flex items-center justify-center bg-[#274636] text-[#f4e8c8] font-serif text-sm font-bold';
            mark.textContent = role === 'user' ? 'Anda' : 'T';
            mark.setAttribute('aria-hidden', 'true');

            const body = document.createElement('div');
            body.className = role === 'user'
                ? 'min-w-0 bg-[#f3f1eb] px-4 py-3 text-sm leading-relaxed text-[#343a32] whitespace-pre-wrap'
                : 'min-w-0 flex-1';

            if (role === 'assistant') {
                const label = document.createElement('p');
                label.className = 'text-xs font-bold text-[#274636] mb-1.5';
                label.textContent = 'Asisten TIMGRAVID';
                body.append(label);
            }

            if (pending) {
                const thinking = document.createElement('div');
                thinking.className = 'inline-flex items-center gap-2 text-xs text-slate-500 py-0.5';
                thinking.innerHTML = '<span class="inline-flex items-center gap-1"><span class="assistant-thinking-dot"></span><span class="assistant-thinking-dot"></span><span class="assistant-thinking-dot"></span></span><span>Sedang memproses jawaban…</span>';
                body.append(thinking);
            } else if (role === 'assistant') {
                body.append(renderFormattedAssistantBody(content));
            } else {
                const paragraph = document.createElement('p');
                paragraph.className = 'text-sm leading-relaxed text-slate-700 whitespace-pre-wrap [overflow-wrap:anywhere]';
                paragraph.textContent = typeof content === 'string' ? content : '';
                body.append(paragraph);
            }

            const sourceList = makeSourceList(sources);
            if (sourceList) body.append(sourceList);
            row.append(mark, body);
            article.append(row);

            if (role === 'assistant' && !pending && typeof content === 'string' && content.trim()) {
                const actionBar = document.createElement('div');
                actionBar.className = 'mt-1.5 ml-11 flex items-center gap-1.5';

                const copyBtn = document.createElement('button');
                copyBtn.type = 'button';
                copyBtn.className = 'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-medium text-slate-500 hover:text-slate-800 bg-white hover:bg-slate-100 border border-slate-200/90 shadow-2xs transition active:scale-95 cursor-pointer';
                copyBtn.title = 'Salin jawaban';
                const copyIcon = '<svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"></path></svg>';
                const checkIcon = '<svg class="w-3.5 h-3.5 shrink-0 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>';
                copyBtn.innerHTML = `${copyIcon}<span>Salin</span>`;

                copyBtn.addEventListener('click', async () => {
                    try {
                        if (navigator.clipboard) {
                            await navigator.clipboard.writeText(content);
                        } else {
                            const ta = document.createElement('textarea');
                            ta.value = content;
                            ta.style.position = 'fixed';
                            ta.style.opacity = '0';
                            document.body.append(ta);
                            ta.select();
                            document.execCommand('copy');
                            ta.remove();
                        }
                        copyBtn.innerHTML = `${checkIcon}<span class="text-emerald-700">Tersalin</span>`;
                        copyBtn.classList.add('border-emerald-200', 'bg-emerald-50/70');
                        setTimeout(() => {
                            copyBtn.innerHTML = `${copyIcon}<span>Salin</span>`;
                            copyBtn.classList.remove('border-emerald-200', 'bg-emerald-50/70');
                        }, 1600);
                    } catch {}
                });

                actionBar.append(copyBtn);
                article.append(actionBar);
            }

            transcript.append(article);
            scrollToLatest();
            return article;
        }

        function resetTranscript() {
            invalidateView();
            transcript.replaceChildren();
            if (welcomeMarkup) transcript.append(welcomeMarkup.cloneNode(true));
            conversationId = null;
            updateChatTitleHeader('', false);
            clearError();
            setPromptsVisible(true);
            clearButton.classList.add('hidden');
            setActiveHistoryItem(null);
            input.focus();
        }

        async function api(url, options = {}) {
            const response = await fetch(url, {
                credentials: 'same-origin',
                ...options,
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': root.dataset.csrf,
                    ...(options.body ? { 'Content-Type': 'application/json' } : {}),
                    ...(options.headers ?? {}),
                },
            });
            const body = response.status === 204 ? null : await response.json().catch(() => null);
            if (!response.ok) {
                const validationMessage = body?.errors ? Object.values(body.errors).flat()[0] : null;
                throw new Error(validationMessage || body?.message || `Permintaan gagal (${response.status}).`);
            }
            return body;
        }

        async function saveConversationTitle(id, newTitle) {
            const trimmed = newTitle.trim();
            if (!trimmed) return false;
            try {
                const data = await api(`${root.dataset.conversationUrl}/${encodeURIComponent(id)}`, {
                    method: 'PATCH',
                    body: JSON.stringify({ title: trimmed }),
                });
                const savedTitle = data?.conversation?.title || trimmed;
                if (conversationId === id) {
                    updateChatTitleHeader(savedTitle, true);
                }
                await loadHistory();
                return true;
            } catch (error) {
                showError(error.message || 'Judul percakapan tidak dapat diperbarui.');
                return false;
            }
        }

        function openAssistantDialog({
            title,
            message = '',
            confirmLabel = 'Ya, Lanjutkan',
            cancelLabel = 'Batal',
            tone = 'primary',
            input = false,
            inputValue = '',
            inputPlaceholder = '',
        }) {
            return new Promise((resolve) => {
                const overlay = document.createElement('div');
                overlay.className = 'fixed inset-0 z-[99995] flex items-center justify-center p-4 bg-slate-900/55 backdrop-blur-xs';
                overlay.setAttribute('role', 'dialog');
                overlay.setAttribute('aria-modal', 'true');

                const card = document.createElement('div');
                card.className = 'w-full max-w-sm rounded-2xl bg-[#FDFCF9] border border-[#E0DCD3] shadow-2xl overflow-hidden';

                const isDanger = tone === 'danger';
                const iconBg = isDanger ? 'bg-rose-100 text-rose-700' : 'bg-[#e7f0ea] text-[#274636]';
                const iconSvg = isDanger
                    ? '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>'
                    : '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>';

                const body = document.createElement('div');
                body.className = 'p-5 space-y-3';

                const header = document.createElement('div');
                header.className = 'flex items-start gap-3';

                const iconEl = document.createElement('span');
                iconEl.className = `shrink-0 w-10 h-10 rounded-xl inline-flex items-center justify-center ${iconBg}`;
                iconEl.innerHTML = iconSvg;

                const textWrap = document.createElement('div');
                textWrap.className = 'min-w-0 flex-1';

                const titleEl = document.createElement('h3');
                titleEl.className = 'font-serif text-base font-bold text-[#274636] leading-snug';
                titleEl.textContent = title;
                textWrap.append(titleEl);

                if (message) {
                    const msgEl = document.createElement('p');
                    msgEl.className = 'mt-1 text-xs sm:text-sm leading-relaxed text-slate-600';
                    msgEl.textContent = message;
                    textWrap.append(msgEl);
                }

                header.append(iconEl, textWrap);
                body.append(header);

                let inputEl = null;
                let validationEl = null;
                if (input) {
                    inputEl = document.createElement('input');
                    inputEl.type = 'text';
                    inputEl.maxLength = 120;
                    inputEl.value = inputValue || '';
                    inputEl.placeholder = inputPlaceholder || '';
                    inputEl.className = 'w-full h-10 rounded-lg border border-[#cdd8d1] bg-white px-3 text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:border-[#274636] focus:ring-2 focus:ring-[#274636]/20';
                    validationEl = document.createElement('p');
                    validationEl.className = 'hidden text-xs font-semibold text-rose-600';
                    body.append(inputEl, validationEl);
                }

                const footer = document.createElement('div');
                footer.className = 'px-5 py-3.5 bg-[#f5f3ec] border-t border-[#e7e1d4] grid grid-cols-2 sm:flex sm:justify-end gap-2';

                const cancelBtn = document.createElement('button');
                cancelBtn.type = 'button';
                cancelBtn.className = 'h-10 px-4 rounded-lg border border-[#d5d0c4] bg-white hover:bg-slate-50 text-xs sm:text-sm font-semibold text-slate-700 transition cursor-pointer';
                cancelBtn.textContent = cancelLabel;

                const confirmBtn = document.createElement('button');
                confirmBtn.type = 'button';
                confirmBtn.className = isDanger
                    ? 'h-10 px-4 rounded-lg bg-rose-700 hover:bg-rose-800 text-white text-xs sm:text-sm font-bold shadow-xs transition cursor-pointer'
                    : 'h-10 px-4 rounded-lg bg-[#274636] hover:bg-[#1e382b] text-white text-xs sm:text-sm font-bold shadow-xs transition cursor-pointer';
                confirmBtn.textContent = confirmLabel;

                footer.append(cancelBtn, confirmBtn);
                card.append(body, footer);
                overlay.append(card);
                document.body.appendChild(overlay);

                function cleanup(result) {
                    document.removeEventListener('keydown', onKeydown);
                    overlay.remove();
                    resolve(result);
                }

                function submit() {
                    if (inputEl) {
                        const val = inputEl.value.trim();
                        if (!val) {
                            if (validationEl) {
                                validationEl.textContent = 'Judul percakapan tidak boleh kosong.';
                                validationEl.classList.remove('hidden');
                            }
                            inputEl.focus();
                            return;
                        }
                        cleanup({ confirmed: true, value: val });
                        return;
                    }
                    cleanup({ confirmed: true, value: null });
                }

                function onKeydown(e) {
                    if (e.key === 'Escape') {
                        e.preventDefault();
                        cleanup({ confirmed: false, value: null });
                    } else if (e.key === 'Enter' && inputEl && document.activeElement === inputEl) {
                        e.preventDefault();
                        submit();
                    }
                }

                cancelBtn.addEventListener('click', () => cleanup({ confirmed: false, value: null }));
                confirmBtn.addEventListener('click', submit);
                overlay.addEventListener('click', (e) => {
                    if (e.target === overlay) cleanup({ confirmed: false, value: null });
                });
                document.addEventListener('keydown', onKeydown);

                requestAnimationFrame(() => {
                    if (inputEl) {
                        inputEl.focus();
                        inputEl.select();
                    } else {
                        confirmBtn.focus();
                    }
                });
            });
        }

        function showAssistantToast(message) {
            const toastEl = document.createElement('div');
            toastEl.className = 'fixed bottom-5 left-1/2 -translate-x-1/2 z-[99996] px-4 py-2.5 rounded-xl bg-[#274636] text-white text-xs sm:text-sm font-semibold shadow-xl border border-white/15';
            toastEl.textContent = message;
            document.body.appendChild(toastEl);
            setTimeout(() => toastEl.remove(), 1800);
        }

        async function promptRenameConversation(id, currentTitle = '') {
            const result = await openAssistantDialog({
                title: 'Ubah Judul Percakapan',
                confirmLabel: 'Simpan',
                cancelLabel: 'Batal',
                tone: 'primary',
                input: true,
                inputValue: currentTitle || '',
                inputPlaceholder: 'Masukkan judul percakapan...',
            });

            if (!result.confirmed || !result.value) return;
            await saveConversationTitle(id, result.value);
        }

        async function deleteConversationById(id, title = '') {
            const result = await openAssistantDialog({
                title: 'Hapus Percakapan?',
                message: title ? `Percakapan "${title}" akan dihapus permanen.` : 'Percakapan ini akan dihapus permanen dari riwayat.',
                confirmLabel: 'Ya, Hapus',
                cancelLabel: 'Batal',
                tone: 'danger',
            });

            if (!result.confirmed) return;

            try {
                await api(`${root.dataset.deleteUrl}/${encodeURIComponent(id)}`, { method: 'DELETE' });
                if (conversationId === id) {
                    resetTranscript();
                }
                await loadHistory();
                showAssistantToast('Percakapan telah dihapus.');
            } catch (error) {
                showError(error.message || 'Riwayat tidak dapat dihapus.');
            }
        }

        function historyTimeGroup(isoString) {
            if (!isoString) return 'Sebelumnya';
            const date = new Date(isoString);
            if (Number.isNaN(date.getTime())) return 'Sebelumnya';

            const now = new Date();
            const startOfToday = new Date(now.getFullYear(), now.getMonth(), now.getDate());
            const startOfDate = new Date(date.getFullYear(), date.getMonth(), date.getDate());
            const diffDays = Math.floor((startOfToday - startOfDate) / 86400000);

            if (diffDays <= 0) return 'Hari ini';
            if (diffDays === 1) return 'Kemarin';
            if (diffDays <= 7) return '7 hari terakhir';
            if (diffDays <= 30) return '30 hari terakhir';
            return 'Lebih lama';
        }

        async function loadHistory() {
            try {
                const data = await api(root.dataset.historyUrl);
                historyList.replaceChildren();
                const conversations = Array.isArray(data?.conversations) ? data.conversations : [];
                historyEmpty.classList.toggle('hidden', conversations.length > 0);
                if (historyCount) {
                    historyCount.textContent = String(conversations.length);
                    historyCount.classList.toggle('hidden', conversations.length === 0);
                }
                if (clearAllHistoryButton) {
                    clearAllHistoryButton.classList.toggle('hidden', conversations.length === 0);
                }

                let currentGroup = null;

                conversations.forEach((conversation) => {
                    const groupLabel = historyTimeGroup(conversation.updated_at);
                    if (groupLabel !== currentGroup) {
                        currentGroup = groupLabel;
                        const groupHeader = document.createElement('p');
                        groupHeader.className = 'px-2.5 pt-2.5 pb-1 first:pt-0.5 text-[10px] font-bold uppercase tracking-wider text-slate-400';
                        groupHeader.textContent = groupLabel;
                        historyList.append(groupHeader);
                    }

                    const isActive = conversation.id === conversationId;
                    if (isActive) {
                        updateChatTitleHeader(conversation.title || 'Percakapan tanpa judul', true);
                    }
                    const itemContainer = document.createElement('div');
                    itemContainer.dataset.conversationItem = conversation.id;
                    itemContainer.className = 'group relative flex items-center gap-0.5 w-full rounded-xl border transition duration-150';
                    itemContainer.classList.add(...(isActive ? ACTIVE_ITEM_CLASSES : INACTIVE_ITEM_CLASSES));

                    const button = document.createElement('button');
                    button.type = 'button';
                    button.dataset.conversation = conversation.id;
                    button.className = 'flex-1 min-w-0 flex items-center gap-2 text-left pl-2.5 pr-1 py-2 text-xs leading-snug text-slate-700 cursor-pointer focus-visible:outline-none';
                    button.title = conversation.title || 'Percakapan tanpa judul';

                    const iconWrap = document.createElement('span');
                    iconWrap.dataset.convIcon = '';
                    iconWrap.className = `shrink-0 ${isActive ? 'text-[#274636]' : 'text-slate-400 group-hover:text-slate-600'} transition`;
                    iconWrap.innerHTML = '<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"></path></svg>';

                    const titleSpan = document.createElement('span');
                    titleSpan.className = 'truncate';
                    titleSpan.textContent = conversation.title || 'Percakapan tanpa judul';

                    button.append(iconWrap, titleSpan);
                    button.addEventListener('click', () => {
                        openConversation(conversation.id);
                        window.dispatchEvent(new CustomEvent('close-assistant-mobile-sidebar'));
                    });

                    const actionsWrap = document.createElement('div');
                    actionsWrap.className = 'flex items-center gap-0.5 pr-1.5 shrink-0 opacity-85 sm:opacity-0 sm:group-hover:opacity-100 sm:group-focus-within:opacity-100 transition';

                    const editBtn = document.createElement('button');
                    editBtn.type = 'button';
                    editBtn.dataset.compactAction = 'true';
                    editBtn.title = 'Ubah judul percakapan';
                    editBtn.setAttribute('aria-label', 'Ubah judul percakapan');
                    editBtn.className = 'inline-flex items-center justify-center w-7 h-7 rounded-lg text-slate-400 hover:text-[#274636] hover:bg-emerald-50 transition cursor-pointer';
                    editBtn.innerHTML = '<svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path></svg>';
                    editBtn.addEventListener('click', async (e) => {
                        e.stopPropagation();
                        await promptRenameConversation(conversation.id, conversation.title);
                    });

                    const deleteBtn = document.createElement('button');
                    deleteBtn.type = 'button';
                    deleteBtn.dataset.compactAction = 'true';
                    deleteBtn.title = 'Hapus percakapan';
                    deleteBtn.setAttribute('aria-label', 'Hapus percakapan');
                    deleteBtn.className = 'inline-flex items-center justify-center w-7 h-7 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition cursor-pointer';
                    deleteBtn.innerHTML = '<svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>';
                    deleteBtn.addEventListener('click', async (e) => {
                        e.stopPropagation();
                        await deleteConversationById(conversation.id, conversation.title);
                    });

                    actionsWrap.append(editBtn, deleteBtn);
                    itemContainer.append(button, actionsWrap);
                    historyList.append(itemContainer);
                });
            } catch {
                historyEmpty.textContent = 'Riwayat belum dapat dimuat. Percakapan baru tetap bisa dimulai.';
                historyEmpty.classList.remove('hidden');
                if (historyCount) historyCount.classList.add('hidden');
                if (clearAllHistoryButton) clearAllHistoryButton.classList.add('hidden');
            }
        }

        async function openConversation(id) {
            clearError();
            invalidateView();
            const token = viewToken;
            try {
                const data = await api(`${root.dataset.conversationUrl}/${encodeURIComponent(id)}`);
                if (token !== viewToken) return;
                conversationId = data?.conversation?.id ?? id;
                updateChatTitleHeader(data?.conversation?.title || 'Percakapan tanpa judul', true);
                transcript.replaceChildren();
                const messages = data?.conversation?.messages ?? [];
                messages.forEach((message) => {
                    renderMessage(message.role, message.content, message.sources ?? []);
                });
                setActiveHistoryItem(conversationId);
                clearButton.classList.remove('hidden');
                setPromptsVisible(messages.length === 0);
                scrollToLatest();
                window.dispatchEvent(new CustomEvent('close-assistant-mobile-sidebar'));
            } catch (error) {
                if (token !== viewToken) return;
                showError(error.message || 'Riwayat percakapan tidak dapat dibuka.');
            }
        }

        async function sendMessage(value) {
            const message = value.trim();
            if (!message || busy || !enabled) return;
            busy = true;
            const token = viewToken;
            clearError();
            setSendingState(true);
            const promptsWereVisible = promptsBox && !promptsBox.classList.contains('hidden');
            setPromptsVisible(false);
            setStatus('Sedang mencari sumber', 'busy');
            const userMessage = renderMessage('user', message);
            const pending = renderMessage('assistant', '', [], { pending: true });

            try {
                const reply = await api(root.dataset.chatUrl, {
                    method: 'POST',
                    body: JSON.stringify({ message, conversation_id: conversationId }),
                });
                if (token !== viewToken) {
                    await loadHistory();
                    return;
                }
                pending.remove();
                conversationId = reply.conversation_id;
                renderMessage('assistant', reply.answer, reply.sources ?? []);
                if (input.value === value) {
                    input.value = '';
                    input.style.height = 'auto';
                    characterCount.textContent = '0/2000';
                }
                setStatus('Sumber telah diperiksa', 'ready');
                await loadHistory();
                clearButton.classList.remove('hidden');
            } catch (error) {
                if (token !== viewToken) return;
                pending.remove();
                userMessage.remove();
                setPromptsVisible(promptsWereVisible);
                const messageText = error.message || 'Asisten belum dapat menjawab saat ini.';
                showError(messageText);
                setStatus('Layanan belum terhubung', 'offline');
            } finally {
                if (token === viewToken) {
                    busy = false;
                    setSendingState(false);
                    input.focus();
                }
            }
        }

        form.addEventListener('submit', (event) => {
            event.preventDefault();
            sendMessage(input.value);
        });

        input.addEventListener('input', () => {
            characterCount.textContent = `${input.value.length}/2000`;
            resizeInput();
        });

        input.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' && !event.shiftKey) {
                event.preventDefault();
                form.requestSubmit();
            }
        });

        root.querySelectorAll('[data-prompt]').forEach((button) => {
            button.addEventListener('click', () => {
                input.value = button.dataset.prompt || '';
                characterCount.textContent = `${input.value.length}/2000`;
                mobilePromptsOpen = false;
                syncPromptsDisplay();
                resizeInput();
                input.focus();
            });
        });

        newChatButton.addEventListener('click', () => {
            resetTranscript();
            window.dispatchEvent(new CustomEvent('close-assistant-mobile-sidebar'));
        });

        if (editChatTitleBtn) {
            editChatTitleBtn.addEventListener('click', openInlineTitleEdit);
        }

        if (chatTitleEl) {
            chatTitleEl.addEventListener('dblclick', () => {
                if (conversationId) openInlineTitleEdit();
            });
        }

        if (chatTitleCancelBtn) {
            chatTitleCancelBtn.addEventListener('click', closeInlineTitleEdit);
        }

        if (chatTitleInput) {
            chatTitleInput.addEventListener('keydown', (event) => {
                if (event.key === 'Escape') {
                    event.preventDefault();
                    closeInlineTitleEdit();
                }
            });
        }

        if (chatTitleForm) {
            chatTitleForm.addEventListener('submit', async (event) => {
                event.preventDefault();
                if (!conversationId || !chatTitleInput) return;
                const saved = await saveConversationTitle(conversationId, chatTitleInput.value);
                if (saved) closeInlineTitleEdit();
            });
        }

        clearButton.addEventListener('click', async () => {
            if (!conversationId) return;
            await deleteConversationById(conversationId, conversationTitle);
        });

        if (clearAllHistoryButton) {
            clearAllHistoryButton.addEventListener('click', async () => {
                const result = await openAssistantDialog({
                    title: 'Hapus Semua Riwayat?',
                    message: 'Semua riwayat percakapan Anda akan dihapus secara permanen.',
                    confirmLabel: 'Ya, Hapus Semua',
                    cancelLabel: 'Batal',
                    tone: 'danger',
                });

                if (!result.confirmed) return;

                try {
                    await api(root.dataset.historyUrl, { method: 'DELETE' });
                    resetTranscript();
                    await loadHistory();
                    showAssistantToast('Semua riwayat percakapan telah dihapus.');
                } catch (error) {
                    showError(error.message || 'Riwayat tidak dapat dihapus.');
                }
            });
        }

        if (!enabled) {
            setStatus('Layanan belum diaktifkan', 'offline');
            showError('Petugas sistem perlu mengonfigurasi layanan AI terlebih dahulu.');
        }
        loadHistory();
    });
});
