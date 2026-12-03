<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Services\CompanyAccess;

final class CompanyMiddleware
{
    public function handle(Request $request, Response $response, callable $next): Response
    {
        $path = parse_url($request->uri(), PHP_URL_PATH) ?: '/';
        $company = CompanyAccess::current();
        $previous = \App\Core\Session::get('active_company');
        if ($previous !== null && $previous !== $company) {
            \App\Core\Session::set('active_company', $company);
            \App\Core\Session::set('_csrf_token', bin2hex(random_bytes(32)));
            if (!$request->isGet()) {
                return $response->json(['error' => 'Company access changed. Reload before continuing.'], 409);
            }
        }
        if ($previous === null) {
            \App\Core\Session::set('active_company', $company);
        }
        $common = ['/companies', '/companies/switch', '/logout', '/settings/profile', '/settings/profile/password'];
        if (!in_array($path, $common, true) && $company !== 'ussc') {
            if ($request->isGet() && !$request->isAjax()) {
                return $response->redirect('/companies');
            }
            return $response->json(['error' => 'This operation is not available in the selected company.'], 403);
        }
        // User-management endpoints include generic /admin/users/{id}/delete and toggle.
        if (preg_match('#^/admin/users(?:/|$)#', $path) && !in_array(Auth::user()['role'] ?? '', ['owner', 'admin'], true)) {
            return $response->html('Only owners and admins may manage users.', 403);
        }
        // The audit log says who did what. That is exactly the information a dispute is
        // settled with, so it is also information somebody in a dispute would like to see
        // before it is raised - owners, admins and the bookkeeper only.
        if (preg_match('#^/admin/(activity|email-intake)(?:/|$)#', $path)
            && !in_array(Auth::user()['role'] ?? '', ['owner', 'admin', 'bookkeeper'], true)) {
            return $response->html('The activity log is open to owners, admins and the bookkeeper.', 403);
        }
        // Undelivered mail lists every recipient the business writes to, other people's
        // customers included. A rep sees their own failed proofs on /proofs instead.
        if (preg_match('#^/admin/email-failures(?:/|$)#', $path)
            && !in_array(Auth::user()['role'] ?? '', ['owner', 'admin', 'bookkeeper'], true)) {
            return $response->html('Undelivered mail is open to owners, admins and the bookkeeper.', 403);
        }
        if (preg_match('#^/admin/users/(\d+)(?:/|$)#', $path, $match)) {
            $target = (new \App\Repositories\AdminRepository())->findUser((int)$match[1]);
            if ($target && ($target['role'] ?? '') === 'owner' && (Auth::user()['role'] ?? '') !== 'owner') {
                return $response->html('Only an owner may manage an owner account.', 403);
            }
            if (!$request->isGet() && (int)$match[1] === Auth::id() && !str_ends_with($path, '/edit')) {
                return $response->html('Ask another owner to deactivate or delete your account.', 403);
            }
        }
        return $next()->header('Cache-Control', 'no-store');
    }
}
