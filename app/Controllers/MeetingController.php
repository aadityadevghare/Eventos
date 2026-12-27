<?php

namespace App\Controllers;

use App\Models\EventModel;
use App\Models\MeetingModel;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

/**
 * MeetingController
 * Built-in OUTPLAY Online Meet Studio supporting BOTH:
 * - Core Committee Private Planning Meetings (before / on-day / after events)
 * - Open All-Participants Event Briefings, Webinars & Online/Hybrid Event Sessions
 * Features Native WebRTC Multi-Peer Audio/Video/Screen Share + Live Chat + Agenda & Minutes + Attendance Log.
 */
class MeetingController extends BaseController
{
    protected EventModel $eventModel;
    protected MeetingModel $meetingModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->eventModel   = new EventModel($this->db);
        $this->meetingModel = new MeetingModel($this->db);
    }

    protected function isStaffOrCore(): bool
    {
        return has_role(['super_admin', 'college_president', 'teacher', 'verifier']);
    }

    public function index(): string
    {
        $events  = $this->eventModel->getAllActiveEvents();
        $eventId = $this->request->getGet('event_id') ? (int) $this->request->getGet('event_id') : 0;

        return $this->appTemplate('meetings/index', [
            'pageTitle'     => 'Online Meet Studio',
            'pageSubtitle'  => 'In-platform live video meetings for Core Committee planning and All-Participant sessions (online & offline events)',
            'events'        => $events,
            'activeEventId' => $eventId,
            'meetings'      => $this->meetingModel->getVisibleMeetings($eventId > 0 ? $eventId : null, $this->isStaffOrCore()),
            'isStaffOrCore' => $this->isStaffOrCore(),
        ]);
    }

    public function store()
    {
        $title = trim((string) $this->request->getPost('title'));
        if ($title === '') {
            return redirect()->back()->with('error', 'Meeting title is required.');
        }

        $eventId   = $this->request->getPost('event_id') ? (int) $this->request->getPost('event_id') : null;
        $audience  = in_array((string) $this->request->getPost('audience'), ['core', 'participants', 'all'], true)
            ? (string) $this->request->getPost('audience') : 'all';
        $roomMode  = in_array((string) $this->request->getPost('room_mode'), ['native', 'jitsi', 'external'], true)
            ? (string) $this->request->getPost('room_mode') : 'native';
        $extUrl    = trim((string) $this->request->getPost('external_url')) ?: null;
        $schedRaw  = trim((string) $this->request->getPost('scheduled_at'));
        $schedAt   = $schedRaw !== '' ? date('Y-m-d H:i:s', strtotime($schedRaw) ?: time()) : date('Y-m-d H:i:s');
        $startNow  = ! empty($this->request->getPost('start_now'));
        $now       = date('Y-m-d H:i:s');

        do {
            $code = 'MEET-' . strtoupper(bin2hex(random_bytes(3)));
        } while ($this->meetingModel->findByCode($code) !== null);

        $meetingId = $this->meetingModel->createMeeting([
            'event_id'     => $eventId,
            'college_id'   => $this->currentCollegeId(),
            'title'        => $title,
            'room_code'    => $code,
            'description'  => trim((string) $this->request->getPost('description')),
            'audience'     => $audience,
            'room_mode'    => $roomMode,
            'external_url' => $extUrl,
            'status'       => $startNow ? 'live' : 'scheduled',
            'scheduled_at' => $schedAt,
            'started_at'   => $startNow ? $now : null,
            'agenda_text'  => trim((string) $this->request->getPost('agenda_text')),
            'created_by'   => $this->currentUserId(),
            'created_at'   => $now,
            'updated_at'   => $now,
        ]);

        // Optionally link into event's online_meeting_url if none set
        if ($eventId && ($audience === 'participants' || $audience === 'all')) {
            $ev = $this->eventModel->findActive($eventId);
            if ($ev && empty($ev['online_meeting_url'])) {
                $this->eventModel->update($eventId, ['online_meeting_url' => base_url('meetings/room/' . $code)]);
            }
        }

        $this->audit->log('meeting.create', 'meetings', "Created online meeting '{$title}' ({$code}) for audience: {$audience}", 'meetings', $meetingId);
        if ($startNow) {
            return redirect()->to(base_url('meetings/room/' . $code))->with('success', 'Online Meet Room is LIVE!');
        }
        return redirect()->to(base_url('meetings' . ($eventId ? '?event_id=' . $eventId : '')))
            ->with('success', "Online Meet '{$title}' scheduled (Room Code: {$code}).");
    }

    public function room(string $roomCode)
    {
        $meeting = $this->meetingModel->findByCode($roomCode);
        if (! $meeting) {
            return redirect()->to(base_url('meetings'))->with('error', 'Meeting room not found.');
        }

        if ($meeting['audience'] === 'core' && ! $this->isStaffOrCore()) {
            return redirect()->to(base_url('meetings'))->with('error', 'This meeting room is restricted to the Core Committee & Organizers.');
        }

        $now = date('Y-m-d H:i:s');
        if ($meeting['status'] === 'scheduled' && ($this->isStaffOrCore() || (int) $meeting['created_by'] === $this->currentUserId())) {
            $this->meetingModel->updateMeeting((int) $meeting['id'], [
                'status'     => 'live',
                'started_at' => $now,
                'updated_at' => $now,
            ]);
            $meeting['status'] = 'live';
        }

        $user = current_user();
        $this->meetingModel->upsertParticipantPresence((int) $meeting['id'], $user);

        return $this->appTemplate('meetings/room', [
            'pageTitle'    => $meeting['title'],
            'pageSubtitle' => 'Room Code: ' . $meeting['room_code'] . ' · Audience: ' . ucfirst((string) $meeting['audience']),
            'meeting'      => $meeting,
            'participants' => $this->meetingModel->getActiveParticipants((int) $meeting['id']),
            'attendance'   => $this->meetingModel->getAttendanceLog((int) $meeting['id']),
            'messages'     => $this->meetingModel->getMessagesAfter((int) $meeting['id'], 0),
            'canModerate'  => has_permission('meetings.moderate') || (int) $meeting['created_by'] === $this->currentUserId() || $this->isStaffOrCore(),
        ]);
    }

    public function sync(string $roomCode)
    {
        $meeting = $this->meetingModel->findByCode($roomCode);
        if (! $meeting) {
            return $this->response->setStatusCode(404)->setJSON(['ok' => false, 'error' => 'Not found']);
        }
        if ($meeting['audience'] === 'core' && ! $this->isStaffOrCore()) {
            return $this->response->setStatusCode(403)->setJSON(['ok' => false, 'error' => 'Forbidden']);
        }

        $user  = current_user();
        $mid   = (int) $meeting['id'];
        $state = [];
        foreach (['cam_on', 'mic_on', 'hand_raised'] as $k) {
            $v = $this->request->getGet($k);
            if ($v !== null) {
                $state[$k] = ($v === '1' || $v === 'true');
            }
        }
        $this->meetingModel->upsertParticipantPresence($mid, $user, $state);

        $afterMsgId = (int) ($this->request->getGet('after_msg_id') ?: 0);
        $afterSigId = (int) ($this->request->getGet('after_sig_id') ?: 0);

        return $this->response->setJSON([
            'ok'           => true,
            'status'       => $meeting['status'],
            'minutes_text' => (string) ($meeting['minutes_text'] ?? ''),
            'participants' => $this->meetingModel->getActiveParticipants($mid),
            'messages'     => $this->meetingModel->getMessagesAfter($mid, $afterMsgId),
            'signals'      => $this->meetingModel->pullSignalsForUser($mid, (int) $user['id'], $afterSigId),
            'csrf'         => csrf_hash(),
        ]);
    }

    public function sendMessage(string $roomCode)
    {
        $meeting = $this->meetingModel->findByCode($roomCode);
        if (! $meeting) {
            return $this->response->setStatusCode(404)->setJSON(['ok' => false]);
        }
        if ($meeting['audience'] === 'core' && ! $this->isStaffOrCore()) {
            return $this->response->setStatusCode(403)->setJSON(['ok' => false]);
        }

        $msg = trim((string) $this->request->getPost('message'));
        if ($msg === '') {
            return $this->response->setJSON(['ok' => false, 'csrf' => csrf_hash()]);
        }

        $id = $this->meetingModel->addMessage((int) $meeting['id'], current_user(), $msg, 'chat');
        return $this->response->setJSON(['ok' => true, 'id' => $id, 'csrf' => csrf_hash()]);
    }

    public function sendSignal(string $roomCode)
    {
        $meeting = $this->meetingModel->findByCode($roomCode);
        if (! $meeting) {
            return $this->response->setStatusCode(404)->setJSON(['ok' => false]);
        }
        if ($meeting['audience'] === 'core' && ! $this->isStaffOrCore()) {
            return $this->response->setStatusCode(403)->setJSON(['ok' => false]);
        }

        $toUserId   = (int) $this->request->getPost('to_user_id');
        $signalType = trim((string) $this->request->getPost('signal_type'));
        $payload    = (string) $this->request->getPost('payload');

        if ($toUserId <= 0 || $signalType === '' || $payload === '') {
            return $this->response->setJSON(['ok' => false, 'csrf' => csrf_hash()]);
        }

        $id = $this->meetingModel->pushSignal((int) $meeting['id'], $this->currentUserId(), $toUserId, $signalType, $payload);
        return $this->response->setJSON(['ok' => true, 'id' => $id, 'csrf' => csrf_hash()]);
    }

    public function saveMinutes(string $roomCode)
    {
        $meeting = $this->meetingModel->findByCode($roomCode);
        if (! $meeting) {
            return redirect()->back()->with('error', 'Meeting not found.');
        }

        $minutes = trim((string) $this->request->getPost('minutes_text'));
        $agenda  = trim((string) $this->request->getPost('agenda_text'));
        $this->meetingModel->updateMeeting((int) $meeting['id'], [
            'agenda_text'  => $agenda !== '' ? $agenda : $meeting['agenda_text'],
            'minutes_text' => $minutes,
            'updated_at'   => date('Y-m-d H:i:s'),
        ]);

        return redirect()->to(base_url('meetings/room/' . $roomCode))->with('success', 'Saved Agenda & Minutes of Meeting (auto-included in Event Reports).');
    }

    public function endMeeting(string $roomCode)
    {
        $meeting = $this->meetingModel->findByCode($roomCode);
        if (! $meeting) {
            return redirect()->back()->with('error', 'Meeting not found.');
        }

        $now = date('Y-m-d H:i:s');
        $this->meetingModel->updateMeeting((int) $meeting['id'], [
            'status'     => 'ended',
            'ended_at'   => $now,
            'updated_at' => $now,
        ]);
        $this->meetingModel->markLeft((int) $meeting['id'], $this->currentUserId());
        $this->meetingModel->addMessage((int) $meeting['id'], ['name' => 'OUTPLAY System', 'role_display' => 'Host'], 'Meeting ended by host.', 'system');

        return redirect()->to(base_url('meetings'))->with('success', 'Meeting ended and attendance/minutes saved.');
    }

    public function leave(string $roomCode)
    {
        $meeting = $this->meetingModel->findByCode($roomCode);
        if ($meeting) {
            $this->meetingModel->markLeft((int) $meeting['id'], $this->currentUserId());
        }
        if ($this->request->isAJAX()) {
            return $this->response->setJSON(['ok' => true]);
        }
        return redirect()->to(base_url('meetings'));
    }
}
