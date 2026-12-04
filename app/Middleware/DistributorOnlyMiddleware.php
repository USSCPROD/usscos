<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\DistributorScope;

/**
 * Keeps a distributor login inside the portal.
 *
 * This is the only login in the system that belongs to somebody outside the company, so
 * hiding the navigation is nowhere near enough - a typed URL, a bookmark or a stale tab
 * would walk straight past a sidebar that simply did not draw the links. The route has
 * to refuse.
 *
 * Applied to the whole authenticated group, so a section added tomorrow is covered
 * without anybody remembering to think about it.
 */
class DistributorOnlyMiddleware
{
    public function handle(Request $request, Response $response, callable $next): Response
    {
        if (DistributorScope::isDistributor() && !DistributorScope::isAllowed($request->uri())) {
            if ($request->isAjax()) {
                return $response->json(['error' => 'Not available for this account.'], 403);
            }

            Session::flash('error', 'That section isn\'t available for your account.');

            return $response->redirect('/portal');
        }

        return $next();
    }
}
