<?php

namespace App\Filters;

use App\Services\AuthService;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class AuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $auth  = new AuthService();
        $check = $auth->validateActiveSession();

        if (! $check['valid']) {
            if ($request->isAJAX() || str_contains($request->getHeaderLine('Accept'), 'application/json')) {
                return service('response')
                    ->setStatusCode(401)
                    ->setJSON(['ok' => false, 'error' => 'Session expired or unauthorized.', 'reason' => $check['reason']]);
            }

            $msg = $check['reason'] === 'timeout'
                ? 'You were logged out due to inactivity. Please sign in again.'
                : 'Please sign in to access that page.';

            return redirect()->to(base_url('login'))->with('error', $msg);
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
