<?php

namespace App\Controllers;

class NotificationController extends BaseController
{
    public function index(): string
    {
        $userId = $this->currentUserId();
        $items  = $this->db->table('notifications')
            ->where('user_id', $userId)
            ->orderBy('created_at', 'DESC')
            ->limit(100)
            ->get()
            ->getResultArray();

        return $this->render('notifications/index', [
            'pageTitle'     => 'Notification Center',
            'pageSubtitle'  => 'All event updates, approvals, deadlines, lab seats, and result alerts',
            'notifications' => $items,
        ]);
    }

    public function markRead(int $id)
    {
        $this->db->table('notifications')
            ->where(['id' => $id, 'user_id' => $this->currentUserId()])
            ->update(['is_read' => 1, 'read_at' => date('Y-m-d H:i:s')]);

        return redirect()->back();
    }

    public function markAllRead()
    {
        $this->db->table('notifications')
            ->where(['user_id' => $this->currentUserId(), 'is_read' => 0])
            ->update(['is_read' => 1, 'read_at' => date('Y-m-d H:i:s')]);

        if ($this->request->isAJAX()) {
            return $this->jsonOk();
        }
        return redirect()->back()->with('success', 'All notifications marked as read.');
    }
}
