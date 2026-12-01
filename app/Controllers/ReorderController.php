<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Repositories\ReorderRepository;
use App\Services\Activity;
use App\Services\AccessScope;
use App\Services\ReorderService;

/**
 * Reorder reminders: who is due to buy again.
 */
class ReorderController extends Controller
{
    private ReorderService $service;
    private ReorderRepository $repo;

    public function __construct()
    {
        parent::__construct();
        $this->service = new ReorderService();
        $this->repo    = new ReorderRepository();
    }

    public function index(Request $request, Response $response): Response
    {
        // A rep looking at their own book is the common case; "everyone" is the
        // manager's view and has to be asked for.
        $mine = ($request->query('who') ?? 'mine') === 'mine';

        /*
         * A sales_reps.id, not the user id: customer ownership hangs off
         * customers.sales_rep_id, and AccessScope::repId() is the one place that
         * mapping lives. Null means this login has no rep record — the page then says
         * so rather than quietly showing an empty list.
         */
        $repId = $mine ? AccessScope::repId() : null;

        $filters = [
            'status'      => 'open',
            'assigned_to' => null,
            'search'      => trim((string)($request->query('q') ?? '')),
        ];

        $queue = $this->service->queue($repId, $filters['search']);

        return $this->view('reorders.index', [
            'title'   => 'Reorder Reminders',
            'mine'    => $mine,
            'no_rep_record' => $mine && $repId === null,
            'filters' => $filters,
            'counts'  => $queue['counts'],
            ...$queue,
        ]);
    }

    /**
     * Set or confirm a date.
     *
     * Confirming records WHO at the customer said so. "They told us March" and "we
     * think March" are different claims and the record keeps them apart.
     */
    public function save(Request $request, Response $response, string $id = '0'): Response
    {
        $customerId = (int)$id;
        $date       = trim((string)($_POST['expected_date'] ?? ''));
        $confirmed  = trim((string)($_POST['confirmed_with'] ?? ''));

        if ($date === '') {
            Session::flash('error', 'Pick a date, or snooze it instead.');
            return $response->redirect($_POST['back'] ?? '/reorders');
        }

        $source = $confirmed !== '' ? 'customer' : 'rep';

        $this->repo->save($customerId, [
            'expected_date'  => $date,
            'source'         => $source,
            'interval_days'  => ($_POST['interval_days'] ?? '') !== '' ? (int)$_POST['interval_days'] : null,
            'confirmed_with' => $confirmed !== '' ? $confirmed : null,
            'confirmed_at'   => $confirmed !== '' ? date('Y-m-d H:i:s') : null,
            'snoozed_until'  => null,
            'is_muted'       => 0,
            'notes'          => trim((string)($_POST['notes'] ?? '')) ?: null,
        ], (int)(Auth::user()['id'] ?? 0) ?: null);

        Activity::log(
            'customer.reorder_set',
            ($source === 'customer' ? 'Customer confirmed' : 'Set') . ' next order expected '
                . date('M j, Y', strtotime($date))
                . ($confirmed !== '' ? ' (' . $confirmed . ')' : '') . '.',
            ['subject_type' => 'Customer', 'subject_id' => $customerId, 'customer_id' => $customerId]
        );

        Session::flash('success', 'Reorder date saved.');

        return $response->redirect($_POST['back'] ?? '/reorders');
    }

    /** Not now. A snooze expires on its own; muting does not. */
    public function snooze(Request $request, Response $response, string $id = '0'): Response
    {
        $days = max(1, min(365, (int)($_POST['days'] ?? 14)));

        $this->repo->setFlag(
            (int)$id,
            date('Y-m-d', strtotime('+' . $days . ' days')),
            null,
            (int)(Auth::user()['id'] ?? 0) ?: null
        );

        return $response->redirect($_POST['back'] ?? '/reorders');
    }

    public function mute(Request $request, Response $response, string $id = '0'): Response
    {
        $muted = ($_POST['muted'] ?? '1') === '1';

        $this->repo->setFlag((int)$id, null, $muted, (int)(Auth::user()['id'] ?? 0) ?: null);

        Session::flash('success', $muted ? 'Account muted — it will stop appearing here.' : 'Account unmuted.');

        return $response->redirect($_POST['back'] ?? '/reorders');
    }
}
