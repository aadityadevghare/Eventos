<?php

namespace App\Controllers;

use App\Models\EventModel;
use App\Models\NotificationModel;
use App\Models\RegistrationModel;
use App\Models\RoleModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class NotificationController extends BaseController
{
    protected NotificationModel $notificationModel;
    protected UserModel $userModel;
    protected RoleModel $roleModel;
    protected EventModel $eventModel;
    protected RegistrationModel $registrationModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->notificationModel = new NotificationModel($this->db);
        $this->userModel         = new UserModel($this->db);
        $this->roleModel         = new RoleModel($this->db);
        $this->eventModel        = new EventModel($this->db);
        $this->registrationModel = new RegistrationModel($this->db);
    }

    public function index(): string
    {
        $userId       = $this->currentUserId();
        $canBroadcast = has_role(['super_admin', 'teacher', 'college_president']);
        $items        = $this->notificationModel->getForUser($userId, 100);
        $deliveryLogs = $this->notificationModel->getRecentDeliveryLogs(40, $canBroadcast ? null : $userId);

        return $this->appTemplate('notifications/index', [
            'pageTitle'     => 'Real-Time Notification Center',
            'pageSubtitle'  => 'Live in-app alerts, Email SMTP messages, and Phone SMS/WhatsApp dispatches',
            'notifications' => $items,
            'deliveryLogs'  => $deliveryLogs,
            'emailStatus'   => $this->notifier->getEmailStatus(),
            'phoneStatus'   => $this->notifier->getPhoneStatus(),
            'canBroadcast'  => $canBroadcast,
            'roles'         => $canBroadcast ? $this->roleModel->getAllOrdered() : [],
            'events'        => $canBroadcast ? $this->eventModel->getAllActiveEvents() : [],
        ]);
    }

    public function live()
    {
        $userId  = $this->currentUserId();
        $sinceId = max(0, (int) $this->request->getGet('since_id'));
        $recent  = $this->notifier->recent($userId, 6);
        $unread  = $this->notifier->unreadCount($userId);

        $newItems = [];
        if ($sinceId > 0) {
            $newItems = array_reverse($this->notificationModel->getSinceIdForUser($userId, $sinceId, 5));
        }

        $latestId = ! empty($recent) ? (int) $recent[0]['id'] : $sinceId;

        foreach ($recent as &$r) {
            $r['time_ago'] = time_ago($r['created_at']);
        }
        unset($r);

        return $this->jsonOk([
            'unread_count' => $unread,
            'latest_id'    => $latestId,
            'recent'       => $recent,
            'new_items'    => $newItems,
        ]);
    }

    public function broadcast()
    {
        if (! has_role(['super_admin', 'teacher', 'college_president'])) {
            return redirect()->back()->with('error', 'Unauthorized to broadcast alerts.');
        }

        $title     = trim((string) $this->request->getPost('title'));
        $message   = trim((string) $this->request->getPost('message'));
        $audience  = (string) ($this->request->getPost('audience') ?: 'all');
        $eventId   = (int) ($this->request->getPost('event_id') ?: 0);
        $sendEmail = (bool) $this->request->getPost('send_email');
        $sendPhone = (bool) $this->request->getPost('send_phone');

        if ($title === '' || $message === '') {
            return redirect()->back()->with('error', 'Alert title and message are required.');
        }

        $userIds = [];
        if ($audience === 'event_participants' && $eventId > 0) {
            $userIds = array_map('intval', $this->registrationModel->getApprovedUserIdsByEvent($eventId));
        } elseif ($audience === 'all') {
            $rows    = $this->userModel->getUsersWithRoleAndCollege('');
            $userIds = array_map(static fn ($u) => (int) $u['id'], array_filter($rows, static fn ($u) => (int) $u['is_active'] === 1));
        } else {
            $rows    = $this->userModel->getUsersWithRoleAndCollege($audience);
            $userIds = array_map(static fn ($u) => (int) $u['id'], array_filter($rows, static fn ($u) => (int) $u['is_active'] === 1));
        }

        $userIds = array_values(array_unique(array_filter($userIds)));
        if ($userIds === []) {
            return redirect()->back()->with('warning', 'No active recipients matched the selected audience.');
        }

        $stats = $this->notifier->sendBulk(
            $userIds,
            $title,
            $message,
            'alert',
            $eventId > 0 ? $eventId : null,
            '/notifications',
            $sendEmail,
            $sendPhone
        );

        $this->audit->log(
            'notification.broadcast',
            'notifications',
            "Broadcast '{$title}' to {$stats['in_app']} users (Email sent: {$stats['email_sent']}, Phone sent: {$stats['phone_sent']})"
        );

        $summary = "Dispatched real-time alert to {$stats['in_app']} user(s) in-app";
        if ($sendEmail) {
            $summary .= " | Email sent: {$stats['email_sent']}" . ($stats['email_failed'] > 0 ? " ({$stats['email_failed']} not configured/failed)" : '');
        }
        if ($sendPhone) {
            $summary .= " | Phone SMS/WhatsApp sent: {$stats['phone_sent']}" . ($stats['phone_failed'] > 0 ? " ({$stats['phone_failed']} not configured/failed)" : '');
        }

        return redirect()->to(base_url('notifications'))->with('success', $summary);
    }

    public function markRead(int $id)
    {
        $this->notificationModel->markReadForUser($id, $this->currentUserId());
        return redirect()->back();
    }

    public function markAllRead()
    {
        $this->notificationModel->markAllReadForUser($this->currentUserId());

        if ($this->request->isAJAX()) {
            return $this->jsonOk();
        }
        return redirect()->back()->with('success', 'All notifications marked as read.');
    }
}
