<?php
$canCreate = has_permission('meetings.create');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <form method="get" action="<?= base_url('meetings') ?>" class="d-flex gap-2 align-items-center">
        <select name="event_id" class="form-select form-select-sm" style="min-width:260px;" onchange="this.form.submit()">
            <option value="0">All Events &amp; Platform Meetings</option>
            <?php foreach ($events as $ev): ?>
                <option value="<?= (int) $ev['id'] ?>" <?= $activeEventId == $ev['id'] ? 'selected' : '' ?>>
                    <?= esc($ev['title']) ?> (<?= esc(strtoupper((string) ($ev['delivery_mode'] ?? 'offline'))) ?>)
                </option>
            <?php endforeach; ?>
        </select>
    </form>
</div>

<div class="row g-4">
    <?php if ($canCreate): ?>
        <div class="col-lg-4">
            <div class="ds-card p-4">
                <h5 class="fw-bold mb-3"><i class="bi bi-camera-video-fill me-2 text-danger"></i>Start / Schedule Online Meet</h5>
                <form action="<?= base_url('meetings/store') ?>" method="post" class="row g-2">
                    <?= csrf_field() ?>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Meeting Title *</label>
                        <input type="text" name="title" class="form-control form-control-sm" placeholder="e.g. Core Planning Briefing / Opening Ceremony" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Related Event (Optional)</label>
                        <select name="event_id" class="form-select form-select-sm">
                            <option value="">General / Cross-Event Core Sync</option>
                            <?php foreach ($events as $ev): ?>
                                <option value="<?= (int) $ev['id'] ?>" <?= $activeEventId == $ev['id'] ? 'selected' : '' ?>><?= esc($ev['title']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Audience Scope *</label>
                        <select name="audience" class="form-select form-select-sm">
                            <option value="core">Core Committee Only</option>
                            <option value="participants">Participants &amp; Core</option>
                            <option value="all" selected>Everyone (Open Event)</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Meeting Engine</label>
                        <select name="room_mode" class="form-select form-select-sm">
                            <option value="native" selected>OUTPLAY Built-In Room</option>
                            <option value="jitsi">Embedded Jitsi Video</option>
                            <option value="external">External Meet Link</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Scheduled Time (IST)</label>
                        <input type="datetime-local" name="scheduled_at" class="form-control form-control-sm" value="<?= date('Y-m-d\TH:i') ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">External Link (Only if External mode)</label>
                        <input type="url" name="external_url" class="form-control form-control-sm" placeholder="https://meet.google.com/...">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Agenda / Topics</label>
                        <textarea name="agenda_text" rows="2" class="form-control form-control-sm" placeholder="1. Task review&#10;2. Venue & lab readiness&#10;3. Participant Q&A"></textarea>
                    </div>
                    <div class="col-12">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="start_now" value="1" id="chkStartNow" checked>
                            <label class="form-check-label small fw-semibold" for="chkStartNow">Launch &amp; Enter Room Immediately</label>
                        </div>
                    </div>
                    <div class="col-12 mt-2">
                        <button class="btn btn-danger btn-sm w-100 fw-semibold">Create Online Meet Room</button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <div class="<?= $canCreate ? 'col-lg-8' : 'col-12' ?>">
        <div class="ds-card p-4">
            <h5 class="fw-bold mb-3">Active &amp; Scheduled Meetings (<?= count($meetings) ?>)</h5>
            <?php if (empty($meetings)): ?>
                <div class="text-center text-muted py-5">
                    <i class="bi bi-camera-video fs-1 d-block mb-2"></i>
                    No online meetings scheduled yet.
                </div>
            <?php else: ?>
                <div class="row g-3">
                    <?php foreach ($meetings as $mt): ?>
                        <?php
                        $audBadge = match ($mt['audience']) {
                            'core'         => ['danger', 'Core Only'],
                            'participants' => ['info text-dark', 'Participants + Core'],
                            default        => ['primary', 'All Participants & Staff'],
                        };
                        $stBadge = match ($mt['status']) {
                            'live'  => 'success',
                            'ended' => 'secondary',
                            default => 'warning text-dark',
                        };
                        ?>
                        <div class="col-md-6">
                            <div class="rounded-3 p-3 h-100 d-flex flex-column justify-content-between" style="background:rgba(255,255,255,0.03);border:1px solid rgba(255,255,255,0.10);">
                                <div>
                                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                        <span class="badge bg-<?= $stBadge ?>"><?= strtoupper(esc($mt['status'])) ?><?= $mt['status'] === 'live' ? ' · ' . (int) $mt['live_now'] . ' online' : '' ?></span>
                                        <span class="badge bg-<?= $audBadge[0] ?>"><?= esc($audBadge[1]) ?></span>
                                    </div>
                                    <h6 class="fw-bold mb-1"><?= esc($mt['title']) ?></h6>
                                    <div class="small text-muted mb-2">
                                        <?= ! empty($mt['event_title']) ? esc($mt['event_title']) . ' · ' : 'General Meeting · ' ?>
                                        Host: <?= esc($mt['host_name'] ?? 'Organizer') ?> · Code: <code><?= esc($mt['room_code']) ?></code>
                                    </div>
                                    <?php if (! empty($mt['agenda_text'])): ?>
                                        <div class="small rounded p-2 mb-2 text-muted" style="background:rgba(255,255,255,0.03);border:1px solid rgba(255,255,255,0.07);white-space:pre-line;"><?= esc(mb_strimwidth($mt['agenda_text'], 0, 120, '...')) ?></div>
                                    <?php endif; ?>
                                </div>
                                <div class="d-flex justify-content-between align-items-center pt-2 small" style="border-top:1px solid rgba(255,255,255,0.08);">
                                    <span class="text-muted"><i class="bi bi-clock me-1"></i><?= format_ist($mt['scheduled_at'], 'd M, h:i A') ?></span>
                                    <a href="<?= base_url('meetings/room/' . $mt['room_code']) ?>" class="btn btn-sm btn-<?= $mt['status'] === 'ended' ? 'outline-light' : 'primary' ?> fw-semibold">
                                        <?= $mt['status'] === 'ended' ? 'View Log & Minutes' : 'Join Meet' ?>
                                    </a>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
