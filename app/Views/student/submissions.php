<div class="row g-4">
    <div class="col-lg-5">
        <div class="ds-card p-4">
            <h5 class="fw-bold mb-3">Submit / Update Project</h5>
            <?php if (empty($registrations)): ?>
                <p class="small text-muted">Register for an event first before submitting a project.</p>
            <?php else: ?>
                <form action="<?= base_url('student/submissions/store') ?>" method="post" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Event *</label>
                        <select name="event_id" id="subEventSel" class="form-select form-select-sm" required>
                            <?php foreach ($registrations as $r): ?>
                                <option value="<?= (int) $r['event_id'] ?>"><?= esc($r['event_title']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Evaluation Round *</label>
                        <select name="round_id" id="subRoundSel" class="form-select form-select-sm" required>
                            <?php foreach ($rounds as $rd): ?>
                                <?php
                                $dueStr = $rd['submission_deadline'] ? format_ist($rd['submission_deadline'], 'd M Y, h:i A') : 'Open';
                                $isPast = ! empty($rd['submission_deadline']) && strtotime((string) $rd['submission_deadline']) < time();
                                ?>
                                <option value="<?= (int) $rd['id'] ?>" data-event="<?= (int) $rd['event_id'] ?>">
                                    <?= esc($rd['event_title']) ?> — <?= esc($rd['round_name']) ?> (Due: <?= esc($dueStr) ?><?= $isPast ? ' - Closed' : '' ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2"><label class="form-label small fw-semibold">Project Title *</label><input type="text" name="project_title" class="form-control form-control-sm" required></div>
                    <div class="mb-2"><label class="form-label small fw-semibold">Problem Statement</label><textarea name="problem_statement" class="form-control form-control-sm" rows="2"></textarea></div>
                    <div class="mb-2"><label class="form-label small fw-semibold">Proposed Solution</label><textarea name="proposed_solution" class="form-control form-control-sm" rows="2"></textarea></div>
                    <div class="mb-2"><label class="form-label small fw-semibold">Project Description *</label><textarea name="project_description" class="form-control form-control-sm" rows="3" required></textarea></div>
                    <div class="mb-2"><label class="form-label small fw-semibold">GitHub Repository URL *</label><input type="url" name="github_repo_url" class="form-control form-control-sm" placeholder="https://github.com/org/repo" required></div>
                    <div class="row g-2 mb-2">
                        <div class="col-md-6"><label class="form-label small fw-semibold">Commit Hash (SHA)</label><input type="text" name="latest_commit_hash" class="form-control form-control-sm" placeholder="Optional 40-char SHA"></div>
                        <div class="col-md-6"><label class="form-label small fw-semibold">Extra Repo / Demo Links</label><input type="text" name="extra_repo_urls" class="form-control form-control-sm" placeholder="https://..."></div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Upload Project Documentation / Deck (PDF/DOCX/PPTX/ZIP)</label>
                        <input type="file" name="documentation_file" class="form-control form-control-sm">
                    </div>

                    <!-- Working Website Demo Video Recorder / Upload -->
                    <div class="p-3 rounded-3 border bg-light mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="small fw-bold"><i class="bi bi-camera-video-fill text-danger me-1"></i>Working Website Demo Video</span>
                            <span id="demoRecTimer" class="badge bg-secondary font-monospace">Ready</span>
                        </div>
                        <p class="text-muted mb-2" style="font-size:0.78rem;">
                            Record a live walkthrough of the website you built (screen/tab + optional mic voiceover) or upload a recorded <code>.webm</code>/<code>.mp4</code> clip (up to 50 MB).
                        </p>
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                            <button type="button" id="btnStartDemoRec" class="btn btn-sm btn-outline-danger">
                                <i class="bi bi-record-circle me-1"></i>Record Working Website
                            </button>
                            <button type="button" id="btnStopDemoRec" class="btn btn-sm btn-danger d-none">
                                <i class="bi bi-stop-fill me-1"></i>Stop Recording
                            </button>
                            <button type="button" id="btnClearDemoRec" class="btn btn-sm btn-outline-secondary d-none">
                                <i class="bi bi-trash me-1"></i>Clear
                            </button>
                            <label class="form-check form-check-inline small ms-1 mb-0">
                                <input class="form-check-input" type="checkbox" id="chkDemoMic" checked>
                                <span class="form-check-label">Mic Voiceover</span>
                            </label>
                        </div>
                        <video id="demoRecPreview" class="w-100 rounded border bg-dark mb-2 d-none" controls playsinline style="max-height:210px;"></video>
                        <div id="demoRecFileInfo" class="small text-success fw-semibold mb-2 d-none"></div>
                        <div class="mb-2">
                            <label class="form-label small mb-1">Recorded / Uploaded Video File</label>
                            <input type="file" name="demo_video_file" id="demoVideoFileInput" class="form-control form-control-sm" accept="video/webm,video/mp4,video/quicktime,video/x-matroska,.webm,.mp4,.mov,.mkv">
                        </div>
                        <div>
                            <label class="form-label small mb-1">Or Hosted Demo Video Link (Optional)</label>
                            <input type="url" name="demo_video_url" class="form-control form-control-sm" placeholder="https://loom.com/... or Google Drive / YouTube demo link">
                        </div>
                    </div>

                    <div class="mb-3"><label class="form-label small fw-semibold">Version Change Notes</label><input type="text" name="change_notes" class="form-control form-control-sm" placeholder="What changed in this version?"></div>
                    <button type="submit" class="btn btn-primary w-100">Submit Project to College President</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="ds-card p-4">
            <h5 class="fw-bold mb-3">Submission History & Versions</h5>
            <?php if (empty($submissions)): ?>
                <p class="small text-muted">No project submissions recorded yet.</p>
            <?php else: ?>
                <?php foreach ($submissions as $s): ?>
                    <?php $pvStatus = $s['president_verification_status'] ?? 'pending'; ?>
                    <div class="border rounded-3 p-3 mb-3">
                        <div class="d-flex justify-content-between align-items-start mb-1">
                            <div>
                                <h6 class="fw-bold mb-0"><?= esc($s['project_title']) ?></h6>
                                <div class="small text-muted">
                                    <code><?= esc($s['submission_code']) ?></code> &middot; <?= esc($s['event_title']) ?> &middot; <?= esc($s['round_name']) ?>
                                </div>
                            </div>
                            <div class="text-end">
                                <?= status_badge($s['status']) ?>
                                <div class="mt-1"><?= status_badge($pvStatus) ?></div>
                                <div class="small text-muted mt-1">Version <?= (int) $s['current_version'] ?></div>
                            </div>
                        </div>

                        <div class="small mt-2 p-2 rounded bg-light border">
                            <strong>Verification Flow:</strong>
                            <?php if ($pvStatus === 'pending'): ?>
                                <span class="text-warning-emphasis">Awaiting College President review before judge assignment.</span>
                            <?php elseif ($pvStatus === 'verified'): ?>
                                <span class="text-success">Verified by College President &middot; Ready to be forwarded to judge.</span>
                            <?php elseif ($pvStatus === 'forwarded_to_judge'): ?>
                                <span class="text-success fw-semibold"><i class="bi bi-check-all me-1"></i>Verified by College President &amp; Forwarded to Judge!</span>
                            <?php elseif ($pvStatus === 'rejected'): ?>
                                <span class="text-danger">Needs revision before judge evaluation.</span>
                            <?php endif; ?>
                            <?php if (! empty($s['president_remarks'])): ?>
                                <div class="text-muted mt-1"><strong>President Note:</strong> <?= esc($s['president_remarks']) ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="small mt-2">
                            <strong>Repo:</strong> <a href="<?= esc($s['github_repo_url']) ?>" target="_blank" rel="noopener"><?= esc($s['github_repo_url']) ?></a>
                            <?php if (! empty($s['latest_commit_hash'])): ?>
                                &middot; <code><?= esc(substr($s['latest_commit_hash'], 0, 10)) ?></code>
                            <?php endif; ?>
                            <?php if (! empty($s['demo_video_url'])): ?>
                                <div><strong>Demo Link:</strong> <a href="<?= esc($s['demo_video_url']) ?>" target="_blank" rel="noopener"><?= esc($s['demo_video_url']) ?></a></div>
                            <?php endif; ?>
                        </div>

                        <?php
                        $files      = $filesMap[(int) $s['id']] ?? [];
                        $videoFiles = array_values(array_filter($files, static fn ($f) => ($f['file_type'] ?? '') === 'demo_video'));
                        $docFiles   = array_values(array_filter($files, static fn ($f) => ($f['file_type'] ?? '') !== 'demo_video'));
                        ?>
                        <?php if ($videoFiles !== []): ?>
                            <div class="mt-2">
                                <strong class="small d-block mb-1"><i class="bi bi-play-circle-fill text-danger me-1"></i>Recorded Working Website Video:</strong>
                                <?php foreach ($videoFiles as $vf): ?>
                                    <video controls preload="metadata" class="w-100 rounded border bg-dark mb-1" style="max-height:240px;">
                                        <source src="<?= base_url('student/submissions/video/' . (int) $vf['id']) ?>" type="<?= esc($vf['mime_type'] ?: 'video/webm') ?>">
                                    </video>
                                    <div class="small text-muted mb-2"><?= esc($vf['original_filename']) ?> (v<?= (int) $vf['version_number'] ?>, <?= number_format(((int) $vf['file_size']) / 1048576, 2) ?> MB)</div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($docFiles !== []): ?>
                            <div class="small mt-2">
                                <strong>Files:</strong>
                                <?php foreach ($docFiles as $f): ?>
                                    <span class="badge bg-light text-dark border me-1"><?= esc($f['original_filename']) ?> (v<?= (int) $f['version_number'] ?>)</span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <?php $vers = $versionsMap[(int) $s['id']] ?? []; ?>
                        <?php if ($vers !== []): ?>
                            <div class="mt-2 pt-2 border-top small">
                                <strong class="text-muted">Version Log:</strong>
                                <?php foreach ($vers as $v): ?>
                                    <div class="text-muted">v<?= (int) $v['version_number'] ?> &middot; <?= format_ist($v['created_at'], 'd M Y, h:i A') ?> — <?= esc($v['change_notes']) ?></div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const evSel = document.getElementById('subEventSel');
    const rdSel = document.getElementById('subRoundSel');
    if (evSel && rdSel) {
        const filterRounds = () => {
            const eid = evSel.value;
            let firstVisible = null;
            [...rdSel.options].forEach((opt) => {
                const match = opt.getAttribute('data-event') === eid;
                opt.hidden = !match;
                opt.disabled = !match;
                if (match && !firstVisible) firstVisible = opt;
            });
            if (rdSel.selectedOptions[0]?.hidden && firstVisible) {
                firstVisible.selected = true;
            }
        };
        evSel.addEventListener('change', filterRounds);
        filterRounds();
    }

    const startBtn   = document.getElementById('btnStartDemoRec');
    const stopBtn    = document.getElementById('btnStopDemoRec');
    const clearBtn   = document.getElementById('btnClearDemoRec');
    const micChk     = document.getElementById('chkDemoMic');
    const timerEl    = document.getElementById('demoRecTimer');
    const previewEl  = document.getElementById('demoRecPreview');
    const fileInfoEl = document.getElementById('demoRecFileInfo');
    const fileInput  = document.getElementById('demoVideoFileInput');
    if (!startBtn || !stopBtn || !fileInput) return;

    let mediaRecorder = null;
    let activeStream  = null;
    let micStream     = null;
    let audioCtx      = null;
    let chunks        = [];
    let timerId       = null;
    let startedAt     = 0;
    let objectUrl     = null;

    const cleanupStreams = () => {
        if (timerId) { clearInterval(timerId); timerId = null; }
        if (activeStream) {
            activeStream.getTracks().forEach((t) => t.stop());
            activeStream = null;
        }
        if (micStream) {
            micStream.getTracks().forEach((t) => t.stop());
            micStream = null;
        }
        if (audioCtx) {
            audioCtx.close().catch(() => {});
            audioCtx = null;
        }
    };

    const setRecordingUi = (recording) => {
        startBtn.classList.toggle('d-none', recording);
        stopBtn.classList.toggle('d-none', !recording);
        timerEl.className = recording ? 'badge bg-danger font-monospace' : 'badge bg-secondary font-monospace';
        if (!recording && !fileInput.files.length) {
            timerEl.textContent = 'Ready';
        }
    };

    startBtn.addEventListener('click', async () => {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getDisplayMedia || typeof MediaRecorder === 'undefined') {
            alert('Screen recording is not supported in this browser. Please upload a recorded .mp4 or .webm file below.');
            return;
        }
        try {
            const displayStream = await navigator.mediaDevices.getDisplayMedia({
                video: { frameRate: { ideal: 30, max: 30 } },
                audio: true
            });

            const tracks = [...displayStream.getVideoTracks()];
            const sysAudio = displayStream.getAudioTracks();

            if (micChk && micChk.checked && navigator.mediaDevices.getUserMedia) {
                try {
                    micStream = await navigator.mediaDevices.getUserMedia({ audio: true });
                } catch (e) {
                    micStream = null;
                }
            }

            if (sysAudio.length > 0 && micStream && micStream.getAudioTracks().length > 0 && window.AudioContext) {
                audioCtx = new AudioContext();
                const dest = audioCtx.createMediaStreamDestination();
                audioCtx.createMediaStreamSource(new MediaStream(sysAudio)).connect(dest);
                audioCtx.createMediaStreamSource(micStream).connect(dest);
                dest.stream.getAudioTracks().forEach((t) => tracks.push(t));
            } else if (micStream && micStream.getAudioTracks().length > 0) {
                micStream.getAudioTracks().forEach((t) => tracks.push(t));
            } else if (sysAudio.length > 0) {
                sysAudio.forEach((t) => tracks.push(t));
            }

            activeStream = new MediaStream(tracks);
            chunks = [];

            const mimeCandidates = ['video/webm;codecs=vp9,opus', 'video/webm;codecs=vp8,opus', 'video/webm'];
            const pickedMime = mimeCandidates.find((m) => MediaRecorder.isTypeSupported(m)) || '';
            mediaRecorder = pickedMime ? new MediaRecorder(activeStream, { mimeType: pickedMime }) : new MediaRecorder(activeStream);

            if (objectUrl) { URL.revokeObjectURL(objectUrl); objectUrl = null; }
            previewEl.src = '';
            previewEl.srcObject = activeStream;
            previewEl.muted = true;
            previewEl.classList.remove('d-none');
            previewEl.play().catch(() => {});

            mediaRecorder.ondataavailable = (ev) => {
                if (ev.data && ev.data.size > 0) chunks.push(ev.data);
            };

            mediaRecorder.onstop = () => {
                cleanupStreams();
                setRecordingUi(false);

                const blob = new Blob(chunks, { type: pickedMime || 'video/webm' });
                if (blob.size === 0) return;

                const fileName = 'website-demo-' + Date.now() + '.webm';
                const file = new File([blob], fileName, { type: blob.type || 'video/webm' });
                if (typeof DataTransfer !== 'undefined') {
                    const dt = new DataTransfer();
                    dt.items.add(file);
                    fileInput.files = dt.files;
                }

                previewEl.srcObject = null;
                objectUrl = URL.createObjectURL(blob);
                previewEl.src = objectUrl;
                previewEl.muted = false;
                previewEl.classList.remove('d-none');
                clearBtn.classList.remove('d-none');
                timerEl.textContent = 'Recorded';
                timerEl.className = 'badge bg-success font-monospace';
                fileInfoEl.textContent = 'Recorded video attached: ' + fileName + ' (' + (blob.size / 1048576).toFixed(2) + ' MB)';
                fileInfoEl.classList.remove('d-none');
            };

            displayStream.getVideoTracks()[0].addEventListener('ended', () => {
                if (mediaRecorder && mediaRecorder.state === 'recording') {
                    mediaRecorder.stop();
                }
            });

            mediaRecorder.start(500);
            startedAt = Date.now();
            setRecordingUi(true);
            timerEl.textContent = 'REC 00:00';
            timerId = setInterval(() => {
                const sec = Math.floor((Date.now() - startedAt) / 1000);
                const mm = String(Math.floor(sec / 60)).padStart(2, '0');
                const ss = String(sec % 60).padStart(2, '0');
                timerEl.textContent = 'REC ' + mm + ':' + ss;
            }, 500);
        } catch (err) {
            cleanupStreams();
            setRecordingUi(false);
            if (err && err.name !== 'AbortError' && err.name !== 'NotAllowedError') {
                alert('Could not start screen recording: ' + err.message);
            }
        }
    });

    stopBtn.addEventListener('click', () => {
        if (mediaRecorder && mediaRecorder.state === 'recording') {
            mediaRecorder.stop();
        }
    });

    clearBtn.addEventListener('click', () => {
        fileInput.value = '';
        if (objectUrl) { URL.revokeObjectURL(objectUrl); objectUrl = null; }
        previewEl.srcObject = null;
        previewEl.src = '';
        previewEl.classList.add('d-none');
        fileInfoEl.classList.add('d-none');
        clearBtn.classList.add('d-none');
        timerEl.textContent = 'Ready';
        timerEl.className = 'badge bg-secondary font-monospace';
    });

    fileInput.addEventListener('change', () => {
        const f = fileInput.files && fileInput.files[0];
        if (!f) return;
        if (objectUrl) { URL.revokeObjectURL(objectUrl); objectUrl = null; }
        objectUrl = URL.createObjectURL(f);
        previewEl.srcObject = null;
        previewEl.src = objectUrl;
        previewEl.muted = false;
        previewEl.classList.remove('d-none');
        clearBtn.classList.remove('d-none');
        fileInfoEl.textContent = 'Video selected: ' + f.name + ' (' + (f.size / 1048576).toFixed(2) + ' MB)';
        fileInfoEl.classList.remove('d-none');
        timerEl.textContent = 'Attached';
        timerEl.className = 'badge bg-success font-monospace';
    });
});
</script>
