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
    /**
     * @var list<string>
     */
    protected $helpers = ['url', 'security', 'form', 'file', 'app'];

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
        try {
            $this->db->query("SET time_zone = '+05:30'");
        } catch (\Throwable $e) {
        }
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

    /**
     * Render a view using the split template structure (header -> sidebar -> page -> footer).
     */
    public function appTemplate(string $page, array $data = []): string
    {
        $userId                      = $this->currentUserId();
        $data['currentUser']         = $data['currentUser'] ?? current_user();
        $data['unreadNotifications'] = $data['unreadNotifications'] ?? ($userId > 0 ? $this->notifier->unreadCount($userId) : 0);
        $data['recentNotifications'] = $data['recentNotifications'] ?? ($userId > 0 ? $this->notifier->recent($userId, 6) : []);

        return view('templates/app_template', [
            'page'                => $page,
            'data'                => $data,
            'currentUser'         => $data['currentUser'],
            'unreadNotifications' => $data['unreadNotifications'],
            'recentNotifications' => $data['recentNotifications'],
            'pageTitle'           => $data['pageTitle'] ?? 'Dashboard',
            'pageSubtitle'        => $data['pageSubtitle'] ?? '',
            'extraHead'           => $data['extraHead'] ?? '',
            'extraScripts'        => $data['extraScripts'] ?? '',
        ] + $data);
    }

    /**
     * Compatibility alias matching the expologbook BaseController::admin() template pattern.
     */
    public function admin(string $page, array $data = []): string
    {
        return $this->appTemplate($page, $data);
    }

    /**
     * Render a public view using the split public template structure (public_header -> page -> public_footer).
     */
    public function publicTemplate(string $page, array $data = []): string
    {
        return view('templates/public_template', [
            'page'      => $page,
            'data'      => $data,
            'pageTitle' => $data['pageTitle'] ?? 'OUTPLAY',
        ] + $data);
    }

    protected function render(string $view, array $data = [], string $layout = 'layouts/app'): string
    {
        if ($layout === 'layouts/public') {
            return $this->publicTemplate($view, $data);
        }
        if ($layout === 'layouts/app') {
            return $this->appTemplate($view, $data);
        }

        $userId                      = $this->currentUserId();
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

    /**
     * Resolves an optional internal `return_to` POST/GET target without allowing open redirects.
     */
    protected function safeRedirectUrl(string $fallbackUrl): string
    {
        $rt = trim((string) ($this->request->getPost('return_to') ?? $this->request->getGet('return_to') ?? ''));
        $rt = ltrim($rt, '/');
        if ($rt !== '' && preg_match('#^(teacher|president|certificates|events|laboratories)(/[A-Za-z0-9_\-/?=&%]*)?$#', $rt)) {
            return base_url($rt);
        }

        return $fallbackUrl;
    }
}
