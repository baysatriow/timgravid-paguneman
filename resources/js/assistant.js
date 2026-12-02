document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-assistant-chat]').forEach((root) => {
        const enabled = root.dataset.enabled === 'true';
        const form = root.querySelector('[data-chat-form]');
        const input = root.querySelector('[data-message-input]');
        const sendButton = root.querySelector('[data-send-button]');
        const transcript = root.querySelector('[data-transcript]');
        const historyList = root.querySelector('[data-history-list]');
        const historyEmpty = root.querySelector('[data-history-empty]');
        const clearButton = root.querySelector('[data-clear-chat]');
        const clearAllHistoryButton = root.querySelector('[data-clear-all-history]');
        const status = root.querySelector('[data-assistant-status]');
        const statusDot = root.querySelector('[data-status-dot]');
        const errorBox = root.querySelector('[data-error]');
        const characterCount = root.querySelector('[data-character-count]');
        const newChatButton = root.querySelector('[data-new-chat]');
        const promptsBox = root.querySelector('[data-prompts]');
        let conversationId = null;
        let busy = false;

        const welcomeMarkup = transcript.querySelector('[data-welcome]')?.cloneNode(true) ?? null;

        function setPromptsVisible(visible) {
            if (!promptsBox) return;
            promptsBox.classList.toggle('hidden', !visible);
        }

        function resizeInput() {
            input.style.height = 'auto';
            input.style.height = `${Math.min(input.scrollHeight, 128)}px`;
        }

        function setStatus(label, tone = 'ready') {
            if (!status || !statusDot) return;
            if (status.lastChild) {
                status.lastChild.textContent = ` ${label}`;
            }
            const colors = {
                ready: ['text-[#486b52]', 'bg-[#73936b]'],
                offline: ['text-[#8d3d35]', 'bg-[#b9685d]'],
                busy: ['text-[#8b6b31]', 'bg-[#c49a4d]'],
            };
            status.className = `inline-flex items-center gap-2 text-xs font-semibold ${colors[tone][0]}`;
            statusDot.className = `w-2 h-2 rounded-full ${colors[tone][1]}`;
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
            transcript.scrollTop = transcript.scrollHeight;
        }

        function makeSourceList(sources) {
            if (!Array.isArray(sources) || sources.length === 0) return null;

            const section = document.createElement('section');
            section.className = 'mt-4 border-l-2 border-[#b48f58] pl-3';
            const heading = document.createElement('p');
            heading.className = 'text-[11px] font-bold text-[#766647] mb-2';
            heading.textContent = 'Sumber yang digunakan';
            section.append(heading);

            const list = document.createElement('ul');
            list.className = 'space-y-2';
            sources.forEach((source) => {
                if (!source || typeof source.title !== 'string') return;
                const item = document.createElement('li');
                item.className = 'text-xs leading-relaxed text-[#5d6259]';
                const link = document.createElement('a');
                link.className = 'font-semibold text-[#31563b] underline decoration-[#b48f58] underline-offset-2 hover:text-[#1d382a]';
                link.textContent = source.title;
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
                    excerpt.className = 'mt-1 text-[#74766f]';
                    excerpt.textContent = source.excerpt;
                    item.append(excerpt);
                }

                list.append(item);
            });
            section.append(list);
            return section;
        }

        function renderMessage(role, content, sources = []) {
            const article = document.createElement('article');
            article.className = role === 'user' ? 'ml-auto max-w-2xl' : 'max-w-2xl';
            article.dataset.role = role;

            const row = document.createElement('div');
            row.className = role === 'user' ? 'flex flex-row-reverse gap-3 items-start' : 'flex gap-3 items-start';
            const mark = document.createElement('span');
            mark.className = role === 'user'
                ? 'shrink-0 w-9 h-9 flex items-center justify-center bg-[#e7e1d4] text-[#31563b] font-semibold text-xs'
                : 'shrink-0 w-9 h-9 flex items-center justify-center bg-[#274636] text-[#f4e8c8] font-serif text-lg';
            mark.textContent = role === 'user' ? 'Anda' : 'T';
            mark.setAttribute('aria-hidden', 'true');

            const body = document.createElement('div');
            body.className = role === 'user'
                ? 'bg-[#f3f1eb] px-4 py-3 text-sm leading-7 text-[#343a32] whitespace-pre-wrap'
                : 'min-w-0 flex-1';

            if (role === 'assistant') {
                const label = document.createElement('p');
                label.className = 'text-xs font-semibold text-[#647263] mb-2';
                label.textContent = 'Asisten TIMGRAVID';
                body.append(label);
            }

            const paragraph = document.createElement('p');
            paragraph.className = 'text-sm leading-7 text-[#343a32] whitespace-pre-wrap break-words';
            paragraph.textContent = typeof content === 'string' ? content : '';
            body.append(paragraph);

            const sourceList = makeSourceList(sources);
            if (sourceList) body.append(sourceList);
            row.append(mark, body);
            article.append(row);
            transcript.append(article);
            scrollToLatest();
            return article;
        }

        function resetTranscript() {
            transcript.replaceChildren();
            if (welcomeMarkup) transcript.append(welcomeMarkup.cloneNode(true));
            conversationId = null;
            clearError();
            setPromptsVisible(true);
            clearButton.classList.add('hidden');
            historyList.querySelectorAll('[data-conversation-item]').forEach((item) => {
                item.classList.remove('bg-slate-200/90', 'font-semibold');
            });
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

        async function deleteConversationById(id, title = '') {
            let confirmed = false;
            if (window.Swal) {
                const result = await Swal.fire({
                    title: 'Hapus Percakapan?',
                    text: title ? `Percakapan "${title}" akan dihapus permanen.` : 'Percakapan ini akan dihapus permanen.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Ya, Hapus',
                    cancelButtonText: 'Batal',
                    confirmButtonColor: '#b91c1c'
                });
                confirmed = result.isConfirmed;
            } else {
                confirmed = window.confirm('Hapus percakapan ini dari riwayat?');
            }

            if (!confirmed) return;

            try {
                await api(`${root.dataset.deleteUrl}/${encodeURIComponent(id)}`, { method: 'DELETE' });
                if (conversationId === id) {
                    resetTranscript();
                }
                await loadHistory();
                if (window.Swal) {
                    Swal.fire({
                        title: 'Berhasil!',
                        text: 'Percakapan telah dihapus.',
                        icon: 'success',
                        timer: 1200,
                        showConfirmButton: false
                    });
                }
            } catch (error) {
                showError(error.message || 'Riwayat tidak dapat dihapus.');
            }
        }

        async function loadHistory() {
            try {
                const data = await api(root.dataset.historyUrl);
                historyList.replaceChildren();
                const conversations = Array.isArray(data?.conversations) ? data.conversations : [];
                historyEmpty.classList.toggle('hidden', conversations.length > 0);
                if (clearAllHistoryButton) {
                    clearAllHistoryButton.classList.toggle('hidden', conversations.length === 0);
                }

                conversations.forEach((conversation) => {
                    const itemContainer = document.createElement('div');
                    itemContainer.dataset.conversationItem = conversation.id;
                    itemContainer.className = 'group relative flex items-center justify-between w-full rounded-xl transition duration-150 hover:bg-slate-100 mb-1';
                    if (conversation.id === conversationId) {
                        itemContainer.classList.add('bg-slate-200/90', 'font-semibold');
                    }

                    const button = document.createElement('button');
                    button.type = 'button';
                    button.dataset.conversation = conversation.id;
                    button.className = 'flex-1 min-w-0 text-left px-3 py-2 text-xs leading-relaxed text-slate-700 truncate focus-visible:outline-none';
                    button.title = conversation.title || 'Percakapan tanpa judul';
                    button.textContent = conversation.title || 'Percakapan tanpa judul';
                    button.addEventListener('click', () => {
                        openConversation(conversation.id, button);
                        window.dispatchEvent(new CustomEvent('close-assistant-mobile-sidebar'));
                    });

                    const deleteBtn = document.createElement('button');
                    deleteBtn.type = 'button';
                    deleteBtn.title = 'Hapus percakapan';
                    deleteBtn.className = 'p-1.5 mr-1 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition opacity-80 sm:opacity-0 sm:group-hover:opacity-100 shrink-0';
                    deleteBtn.innerHTML = '<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>';
                    deleteBtn.addEventListener('click', async (e) => {
                        e.stopPropagation();
                        await deleteConversationById(conversation.id, conversation.title);
                    });

                    itemContainer.append(button, deleteBtn);
                    historyList.append(itemContainer);
                });
            } catch {
                historyEmpty.textContent = 'Riwayat belum dapat dimuat. Percakapan baru tetap bisa dimulai.';
                historyEmpty.classList.remove('hidden');
                if (clearAllHistoryButton) {
                    clearAllHistoryButton.classList.add('hidden');
                }
            }
        }

        async function openConversation(id, selectedButton) {
            clearError();
            try {
                const data = await api(`${root.dataset.conversationUrl}/${encodeURIComponent(id)}`);
                conversationId = data?.conversation?.id ?? id;
                transcript.replaceChildren();
                (data?.conversation?.messages ?? []).forEach((message) => {
                    renderMessage(message.role, message.content, message.sources ?? []);
                });
                historyList.querySelectorAll('[data-conversation-item]').forEach((item) => {
                    item.classList.remove('bg-slate-200/90', 'font-semibold');
                });
                const parentItem = selectedButton.closest('[data-conversation-item]');
                if (parentItem) {
                    parentItem.classList.add('bg-slate-200/90', 'font-semibold');
                }
                clearButton.classList.remove('hidden');
                setPromptsVisible((data?.conversation?.messages ?? []).length === 0);
                scrollToLatest();
                window.dispatchEvent(new CustomEvent('close-assistant-mobile-sidebar'));
            } catch (error) {
                showError(error.message || 'Riwayat percakapan tidak dapat dibuka.');
            }
        }

        async function sendMessage(value) {
            const message = value.trim();
            if (!message || busy || !enabled) return;
            busy = true;
            clearError();
            sendButton.disabled = true;
            setPromptsVisible(false);
            setStatus('Sedang mencari sumber', 'busy');
            renderMessage('user', message);
            const pending = renderMessage('assistant', 'Sedang mencari sumber yang sesuai…');
            input.value = '';
            input.style.height = 'auto';
            characterCount.textContent = '0/2000';

            try {
                const reply = await api(root.dataset.chatUrl, {
                    method: 'POST',
                    body: JSON.stringify({ message, conversation_id: conversationId }),
                });
                pending.remove();
                conversationId = reply.conversation_id;
                renderMessage('assistant', reply.answer, reply.sources ?? []);
                setStatus('Sumber telah diperiksa', 'ready');
                await loadHistory();
                clearButton.classList.remove('hidden');
            } catch (error) {
                pending.remove();
                const messageText = error.message || 'Asisten belum dapat menjawab saat ini.';
                renderMessage('assistant', messageText);
                showError(messageText);
                setStatus('Layanan belum terhubung', 'offline');
            } finally {
                busy = false;
                sendButton.disabled = !enabled;
                input.focus();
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
                resizeInput();
                input.focus();
            });
        });

        newChatButton.addEventListener('click', () => {
            resetTranscript();
            window.dispatchEvent(new CustomEvent('close-assistant-mobile-sidebar'));
        });

        clearButton.addEventListener('click', async () => {
            if (!conversationId) return;
            await deleteConversationById(conversationId);
        });

        if (clearAllHistoryButton) {
            clearAllHistoryButton.addEventListener('click', async () => {
                let confirmed = false;
                if (window.Swal) {
                    const result = await Swal.fire({
                        title: 'Hapus Semua Riwayat?',
                        text: 'Semua riwayat percakapan Anda akan dihapus secara permanen.',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonText: 'Ya, Hapus Semua',
                        cancelButtonText: 'Batal',
                        confirmButtonColor: '#b91c1c'
                    });
                    confirmed = result.isConfirmed;
                } else {
                    confirmed = window.confirm('Hapus semua riwayat percakapan Anda?');
                }

                if (!confirmed) return;

                try {
                    await api(root.dataset.historyUrl, { method: 'DELETE' });
                    resetTranscript();
                    await loadHistory();
                    if (window.Swal) {
                        Swal.fire({
                            title: 'Berhasil!',
                            text: 'Semua riwayat percakapan telah dihapus.',
                            icon: 'success',
                            timer: 1200,
                            showConfirmButton: false
                        });
                    }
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
