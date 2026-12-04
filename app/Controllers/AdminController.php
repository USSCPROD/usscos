<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Repositories\AdminRepository;

class AdminController extends Controller
{
    private AdminRepository $repo;
    private \App\Services\SalesRepService $reps;

    public function __construct()
    {
        parent::__construct();
        $this->repo = new AdminRepository();
        $this->reps = new \App\Services\SalesRepService();
    }

    // -------------------------------------------------------------------------
    // Dashboard
    // -------------------------------------------------------------------------

    public function index(Request $request, Response $response): Response
    {
        return $this->view('admin.index', ['title' => 'Admin']);
    }

    /**
     * The audit log: everything recorded, newest first, across every module.
     *
     * Paged rather than filtered-by-date. The question asked here is almost always "what
     * happened recently" or "what has this person been doing", and a date range is an
     * extra decision in front of both. Access is gated in CompanyMiddleware.
     */
    public function activity(Request $request, Response $response): Response
    {
        $perPage = 100;
        $page    = max(1, (int)($request->query('page') ?? 1));

        $filters = [
            'event'        => (string)($request->query('event') ?? ''),
            'user_id'      => (string)($request->query('user') ?? ''),
            'subject_type' => (string)($request->query('type') ?? ''),
        ];

        // One row past the page, so "there is more" needs no COUNT over the whole table.
        $rows = \App\Services\Activity::recent($perPage + 1, ($page - 1) * $perPage, $filters);
        $more = count($rows) > $perPage;

        return $this->view('admin.activity', [
            'title'    => 'Activity Log',
            'events'   => array_slice($rows, 0, $perPage),
            'page'     => $page,
            'hasMore'  => $more,
            'filters'  => $filters,
            'eventOpts' => \App\Services\Activity::eventNames(),
            'users'    => $this->repo->allUsers(),
        ]);
    }

    /**
     * GET /admin/sales-goals — targets per rep for a period.
     *
     * One screen per period rather than per rep: goals are set in a sitting, for everybody,
     * when a month or a year starts. Walking thirty rep records to type thirty numbers is
     * how a target table stays empty, which is what happened to this one for three months.
     */
    public function salesGoals(Request $request, Response $response): Response
    {
        $goals  = new \App\Repositories\SalesGoalRepository();
        $type   = (string)($request->query('period') ?? 'month');
        $type   = in_array($type, ['month', 'quarter', 'year'], true) ? $type : 'month';
        $onDate = (string)($request->query('date') ?? date('Y-m-d'));

        return $this->view('admin.sales_goals', [
            'title'       => 'Sales goals',
            'periodType'  => $type,
            'periodStart' => $goals->periodStart($type, $onDate),
            'periodEnd'   => $goals->periodEnd($type, $onDate),
            'goals'       => $goals->allForPeriod($type, $onDate),
            'actuals'     => $this->repo->salesByRepBetween(
                $goals->periodStart($type, $onDate),
                $goals->periodEnd($type, $onDate)
            ),
            'reps'        => $this->repo->activeSellingReps(),
        ]);
    }

    /** POST /admin/sales-goals — save the whole period's targets in one submit. */
    public function storeSalesGoals(Request $request, Response $response): Response
    {
        $goals  = new \App\Repositories\SalesGoalRepository();
        $type   = (string)($_POST['period_type'] ?? 'month');
        $type   = in_array($type, ['month', 'quarter', 'year'], true) ? $type : 'month';
        $onDate = (string)($_POST['period_start'] ?? date('Y-m-d'));

        $amounts = (array)($_POST['goal'] ?? []);
        $saved   = 0;
        $cleared = 0;

        foreach ($amounts as $repId => $amount) {
            $value = (float)str_replace(',', '', (string)$amount);
            // An empty box is left alone; a zero clears. Blanking every field by accident
            // should not wipe a quarter of targets.
            if (trim((string)$amount) === '') {
                continue;
            }
            $goals->set((int)$repId, $type, $onDate, $value, null, Auth::user()['id'] ?? null);
            $value > 0 ? $saved++ : $cleared++;
        }

        Session::flash('success', $saved . ' goal' . ($saved === 1 ? '' : 's') . ' saved'
            . ($cleared > 0 ? ', ' . $cleared . ' cleared' : '') . '.');

        return $response->redirect('/admin/sales-goals?period=' . $type . '&date=' . urlencode($onDate));
    }

    // -------------------------------------------------------------------------
    // Deactivate / delete, shared by every admin lookup list
    // -------------------------------------------------------------------------

    /**
     * Flip is_active on an admin lookup row.
     *
     * This is the safe operation and the one to reach for: the row stops appearing in
     * pickers for new documents while every historical reference to it stays intact.
     */
    public function toggleActive(Request $request, Response $response, string $entity = '', string $id = '0'): Response
    {
        $cfg = $this->repo->entityConfig($entity);

        if ($cfg === null) {
            Session::flash('error', 'Unknown admin section.');
            return $response->redirect('/admin');
        }

        $row = $this->repo->findEntity($entity, (int)$id);

        if ($row === null) {
            Session::flash('error', $cfg['label'] . ' not found.');
            return $response->redirect($cfg['redirect']);
        }

        $activate = !(bool)$row['is_active'];
        $this->repo->setEntityActive($entity, (int)$id, $activate);

        Session::flash('success', sprintf(
            '%s "%s" %s.',
            $cfg['label'],
            $row['display_name'],
            $activate ? 'reactivated' : 'deactivated — hidden from new documents, history untouched'
        ));

        return $response->redirect($cfg['redirect']);
    }

    /**
     * Hard-delete an admin lookup row, refused if anything still references it.
     *
     * Intended for the "typed it wrong a minute ago" case. Anything with history should
     * be deactivated, because several of these foreign keys are SET NULL — the delete
     * would succeed and silently blank the field on past records.
     */
    public function destroy(Request $request, Response $response, string $entity = '', string $id = '0'): Response
    {
        $cfg = $this->repo->entityConfig($entity);

        if ($cfg === null) {
            Session::flash('error', 'Unknown admin section.');
            return $response->redirect('/admin');
        }

        $row = $this->repo->findEntity($entity, (int)$id);

        if ($row === null) {
            Session::flash('error', $cfg['label'] . ' not found.');
            return $response->redirect($cfg['redirect']);
        }

        try {
            $this->repo->deleteEntity($entity, (int)$id);
            Session::flash('success', sprintf('%s "%s" deleted.', $cfg['label'], $row['display_name']));
        } catch (\PDOException $e) {
            // A reference we don't have listed in the entity map — report it rather than
            // showing a raw SQL error.
            Session::flash('error', sprintf(
                'Could not delete %s "%s" — it is still referenced elsewhere. Deactivate it instead.',
                strtolower($cfg['label']),
                $row['display_name']
            ));
        } catch (\PDOException $e) {
            // PDOException extends RuntimeException: without this a real
            // database error is swallowed by the catch below.
            throw $e;
        } catch (\RuntimeException $e) {
            Session::flash('error', sprintf(
                'Could not delete %s "%s". %s',
                strtolower($cfg['label']),
                $row['display_name'],
                $e->getMessage()
            ));
        }

        return $response->redirect($cfg['redirect']);
    }

    // -------------------------------------------------------------------------
    // Ship Via
    // -------------------------------------------------------------------------

    // -------------------------------------------------------------------------
    // Sales Reps
    // -------------------------------------------------------------------------

    public function salesReps(Request $request, Response $response): Response
    {
        $showAll = $request->get('all') === '1';

        return $this->view('admin.sales_reps', [
            'title'       => 'Sales Reps — Admin',
            'items'       => $this->repo->allSalesReps(!$showAll),
            'showAll'     => $showAll,
            'hiddenCount' => $showAll ? 0 : $this->repo->countNonRepSalesReps(),
            'refCounts'   => $this->repo->entityReferenceCounts('sales-reps'),
        ]);
    }

    public function salesRepsCreate(Request $request, Response $response): Response
    {
        return $this->view('admin.sales_reps_form', [
            'title'             => 'Add Sales Rep',
            'item'              => null,
            'loginUser'         => null,
            'minPasswordLength' => (int)\App\Core\Config::get('auth.password.min_length', 8),
        ]);
    }

    public function salesRepsStore(Request $request, Response $response): Response
    {
        try {
            $this->reps->save($_POST);
        } catch (\PDOException $e) {
            // PDOException extends RuntimeException: without this a real
            // database error is swallowed by the catch below.
            throw $e;
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            return $response->redirect('/admin/sales-reps/create');
        }

        Session::flash('success', 'Sales rep added.');
        return $response->redirect('/admin/sales-reps');
    }

    public function salesRepsEdit(Request $request, Response $response, string $id = '0'): Response
    {
        $item = $this->repo->findSalesRep((int)$id);
        if (!$item) return $this->view('errors.404', ['title' => 'Not Found'], 404);

        return $this->view('admin.sales_reps_form', [
            'title'             => 'Edit ' . $item['name'],
            'item'              => $item,
            'loginUser'         => $this->repo->findUserForRep($item['user_id'] ?? null),
            'minPasswordLength' => (int)\App\Core\Config::get('auth.password.min_length', 8),
        ]);
    }

    public function salesRepsUpdate(Request $request, Response $response, string $id = '0'): Response
    {
        $item = $this->repo->findSalesRep((int)$id);
        if (!$item) return $this->view('errors.404', ['title' => 'Not Found'], 404);

        try {
            $this->reps->save($_POST, (int)$id);
        } catch (\PDOException $e) {
            // PDOException extends RuntimeException: without this a real
            // database error is swallowed by the catch below.
            throw $e;
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            return $response->redirect('/admin/sales-reps/' . (int)$id . '/edit');
        }

        Session::flash('success', 'Sales rep updated.');
        return $response->redirect('/admin/sales-reps');
    }

    // -------------------------------------------------------------------------
    // Stock locations
    // -------------------------------------------------------------------------

    public function locations(Request $request, Response $response): Response
    {
        return $this->view('admin.locations', [
            'title'     => 'Locations — Admin',
            'items'     => $this->repo->allLocations(),
            'refCounts' => $this->repo->entityReferenceCounts('locations'),
        ]);
    }

    public function locationsCreate(Request $request, Response $response): Response
    {
        return $this->view('admin.locations_form', [
            'title'   => 'Add Location',
            'item'    => null,
            'parents' => $this->repo->locationParentOptions(),
        ]);
    }

    public function locationsStore(Request $request, Response $response): Response
    {
        if (trim($_POST['name'] ?? '') === '' || trim($_POST['code'] ?? '') === '') {
            Session::flash('error', 'A location needs a code and a name.');
            return $response->redirect('/admin/locations/create');
        }

        $this->repo->insertLocation($_POST);
        Session::flash('success', 'Location added.');

        return $response->redirect('/admin/locations');
    }

    public function locationsEdit(Request $request, Response $response, string $id = '0'): Response
    {
        $item = $this->repo->findLocation((int)$id);

        if ($item === null) {
            return $this->view('errors.404', ['title' => 'Not Found'], 404);
        }

        return $this->view('admin.locations_form', [
            'title'   => 'Edit ' . $item['name'],
            'item'    => $item,
            'parents' => $this->repo->locationParentOptions((int)$id),
        ]);
    }

    public function locationsUpdate(Request $request, Response $response, string $id = '0'): Response
    {
        $item = $this->repo->findLocation((int)$id);

        if ($item === null) {
            return $this->view('errors.404', ['title' => 'Not Found'], 404);
        }

        if (trim($_POST['name'] ?? '') === '' || trim($_POST['code'] ?? '') === '') {
            Session::flash('error', 'A location needs a code and a name.');
            return $response->redirect('/admin/locations/' . (int)$id . '/edit');
        }

        $this->repo->updateLocation((int)$id, $_POST);
        Session::flash('success', 'Location updated.');

        return $response->redirect('/admin/locations');
    }

    public function shipVia(Request $request, Response $response): Response
    {
        return $this->view('admin.ship_via', [
            'title' => 'Ship Via — Admin',
            'items' => $this->repo->allShipVia(),
            'refCounts' => $this->repo->entityReferenceCounts('ship-via'),
        ]);
    }

    public function shipViaCreate(Request $request, Response $response): Response
    {
        return $this->view('admin.ship_via_form', ['title' => 'Add Ship Via', 'item' => null]);
    }

    public function shipViaStore(Request $request, Response $response): Response
    {
        $this->repo->insertShipVia(trim($_POST['name'] ?? ''), (int)($_POST['sort_order'] ?? 0));
        Session::flash('success', 'Ship via option saved.');
        return $response->redirect('/admin/ship-via');
    }

    public function shipViaEdit(Request $request, Response $response, string $id = '0'): Response
    {
        $item = $this->repo->findShipVia((int)$id);
        if (!$item) return $this->view('errors.404', ['title' => 'Not Found'], 404);
        return $this->view('admin.ship_via_form', ['title' => 'Edit Ship Via', 'item' => $item]);
    }

    public function shipViaUpdate(Request $request, Response $response, string $id = '0'): Response
    {
        $this->repo->updateShipVia((int)$id, trim($_POST['name'] ?? ''), (int)($_POST['sort_order'] ?? 0), (int)($_POST['is_active'] ?? 1));
        Session::flash('success', 'Ship via option updated.');
        return $response->redirect('/admin/ship-via');
    }

    // -------------------------------------------------------------------------
    // Payment Terms
    // -------------------------------------------------------------------------

    public function paymentTerms(Request $request, Response $response): Response
    {
        return $this->view('admin.payment_terms', [
            'title' => 'Payment Type — Admin',
            'items' => $this->repo->allPaymentTerms(),
            'refCounts' => $this->repo->entityReferenceCounts('payment-terms'),
        ]);
    }

    public function paymentTermsCreate(Request $request, Response $response): Response
    {
        return $this->view('admin.payment_terms_form', ['title' => 'Add Payment Type', 'item' => null]);
    }

    public function paymentTermsStore(Request $request, Response $response): Response
    {
        $this->repo->insertPaymentTerm($_POST);
        Session::flash('success', 'Payment type saved.');
        return $response->redirect('/admin/payment-terms');
    }

    public function paymentTermsEdit(Request $request, Response $response, string $id = '0'): Response
    {
        $item = $this->repo->findPaymentTerm((int)$id);
        if (!$item) return $this->view('errors.404', ['title' => 'Not Found'], 404);
        return $this->view('admin.payment_terms_form', ['title' => 'Edit Payment Type', 'item' => $item]);
    }

    public function paymentTermsUpdate(Request $request, Response $response, string $id = '0'): Response
    {
        $this->repo->updatePaymentTerm((int)$id, $_POST);
        Session::flash('success', 'Payment type updated.');
        return $response->redirect('/admin/payment-terms');
    }

    // -------------------------------------------------------------------------
    // Tax Rates
    // -------------------------------------------------------------------------

    /**
     * The quality checks USSC performs, defined by whoever owns quality.
     *
     * Deliberately empty to begin with. An invented checklist would be followed, and what
     * gets checked before a job ships is not something to guess at.
     */
    public function qaChecks(Request $request, Response $response): Response
    {
        return $this->view('admin.qa_checks', [
            'title'  => 'Quality Checks',
            'checks' => (new \App\Services\JobBinderService())->allChecks(),
        ]);
    }

    public function storeQaCheck(Request $request, Response $response): Response
    {
        try {
            (new \App\Services\JobBinderService())->addCheck($_POST);
            Session::flash('success', 'Check added.');
        } catch (\PDOException $e) {
            // PDOException extends RuntimeException: without this a real
            // database error is swallowed by the catch below.
            throw $e;
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
        }

        return $response->redirect('/admin/qa-checks');
    }

    /** Retired, never deleted — results already recorded against it are evidence. */
    public function retireQaCheck(Request $request, Response $response, string $id = '0'): Response
    {
        $binder = new \App\Services\JobBinderService();

        if ($request->post('restore') !== null) {
            $binder->restoreCheck((int)$id);
            Session::flash('success', 'Check back in use.');
        } else {
            $binder->retireCheck((int)$id);
            Session::flash('success', 'Check retired. Past results are kept.');
        }

        return $response->redirect('/admin/qa-checks');
    }

    public function taxRates(Request $request, Response $response): Response
    {
        return $this->view('admin.tax_rates', [
            'title' => 'Tax Rates — Admin',
            'items' => $this->repo->allTaxRates(),
            'refCounts' => $this->repo->entityReferenceCounts('tax-rates'),
        ]);
    }

    public function taxRatesCreate(Request $request, Response $response): Response
    {
        return $this->view('admin.tax_rates_form', ['title' => 'Add Tax Rate', 'item' => null]);
    }

    public function taxRatesStore(Request $request, Response $response): Response
    {
        $this->repo->insertTaxRate($_POST);
        Session::flash('success', 'Tax rate saved.');
        return $response->redirect('/admin/tax-rates');
    }

    public function taxRatesEdit(Request $request, Response $response, string $id = '0'): Response
    {
        $item = $this->repo->findTaxRate((int)$id);
        if (!$item) return $this->view('errors.404', ['title' => 'Not Found'], 404);
        return $this->view('admin.tax_rates_form', ['title' => 'Edit Tax Rate', 'item' => $item]);
    }

    public function taxRatesUpdate(Request $request, Response $response, string $id = '0'): Response
    {
        $this->repo->updateTaxRate((int)$id, $_POST);
        Session::flash('success', 'Tax rate updated.');
        return $response->redirect('/admin/tax-rates');
    }

    // -------------------------------------------------------------------------
    // Customer Messages
    // -------------------------------------------------------------------------

    public function customerMessages(Request $request, Response $response): Response
    {
        return $this->view('admin.customer_messages', [
            'title' => 'Customer Messages — Admin',
            'items' => $this->repo->allCustomerMessages(),
            'refCounts' => $this->repo->entityReferenceCounts('customer-messages'),
        ]);
    }

    public function customerMessagesCreate(Request $request, Response $response): Response
    {
        return $this->view('admin.customer_messages_form', ['title' => 'Add Customer Message', 'item' => null]);
    }

    public function customerMessagesStore(Request $request, Response $response): Response
    {
        $this->repo->insertCustomerMessage(trim($_POST['message'] ?? ''), (int)($_POST['sort_order'] ?? 0));
        Session::flash('success', 'Customer message saved.');
        return $response->redirect('/admin/customer-messages');
    }

    public function customerMessagesEdit(Request $request, Response $response, string $id = '0'): Response
    {
        $item = $this->repo->findCustomerMessage((int)$id);
        if (!$item) return $this->view('errors.404', ['title' => 'Not Found'], 404);
        return $this->view('admin.customer_messages_form', ['title' => 'Edit Customer Message', 'item' => $item]);
    }

    public function customerMessagesUpdate(Request $request, Response $response, string $id = '0'): Response
    {
        $this->repo->updateCustomerMessage((int)$id, trim($_POST['message'] ?? ''), (int)($_POST['sort_order'] ?? 0), (int)($_POST['is_active'] ?? 1));
        Session::flash('success', 'Customer message updated.');
        return $response->redirect('/admin/customer-messages');
    }

    // -------------------------------------------------------------------------
    // Users
    // -------------------------------------------------------------------------

    public function users(Request $request, Response $response): Response
    {
        return $this->view('admin.users', [
            'title' => 'Users — Admin',
            'items' => $this->repo->allUsers(),
            'refCounts' => $this->repo->entityReferenceCounts('users'),
        ]);
    }

    /**
     * The company name behind a distributor login's customer_id, for the user form.
     *
     * A label only - the form saves the id. Looked up here rather than in the view
     * because a view does not query.
     */
    private function portalCustomerName(?array $item): string
    {
        $id = (int)($item['customer_id'] ?? 0);

        if ($id <= 0) {
            return '';
        }

        $customer = (new \App\Repositories\CustomerRepository())->findById($id);

        return $customer === false
            ? ''
            : (string)($customer['company_name'] ?? $customer['display_name'] ?? '');
    }

    public function usersCreate(Request $request, Response $response): Response
    {
        return $this->view('admin.users_form', [
            'title'              => 'Add User',
            'item'               => null,
            'departments'        => $this->repo->allDepartments(),
            'portalCustomerName' => '',
        ]);
    }

    public function usersStore(Request $request, Response $response): Response
    {
        if ($_POST['password'] !== ($_POST['password_confirm'] ?? '')) {
            return $this->view('admin.users_form', [
                'title'              => 'Add User',
                'item'               => null,
                'old'                => $_POST,
                'error'              => 'Passwords do not match.',
                'departments'        => $this->repo->allDepartments(),
                'portalCustomerName' => $this->portalCustomerName($_POST),
            ]);
        }
        try {
            $this->repo->insertUser($_POST);
            Session::flash('success', 'User created successfully.');
        } catch (\Exception $e) {
            Session::flash('error', 'Could not create user: ' . $e->getMessage());
        }
        return $response->redirect('/admin/users');
    }

    public function usersEdit(Request $request, Response $response, string $id = '0'): Response
    {
        $item = $this->repo->findUser((int)$id);
        if (!$item) return $this->view('errors.404', ['title' => 'Not Found'], 404);
        return $this->view('admin.users_form', [
            'title'              => 'Edit User',
            'item'               => $item,
            'departments'        => $this->repo->allDepartments(),
            'portalCustomerName' => $this->portalCustomerName($item),
        ]);
    }

    public function usersUpdate(Request $request, Response $response, string $id = '0'): Response
    {
        try {
            $this->repo->updateUser((int)$id, $_POST);
            Session::flash('success', 'User updated.');
        } catch (\InvalidArgumentException $e) {
            Session::flash('error', $e->getMessage());
            return $response->redirect('/admin/users/' . (int)$id . '/edit');
        }
        return $response->redirect('/admin/users');
    }

    /**
     * POST /admin/users/{id}/two-factor/off — get somebody back in.
     *
     * Most people will keep their recovery codes on the phone, which is the one place
     * they are no use when the phone is the thing that is missing. Chip, 4 Dec 2026.
     * Without a way back in that does not need a shell on the server, a lost phone is a
     * person who cannot work until one of two people is free — and a control that
     * expensive gets switched off entirely within a few months.
     *
     * What makes this safe here is that everybody is in one building: identity is
     * verified by looking at the person, which is stronger than any emailed link. What
     * keeps it honest is everything round it —
     *
     *   - owners and admins only, and only an owner may touch an owner account, both
     *     already enforced in CompanyMiddleware for every /admin/users route;
     *   - never on yourself, so an admin account that has been taken over cannot quietly
     *     strip its own second factor;
     *   - the admin's own password, so an unlocked machine is not enough;
     *   - written to the activity log, which cannot be edited or removed;
     *   - and the person it was done to is told, so a reset nobody asked for surfaces.
     */
    public function usersTwoFactorOff(Request $request, Response $response, string $id = '0'): Response
    {
        $target = $this->repo->findUser((int)$id);

        if (!$target) {
            return $this->view('errors.404', ['title' => 'Not Found'], 404);
        }

        $back = '/admin/users/' . (int)$id . '/edit';
        $me   = \App\Core\Auth::user();

        if (!password_verify((string)$request->input('password', ''), (string)$me['password'])) {
            Session::flash('error', 'That password was not right. Nothing has been changed.');
            return $response->redirect($back);
        }

        $twoFactor = new \App\Services\TwoFactor();

        if (!$twoFactor->isOn($target)) {
            Session::flash('error', 'Two-step sign-in is not on for that account.');
            return $response->redirect($back);
        }

        $twoFactor->disable((int)$id);

        $name = trim(($target['first_name'] ?? '') . ' ' . ($target['last_name'] ?? '')) ?: (string)$target['email'];
        $mine = trim(($me['first_name'] ?? '') . ' ' . ($me['last_name'] ?? '')) ?: (string)$me['email'];

        \App\Services\Activity::log(
            'two_factor.reset',
            "Turned off two-step sign-in for {$name}",
            ['subject_type' => 'User', 'subject_id' => (int)$id]
        );

        $this->tellThemAboutTheReset($target, $name, $mine);

        Session::flash('success', "Two-step sign-in is off for {$name}. They sign in with their password alone until they set it up again — ask them to, today.");

        return $response->redirect($back);
    }

    /**
     * Tell the person their second factor was turned off.
     *
     * The point is not courtesy. A reset nobody asked for is the signature of an admin
     * account being used by somebody it does not belong to, and the only person certain
     * to notice is the one it was done to. Routed through MailReachability so an address
     * known to be undeliverable still reaches a human — see docs/EMAIL_EVENTS.md.
     */
    private function tellThemAboutTheReset(array $target, string $name, string $byWhom): void
    {
        $to = (string)($target['email'] ?? '');

        if ($to === '') {
            return;
        }

        $reach = new \App\Services\MailReachability();
        $route = $reach->route($to);
        $body  = '<p>Hello ' . e($name) . ',</p>'
            . '<p><strong>' . e($byWhom) . '</strong> has just turned off two-step sign-in on your '
            . 'USSCOS account, at ' . e(date('g:ia \o\n l j F Y')) . '.</p>'
            . '<p>If that was at your request — a lost or replaced phone — please set it up '
            . 'again as soon as you are back in, at Settings, Two-step sign-in. Until you do, '
            . 'your password is the only thing protecting the account.</p>'
            . '<p><strong>If you did not ask for this, tell Chip straight away.</strong></p>';

        if ($route['redirected']) {
            $body = $reach->notice($route) . $body;
        }

        (new \App\Core\Mailer())->send(
            $route['to'],
            'Two-step sign-in was turned off on your USSCOS account',
            $body
        );
    }

    // -------------------------------------------------------------------------
    // Customer Types
    // -------------------------------------------------------------------------

    // -------------------------------------------------------------------------
    // Freight carriers
    // -------------------------------------------------------------------------

    public function freightCarriers(Request $request, Response $response): Response
    {
        return $this->view('admin.freight_carriers', [
            'title' => 'Freight Carriers — Admin',
            'items' => $this->repo->allFreightCarriers(),
        ]);
    }

    public function freightCarriersCreate(Request $request, Response $response): Response
    {
        return $this->view('admin.freight_carriers_form', ['title' => 'Add Freight Carrier', 'item' => null]);
    }

    public function freightCarriersStore(Request $request, Response $response): Response
    {
        $name = trim($_POST['name'] ?? '');

        if ($name === '') {
            Session::flash('error', 'A carrier needs a name.');

            return $response->redirect('/admin/freight-carriers/create');
        }

        $this->repo->insertFreightCarrier($_POST + ['is_active' => isset($_POST['is_active']) ? 1 : 0]);
        Session::flash('success', 'Carrier saved.');

        return $response->redirect('/admin/freight-carriers');
    }

    public function freightCarriersEdit(Request $request, Response $response, string $id = '0'): Response
    {
        $item = $this->repo->findFreightCarrier((int)$id);

        if ($item === false) {
            return $this->view('errors.404', ['title' => 'Not Found'], 404);
        }

        return $this->view('admin.freight_carriers_form', ['title' => 'Edit Freight Carrier', 'item' => $item]);
    }

    public function freightCarriersUpdate(Request $request, Response $response, string $id = '0'): Response
    {
        $name = trim($_POST['name'] ?? '');

        if ($name === '') {
            Session::flash('error', 'A carrier needs a name.');

            return $response->redirect('/admin/freight-carriers/' . (int)$id . '/edit');
        }

        $this->repo->updateFreightCarrier((int)$id, $_POST + ['is_active' => isset($_POST['is_active']) ? 1 : 0]);
        Session::flash('success', 'Carrier saved.');

        return $response->redirect('/admin/freight-carriers');
    }

    public function customerTypes(Request $request, Response $response): Response
    {
        return $this->view('admin.customer_types', [
            'title' => 'Customer Types — Admin',
            'items' => $this->repo->allCustomerTypes(),
            'refCounts' => $this->repo->entityReferenceCounts('customer-types'),
        ]);
    }

    public function customerTypesCreate(Request $request, Response $response): Response
    {
        return $this->view('admin.customer_types_form', ['title' => 'Add Customer Type', 'item' => null]);
    }

    public function customerTypesStore(Request $request, Response $response): Response
    {
        $this->repo->insertCustomerType(trim($_POST['name'] ?? ''), (int)($_POST['sort_order'] ?? 0));
        Session::flash('success', 'Customer type saved.');
        return $response->redirect('/admin/customer-types');
    }

    public function customerTypesEdit(Request $request, Response $response, string $id = '0'): Response
    {
        $item = $this->repo->findCustomerType((int)$id);
        if (!$item) return $this->view('errors.404', ['title' => 'Not Found'], 404);
        return $this->view('admin.customer_types_form', ['title' => 'Edit Customer Type', 'item' => $item]);
    }

    public function customerTypesUpdate(Request $request, Response $response, string $id = '0'): Response
    {
        $this->repo->updateCustomerType((int)$id, trim($_POST['name'] ?? ''), (int)($_POST['sort_order'] ?? 0), (int)($_POST['is_active'] ?? 1));
        Session::flash('success', 'Customer type updated.');
        return $response->redirect('/admin/customer-types');
    }

    // -------------------------------------------------------------------------
    // Departments
    // -------------------------------------------------------------------------

    public function departments(Request $request, Response $response): Response
    {
        return $this->view('admin.departments', [
            'title' => 'Departments — Admin',
            'items' => $this->repo->allDepartments(),
            'refCounts' => $this->repo->entityReferenceCounts('departments'),
        ]);
    }

    public function departmentsCreate(Request $request, Response $response): Response
    {
        return $this->view('admin.departments_form', ['title' => 'Add Department', 'item' => null]);
    }

    public function departmentsStore(Request $request, Response $response): Response
    {
        $this->repo->insertDepartment(
            trim($_POST['name'] ?? ''),
            trim($_POST['description'] ?? ''),
            (int)($_POST['sort_order'] ?? 0)
        );
        Session::flash('success', 'Department saved.');
        return $response->redirect('/admin/departments');
    }

    public function departmentsEdit(Request $request, Response $response, string $id = '0'): Response
    {
        $item = $this->repo->findDepartment((int)$id);
        if (!$item) return $this->view('errors.404', ['title' => 'Not Found'], 404);
        return $this->view('admin.departments_form', ['title' => 'Edit Department', 'item' => $item]);
    }

    public function departmentsUpdate(Request $request, Response $response, string $id = '0'): Response
    {
        $this->repo->updateDepartment(
            (int)$id,
            trim($_POST['name'] ?? ''),
            trim($_POST['description'] ?? ''),
            (int)($_POST['sort_order'] ?? 0),
            (int)($_POST['is_active'] ?? 1)
        );
        Session::flash('success', 'Department updated.');
        return $response->redirect('/admin/departments');
    }

    // -------------------------------------------------------------------------
    // Lead Routing
    // -------------------------------------------------------------------------

    public function leadRouting(Request $request, Response $response): Response
    {
        return $this->view('admin.lead_routing', [
            'title'    => 'Lead Routing — Admin',
            'settings' => $this->repo->getLeadRouting(),
            'users'    => $this->repo->allActiveUsers(),
            // Who owns which state. Shown beside the rota because the two are one
            // decision: a state with an owner never reaches the rota.
            'territories' => \App\Core\Database::select(
                'SELECT t.id, t.state_code, t.user_id, t.notes,
                        u.first_name, u.last_name, u.email
                   FROM lead_territories t
                   JOIN users u ON u.id = t.user_id
               ORDER BY u.last_name, u.first_name, t.state_code'
            ),
            'states'   => \App\Services\UsStates::ALL,
        ]);
    }

    /** Give a state to somebody. */
    public function leadTerritoryAdd(Request $request, Response $response): Response
    {
        $code = \App\Services\UsStates::code((string)$request->post('state_code', ''));
        $user = (int)$request->post('user_id', 0);

        if ($code === null || $user <= 0) {
            Session::flash('error', 'Pick a state and a person.');

            return $response->redirect('/admin/lead-routing#territories');
        }

        /*
         * REPLACE, not insert. A state has one owner, so moving Michigan from one rep to
         * another is the same action as giving it away for the first time — and making
         * somebody delete the old row first is how a state ends up briefly belonging to
         * nobody.
         */
        \App\Core\Database::update(
            'INSERT INTO lead_territories (state_code, user_id, notes)
                  VALUES (:state_code, :user_id, :notes)
             ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), notes = VALUES(notes)',
            [
                'state_code' => $code,
                'user_id'    => $user,
                'notes'      => trim((string)$request->post('notes', '')) ?: null,
            ]
        );

        Session::flash('success', \App\Services\UsStates::name($code) . ' leads now go to that person.');

        return $response->redirect('/admin/lead-routing#territories');
    }

    /** Hand a state back to the rota. */
    public function leadTerritoryDelete(Request $request, Response $response, string $id = '0'): Response
    {
        $row = \App\Core\Database::selectOne(
            'SELECT state_code FROM lead_territories WHERE id = ?',
            [(int)$id]
        );

        \App\Core\Database::update('DELETE FROM lead_territories WHERE id = ?', [(int)$id]);

        // Say where those leads go now, rather than only that something was removed.
        Session::flash(
            'success',
            $row === false
                ? 'Removed.'
                : \App\Services\UsStates::name((string)$row['state_code'])
                  . ' leads go back into the round robin.'
        );

        return $response->redirect('/admin/lead-routing#territories');
    }

    public function leadRoutingUpdate(Request $request, Response $response): Response
    {
        // Single-value keys
        $keys = [
            'lead_routing_stencil_email',
            'lead_routing_stencil_user_id',
            'lead_routing_paint_email',
            'lead_routing_general_email',
            'lead_routing_general_user_id',
        ];
        foreach ($keys as $key) {
            $value = trim($_POST[$key] ?? '');
            $this->repo->setSetting($key, $value !== '' ? $value : null);
        }

        // Paint round-robin pool — stored as comma-separated IDs
        $pool = array_filter(array_map('intval', $_POST['lead_routing_paint_pool'] ?? []));
        $this->repo->setSetting('lead_routing_paint_pool', $pool ? implode(',', $pool) : null);

        // Reset the rotation index when the pool changes
        $this->repo->setSetting('lead_routing_paint_next_index', '0');

        Session::flash('success', 'Lead routing settings saved.');
        return $response->redirect('/admin/lead-routing');
    }

    public function leadRoutingResetPaint(Request $request, Response $response): Response
    {
        $this->repo->setSetting('lead_routing_paint_next_index', '0');
        Session::flash('success', 'Paint rotation reset to the first rep.');
        return $response->redirect('/admin/lead-routing');
    }

    // -------------------------------------------------------------------------
    // Company Info
    // -------------------------------------------------------------------------

    public function company(Request $request, Response $response): Response
    {
        return $this->view('admin.company', [
            'title'         => 'Company Info — Admin',
            'company'       => $this->repo->getCompany(),
            'tax_rates'     => $this->repo->allTaxRates(),
            'payment_terms' => $this->repo->allPaymentTerms(),
            'ship_via'      => $this->repo->allShipVia(),
        ]);
    }

    public function companyUpdate(Request $request, Response $response): Response
    {
        $logoPath = null;

        if (!empty($_FILES['logo']['tmp_name'])) {
            $file    = $_FILES['logo'];
            $allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/svg+xml'];
            $mime    = mime_content_type($file['tmp_name']);

            if (!in_array($mime, $allowed)) {
                Session::flash('error', 'Logo must be a JPG, PNG, GIF, WebP, or SVG file.');
                return $response->redirect('/admin/company');
            }
            if ($file['size'] > 2 * 1024 * 1024) {
                Session::flash('error', 'Logo file size must be under 2 MB.');
                return $response->redirect('/admin/company');
            }

            $ext      = pathinfo($file['name'], PATHINFO_EXTENSION);
            $filename = 'logo_' . time() . '.' . strtolower($ext);
            $dir      = PUBLIC_PATH . '/uploads/logo/';
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }

            if (move_uploaded_file($file['tmp_name'], $dir . $filename)) {
                $logoPath = 'uploads/logo/' . $filename;
            } else {
                Session::flash('error', 'Logo upload failed. The uploads/logo directory may not be writable.');
                return $response->redirect('/admin/company');
            }
        }

        $this->repo->updateCompany($_POST, $logoPath);
        Session::flash('success', 'Company info updated.');
        return $response->redirect('/admin/company');
    }
}
