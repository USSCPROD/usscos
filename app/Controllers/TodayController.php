<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Services\AccessScope;
use App\Services\AttentionService;

/**
 * "What needs my attention today" — one list, for the person signed in.
 */
class TodayController extends Controller
{
    public function index(Request $request, Response $response): Response
    {
        $user   = Auth::user();
        $userId = (int)($user['id'] ?? 0);

        /*
         * Two ids, deliberately fetched separately. Tasks, issues, quotes and leads
         * hang off users.id; customer ownership hangs off customers.sales_rep_id,
         * which AccessScope maps. Substituting one for the other is the mistake this
         * screen would make silently — it would simply show nothing.
         */
        $data = (new AttentionService())->forUser($userId, AccessScope::repId());

        return $this->view('today.index', [
            'title'  => 'My day',
            'user'   => $user,
            'no_rep' => AccessScope::repId() === null,
            ...$data,
        ]);
    }
}
