<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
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
        $mine  = ($request->query('who') ?? 'mine') === 'mine';
        $repId = $mine ? ((int)(Auth::user()['id'] ?? 0) ?: null) : null;

        $only   = (string)($request->query('reason') ?? 'all');
        $search = trim((string)($request->query('q') ?? ''));

        $data = $this->service->atRisk($repId, $search, $only);

        return $this->view('risk.index', [
            'title'  => 'Accounts at Risk',
            'mine'   => $mine,
            'only'   => $only,
            'search' => $search,
            ...$data,
        ]);
    }
}
