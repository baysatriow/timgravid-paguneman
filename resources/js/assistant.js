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
        const status = root.querySelector('[data-assistant-status]');
        const statusDot = root.querySelector('[data-status-dot]');
        const errorBox = root.querySelector('[data-error]');
        const characterCount = root.querySelector('[data-character-count]');
        const newChatButton = root.querySelector('[data-new-chat]');
        let conversationId = null;
        let busy = false;

        const welcomeMarkup = transcript.querySelector('[data-welcome]')?.cloneNode(true) ?? null;

        function setStatus(label, tone = 'ready') {
            status.lastChild.textContent = ` ${label}`;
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
            clearButton.classList.add('hidden');
            historyList.querySelectorAll('[data-conversation]').forEach((button) => button.classList.remove('bg-[#e7e1d4]', 'text-[#274636]'));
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

        async function loadHistory() {
            try {
                const data = await api(root.dataset.historyUrl);
                historyList.replaceChildren();
                const conversations = Array.isArray(data?.conversations) ? data.conversations : [];
                historyEmpty.classList.toggle('hidden', conversations.length > 0);

                conversations.forEach((conversation) => {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.dataset.conversation = conversation.id;
                    button.className = 'w-full text-left px-3 py-2.5 text-xs leading-relaxed text-[#5e6258] hover:bg-[#ebe7dc] focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#a17d43]';
                    button.textContent = conversation.title || 'Percakapan tanpa judul';
                    button.addEventListener('click', () => openConversation(conversation.id, button));
                    historyList.append(button);
                });
            } catch {
                historyEmpty.textContent = 'Riwayat belum dapat dimuat. Percakapan baru tetap bisa dimulai.';
                historyEmpty.classList.remove('hidden');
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
                historyList.querySelectorAll('[data-conversation]').forEach((button) => button.classList.remove('bg-[#e7e1d4]', 'text-[#274636]'));
                selectedButton.classList.add('bg-[#e7e1d4]', 'text-[#274636]');
                clearButton.classList.remove('hidden');
                scrollToLatest();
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
            setStatus('Sedang mencari sumber', 'busy');
            renderMessage('user', message);
            const pending = renderMessage('assistant', 'Sedang mencari sumber yang sesuai…');
            input.value = '';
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
                input.focus();
            });
        });

        newChatButton.addEventListener('click', resetTranscript);

        clearButton.addEventListener('click', async () => {
            if (!conversationId || !window.confirm('Hapus percakapan ini dari riwayat?')) return;
            const id = conversationId;
            clearButton.disabled = true;
            try {
                await api(`${root.dataset.deleteUrl}/${encodeURIComponent(id)}`, { method: 'DELETE' });
                resetTranscript();
                await loadHistory();
            } catch (error) {
                showError(error.message || 'Riwayat tidak dapat dihapus.');
            } finally {
                clearButton.disabled = false;
            }
        });

        if (!enabled) {
            setStatus('Layanan belum diaktifkan', 'offline');
            showError('Petugas sistem perlu mengaktifkan Ollama dan Qdrant terlebih dahulu.');
        }
        loadHistory();
    });
});
