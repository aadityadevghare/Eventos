document.addEventListener('DOMContentLoaded', () => {
    const sidebar = document.getElementById('dsSidebar');
    const backdrop = document.getElementById('dsSidebarBackdrop');
    const toggleBtn = document.getElementById('dsSidebarToggle');

    if (toggleBtn && sidebar) {
        toggleBtn.addEventListener('click', () => {
            if (window.innerWidth < 992) {
                sidebar.classList.toggle('show');
                backdrop?.classList.toggle('show');
            } else {
                document.body.classList.toggle('sidebar-collapsed');
            }
        });
    }

    backdrop?.addEventListener('click', () => {
        sidebar?.classList.remove('show');
        backdrop.classList.remove('show');
    });

    // Reusable table live search helper: [data-table-search="tableId"]
    document.querySelectorAll('[data-table-search]').forEach((input) => {
        const tableId = input.getAttribute('data-table-search');
        const table = document.getElementById(tableId);
        if (!table) return;
        input.addEventListener('input', () => {
            const q = input.value.trim().toLowerCase();
            table.querySelectorAll('tbody tr').forEach((row) => {
                const txt = row.textContent.toLowerCase();
                row.style.display = txt.includes(q) ? '' : 'none';
            });
        });
    });

    // Confirmation dialog helper for forms/links with [data-confirm]
    document.querySelectorAll('[data-confirm]').forEach((el) => {
        el.addEventListener('click', (e) => {
            const msg = el.getAttribute('data-confirm') || 'Are you sure you want to proceed?';
            if (!window.confirm(msg)) {
                e.preventDefault();
            }
        });
    });

    // Auto-dismiss flash alerts after 6s
    document.querySelectorAll('.alert-auto-dismiss').forEach((alertEl) => {
        setTimeout(() => {
            const bsAlert = bootstrap.Alert.getOrCreateInstance(alertEl);
            bsAlert.close();
        }, 6000);
    });

    // Chatbot Widget Logic
    const chatFab = document.getElementById('dsChatbotFab');
    const chatPanel = document.getElementById('dsChatbotPanel');
    const chatClose = document.getElementById('dsChatbotClose');
    const chatExpandBtn = document.getElementById('dsChatbotExpandBtn');
    const chatNewBtn = document.getElementById('dsChatbotNewBtn');
    const chatHistoryBtn = document.getElementById('dsChatbotHistoryBtn');
    const chatHistoryDrawer = document.getElementById('dsChatbotHistoryDrawer');
    const chatHistoryClose = document.getElementById('dsChatbotHistoryClose');
    const chatThreadList = document.getElementById('dsChatbotThreadList');
    const chatReportDrawer = document.getElementById('dsChatbotReportDrawer');
    const chatReportTitle = document.getElementById('dsChatbotReportDrawerTitle');
    const chatReportBody = document.getElementById('dsChatbotReportBody');
    const chatReportPrint = document.getElementById('dsChatbotReportPrint');
    const chatReportPdf = document.getElementById('dsChatbotReportPdf');
    const chatReportClose = document.getElementById('dsChatbotReportClose');
    const chatForm = document.getElementById('dsChatbotForm');
    const chatInput = document.getElementById('dsChatbotInput');
    const chatSendBtn = document.getElementById('dsChatbotSendBtn');
    const chatMessages = document.getElementById('dsChatbotMessages');
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const baseUrl = document.querySelector('meta[name="base-url"]')?.getAttribute('content') || '/';

    let activeThreadUid = null;
    let historyLoaded = false;
    let isSending = false;
    const initialMessagesMarkup = chatMessages ? chatMessages.innerHTML : '';

    const escapeHtml = (str) => String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');

    const formatInlineMd = (escapedLine) => {
        return escapedLine
            .replace(/`([^`]+)`/g, '<code>$1</code>')
            .replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>')
            .replace(/\*([^*]+)\*/g, '<em>$1</em>');
    };

    const renderMarkdownSafe = (rawText) => {
        const lines = String(rawText || '').replace(/\r\n/g, '\n').split('\n');
        let html = '';
        let inUl = false;
        let inOl = false;
        let i = 0;

        const closeLists = () => {
            if (inUl) { html += '</ul>'; inUl = false; }
            if (inOl) { html += '</ol>'; inOl = false; }
        };

        while (i < lines.length) {
            const line = lines[i];
            const trimmed = line.trim();

            // Markdown table detection
            if (trimmed.startsWith('|') && trimmed.endsWith('|') && i + 1 < lines.length && /^\|[\s:|-]+\|$/.test(lines[i + 1].trim())) {
                closeLists();
                const parseRow = (r) => r.trim().slice(1, -1).split('|').map((c) => formatInlineMd(escapeHtml(c.trim())));
                const headers = parseRow(trimmed);
                i += 2;
                html += '<div class="table-responsive my-2"><table class="ds-chat-table"><thead><tr>'
                    + headers.map((h) => `<th>${h}</th>`).join('')
                    + '</tr></thead><tbody>';
                while (i < lines.length && lines[i].trim().startsWith('|') && lines[i].trim().endsWith('|')) {
                    const cells = parseRow(lines[i]);
                    html += '<tr>' + cells.map((c) => `<td>${c}</td>`).join('') + '</tr>';
                    i++;
                }
                html += '</tbody></table></div>';
                continue;
            }

            if (trimmed === '') {
                closeLists();
                i++;
                continue;
            }

            if (/^#{1,4}\s+/.test(trimmed)) {
                closeLists();
                const hText = trimmed.replace(/^#{1,4}\s+/, '');
                html += `<div class="fw-bold mt-1 mb-1">${formatInlineMd(escapeHtml(hText))}</div>`;
                i++;
                continue;
            }

            if (/^[-*•]\s+/.test(trimmed)) {
                if (inOl) { html += '</ol>'; inOl = false; }
                if (!inUl) { html += '<ul class="ds-chat-list">'; inUl = true; }
                html += `<li>${formatInlineMd(escapeHtml(trimmed.replace(/^[-*•]\s+/, '')))}</li>`;
                i++;
                continue;
            }

            if (/^\d+\.\s+/.test(trimmed)) {
                if (inUl) { html += '</ul>'; inUl = false; }
                if (!inOl) { html += '<ol class="ds-chat-list">'; inOl = true; }
                html += `<li>${formatInlineMd(escapeHtml(trimmed.replace(/^\d+\.\s+/, '')))}</li>`;
                i++;
                continue;
            }

            closeLists();
            html += `<p class="mb-1">${formatInlineMd(escapeHtml(line))}</p>`;
            i++;
        }

        closeLists();
        return html || `<p class="mb-0">${escapeHtml(rawText)}</p>`;
    };

    const openReportPreview = (title, reportHtml, messageId) => {
        if (!chatReportDrawer || !chatReportBody || !chatReportTitle) return;
        chatReportTitle.textContent = title || 'Platform Report';
        chatReportBody.innerHTML = reportHtml || '<p class="text-muted small">No report content.</p>';
        if (chatReportPdf) {
            if (messageId) {
                chatReportPdf.href = `${baseUrl}chatbot/report/pdf/${messageId}`;
                chatReportPdf.classList.remove('d-none');
            } else {
                chatReportPdf.classList.add('d-none');
            }
        }
        chatReportDrawer.classList.remove('d-none');
        chatPanel?.classList.add('expanded');
    };

    const bindQuickChips = () => {
        chatMessages?.querySelectorAll('.ds-chat-quick').forEach((btn) => {
            btn.addEventListener('click', () => {
                sendChatQuery(btn.getAttribute('data-q') || btn.textContent || '');
            });
        });
    };

    const appendChatBubble = (text, who, opts = {}) => {
        if (!chatMessages) return null;
        const div = document.createElement('div');
        div.className = `ds-chat-bubble ${who}` + (opts.isError ? ' ds-chat-error' : '');

        if (who === 'user') {
            div.textContent = text;
        } else {
            const contentWrap = document.createElement('div');
            contentWrap.className = 'ds-chat-md';
            contentWrap.innerHTML = renderMarkdownSafe(text);
            div.appendChild(contentWrap);

            if (opts.dataGrounded) {
                const badge = document.createElement('div');
                badge.className = 'ds-chat-source-tag';
                badge.innerHTML = '<i class="bi bi-database-check me-1"></i>Live Platform Data';
                div.appendChild(badge);
            }

            if (opts.reportHtml) {
                const card = document.createElement('div');
                card.className = 'ds-chat-report-card';
                const rTitle = opts.reportTitle || 'Generated Report';
                card.innerHTML = `<div class="fw-semibold small text-dark text-truncate mb-1"><i class="bi bi-file-earmark-bar-graph text-primary me-1"></i>${escapeHtml(rTitle)}</div>`;
                const actions = document.createElement('div');
                actions.className = 'd-flex flex-wrap gap-1';

                const previewBtn = document.createElement('button');
                previewBtn.type = 'button';
                previewBtn.className = 'btn btn-xs btn-primary py-0 px-2';
                previewBtn.style.fontSize = '0.73rem';
                previewBtn.innerHTML = '<i class="bi bi-eye me-1"></i>View / Print Report';
                previewBtn.addEventListener('click', () => openReportPreview(rTitle, opts.reportHtml, opts.messageId));
                actions.appendChild(previewBtn);

                if (opts.messageId) {
                    const pdfLink = document.createElement('a');
                    pdfLink.href = `${baseUrl}chatbot/report/pdf/${opts.messageId}`;
                    pdfLink.target = '_blank';
                    pdfLink.className = 'btn btn-xs btn-outline-primary py-0 px-2';
                    pdfLink.style.fontSize = '0.73rem';
                    pdfLink.innerHTML = '<i class="bi bi-download me-1"></i>PDF';
                    actions.appendChild(pdfLink);
                }

                card.appendChild(actions);
                div.appendChild(card);
            }
        }

        chatMessages.appendChild(div);
        chatMessages.scrollTop = chatMessages.scrollHeight;
        return div;
    };

    const showTypingIndicator = () => {
        if (!chatMessages) return null;
        const div = document.createElement('div');
        div.className = 'ds-chat-bubble bot ds-chat-typing';
        div.innerHTML = '<span></span><span></span><span></span>';
        chatMessages.appendChild(div);
        chatMessages.scrollTop = chatMessages.scrollHeight;
        return div;
    };

    const renderThreadMessages = (messages) => {
        if (!chatMessages) return;
        chatMessages.innerHTML = initialMessagesMarkup;
        bindQuickChips();
        (messages || []).forEach((m) => {
            if (m.user_message) appendChatBubble(m.user_message, 'user');
            if (m.bot_reply) {
                let meta = {};
                try { meta = m.meta_json ? JSON.parse(m.meta_json) : {}; } catch (_) {}
                const grounded = ['database', 'hybrid', 'report'].includes(meta.mode || '');
                appendChatBubble(m.bot_reply, 'bot', {
                    messageId: m.id,
                    reportTitle: m.report_title,
                    reportHtml: m.report_html,
                    dataGrounded: grounded,
                    isError: m.response_type === 'error',
                });
            }
        });
    };

    const loadHistory = async () => {
        try {
            const res = await fetch(`${baseUrl}chatbot/history`, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            const data = await res.json();
            if (!data.ok) return;

            historyLoaded = true;
            if (data.active_thread_uid && !activeThreadUid) {
                activeThreadUid = data.active_thread_uid;
                if ((data.messages || []).length > 0) {
                    renderThreadMessages(data.messages);
                }
            }

            if (chatThreadList) {
                const threads = data.threads || [];
                if (threads.length === 0) {
                    chatThreadList.innerHTML = '<div class="text-muted small p-3 text-center">No previous conversations yet.</div>';
                } else {
                    chatThreadList.innerHTML = '';
                    threads.forEach((t) => {
                        const item = document.createElement('button');
                        item.type = 'button';
                        item.className = 'ds-chat-thread-item' + (t.thread_uid === activeThreadUid ? ' active' : '');
                        item.innerHTML = `<div class="fw-semibold small text-truncate">${escapeHtml(t.title || 'Conversation')}</div>`
                            + `<div class="text-muted" style="font-size:0.7rem;">${escapeHtml(t.last_message_at || t.created_at || '')}</div>`;
                        item.addEventListener('click', async () => {
                            const trRes = await fetch(`${baseUrl}chatbot/thread/${encodeURIComponent(t.thread_uid)}`, {
                                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                            });
                            const trData = await trRes.json();
                            if (trData.ok) {
                                activeThreadUid = t.thread_uid;
                                renderThreadMessages(trData.messages || []);
                                chatHistoryDrawer?.classList.add('d-none');
                            }
                        });
                        chatThreadList.appendChild(item);
                    });
                }
            }
        } catch (_) {}
    };

    const sendChatQuery = async (message) => {
        const trimmed = message.trim();
        if (!trimmed || isSending) return;
        isSending = true;
        if (chatSendBtn) chatSendBtn.disabled = true;

        chatHistoryDrawer?.classList.add('d-none');
        appendChatBubble(trimmed, 'user');
        if (chatInput) chatInput.value = '';
        const loader = showTypingIndicator();

        try {
            const body = new URLSearchParams();
            body.append('message', trimmed);
            if (activeThreadUid) {
                body.append('thread_uid', activeThreadUid);
            }

            const res = await fetch(`${baseUrl}chatbot/ask`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: body.toString(),
            });
            const data = await res.json();
            loader?.remove();

            if (data.thread_uid) {
                activeThreadUid = data.thread_uid;
            }

            if (data.ok) {
                appendChatBubble(data.reply || 'Done.', 'bot', {
                    messageId: data.message_id,
                    reportTitle: data.report_title,
                    reportHtml: data.report_html,
                    dataGrounded: Boolean(data.data_grounded),
                    isError: data.response_type === 'error',
                });
            } else {
                appendChatBubble(data.error || 'The AI assistant could not process that request.', 'bot', { isError: true });
            }
        } catch (err) {
            loader?.remove();
            appendChatBubble('Network error reaching the AI assistant. Please check your connection and try again.', 'bot', { isError: true });
        } finally {
            isSending = false;
            if (chatSendBtn) chatSendBtn.disabled = false;
            chatInput?.focus();
        }
    };

    chatFab?.addEventListener('click', () => {
        chatPanel?.classList.toggle('open');
        if (chatPanel?.classList.contains('open')) {
            chatInput?.focus();
            if (!historyLoaded) {
                loadHistory();
            }
        }
    });

    chatClose?.addEventListener('click', () => chatPanel?.classList.remove('open'));
    chatExpandBtn?.addEventListener('click', () => chatPanel?.classList.toggle('expanded'));

    chatNewBtn?.addEventListener('click', async () => {
        chatHistoryDrawer?.classList.add('d-none');
        chatReportDrawer?.classList.add('d-none');
        try {
            const res = await fetch(`${baseUrl}chatbot/new`, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken,
                },
            });
            const data = await res.json();
            if (data.ok && data.thread_uid) {
                activeThreadUid = data.thread_uid;
            } else {
                activeThreadUid = null;
            }
        } catch (_) {
            activeThreadUid = null;
        }
        if (chatMessages) {
            chatMessages.innerHTML = initialMessagesMarkup;
            bindQuickChips();
        }
        chatInput?.focus();
    });

    chatHistoryBtn?.addEventListener('click', async () => {
        if (!chatHistoryDrawer) return;
        const willOpen = chatHistoryDrawer.classList.contains('d-none');
        if (willOpen) {
            await loadHistory();
            chatHistoryDrawer.classList.remove('d-none');
        } else {
            chatHistoryDrawer.classList.add('d-none');
        }
    });

    chatHistoryClose?.addEventListener('click', () => chatHistoryDrawer?.classList.add('d-none'));
    chatReportClose?.addEventListener('click', () => chatReportDrawer?.classList.add('d-none'));

    chatReportPrint?.addEventListener('click', () => {
        if (!chatReportBody) return;
        const win = window.open('', '_blank', 'width=920,height=720');
        if (!win) return;
        win.document.write(`<!DOCTYPE html><html><head><title>${escapeHtml(chatReportTitle?.textContent || 'Report')}</title>`
            + `<style>body{font-family:Inter,Arial,sans-serif;padding:24px;color:#0f172a;font-size:13px}`
            + `.rpt-header{border-bottom:2px solid #2563eb;padding-bottom:10px;margin-bottom:16px}`
            + `.rpt-brand{font-size:11px;color:#2563eb;font-weight:700;text-transform:uppercase}`
            + `.rpt-title{margin:4px 0;font-size:20px}.rpt-meta{font-size:12px;color:#64748b}`
            + `.rpt-cards{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-bottom:16px}`
            + `.rpt-card{border:1px solid #cbd5e1;border-radius:8px;padding:10px;background:#f8fafc}`
            + `.rpt-card-label{font-size:11px;color:#64748b;text-transform:uppercase}.rpt-card-val{font-size:18px;font-weight:700;margin-top:2px}`
            + `.rpt-section{margin-top:16px}.rpt-section h4{font-size:14px;margin:0 0 8px;border-left:3px solid #2563eb;padding-left:8px}`
            + `.rpt-table{width:100%;border-collapse:collapse}.rpt-table th,.rpt-table td{border:1px solid #cbd5e1;padding:6px 8px;text-align:left}`
            + `.rpt-table th{background:#f1f5f9}.rpt-empty{color:#64748b;font-style:italic}</style></head><body>`
            + chatReportBody.innerHTML + `</body></html>`);
        win.document.close();
        win.focus();
        win.print();
    });

    chatForm?.addEventListener('submit', (e) => {
        e.preventDefault();
        sendChatQuery(chatInput?.value || '');
    });

    bindQuickChips();

    // Notification quick mark-all-read
    const markAllBtn = document.getElementById('dsMarkAllReadBtn');
    const notifBadge = document.getElementById('dsNotifBadge');
    const notifList  = document.getElementById('dsNotifList');
    const toastWrap  = document.getElementById('dsToastContainer');

    markAllBtn?.addEventListener('click', async () => {
        try {
            await fetch(`${baseUrl}notifications/mark-all-read`, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken,
                },
            });
            if (notifBadge) {
                notifBadge.textContent = '0';
                notifBadge.classList.add('d-none');
            }
            document.querySelectorAll('.ds-notif-unread').forEach((n) => n.classList.remove('fw-semibold', 'bg-light'));
        } catch (_) {}
    });

    // Real-time Notification Poller (updates bell badge, dropdown & live toast popups)
    if (notifList) {
        let lastNotifId = 0;
        let notifPollStarted = false;

        const showLiveToast = (item) => {
            if (!toastWrap || typeof bootstrap === 'undefined') return;
            const toastEl = document.createElement('div');
            toastEl.className = 'toast border-0 shadow-lg';
            toastEl.setAttribute('role', 'alert');
            const actionHref = item.action_url ? `${baseUrl}${String(item.action_url).replace(/^\/+/, '')}` : `${baseUrl}notifications`;
            toastEl.innerHTML = `<div class="toast-header bg-primary text-white border-0">`
                + `<i class="bi bi-bell-fill me-2"></i>`
                + `<strong class="me-auto text-truncate">${escapeHtml(item.title || 'New Notification')}</strong>`
                + `<small>Just now</small>`
                + `<button type="button" class="btn-close btn-close-white ms-2" data-bs-dismiss="toast"></button>`
                + `</div>`
                + `<div class="toast-body bg-white small">`
                + `<div class="text-dark mb-1">${escapeHtml(item.message || '')}</div>`
                + `<a href="${escapeHtml(actionHref)}" class="text-primary fw-semibold text-decoration-none">Open &rarr;</a>`
                + `</div>`;
            toastWrap.appendChild(toastEl);
            const t = bootstrap.Toast.getOrCreateInstance(toastEl, { delay: 6500 });
            t.show();
            toastEl.addEventListener('hidden.bs.toast', () => toastEl.remove());
        };

        const syncLiveNotifications = async () => {
            try {
                const res = await fetch(`${baseUrl}notifications/live?since_id=${lastNotifId}`, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                });
                if (!res.ok) return;
                const data = await res.json();
                if (!data.ok) return;

                if (notifBadge) {
                    const cnt = Number(data.unread_count || 0);
                    notifBadge.textContent = String(cnt);
                    notifBadge.classList.toggle('d-none', cnt <= 0);
                }

                if (Array.isArray(data.recent)) {
                    if (data.recent.length === 0) {
                        notifList.innerHTML = '<div class="p-4 text-center text-muted small">No notifications yet.</div>';
                    } else {
                        notifList.innerHTML = data.recent.map((n) => {
                            const href = n.action_url ? `${baseUrl}${String(n.action_url).replace(/^\/+/, '')}` : `${baseUrl}notifications`;
                            const unreadCls = Number(n.is_read) === 0 ? 'bg-light fw-semibold' : '';
                            const msg = String(n.message || '');
                            const shortMsg = msg.length > 80 ? msg.slice(0, 77) + '...' : msg;
                            return `<a href="${escapeHtml(href)}" class="dropdown-item py-2 px-3 border-bottom text-wrap ds-notif-unread ${unreadCls}">`
                                + `<div class="small">${escapeHtml(n.title || '')}</div>`
                                + `<div class="text-muted" style="font-size:0.75rem;">${escapeHtml(shortMsg)}</div>`
                                + `<div class="text-muted mt-1" style="font-size:0.68rem;">${escapeHtml(n.time_ago || '')}</div>`
                                + `</a>`;
                        }).join('');
                    }
                }

                if (notifPollStarted && Array.isArray(data.new_items) && data.new_items.length > 0) {
                    data.new_items.forEach(showLiveToast);
                }
                if (Number(data.latest_id || 0) > lastNotifId) {
                    lastNotifId = Number(data.latest_id);
                }
                notifPollStarted = true;
            } catch (_) {}
        };

        syncLiveNotifications();
        setInterval(syncLiveNotifications, 5000);
    }

    // Real-Time Email Validation (blocks disposable, typo & fake domains before submit)
    document.querySelectorAll('input[data-real-email="1"]').forEach((emailInput) => {
        const feedback = document.createElement('div');
        feedback.className = 'small mt-1 d-none';
        emailInput.insertAdjacentElement('afterend', feedback);
        let timer = null;

        const runCheck = async () => {
            const val = emailInput.value.trim();
            if (!val) {
                emailInput.setCustomValidity('');
                emailInput.classList.remove('is-valid', 'is-invalid');
                feedback.classList.add('d-none');
                return;
            }
            try {
                const body = new URLSearchParams({ email: val });
                const res  = await fetch(`${baseUrl}validate-email`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: body.toString(),
                });
                const data = await res.json();
                feedback.classList.remove('d-none', 'text-success', 'text-danger');
                if (data.valid) {
                    emailInput.setCustomValidity('');
                    emailInput.classList.remove('is-invalid');
                    emailInput.classList.add('is-valid');
                    feedback.classList.add('text-success');
                    feedback.innerHTML = '<i class="bi bi-check-circle-fill me-1"></i>' + escapeHtml(data.message || 'Valid email domain');
                } else {
                    emailInput.setCustomValidity(data.message || 'Please enter a genuine email address.');
                    emailInput.classList.remove('is-valid');
                    emailInput.classList.add('is-invalid');
                    feedback.classList.add('text-danger');
                    feedback.innerHTML = '<i class="bi bi-exclamation-circle-fill me-1"></i>' + escapeHtml(data.message || 'Invalid email');
                }
            } catch (_) {}
        };

        emailInput.addEventListener('blur', runCheck);
        emailInput.addEventListener('input', () => {
            emailInput.setCustomValidity('');
            clearTimeout(timer);
            timer = setTimeout(runCheck, 600);
        });
    });
});
