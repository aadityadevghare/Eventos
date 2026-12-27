<?php
$me          = current_user();
$roomCode    = (string) $meeting['room_code'];
$roomMode    = (string) ($meeting['room_mode'] ?? 'native');
$isEnded     = $meeting['status'] === 'ended';
$jitsiRoomId = 'OutplayMeet_' . preg_replace('/[^A-Za-z0-9]/', '', $roomCode);
?>
<style>
    .op-meet-stage {
        background: radial-gradient(circle at 50% 25%, #161d31 0%, #090d16 100%);
        border: 1px solid rgba(255,255,255,0.10);
        border-radius: 14px;
        padding: 16px;
    }
    .op-meet-tile {
        position: relative;
        width: 100%;
        aspect-ratio: 16 / 9;
        max-height: 430px;
        background: #05070c;
        border: 1px solid rgba(255,255,255,0.14);
        border-radius: 12px;
        overflow: hidden;
    }
    .op-meet-tile video {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
    }
    .op-meet-tile-placeholder {
        position: absolute;
        inset: 0;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        color: #94a3b8;
        pointer-events: none;
    }
    .op-meet-avatar {
        width: 68px;
        height: 68px;
        border-radius: 50%;
        background: linear-gradient(135deg, #D9222A, #881337);
        color: #fff;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.65rem;
        font-weight: 800;
        margin-bottom: 8px;
        box-shadow: 0 8px 24px rgba(217,34,42,0.35);
    }
    .op-meet-tile-bar {
        position: absolute;
        bottom: 0;
        left: 0;
        right: 0;
        padding: 8px 12px;
        background: linear-gradient(180deg, transparent, rgba(0,0,0,0.82));
        display: flex;
        justify-content: space-between;
        align-items: center;
        color: #f8fafc;
        font-size: 0.82rem;
    }
    .op-meet-controls {
        display: flex;
        flex-wrap: wrap;
        justify-content: center;
        align-items: center;
        gap: 10px;
        padding: 12px 14px;
        background: #121722;
        border: 1px solid rgba(255,255,255,0.09);
        border-radius: 12px;
        margin-top: 12px;
    }
    .op-meet-chat-box {
        height: 290px;
        overflow-y: auto;
        background: #0d111a;
        border: 1px solid rgba(255,255,255,0.09);
        border-radius: 10px;
        padding: 10px 12px;
    }
    .op-meet-roster-box {
        max-height: 190px;
        overflow-y: auto;
    }
</style>

<!-- TOP HEADER BAR -->
<div class="ds-card p-3 mb-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="badge bg-<?= $isEnded ? 'secondary' : 'danger' ?> px-2 py-1"><?= $isEnded ? 'ENDED' : 'LIVE ROOM' ?></span>
            <span class="badge bg-secondary bg-opacity-25 text-light border border-secondary">Code: <code class="text-warning"><?= esc($roomCode) ?></code></span>
            <span class="badge bg-primary bg-opacity-25 text-light border border-primary border-opacity-50">Audience: <?= esc(ucfirst((string) $meeting['audience'])) ?></span>
            <?php if (! empty($meeting['event_title'])): ?>
                <span class="badge bg-info bg-opacity-25 text-info border border-info border-opacity-50"><?= esc($meeting['event_title']) ?></span>
            <?php endif; ?>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" id="btnCopyRoomLink" class="btn btn-sm btn-outline-light" data-url="<?= esc(base_url('meetings/room/' . $roomCode)) ?>">
                <i class="bi bi-link-45deg me-1"></i>Copy Invite Link
            </button>
            <a href="<?= base_url('meetings/room/' . $roomCode . '/leave') ?>" class="btn btn-sm btn-outline-warning">
                <i class="bi bi-box-arrow-left me-1"></i>Leave Room
            </a>
            <?php if ($canModerate && ! $isEnded): ?>
                <form action="<?= base_url('meetings/room/' . $roomCode . '/end') ?>" method="post" class="d-inline">
                    <?= csrf_field() ?>
                    <button class="btn btn-sm btn-danger fw-semibold" data-confirm="End meeting for all participants?">
                        <i class="bi bi-telephone-x me-1"></i>End Meeting
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="row g-3 align-items-start">
    <!-- MAIN VIDEO STAGE + DOCK + MINUTES -->
    <div class="col-lg-8">
        <div class="ds-card p-3 mb-3">
            <?php if ($roomMode === 'external' && ! empty($meeting['external_url'])): ?>
                <div class="op-meet-stage text-center py-5">
                    <h5 class="mb-2">External Video Conference Linked</h5>
                    <p class="text-muted small mb-3">Open the external meeting link in a new window while keeping Live Chat, Agenda &amp; Attendance synced here.</p>
                    <a href="<?= esc($meeting['external_url']) ?>" target="_blank" rel="noopener" class="btn btn-danger fw-semibold px-4">
                        <i class="bi bi-box-arrow-up-right me-1"></i>Launch External Meet
                    </a>
                </div>
            <?php elseif ($roomMode === 'jitsi'): ?>
                <div class="ratio ratio-16x9 rounded-3 overflow-hidden border border-secondary bg-black">
                    <iframe src="https://meet.jit.si/<?= esc($jitsiRoomId) ?>" allow="camera; microphone; fullscreen; display-capture; autoplay" allowfullscreen></iframe>
                </div>
            <?php else: ?>
                <div class="op-meet-stage">
                    <div id="videoGrid" class="row g-3 justify-content-center">
                        <div class="col-12" id="localTileWrap">
                            <div class="op-meet-tile">
                                <div id="localCamPlaceholder" class="op-meet-tile-placeholder">
                                    <div class="op-meet-avatar"><?= esc(strtoupper(substr((string) ($me['name'] ?? 'U'), 0, 1))) ?></div>
                                    <div class="small fw-semibold text-light"><?= esc($me['name'] ?? 'You') ?></div>
                                    <div class="text-muted" style="font-size:0.75rem;">Click "Start Camera" below to stream video</div>
                                </div>
                                <video id="localVideo" autoplay muted playsinline></video>
                                <div class="op-meet-tile-bar">
                                    <span class="fw-semibold"><?= esc($me['name'] ?? 'You') ?> (You)</span>
                                    <span id="localMediaBadge" class="badge bg-secondary">Cam OFF · Muted</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <?php if (! $isEnded): ?>
                        <div class="op-meet-controls">
                            <button type="button" id="btnToggleMic" class="btn btn-outline-light btn-sm px-3 fw-semibold">
                                <i class="bi bi-mic-mute me-1"></i>Unmute Mic
                            </button>
                            <button type="button" id="btnToggleCam" class="btn btn-outline-light btn-sm px-3 fw-semibold">
                                <i class="bi bi-camera-video-off me-1"></i>Start Camera
                            </button>
                            <button type="button" id="btnShareScreen" class="btn btn-outline-info btn-sm px-3 fw-semibold">
                                <i class="bi bi-display me-1"></i>Share Screen
                            </button>
                            <button type="button" id="btnRaiseHand" class="btn btn-outline-warning btn-sm px-3 fw-semibold">
                                <i class="bi bi-hand-index me-1"></i>Raise Hand
                            </button>
                        </div>
                    <?php endif; ?>

                    <div id="mediaNotice" class="text-muted small text-center mt-2">
                        <i class="bi bi-shield-check text-success me-1"></i>OUTPLAY Native WebRTC Room active. Video grid expands cleanly as peers join.
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- SHARED AGENDA & LIVE MINUTES -->
        <div class="ds-card p-3">
            <h6 class="fw-bold mb-2"><i class="bi bi-journal-text me-2 text-danger"></i>Agenda &amp; Minutes of Meeting (Auto-Synced to Reports)</h6>
            <?php if ($canModerate): ?>
                <form action="<?= base_url('meetings/room/' . $roomCode . '/minutes') ?>" method="post" class="row g-2">
                    <?= csrf_field() ?>
                    <div class="col-md-5">
                        <label class="form-label small fw-semibold">Agenda</label>
                        <textarea name="agenda_text" rows="3" class="form-control form-control-sm" placeholder="1. Event schedule&#10;2. Task check&#10;3. Escalations"><?= esc($meeting['agenda_text'] ?? '') ?></textarea>
                    </div>
                    <div class="col-md-7">
                        <label class="form-label small fw-semibold">Minutes / Decisions / Action Points</label>
                        <textarea name="minutes_text" rows="3" class="form-control form-control-sm" placeholder="Record decisions, assigned follow-ups & attendees notes..."><?= esc($meeting['minutes_text'] ?? '') ?></textarea>
                    </div>
                    <div class="col-12 text-end">
                        <button class="btn btn-sm btn-danger fw-semibold px-3"><i class="bi bi-save me-1"></i>Save Agenda &amp; Minutes</button>
                    </div>
                </form>
            <?php else: ?>
                <div class="small rounded p-2 mb-2" style="background:rgba(255,255,255,0.03);border:1px solid rgba(255,255,255,0.08);white-space:pre-line;"><strong>Agenda:</strong> <?= esc($meeting['agenda_text'] ?: 'Open briefing') ?></div>
                <div id="liveMinutesReadout" class="small rounded p-2" style="background:rgba(255,255,255,0.03);border:1px solid rgba(255,255,255,0.08);white-space:pre-line;"><?= esc($meeting['minutes_text'] ?: 'Host minutes will appear here once saved.') ?></div>
            <?php endif; ?>
        </div>
    </div>

    <!-- SIDEBAR: PARTICIPANTS + ATTENDANCE + CHAT -->
    <div class="col-lg-4">
        <div class="ds-card p-3 mb-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h6 class="fw-bold mb-0"><i class="bi bi-people-fill me-2 text-success"></i>Online Participants (<span id="liveCount"><?= count($participants) ?></span>)</h6>
                <span class="badge bg-secondary bg-opacity-25 text-light border border-secondary" style="font-size:0.7rem;">Logged: <?= count($attendance) ?></span>
            </div>
            <div id="liveRosterList" class="op-meet-roster-box small">
                <?php foreach ($participants as $p): ?>
                    <div class="d-flex justify-content-between align-items-center py-2" style="border-bottom:1px solid rgba(255,255,255,0.08);">
                        <span><strong><?= esc($p['display_name']) ?></strong> <span class="text-muted">(<?= esc($p['role_label']) ?>)</span></span>
                        <span>
                            <?php if (! empty($p['hand_raised'])): ?><span class="badge bg-warning text-dark">Hand</span><?php endif; ?>
                            <i class="bi bi-mic<?= ! empty($p['mic_on']) ? '-fill text-success' : '-mute text-muted' ?> ms-1"></i>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="ds-card p-3">
            <h6 class="fw-bold mb-2"><i class="bi bi-chat-dots-fill me-2 text-danger"></i>In-Room Live Chat</h6>
            <div id="meetChatLog" class="op-meet-chat-box mb-2 small">
                <?php if (empty($messages)): ?>
                    <div class="text-muted text-center py-4">No messages yet. Say hello to everyone in the room!</div>
                <?php else: ?>
                    <?php foreach ($messages as $msg): ?>
                        <div class="mb-2">
                            <span class="fw-bold text-info"><?= esc($msg['sender_name']) ?></span>
                            <span class="text-muted" style="font-size:0.7rem;">(<?= esc($msg['sender_role']) ?> · <?= date('h:i A', strtotime((string) $msg['created_at'])) ?>)</span>
                            <div><?= esc($msg['message']) ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <?php if (! $isEnded): ?>
                <form id="meetChatForm" class="d-flex gap-2">
                    <input type="text" id="meetChatInput" class="form-control form-control-sm" placeholder="Type a message to room..." autocomplete="off">
                    <button class="btn btn-danger btn-sm px-3"><i class="bi bi-send"></i></button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const roomCode = <?= json_encode($roomCode) ?>;
    const myUserId = <?= (int) ($me['id'] ?? 0) ?>;
    const baseUrl = <?= json_encode(base_url()) ?>.replace(/\/+$/, '');
    const roomMode = <?= json_encode($roomMode) ?>;
    let csrfHash = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    const updateCsrf = (val) => {
        if (!val) return;
        csrfHash = val;
        const meta = document.querySelector('meta[name="csrf-token"]');
        if (meta) meta.setAttribute('content', val);
    };

    const btnCopy = document.getElementById('btnCopyRoomLink');
    if (btnCopy) {
        btnCopy.addEventListener('click', () => {
            navigator.clipboard?.writeText(btnCopy.dataset.url || window.location.href);
            btnCopy.innerHTML = '<i class="bi bi-check2 me-1"></i>Copied Link';
            setTimeout(() => { btnCopy.innerHTML = '<i class="bi bi-link-45deg me-1"></i>Copy Invite Link'; }, 1800);
        });
    }

    let camOn = false, micOn = false, handRaised = false, localStream = null, screenStream = null;
    const peers = {};
    let lastMsgId = <?= ! empty($messages) ? (int) end($messages)['id'] : 0 ?>;
    let lastSigId = 0;

    const localVideo = document.getElementById('localVideo');
    const localPlaceholder = document.getElementById('localCamPlaceholder');
    const videoGrid = document.getElementById('videoGrid');
    const localTileWrap = document.getElementById('localTileWrap');
    const localBadge = document.getElementById('localMediaBadge');
    const mediaNotice = document.getElementById('mediaNotice');

    const rtcCfg = { iceServers: [{ urls: 'stun:stun.l.google.com:19302' }] };

    // Balance tile column sizes dynamically (1 peer = col-12 full stage, 2+ peers = col-md-6 side-by-side)
    const rebalanceGrid = () => {
        if (!videoGrid) return;
        const count = videoGrid.children.length;
        Array.from(videoGrid.children).forEach(tile => {
            tile.className = count === 1 ? 'col-12' : (count <= 4 ? 'col-md-6' : 'col-md-4');
        });
    };

    const sendSignal = async (toUserId, signalType, payloadObj) => {
        const fd = new FormData();
        fd.append('<?= csrf_token() ?>', csrfHash);
        fd.append('to_user_id', String(toUserId));
        fd.append('signal_type', signalType);
        fd.append('payload', JSON.stringify(payloadObj));
        try {
            const res = await fetch(`${baseUrl}/meetings/room/${roomCode}/signal`, { method: 'POST', body: fd });
            const j = await res.json();
            if (j.csrf) updateCsrf(j.csrf);
        } catch (e) {}
    };

    const ensurePeer = (uid, displayName, isInitiator) => {
        if (peers[uid] || uid === myUserId || roomMode !== 'native') return peers[uid];
        const pc = new RTCPeerConnection(rtcCfg);
        peers[uid] = { pc, name: displayName };

        if (localStream) {
            localStream.getTracks().forEach(t => pc.addTrack(t, localStream));
        }

        pc.onicecandidate = (ev) => {
            if (ev.candidate) sendSignal(uid, 'ice', ev.candidate);
        };

        pc.ontrack = (ev) => {
            let tile = document.getElementById(`remoteTile_${uid}`);
            if (!tile && videoGrid) {
                tile = document.createElement('div');
                tile.className = 'col-md-6';
                tile.id = `remoteTile_${uid}`;
                tile.innerHTML = `<div class="op-meet-tile">
                    <video id="remoteVid_${uid}" autoplay playsinline></video>
                    <div class="op-meet-tile-bar"><span class="fw-semibold"></span><span class="badge bg-success">Live</span></div>
                </div>`;
                tile.querySelector('.fw-semibold').textContent = peers[uid]?.name || ('User ' + uid);
                videoGrid.appendChild(tile);
                rebalanceGrid();
            }
            const v = document.getElementById(`remoteVid_${uid}`);
            if (v && ev.streams && ev.streams[0]) v.srcObject = ev.streams[0];
        };

        if (isInitiator) {
            pc.onnegotiationneeded = async () => {
                try {
                    const offer = await pc.createOffer();
                    await pc.setLocalDescription(offer);
                    sendSignal(uid, 'offer', pc.localDescription);
                } catch (e) {}
            };
        }
        return peers[uid];
    };

    const syncLocalTracksToPeers = () => {
        if (!localStream) return;
        Object.values(peers).forEach(({ pc }) => {
            const senders = pc.getSenders();
            localStream.getTracks().forEach(track => {
                const match = senders.find(s => s.track && s.track.kind === track.kind);
                if (match) match.replaceTrack(track);
                else pc.addTrack(track, localStream);
            });
        });
    };

    const startUserMedia = async (needAudio, needVideo) => {
        if (!navigator.mediaDevices?.getUserMedia) {
            if (mediaNotice) mediaNotice.textContent = 'Camera/Mic requires HTTPS or localhost; Live Chat & Minutes remain active.';
            return false;
        }
        try {
            if (localStream) {
                localStream.getTracks().forEach(t => t.stop());
            }
            if (!needAudio && !needVideo) {
                localStream = null;
                if (localVideo) localVideo.srcObject = null;
                if (localPlaceholder) localPlaceholder.style.display = 'flex';
                return true;
            }
            localStream = await navigator.mediaDevices.getUserMedia({ audio: needAudio, video: needVideo });
            if (localVideo) localVideo.srcObject = localStream;
            if (localPlaceholder) localPlaceholder.style.display = needVideo ? 'none' : 'flex';
            syncLocalTracksToPeers();
            return true;
        } catch (err) {
            if (mediaNotice) mediaNotice.textContent = 'Browser mic/camera unavailable or permission denied: ' + err.message;
            return false;
        }
    };

    const btnMic = document.getElementById('btnToggleMic');
    const btnCam = document.getElementById('btnToggleCam');
    const btnScr = document.getElementById('btnShareScreen');
    const btnHand = document.getElementById('btnRaiseHand');

    const updateMediaBadges = () => {
        if (localBadge) {
            localBadge.textContent = (camOn ? 'Cam ON' : 'Cam OFF') + ' · ' + (micOn ? 'Mic ON' : 'Muted');
            localBadge.className = 'badge ' + (camOn || micOn ? 'bg-success' : 'bg-secondary');
        }
        if (btnMic) {
            btnMic.innerHTML = micOn ? '<i class="bi bi-mic-fill me-1"></i>Mute Mic' : '<i class="bi bi-mic-mute me-1"></i>Unmute Mic';
            btnMic.className = micOn ? 'btn btn-success btn-sm px-3 fw-semibold' : 'btn btn-outline-light btn-sm px-3 fw-semibold';
        }
        if (btnCam) {
            btnCam.innerHTML = camOn ? '<i class="bi bi-camera-video-fill me-1"></i>Stop Camera' : '<i class="bi bi-camera-video-off me-1"></i>Start Camera';
            btnCam.className = camOn ? 'btn btn-success btn-sm px-3 fw-semibold' : 'btn btn-outline-light btn-sm px-3 fw-semibold';
        }
        if (btnHand) {
            btnHand.className = handRaised ? 'btn btn-warning btn-sm px-3 fw-semibold text-dark' : 'btn btn-outline-warning btn-sm px-3 fw-semibold';
        }
    };

    btnMic?.addEventListener('click', async () => {
        const next = !micOn;
        if (await startUserMedia(next, camOn)) { micOn = next; updateMediaBadges(); }
    });
    btnCam?.addEventListener('click', async () => {
        const next = !camOn;
        if (await startUserMedia(micOn, next)) { camOn = next; updateMediaBadges(); }
    });
    btnHand?.addEventListener('click', () => { handRaised = !handRaised; updateMediaBadges(); });
    btnScr?.addEventListener('click', async () => {
        if (!navigator.mediaDevices?.getDisplayMedia) return;
        try {
            screenStream = await navigator.mediaDevices.getDisplayMedia({ video: true });
            const track = screenStream.getVideoTracks()[0];
            if (localVideo) localVideo.srcObject = screenStream;
            if (localPlaceholder) localPlaceholder.style.display = 'none';
            Object.values(peers).forEach(({ pc }) => {
                const vs = pc.getSenders().find(s => s.track && s.track.kind === 'video');
                if (vs) vs.replaceTrack(track);
                else pc.addTrack(track, screenStream);
            });
            track.onended = () => startUserMedia(micOn, camOn);
        } catch (e) {}
    });

    // Chat submit
    const chatForm = document.getElementById('meetChatForm');
    const chatInput = document.getElementById('meetChatInput');
    const chatLog = document.getElementById('meetChatLog');
    chatForm?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const text = (chatInput?.value || '').trim();
        if (!text) return;
        chatInput.value = '';
        const fd = new FormData();
        fd.append('<?= csrf_token() ?>', csrfHash);
        fd.append('message', text);
        try {
            const res = await fetch(`${baseUrl}/meetings/room/${roomCode}/message`, { method: 'POST', body: fd });
            const j = await res.json();
            if (j.csrf) updateCsrf(j.csrf);
            pollRoom();
        } catch (e2) {}
    });

    const escHtml = (s) => String(s || '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    const pollRoom = async () => {
        try {
            const res = await fetch(`${baseUrl}/meetings/room/${roomCode}/sync?after_msg_id=${lastMsgId}&after_sig_id=${lastSigId}&cam_on=${camOn?1:0}&mic_on=${micOn?1:0}&hand_raised=${handRaised?1:0}`);
            if (!res.ok) return;
            const d = await res.json();
            if (d.csrf) updateCsrf(d.csrf);

            const rosterEl = document.getElementById('liveRosterList');
            const cntEl = document.getElementById('liveCount');
            if (cntEl && Array.isArray(d.participants)) cntEl.textContent = d.participants.length;
            if (rosterEl && Array.isArray(d.participants)) {
                rosterEl.innerHTML = d.participants.map(p => `
                    <div class="d-flex justify-content-between align-items-center py-2" style="border-bottom:1px solid rgba(255,255,255,0.08);">
                        <span><strong>${escHtml(p.display_name)}</strong> <span class="text-muted">(${escHtml(p.role_label)})</span></span>
                        <span>${Number(p.hand_raised) ? '<span class="badge bg-warning text-dark">Hand</span>' : ''} <i class="bi bi-mic${Number(p.mic_on) ? '-fill text-success' : '-mute text-muted'} ms-1"></i></span>
                    </div>
                `).join('');
                if (roomMode === 'native') {
                    d.participants.forEach(p => {
                        const uid = Number(p.user_id);
                        if (uid !== myUserId) ensurePeer(uid, p.display_name, myUserId < uid);
                    });
                }
            }

            if (chatLog && Array.isArray(d.messages) && d.messages.length) {
                if (chatLog.querySelector('.text-center')) chatLog.innerHTML = '';
                d.messages.forEach(m => {
                    lastMsgId = Math.max(lastMsgId, Number(m.id));
                    const div = document.createElement('div');
                    div.className = 'mb-2';
                    div.innerHTML = `<span class="fw-bold text-info">${escHtml(m.sender_name)}</span> <span class="text-muted" style="font-size:0.7rem;">(${escHtml(m.sender_role)})</span><div>${escHtml(m.message)}</div>`;
                    chatLog.appendChild(div);
                });
                chatLog.scrollTop = chatLog.scrollHeight;
            }

            if (roomMode === 'native' && Array.isArray(d.signals)) {
                for (const s of d.signals) {
                    lastSigId = Math.max(lastSigId, Number(s.id));
                    const fromId = Number(s.from_user_id);
                    const holder = ensurePeer(fromId, 'User ' + fromId, false);
                    if (!holder) continue;
                    const data = JSON.parse(s.payload);
                    if (s.signal_type === 'offer') {
                        await holder.pc.setRemoteDescription(new RTCSessionDescription(data));
                        const ans = await holder.pc.createAnswer();
                        await holder.pc.setLocalDescription(ans);
                        sendSignal(fromId, 'answer', holder.pc.localDescription);
                    } else if (s.signal_type === 'answer') {
                        await holder.pc.setRemoteDescription(new RTCSessionDescription(data));
                    } else if (s.signal_type === 'ice' && data) {
                        await holder.pc.addIceCandidate(new RTCIceCandidate(data));
                    }
                }
            }
        } catch (err) {}
    };

    if (!<?= $isEnded ? 'true' : 'false' ?>) {
        pollRoom();
        setInterval(pollRoom, 2500);
    }
});
</script>
