<?php

namespace App\Filters;

use App\Services\AuditService;
use App\Services\PermissionService;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * PermissionFilter (`perm`)
 * Enforces fine-grained permission checks combining Role Default Permissions
 * with Individual User Permission Overrides.
 */
class PermissionFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $session = session();
        $userId  = (int) ($session->get('auth_user_id') ?? 0);
        $role    = (string) ($session->get('auth_role') ?? '');

        if (! $session->get('auth_logged_in') || $userId <= 0 || $role === '') {
            if ($request->isAJAX() || str_contains($request->getHeaderLine('Accept'), 'application/json')) {
                return service('response')
                    ->setStatusCode(401)
                    ->setJSON(['ok' => false, 'error' => 'Authentication required.']);
            }
            return redirect()->to(base_url('login'))->with('error', 'Authentication required.');
        }

        // Super Admin access is permanently fixed & locked with full permissions
        if ($role === 'super_admin') {
            return null;
        }

        $requiredAny = array_values(array_filter(array_map('trim', (array) ($arguments ?? []))));
        if ($requiredAny === []) {
            return null;
        }

        $permSvc = new PermissionService();
        if (! $permSvc->userHasAnyPermission($userId, $requiredAny)) {
            (new AuditService())->log(
                'security.permission_denied',
                'security',
                'Blocked access to ' . $request->getUri()->getPath() . ' (missing permission: ' . implode(' OR ', $requiredAny) . ')'
            );

            if ($request->isAJAX() || str_contains($request->getHeaderLine('Accept'), 'application/json')) {
                return service('response')
                    ->setStatusCode(403)
                    ->setJSON(['ok' => false, 'error' => 'Access Denied: You do not have permission for this action.']);
            }

            return service('response')
                ->setStatusCode(403)
                ->setBody(view('errors/html/error_403', [
                    'message' => 'Access Denied: Your account does not have the required permission (' . esc(implode(' / ', $requiredAny)) . ') to perform this action.',
                ]));
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
