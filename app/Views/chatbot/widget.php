<?php
$chatUser = $currentUser ?? current_user();
$chatRole = (string) ($chatUser['role'] ?? 'guest');
$chatRoleLabel = (string) ($chatUser['role_display'] ?? 'Guest');

$quickPrompts = match ($chatRole) {
    'student' => [
        ['label' => 'Open Events', 'q' => 'Which events are currently open for registration?'],
        ['label' => 'My Registrations', 'q' => 'Which events have I registered for recently?'],
        ['label' => 'My Marks & Result', 'q' => 'Have my marks been published?'],
        ['label' => 'My Pass & Lab', 'q' => 'Show my event pass and lab allocation.'],
    ],
    'teacher' => [
        ['label' => 'Event Report', 'q' => 'Generate the complete report for the current event.'],
        ['label' => 'Multi-Event Students', 'q' => 'Show students who participated in more than three competitions.'],
        ['label' => 'Pending Evaluations', 'q' => 'Which judges have not completed their evaluations?'],
        ['label' => 'Expense Summary', 'q' => 'Generate the event expense report.'],
    ],
    'judge' => [
        ['label' => 'Assigned Projects', 'q' => 'Show my assigned projects.'],
        ['label' => 'Pending Evaluations', 'q' => 'How many projects are pending evaluation?'],
        ['label' => 'Deadlines', 'q' => 'Show my evaluation deadlines.'],
        ['label' => 'Scoring Rubric', 'q' => 'Explain the scoring rubric.'],
    ],
    'college_president' => [
        ['label' => 'College Report', 'q' => 'Generate a college-wise participation report.'],
        ['label' => 'Active Events', 'q' => 'Which events are currently active?'],
        ['label' => 'Expenses', 'q' => 'Generate the event expense report.'],
        ['label' => 'Top Participants', 'q' => 'Which students have participated in the maximum number of competitions?'],
    ],
    'super_admin' => [
        ['label' => 'Platform Summary', 'q' => 'Generate a platform administration summary.'],
        ['label' => 'Current Event Report', 'q' => 'Generate the report for the current event.'],
        ['label' => 'Expense Summary', 'q' => 'Show the event-wise expense summary.'],
        ['label' => 'Active Events', 'q' => 'Which events are currently active?'],
    ],
    default => [
        ['label' => 'Open Events', 'q' => 'Which events are currently open for registration?'],
        ['label' => 'How to Register', 'q' => 'How do I register and create a team?'],
        ['label' => 'Event Schedule', 'q' => 'What is the event schedule?'],
        ['label' => 'Verify Certificate', 'q' => 'How do I verify a certificate?'],
    ],
};
$serverTtsAvailable = trim((string) env('app.openaiApiKey', env('OPENAI_API_KEY', ''))) !== '';
?>
<button type="button" id="dsChatbotFab" class="ds-chatbot-fab" title="Event Assistant" aria-label="Open Assistant">
    <i class="bi bi-chat-dots-fill"></i>
</button>

<div id="dsChatbotPanel" class="ds-chatbot-panel" role="dialog" aria-label="<?= esc($brandAssistantName ?? 'Drishya Event Assistant') ?>" data-server-tts="<?= $serverTtsAvailable ? '1' : '0' ?>">
    <div class="ds-chatbot-header p-3 text-white d-flex align-items-center justify-content-between" style="background: linear-gradient(135deg, #101016 0%, #6D28D9 100%);">
        <div class="d-flex align-items-center gap-2 overflow-hidden">
            <div class="ds-chatbot-avatar rounded-circle bg-white bg-opacity-25 d-flex align-items-center justify-content-center flex-shrink-0" style="width:34px;height:34px;">
                <i class="bi bi-robot"></i>
            </div>
            <div class="overflow-hidden">
                <div class="fw-semibold small text-truncate"><?= esc($brandAssistantName ?? 'Drishya AI Assistant') ?></div>
                <div id="dsChatbotSubtitle" class="text-white-50 text-truncate" style="font-size:0.72rem;"><?= esc($chatRoleLabel) ?> Mode</div>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2 flex-shrink-0">
            <button type="button" id="dsChatbotAutoSpeakBtn" class="btn btn-sm btn-link text-white p-1" title="Auto-Speak Replies: Off" aria-label="Toggle Auto-Speak Replies" aria-pressed="false">
                <i class="bi bi-volume-mute"></i>
            </button>
            <button type="button" id="dsChatbotHistoryBtn" class="btn btn-sm btn-link text-white p-1" title="Previous Conversations" aria-label="Previous Conversations">
                <i class="bi bi-clock-history"></i>
            </button>
            <button type="button" id="dsChatbotNewBtn" class="btn btn-sm btn-link text-white p-1" title="New Chat" aria-label="New Chat">
                <i class="bi bi-plus-circle"></i>
            </button>
            <button type="button" id="dsChatbotExpandBtn" class="btn btn-sm btn-link text-white p-1 d-none d-sm-inline-flex" title="Expand / Compact" aria-label="Toggle Panel Size">
                <i class="bi bi-arrows-angle-expand"></i>
            </button>
            <button type="button" id="dsChatbotClose" class="btn btn-sm btn-link text-white p-0 fs-5" title="Close" aria-label="Close Assistant">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>
    </div>

    <div id="dsChatbotHistoryDrawer" class="ds-chat-history d-none">
        <div class="d-flex align-items-center justify-content-between px-3 py-2 border-bottom bg-white">
            <span class="fw-semibold small text-dark">Previous Conversations</span>
            <button type="button" id="dsChatbotHistoryClose" class="btn btn-sm btn-link text-muted p-0 small">Back</button>
        </div>
        <div id="dsChatbotThreadList" class="p-2"></div>
    </div>

    <div id="dsChatbotReportDrawer" class="ds-chat-report-drawer d-none">
        <div class="d-flex align-items-center justify-content-between px-3 py-2 border-bottom bg-white">
            <span id="dsChatbotReportDrawerTitle" class="fw-semibold small text-dark text-truncate me-2">Report Preview</span>
            <div class="d-flex align-items-center gap-1 flex-shrink-0">
                <button type="button" id="dsChatbotReportPrint" class="btn btn-xs btn-outline-primary py-0 px-2" style="font-size:0.74rem;"><i class="bi bi-printer me-1"></i>Print</button>
                <a id="dsChatbotReportPdf" href="#" target="_blank" class="btn btn-xs btn-primary py-0 px-2" style="font-size:0.74rem;"><i class="bi bi-file-earmark-pdf me-1"></i>PDF</a>
                <button type="button" id="dsChatbotReportClose" class="btn btn-sm btn-link text-muted p-0 ms-1"><i class="bi bi-x-lg"></i></button>
            </div>
        </div>
        <div id="dsChatbotReportBody" class="p-3 overflow-auto flex-grow-1 bg-white"></div>
    </div>

    <div id="dsChatbotMessages" class="ds-chat-messages">
        <div class="ds-chat-bubble bot">
            Hello<?= ! empty($chatUser['name']) ? ', ' . esc(explode(' ', $chatUser['name'])[0]) : '' ?>! I'm happy to help. How can I assist you today?
        </div>
        <div id="dsChatbotQuickRow" class="d-flex flex-wrap gap-1 mb-2">
            <?php foreach ($quickPrompts as $qp): ?>
                <button type="button" class="btn btn-xs btn-outline-primary rounded-pill py-1 px-2 ds-chat-quick" style="font-size:0.72rem;" data-q="<?= esc($qp['q']) ?>"><?= esc($qp['label']) ?></button>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="ds-chat-lang-bar px-2 py-1 border-top d-flex flex-wrap align-items-center justify-content-between gap-1">
        <div class="d-flex align-items-center gap-1 overflow-hidden">
            <i class="bi bi-translate small"></i>
            <select id="dsChatbotLangSelect" class="form-select form-select-sm py-0 ds-chat-lang-select" aria-label="Voice & Reply Language">
                <option value="auto">Auto (Any Language)</option>
                <option value="en-IN">English</option>
                <option value="mr-IN">मराठी (Marathi)</option>
                <option value="hi-IN">हिन्दी (Hindi)</option>
                <option value="gu-IN">ગુજરાતી (Gujarati)</option>
                <option value="ta-IN">தமிழ் (Tamil)</option>
                <option value="te-IN">తెలుగు (Telugu)</option>
                <option value="bn-IN">বাংলা (Bengali)</option>
                <option value="kn-IN">ಕನ್ನಡ (Kannada)</option>
                <option value="ml-IN">മലയാളം (Malayalam)</option>
                <option value="pa-IN">ਪੰਜਾਬੀ (Punjabi)</option>
                <option value="ur-PK">اردو (Urdu)</option>
                <option value="es-ES">Español (Spanish)</option>
                <option value="fr-FR">Français (French)</option>
                <option value="de-DE">Deutsch (German)</option>
                <option value="ar-SA">العربية (Arabic)</option>
                <option value="ja-JP">日本語 (Japanese)</option>
            </select>
            <select id="dsChatbotVoiceSelect" class="form-select form-select-sm py-0 ds-chat-voice-select" aria-label="Select AI Voice" title="Choose Voice">
                <option value="auto">Best Soft Voice</option>
            </select>
        </div>
        <span id="dsChatbotVoiceStatus" class="ds-chat-voice-status text-truncate">Ready</span>
    </div>

    <form id="dsChatbotForm" class="p-2 border-top bg-white d-flex align-items-center gap-2">
        <button type="button" id="dsChatbotMicBtn" class="btn btn-outline-secondary btn-sm ds-chat-mic-btn flex-shrink-0" title="Speak with Microphone" aria-label="Speak with Microphone" aria-pressed="false">
            <i class="bi bi-mic-fill"></i>
        </button>
        <input type="text" id="dsChatbotInput" class="form-control form-control-sm" placeholder="Type or speak in any language..." autocomplete="off">
        <button type="submit" id="dsChatbotSendBtn" class="btn btn-primary btn-sm px-3 flex-shrink-0" title="Send"><i class="bi bi-send-fill"></i></button>
    </form>
</div>
