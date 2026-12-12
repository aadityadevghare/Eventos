<?php

namespace App\Controllers;

use App\Services\AuditService;
use App\Services\NotificationService;
use CodeIgniter\Controller;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\CLIRequest;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Session\Session;
use Config\Database;
use Psr\Log\LoggerInterface;

abstract class BaseController extends Controller
{
    protected Session $session;
    protected BaseConnection $db;
    protected AuditService $audit;
    protected NotificationService $notifier;

    /**
     * @param CLIRequest|IncomingRequest $request
     */
    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);

        $this->session  = service('session');
        $this->db       = Database::connect();
        $this->audit    = new AuditService($this->db);
        $this->notifier = new NotificationService($this->db);
    }

    protected function currentUserId(): int
    {
        return (int) ($this->session->get('auth_user_id') ?? 0);
    }

    protected function currentRole(): string
    {
        return (string) ($this->session->get('auth_role') ?? '');
    }

    protected function currentCollegeId(): ?int
    {
        $cid = $this->session->get('auth_college_id');
        return $cid ? (int) $cid : null;
    }

    protected function render(string $view, array $data = [], string $layout = 'layouts/app'): string
    {
        $userId = $this->currentUserId();
        $data['currentUser']         = current_user();
        $data['unreadNotifications'] = $userId > 0 ? $this->notifier->unreadCount($userId) : 0;
        $data['recentNotifications'] = $userId > 0 ? $this->notifier->recent($userId, 6) : [];
        $data['pageContent']         = view($view, $data);

        return view($layout, $data);
    }

    protected function jsonOk(array $payload = [], int $status = 200): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON(array_merge(['ok' => true], $payload));
    }

    protected function jsonErr(string $message, int $status = 400, array $extra = []): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON(array_merge(['ok' => false, 'error' => $message], $extra));
    }
}
