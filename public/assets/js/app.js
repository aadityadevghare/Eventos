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
    const chatForm = document.getElementById('dsChatbotForm');
    const chatInput = document.getElementById('dsChatbotInput');
    const chatMessages = document.getElementById('dsChatbotMessages');
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const baseUrl = document.querySelector('meta[name="base-url"]')?.getAttribute('content') || '/';

    const appendChatBubble = (text, who) => {
        if (!chatMessages) return;
        const div = document.createElement('div');
        div.className = `ds-chat-bubble ${who}`;
        div.textContent = text;
        chatMessages.appendChild(div);
        chatMessages.scrollTop = chatMessages.scrollHeight;
    };

    const sendChatQuery = async (message) => {
        if (!message.trim()) return;
        appendChatBubble(message, 'user');
        if (chatInput) chatInput.value = '';

        try {
            const body = new URLSearchParams();
            body.append('message', message);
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
            appendChatBubble(data.reply || 'Sorry, I could not process that request.', 'bot');
        } catch (err) {
            appendChatBubble('Network error reaching assistant. Please try again.', 'bot');
        }
    };

    chatFab?.addEventListener('click', () => {
        chatPanel?.classList.toggle('open');
        if (chatPanel?.classList.contains('open')) {
            chatInput?.focus();
        }
    });

    chatClose?.addEventListener('click', () => chatPanel?.classList.remove('open'));

    chatForm?.addEventListener('submit', (e) => {
        e.preventDefault();
        sendChatQuery(chatInput?.value || '');
    });

    document.querySelectorAll('.ds-chat-quick').forEach((btn) => {
        btn.addEventListener('click', () => {
            sendChatQuery(btn.getAttribute('data-q') || btn.textContent || '');
        });
    });

    // Notification quick mark-all-read
    const markAllBtn = document.getElementById('dsMarkAllReadBtn');
    markAllBtn?.addEventListener('click', async () => {
        try {
            await fetch(`${baseUrl}notifications/mark-all-read`, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken,
                },
            });
            const badge = document.getElementById('dsNotifBadge');
            if (badge) badge.remove();
            document.querySelectorAll('.ds-notif-unread').forEach((n) => n.classList.remove('fw-semibold', 'bg-light'));
        } catch (_) {}
    });
});
