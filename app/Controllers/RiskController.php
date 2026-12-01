<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Services\AccessScope;
use App\Services\AccountRiskService;

/**
 * Accounts at risk: gone quiet, slowing down, or spending less.
 */
class RiskController extends Controller
{
    private AccountRiskService $service;

    public function __construct()
    {
        parent::__construct();
        $this->service = new AccountRiskService();
    }

    public function index(Request $request, Response $response): Response
    {
        $mine = ($request->query('who') ?? 'mine') === 'mine';

        /*
         * A sales_reps.id, not the user id: customer ownership hangs off
         * customers.sales_rep_id, and AccessScope::repId() is the one place that
         * mapping lives. Null means this login has no rep record — the page then says
         * so rather than quietly showing an empty list.
         */
        $repId = $mine ? AccessScope::repId() : null;

        $only   = (string)($request->query('reason') ?? 'all');
        $search = trim((string)($request->query('q') ?? ''));

        $data = $this->service->atRisk($repId, $search, $only);

        return $this->view('risk.index', [
            'title'  => 'Accounts at Risk',
            'mine'   => $mine,
            'no_rep_record' => $mine && $repId === null,
            'only'   => $only,
            'search' => $search,
            ...$data,
        ]);
    }
}
