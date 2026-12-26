<?php
$configured = ! empty($aiStatus['configured']);
$provider   = strtoupper((string) ($aiStatus['provider'] ?? 'none'));
$modelName  = (string) ($aiStatus['model'] ?? '');

$studioPrompts = [
    [
        'icon'  => 'bi-file-earmark-bar-graph text-primary',
        'title' => 'Complete Current Event Report',
        'desc'  => 'Registrations, rounds, judges, results, expenses & check-ins',
        'q'     => 'Generate the complete report for the current event.',
    ],
    [
        'icon'  => 'bi-building-check text-success',
        'title' => 'College-Wise Participation Report',
        'desc'  => 'Compare turnout and approved participants across colleges',
        'q'     => 'Generate a college-wise participation report.',
    ],
    [
        'icon'  => 'bi-people-fill text-info',
        'title' => 'Multi-Competition Leaderboard',
        'desc'  => 'Find students participating in multiple competitions',
        'q'     => 'List students participating in multiple competitions.',
    ],
    [
        'icon'  => 'bi-cash-coin text-warning',
        'title' => 'Event Expense & Budget Audit',
        'desc'  => 'Total spend and category-wise expense breakdown',
        'q'     => 'Generate the event expense report.',
    ],
    [
        'icon'  => 'bi-clipboard2-pulse text-danger',
        'title' => 'Pending Judge Evaluations',
        'desc'  => 'Identify judges or rounds with incomplete evaluations',
        'q'     => 'Which judges have not completed their evaluations?',
    ],
    [
        'icon'  => 'bi-speedometer2 text-secondary',
        'title' => 'Platform Activity Summary',
        'desc'  => 'Active events, users, roles, and operational health',
        'q'     => 'Generate a platform administration summary.',
    ],
];
?>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="ds-card p-3 h-100">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="text-muted small fw-semibold">AI Engine Status</div>
                    <div class="fw-bold fs-6 mt-1">
                        <?= $configured ? esc($provider) . ' Active' : 'Not Configured' ?>
                    </div>
                    <div class="small text-muted text-truncate" style="max-width:190px;">
                        <?= $configured && $modelName !== '' ? esc($modelName) : 'Add key in Platform Settings or .env' ?>
                    </div>
                </div>
                <span class="badge <?= $configured ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' ?>">
                    <?= $configured ? 'Online' : 'Offline' ?>
                </span>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="ds-card p-3 h-100">
            <div class="text-muted small fw-semibold">AI Conversations</div>
            <div class="fw-bold fs-4 mt-1"><?= (int) ($stats['threads'] ?? 0) ?></div>
            <div class="small text-muted">Active chat threads stored</div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="ds-card p-3 h-100">
            <div class="text-muted small fw-semibold">Questions Answered</div>
            <div class="fw-bold fs-4 mt-1"><?= (int) ($stats['messages'] ?? 0) ?></div>
            <div class="small text-muted">Conversational &amp; SQL turns</div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="ds-card p-3 h-100">
            <div class="text-muted small fw-semibold">AI Reports Generated</div>
            <div class="fw-bold fs-4 mt-1"><?= (int) ($stats['reports'] ?? 0) ?></div>
            <div class="small text-muted">Live database-backed reports</div>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="ds-card p-4 mb-4">
            <div class="d-flex align-items-center justify-content-between mb-3">
                <h5 class="fw-bold mb-0"><i class="bi bi-stars text-primary me-1"></i> One-Click AI Prompts</h5>
                <span class="badge bg-primary-subtle text-primary">Live MySQL</span>
            </div>
            <div class="d-grid gap-2">
                <?php foreach ($studioPrompts as $sp): ?>
                    <button type="button"
                            class="btn btn-light border text-start p-2 studio-prompt-btn"
                            data-prompt="<?= esc($sp['q']) ?>">
                        <div class="d-flex align-items-start gap-2">
                            <i class="bi <?= esc($sp['icon']) ?> fs-5 mt-1"></i>
                            <div>
                                <div class="fw-semibold small text-dark"><?= esc($sp['title']) ?></div>
                                <div class="text-muted" style="font-size:0.75rem;"><?= esc($sp['desc']) ?></div>
                            </div>
                        </div>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="ds-card p-4">
            <h5 class="fw-bold mb-3"><i class="bi bi-file-earmark-text text-primary me-1"></i> Your Recent AI Reports</h5>
            <?php if (empty($recentReports)): ?>
                <div class="text-muted small">No AI reports generated by your account yet. Click any report prompt above to generate one.</div>
            <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($recentReports as $rep): ?>
                        <div class="list-group-item px-0 d-flex justify-content-between align-items-center gap-2">
                            <div class="overflow-hidden">
                                <div class="fw-semibold small text-truncate"><?= esc($rep['report_title'] ?: $rep['user_message']) ?></div>
                                <div class="text-muted" style="font-size:0.72rem;"><?= format_ist((string) $rep['created_at'], 'd M, h:i A') ?></div>
                            </div>
                            <a href="<?= base_url('chatbot/report/pdf/' . (int) $rep['id']) ?>" target="_blank" class="btn btn-sm btn-outline-primary flex-shrink-0">
                                <i class="bi bi-file-earmark-pdf"></i> PDF
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="ds-card p-4 d-flex flex-column" style="min-height:560px;">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-3 border-bottom mb-3">
                <div>
                    <h5 class="fw-bold mb-0">OUTPLAY AI Command Workspace</h5>
                    <div class="small text-muted">Ask natural-language analytics questions, run database queries safely, or export printable executive reports</div>
                </div>
                <div class="d-flex gap-2">
                    <button type="button" id="studioNewChatBtn" class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-plus-circle me-1"></i> New Thread
                    </button>
                    <button type="button" id="studioPrintBtn" class="btn btn-sm btn-outline-primary d-none">
                        <i class="bi bi-printer me-1"></i> Print Report
                    </button>
                    <a id="studioPdfBtn" href="#" target="_blank" class="btn btn-sm btn-primary d-none">
                        <i class="bi bi-file-earmark-pdf me-1"></i> Export PDF
                    </a>
                </div>
            </div>

            <div id="studioOutput" class="flex-grow-1 overflow-auto pe-1 mb-3" style="max-height:480px;">
                <div class="alert alert-light border small text-secondary mb-0">
                    <strong>Ready.</strong> Select a quick prompt on the left or ask any question below (for example: <em>"Compare Round 1 and Round 2 performance"</em> or <em>"Show total expenses by category"</em>).
                </div>
            </div>

            <form id="studioChatForm" class="d-flex gap-2 pt-2 border-top">
                <input type="text" id="studioChatInput" class="form-control" placeholder="Ask OUTPLAY AI anything about events, students, evaluations, or reports..." autocomplete="off" required>
                <button type="submit" id="studioChatSend" class="btn btn-primary px-4">
                    <i class="bi bi-send-fill me-1"></i> Ask AI
                </button>
            </form>
        </div>
    </div>
</div>

<script>
(() => {
    const baseUrl   = document.querySelector('meta[name="base-url"]')?.content || '/';
    const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
    const outputEl  = document.getElementById('studioOutput');
    const formEl    = document.getElementById('studioChatForm');
    const inputEl   = document.getElementById('studioChatInput');
    const sendBtn   = document.getElementById('studioChatSend');
    const newBtn    = document.getElementById('studioNewChatBtn');
    const printBtn  = document.getElementById('studioPrintBtn');
    const pdfBtn    = document.getElementById('studioPdfBtn');

    let activeThreadUid = '';
    let lastReportHtml  = '';

    const escHtml = (str) => String(str || '').replace(/[&<>"']/g, (m) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[m]));

    const formatMarkdownLite = (text) => {
        const lines = String(text || '').split(/\r?\n/);
        let html = '';
        let inTable = false;
        let inList  = false;

        const inlineFmt = (s) => escHtml(s)
            .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
            .replace(/`([^`]+)`/g, '<code>$1</code>');

        for (let i = 0; i < lines.length; i++) {
            const line = lines[i].trim();
            if (line.startsWith('|') && line.endsWith('|')) {
                const cells = line.slice(1, -1).split('|').map((c) => c.trim());
                if (cells.every((c) => /^:?-{2,}:?$/.test(c))) continue;
                if (!inTable) {
                    if (inList) { html += '</ul>'; inList = false; }
                    html += '<div class="table-responsive my-2"><table class="table table-sm table-bordered mb-0"><thead><tr>';
                    cells.forEach((c) => { html += '<th>' + inlineFmt(c) + '</th>'; });
                    html += '</tr></thead><tbody>';
                    inTable = true;
                } else {
                    html += '<tr>';
                    cells.forEach((c) => { html += '<td>' + inlineFmt(c) + '</td>'; });
                    html += '</tr>';
                }
                continue;
            }
            if (inTable) { html += '</tbody></table></div>'; inTable = false; }

            if (/^[-*]\s+/.test(line)) {
                if (!inList) { html += '<ul class="mb-2 ps-3">'; inList = true; }
                html += '<li>' + inlineFmt(line.replace(/^[-*]\s+/, '')) + '</li>';
                continue;
            }
            if (inList) { html += '</ul>'; inList = false; }

            if (line === '') {
                html += '<div class="mb-2"></div>';
            } else {
                html += '<p class="mb-1">' + inlineFmt(line) + '</p>';
            }
        }
        if (inTable) html += '</tbody></table></div>';
        if (inList)  html += '</ul>';
        return html;
    };

    const appendEntry = (html) => {
        if (outputEl.querySelector('.alert-light')) {
            outputEl.innerHTML = '';
        }
        const wrap = document.createElement('div');
        wrap.innerHTML = html;
        outputEl.appendChild(wrap);
        outputEl.scrollTop = outputEl.scrollHeight;
        return wrap;
    };

    const askStudio = async (message) => {
        const clean = String(message || '').trim();
        if (!clean) return;

        appendEntry('<div class="d-flex justify-content-end mb-2"><div class="bg-primary text-white rounded-3 px-3 py-2 small" style="max-width:85%;">' + escHtml(clean) + '</div></div>');
        const loader = appendEntry('<div class="mb-3"><div class="bg-light border rounded-3 px-3 py-2 small text-muted"><span class="spinner-border spinner-border-sm me-2"></span>Analyzing request &amp; querying live platform data...</div></div>');

        sendBtn.disabled = true;
        try {
            const body = new URLSearchParams({ message: clean, thread_uid: activeThreadUid, lang: 'auto' });
            const res  = await fetch(baseUrl + 'chatbot/ask', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                    'X-CSRF-TOKEN': csrfToken(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: body.toString(),
            });
            const data = await res.json();
            if (!res.ok || !data.ok) {
                loader.innerHTML = '<div class="alert alert-danger small mb-3">' + escHtml(data.error || 'AI Assistant could not respond right now.') + '</div>';
                return;
            }

            if (data.thread_uid) activeThreadUid = data.thread_uid;
            let content = '<div class="bg-white border rounded-3 p-3 mb-3 shadow-sm">';
            if (data.data_grounded) {
                content += '<div class="mb-2"><span class="badge bg-success-subtle text-success"><i class="bi bi-database-check me-1"></i> Live Database Grounded</span></div>';
            }
            content += '<div class="small">' + formatMarkdownLite(data.reply || '') + '</div>';
            if (data.report_html) {
                lastReportHtml = data.report_html;
                content += '<div class="border-top pt-3 mt-3">' + data.report_html + '</div>';
                printBtn.classList.remove('d-none');
                if (data.message_id) {
                    pdfBtn.href = baseUrl + 'chatbot/report/pdf/' + data.message_id;
                    pdfBtn.classList.remove('d-none');
                }
            }
            content += '</div>';
            loader.innerHTML = content;

            const studioImages = Array.isArray(data.images) && data.images.length > 0
                ? data.images
                : (data.image_url ? [{ title: 'Generated Visual', url: data.image_url, format: 'png' }] : []);
            if (studioImages.length > 0 && loader.firstElementChild) {
                const imgRow = document.createElement('div');
                imgRow.className = 'row g-2 mt-2';
                studioImages.forEach((item, idx) => {
                    if (!item || !item.url) return;
                    const col = document.createElement('div');
                    col.className = studioImages.length === 1 ? 'col-12 col-md-8' : 'col-12 col-md-4';
                    const card = document.createElement('div');
                    card.className = 'border rounded-3 p-2 bg-light';
                    const img = document.createElement('img');
                    img.src = item.url;
                    img.alt = item.title || `Generated image ${idx + 1}`;
                    img.className = 'img-fluid rounded mb-2 w-100';
                    card.appendChild(img);
                    const cap = document.createElement('div');
                    cap.className = 'd-flex justify-content-between align-items-center gap-2';
                    const ttl = document.createElement('span');
                    ttl.className = 'small fw-semibold text-dark text-truncate';
                    ttl.textContent = item.title || `Design ${idx + 1}`;
                    const dl = document.createElement('a');
                    dl.href = item.url;
                    dl.download = `outplay-design-${idx + 1}.${item.format === 'svg' ? 'svg' : 'png'}`;
                    dl.className = 'btn btn-xs btn-outline-primary py-0 px-2';
                    dl.textContent = 'Download';
                    cap.appendChild(ttl);
                    cap.appendChild(dl);
                    card.appendChild(cap);
                    col.appendChild(card);
                    imgRow.appendChild(col);
                });
                loader.firstElementChild.appendChild(imgRow);
            }

            outputEl.scrollTop = outputEl.scrollHeight;
        } catch (err) {
            loader.innerHTML = '<div class="alert alert-danger small mb-3">Network error while contacting AI Assistant.</div>';
        } finally {
            sendBtn.disabled = false;
        }
    };

    formEl.addEventListener('submit', (e) => {
        e.preventDefault();
        const q = inputEl.value.trim();
        if (!q) return;
        inputEl.value = '';
        askStudio(q);
    });

    document.querySelectorAll('.studio-prompt-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            askStudio(btn.dataset.prompt || '');
        });
    });

    newBtn.addEventListener('click', () => {
        activeThreadUid = '';
        lastReportHtml  = '';
        printBtn.classList.add('d-none');
        pdfBtn.classList.add('d-none');
        outputEl.innerHTML = '<div class="alert alert-light border small text-secondary mb-0">Started a fresh AI thread. Ask any question or choose a prompt from the left.</div>';
    });

    printBtn.addEventListener('click', () => {
        if (!lastReportHtml) return;
        const w = window.open('', '_blank', 'width=960,height=720');
        if (!w) return;
        w.document.write('<!DOCTYPE html><html><head><title>OUTPLAY AI Report</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><style>body{padding:24px;font-family:Inter,sans-serif;} .rpt-table{width:100%;border-collapse:collapse;} .rpt-table th,.rpt-table td{border:1px solid #cbd5e1;padding:6px 8px;}</style></head><body>' + lastReportHtml + '</body></html>');
        w.document.close();
        w.focus();
        setTimeout(() => w.print(), 300);
    });
})();
</script>
