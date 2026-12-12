<?php

namespace App\Controllers;

use App\Models\NotificationModel;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class NotificationController extends BaseController
{
    protected NotificationModel $notificationModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->notificationModel = new NotificationModel($this->db);
    }

    public function index(): string
    {
        $items = $this->notificationModel->getForUser($this->currentUserId(), 100);

        return $this->appTemplate('notifications/index', [
            'pageTitle'     => 'Notification Center',
            'pageSubtitle'  => 'All event updates, approvals, deadlines, lab seats, and result alerts',
            'notifications' => $items,
        ]);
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
