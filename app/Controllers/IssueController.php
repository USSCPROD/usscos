<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Repositories\CustomerIssueRepository;
use App\Services\AccessScope;
use App\Services\Activity;

/**
 * Customer issues: something went wrong, and somebody here owns putting it right.
 *
 * Thin, per the layering: read input, call the repository, render or redirect. There is
 * no service because there are no business rules beyond "only one status at a time",
 * which belongs with the SQL that enforces it.
 */
class IssueController extends Controller
{
    private CustomerIssueRepository $repo;

    public function __construct()
    {
        parent::__construct();
        $this->repo = new CustomerIssueRepository();
    }

    public function index(Request $request, Response $response): Response
    {
        $filters = [
            'status'      => $request->query('status') ?? 'open',
            'assigned_to' => (int)($request->query('assigned_to') ?? 0) ?: null,
            'search'      => trim((string)($request->query('q') ?? '')),
        ];

        return $this->view('issues.index', [
            'title'   => 'Customer Issues',
            'issues'  => $this->repo->queue($filters),
            'counts'  => $this->repo->counts(),
            'filters' => $filters,
            'users'   => self::users(),
        ]);
    }

    public function show(Request $request, Response $response, string $id = '0'): Response
    {
        $issue = $this->repo->find((int)$id);

        if ($issue === null) {
            return $this->view('errors.404', ['title' => 'Not Found'], 404);
        }

        return $this->view('issues.show', [
            'title'   => 'Issue #' . (int)$id,
            'issue'   => $issue,
            'updates' => $this->repo->updates((int)$id),
            'photos'  => \App\Services\Web\DamageClaim::photos((int)$id),
            'users'   => self::users(),
        ]);
    }

    /**
     * Raise one. Posted from the customer page or from a sales order, so it redirects
     * back to the issue itself — the next thing anybody wants is to add to it.
     */
    public function store(Request $request, Response $response): Response
    {
        $customerId = (int)($_POST['customer_id'] ?? 0);
        $summary    = trim((string)($_POST['summary'] ?? ''));

        if ($customerId === 0 || $summary === '') {
            Session::flash('error', 'An issue needs a customer and a one-line summary.');
            return $response->redirect($_POST['back'] ?? '/issues');
        }

        // The customer id arrives in the post body, so it is checked rather than trusted.
        if (!AccessScope::canSeeCustomer($customerId)) {
            Session::flash('error', 'That customer is not on your accounts.');
            return $response->redirect('/issues');
        }

        $id = $this->repo->create($_POST, (int)(Auth::user()['id'] ?? 0) ?: null);

        Activity::log(
            'customer.issue_opened',
            'Opened issue #' . $id . ': ' . $summary,
            ['subject_type' => 'Customer', 'subject_id' => $customerId, 'customer_id' => $customerId]
        );

        return $response->redirect('/issues/' . $id);
    }

    public function update(Request $request, Response $response, string $id = '0'): Response
    {
        $issue = $this->repo->find((int)$id);

        if ($issue === null) {
            return $this->view('errors.404', ['title' => 'Not Found'], 404);
        }

        if (trim((string)($_POST['summary'] ?? '')) === '') {
            Session::flash('error', 'An issue needs a one-line summary.');
            return $response->redirect('/issues/' . (int)$id);
        }

        // customer_id is not editable from this form; carried through so the bound
        // UPDATE cannot blank it.
        $this->repo->update((int)$id, $_POST + ['customer_id' => (int)$issue['customer_id']]);

        Session::flash('success', 'Issue updated.');

        return $response->redirect('/issues/' . (int)$id);
    }

    /**
     * An update on the issue: a note, a status move, or both.
     *
     * A status move with no words is still recorded — knowing an issue sat at
     * "investigating" for nine days is the finding.
     */
    public function addUpdate(Request $request, Response $response, string $id = '0'): Response
    {
        $body      = (string)($_POST['body'] ?? '');
        $newStatus = trim((string)($_POST['status'] ?? '')) ?: null;

        if (trim($body) === '' && $newStatus === null) {
            Session::flash('error', 'Write an update or change the status.');
            return $response->redirect('/issues/' . (int)$id);
        }

        try {
            $this->repo->addUpdate(
                (int)$id,
                (int)(Auth::user()['id'] ?? 0) ?: null,
                $body,
                $newStatus,
                $_POST['resolution'] ?? null
            );
        } catch (\PDOException $e) {
            // PDOException extends RuntimeException: without this a real
            // database error is swallowed by the catch below.
            throw $e;
        } catch (\RuntimeException) {
            return $this->view('errors.404', ['title' => 'Not Found'], 404);
        }

        return $response->redirect('/issues/' . (int)$id);
    }

    /** Active users, for the owner dropdowns. */
    private static function users(): array
    {
        return Database::select(
            'SELECT id, first_name, last_name FROM users WHERE is_active = 1 ORDER BY last_name, first_name'
        );
    }
    /**
     * A photograph the customer sent with a claim.
     *
     * Served through here rather than from the web root: an image a stranger uploaded,
     * served from our own origin, is their file running as us. Staff-only, and the
     * issue is checked so a rep cannot read another rep's customer's photos.
     */
    public function photo(Request $request, Response $response, string $id = '0'): Response
    {
        $issue = $this->repo->find((int)$id);

        if ($issue === null) {
            return $this->view('errors.404', ['title' => 'Not Found'], 404);
        }

        $name = (string)($request->query('f') ?? '');
        $path = \App\Services\Web\DamageClaim::photoPath($name);

        // And the file has to belong to THIS issue, not merely exist.
        $owned = array_filter(
            \App\Services\Web\DamageClaim::photos((int)$id),
            static fn ($p) => $p['stored_name'] === $name
        );

        if ($path === null || $owned === []) {
            return $this->view('errors.404', ['title' => 'Not Found'], 404);
        }

        return $response->download($path, $name);
    }
}
