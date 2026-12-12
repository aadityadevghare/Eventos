<?php

namespace App\Filters;

use App\Services\AuditService;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class RoleFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $role = session()->get('auth_role');
        if (! $role) {
            return redirect()->to(base_url('login'))->with('error', 'Authentication required.');
        }

        $allowedRoles = $arguments ?? [];
        if ($allowedRoles !== [] && ! in_array($role, $allowedRoles, true)) {
            (new AuditService())->log(
                'security.unauthorized_access',
                'security',
                'Blocked unauthorized route access to ' . $request->getUri()->getPath() . ' by role ' . $role
            );

            if ($request->isAJAX() || str_contains($request->getHeaderLine('Accept'), 'application/json')) {
                return service('response')
                    ->setStatusCode(403)
                    ->setJSON(['ok' => false, 'error' => 'Forbidden: insufficient role permissions.']);
            }

            return service('response')
                ->setStatusCode(403)
                ->setBody(view('errors/html/error_403', [
                    'message' => 'Access Denied: Your role (' . esc(session()->get('auth_role_display')) . ') is not permitted to access this resource.',
                ]));
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
