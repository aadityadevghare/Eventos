<button type="button" id="dsChatbotFab" class="ds-chatbot-fab" title="Event Assistant" aria-label="Open Assistant">
    <i class="bi bi-chat-dots-fill"></i>
</button>

<div id="dsChatbotPanel" class="ds-chatbot-panel" role="dialog" aria-label="Drishya Event Assistant">
    <div class="p-3 text-white d-flex align-items-center justify-content-between" style="background: linear-gradient(135deg, #0f172a 0%, #2563eb 100%);">
        <div class="d-flex align-items-center gap-2">
            <div class="rounded-circle bg-white bg-opacity-25 d-flex align-items-center justify-content-center" style="width:34px;height:34px;">
                <i class="bi bi-robot"></i>
            </div>
            <div>
                <div class="fw-semibold small">Drishya Event Assistant</div>
                <div class="text-white-50" style="font-size:0.72rem;">Instant FAQ & Workflow Help</div>
            </div>
        </div>
        <button type="button" id="dsChatbotClose" class="btn btn-sm btn-link text-white p-0 fs-5">
            <i class="bi bi-x-lg"></i>
        </button>
    </div>

    <div id="dsChatbotMessages" class="ds-chat-messages">
        <div class="ds-chat-bubble bot">
            Hello<?= ! empty($currentUser['name']) ? ', ' . esc(explode(' ', $currentUser['name'])[0]) : '' ?>! Ask me about event registration, deadlines, anonymous evaluation, lab seats, passes, or certificate verification.
        </div>
        <div class="d-flex flex-wrap gap-1 mb-2">
            <button type="button" class="btn btn-xs btn-outline-primary rounded-pill py-1 px-2 ds-chat-quick" style="font-size:0.72rem;" data-q="How do I register and create a team?">Registration & Teams</button>
            <button type="button" class="btn btn-xs btn-outline-primary rounded-pill py-1 px-2 ds-chat-quick" style="font-size:0.72rem;" data-q="How do project submissions and deadlines work?">Submissions</button>
            <button type="button" class="btn btn-xs btn-outline-primary rounded-pill py-1 px-2 ds-chat-quick" style="font-size:0.72rem;" data-q="Where do I download my QR Event Pass?">Event Pass</button>
            <button type="button" class="btn btn-xs btn-outline-primary rounded-pill py-1 px-2 ds-chat-quick" style="font-size:0.72rem;" data-q="How do I verify a certificate?">Certificates</button>
        </div>
    </div>

    <form id="dsChatbotForm" class="p-2 border-top bg-white d-flex gap-2">
        <input type="text" id="dsChatbotInput" class="form-control form-control-sm" placeholder="Type your question..." autocomplete="off">
        <button type="submit" class="btn btn-primary btn-sm px-3"><i class="bi bi-send-fill"></i></button>
    </form>
</div>
