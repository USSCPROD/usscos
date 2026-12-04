<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Database;
use App\Core\Session;
use App\Repositories\CustomerContactRepository;
use App\Repositories\CustomerPriceRepository;
use App\Repositories\CustomerLocationRepository;
use App\Repositories\CustomerProfileRepository;
use App\Repositories\CustomerRepository;
use App\Services\Activity;
use App\Services\CustomerService;

class CustomerController extends Controller
{
    private CustomerService $service;

    public function __construct()
    {
        parent::__construct();
        $this->service = new CustomerService();
    }

    public function index(Request $request, Response $response): Response
    {
        $page    = max(1, (int)($request->query('page') ?? 1));
        $perPage = 50;
        $search  = trim($request->query('q') ?? '');
        $filter  = $request->query('filter') ?? 'all';
        $rep     = trim((string)($request->query('rep') ?? ''));

        $data = $this->service->list($page, $perPage, $search, $filter, $rep);

        return $this->view('customers.index', [
            'title' => 'Customers',
            ...$data,
        ]);
    }

    public function create(Request $request, Response $response): Response
    {
        return $this->view('customers.form', [
            'title'      => 'Add Customer',
            'old'        => [],
            'duplicates' => [],
            'reps'       => $this->service->repOptions(),
        ]);
    }

    /**
     * Create a customer, pausing on a likely duplicate.
     *
     * The first submit reports any matches and creates nothing. Submitting again with
     * `confirm_duplicate` goes ahead — the point is to make re-adding an existing company
     * a deliberate act, not to make it impossible.
     */
    public function store(Request $request, Response $response): Response
    {
        $input = $_POST;
        $force = ($input['confirm_duplicate'] ?? '') === '1';

        try {
            $result = $this->service->create($input, $force);
        } catch (\PDOException $e) {
            // PDOException extends RuntimeException: without this a real
            // database error is swallowed by the catch below.
            throw $e;
        } catch (\RuntimeException $e) {
            \App\Core\Session::flash('error', $e->getMessage());

            return $this->view('customers.form', [
                'title'      => 'Add Customer',
                'old'        => $input,
                'duplicates' => [],
                'reps'       => $this->service->repOptions(),
            ]);
        }

        if ($result['id'] === null) {
            return $this->view('customers.form', [
                'title'      => 'Add Customer',
                'old'        => $input,
                'duplicates' => $result['duplicates'],
                'reps'       => $this->service->repOptions(),
            ]);
        }

        \App\Core\Session::flash('success', 'Customer created.');

        return $response->redirect('/customers/' . $result['id']);
    }

    public function show(Request $request, Response $response, string $id = '0'): Response
    {

        try {
            $data = $this->service->show((int)$id);
        } catch (\PDOException $e) {
            // PDOException extends RuntimeException: without this a real
            // database error is swallowed by the catch below.
            throw $e;
        } catch (\RuntimeException) {
            return $this->view('errors.404', ['title' => 'Not Found'], 404);
        }

        return $this->view('customers.show', [
            'title' => $data['customer']['company_name'],
            ...$data,
        ]);
    }

    public function edit(Request $request, Response $response, string $id = '0'): Response
    {
        try {
            $data = $this->service->edit((int)$id);
        } catch (\PDOException $e) {
            // PDOException extends RuntimeException: without this a real
            // database error is swallowed by the catch below.
            throw $e;
        } catch (\RuntimeException) {
            return $this->view('errors.404', ['title' => 'Not Found'], 404);
        }

        return $this->view('customers.edit', [
            'title' => 'Edit ' . $data['customer']['company_name'],
            ...$data,
        ]);
    }

    public function update(Request $request, Response $response, string $id = '0'): Response
    {
        try {
            $this->service->update((int)$id, $_POST);
        } catch (\PDOException $e) {
            // PDOException extends RuntimeException: without this a real
            // database error is swallowed by the catch below.
            throw $e;
        } catch (\RuntimeException) {
            return $this->view('errors.404', ['title' => 'Not Found'], 404);
        }

        return $response->redirect('/customers/' . (int)$id);
    }

    public function autocomplete(Request $request, Response $response): Response
    {
        $term    = trim($request->query('q') ?? '');
        $results = $term ? $this->service->autocomplete($term) : [];
        return $this->json($results);
    }

    public function apiShow(Request $request, Response $response, string $id = '0'): Response
    {
        try {
            $data = $this->service->show((int)$id);
        } catch (\PDOException $e) {
            // PDOException extends RuntimeException: without this a real
            // database error is swallowed by the catch below.
            throw $e;
        } catch (\RuntimeException) {
            return $this->json([]);
        }
        /*
         * The order forms fetch this when a customer is chosen, and use `locations` to
         * fill the ship-to block. Active ones only: a closed site should not be
         * offered, while the orders that went there stay readable.
         */
        return $this->json($data['customer'] + [
            'locations' => (new CustomerLocationRepository())->pickerFor((int)$id),
        ]);
    }

    /**
     * GET /customers/{id}/pricing — the prices agreed with this account.
     *
     * Its own page rather than another tab on the customer record. A price list is
     * reference material somebody works through, not a thing they glance at, and the
     * customer page already carries seven tabs.
     */
    public function pricing(Request $request, Response $response, string $id = '0'): Response
    {
        $customer = (new CustomerRepository())->findWithDetails((int)$id);
        if (!$customer) {
            return $this->view('errors.404', ['title' => 'Not Found'], 404);
        }

        return $this->view('customers.pricing', [
            'title'    => 'Pricing — ' . $customer['company_name'],
            'customer' => $customer,
            'prices'   => (new CustomerPriceRepository())->forCustomer((int)$id),
        ]);
    }

    /**
     * POST /customers/{id}/pricing — agree a price.
     *
     * Logged to the activity timeline. An agreed price is a money term: who set it, when,
     * and what it was before are exactly the questions asked six months later when an
     * invoice looks wrong, and the row itself only holds the current figure.
     */
    public function storePrice(Request $request, Response $response, string $id = '0'): Response
    {
        $customer = (new CustomerRepository())->findWithDetails((int)$id);
        if (!$customer) {
            return $this->view('errors.404', ['title' => 'Not Found'], 404);
        }

        $productId = (int)($_POST['product_id'] ?? 0);
        $minQty    = max(1.0, (float)str_replace(',', '', (string)($_POST['min_qty'] ?? '1')));
        $price     = round((float)str_replace(',', '', (string)($_POST['unit_price'] ?? '0')), 4);
        $percent   = round((float)str_replace(',', '', (string)($_POST['discount_percent'] ?? '0')), 2);
        $kind      = ($_POST['deal_kind'] ?? 'fixed') === 'percent' ? 'percent' : 'fixed';
        $note      = trim((string)($_POST['note'] ?? '')) ?: null;

        $product = $productId > 0
            ? Database::selectOne('SELECT id, sku, name, price FROM products WHERE id = ?', [$productId])
            : false;

        if (!$product) {
            Session::flash('error', 'Pick a product from the list before saving a price.');
            return $response->redirect('/customers/' . (int)$id . '/pricing');
        }
        if ($kind === 'fixed' && $price <= 0) {
            // Zero is refused rather than stored. A product priced at nothing is almost
            // always a typo, and the one time it is not, a 100% discount belongs in a
            // conversation rather than in a price list.
            Session::flash('error', 'Give a price above zero. To stop using an agreed price, remove it.');
            return $response->redirect('/customers/' . (int)$id . '/pricing');
        }
        if ($kind === 'percent' && ($percent <= 0 || $percent >= 100)) {
            Session::flash('error', 'A percentage off has to be above 0 and below 100.');
            return $response->redirect('/customers/' . (int)$id . '/pricing');
        }
        if ($kind === 'percent' && (float)$product['price'] <= 0) {
            // A percentage of nothing is nothing. Saying so here beats storing a deal
            // that silently prices the line at zero on the day it is used.
            Session::flash('error', $product['sku'] . ' has no retail price, so a percentage off it has nothing to work from. Set a fixed price instead.');
            return $response->redirect('/customers/' . (int)$id . '/pricing');
        }

        $repo     = new CustomerPriceRepository();
        $existing = $repo->priceFor((int)$id, $productId, $minQty);
        $wasExact = $existing !== null && (float)$existing['min_qty'] === $minQty;

        try {
            $repo->upsert(
                (int)$id,
                $productId,
                $minQty,
                $kind === 'fixed' ? $price : null,
                $note,
                Auth::id(),
                $kind === 'percent' ? $percent : null
            );
        } catch (\InvalidArgumentException $e) {
            Session::flash('error', $e->getMessage());
            return $response->redirect('/customers/' . (int)$id . '/pricing');
        }

        $deal = $kind === 'fixed'
            ? 'at ' . money($price)
            : 'at ' . \App\Services\CustomerPricing::percent($percent) . ' off retail ('
                . money(round((float)$product['price'] * (1 - $percent / 100), 2)) . ' today)';

        $before = '';
        if ($wasExact) {
            $before = $existing['unit_price'] !== null
                ? ', was ' . money((float)$existing['unit_price'])
                : ', was ' . \App\Services\CustomerPricing::percent((float)$existing['discount_percent']) . ' off';
        }

        Activity::log(
            'customer.price_agreed',
            ($wasExact ? 'Agreed price changed' : 'Agreed price set') . ' for ' . $product['sku']
                . ' ' . $deal
                . ($minQty > 1 ? ' for ' . \App\Services\CustomerPricing::qty($minQty) . '+' : '')
                . $before
                . ' (list ' . money((float)$product['price']) . ')'
                . ($note !== null ? ' - ' . $note : '') . '.',
            ['subject_type' => 'Customer', 'subject_id' => (int)$id, 'customer_id' => (int)$id]
        );

        Session::flash('success', 'Price agreed for ' . $product['sku'] . '.');
        return $response->redirect('/customers/' . (int)$id . '/pricing');
    }

    /**
     * POST /customers/{id}/pricing/account — a percentage off everything.
     *
     * Chip, 4 Dec 2026: "Some people like BSN get a % for everything." This is that deal.
     * It sits below the per-product rows: a customer with 20% off the catalogue and a
     * separately negotiated figure on one item meant that figure to stand.
     */
    public function storeAccountDiscount(Request $request, Response $response, string $id = '0'): Response
    {
        $customer = (new CustomerRepository())->findWithDetails((int)$id);
        if (!$customer) {
            return $this->view('errors.404', ['title' => 'Not Found'], 404);
        }

        $raw     = trim((string)($_POST['account_percent'] ?? ''));
        $percent = $raw === '' ? null : round((float)str_replace([',', '%'], '', $raw), 2);
        $note    = trim((string)($_POST['account_note'] ?? '')) ?: null;
        $back    = '/customers/' . (int)$id . '/pricing';

        try {
            (new CustomerPriceRepository())->setAccountPercent((int)$id, $percent, $note);
        } catch (\InvalidArgumentException $e) {
            Session::flash('error', $e->getMessage());
            return $response->redirect($back);
        }

        $was = $customer['discount_percent'] === null
            ? null
            : (float)$customer['discount_percent'];

        Activity::log(
            'customer.account_discount',
            $percent === null
                ? 'Account-wide discount removed'
                    . ($was !== null ? ' (was ' . \App\Services\CustomerPricing::percent($was) . ')' : '')
                    . '. This account now pays retail unless a price is agreed per product.'
                : 'Account-wide discount set to ' . \App\Services\CustomerPricing::percent($percent) . ' off retail'
                    . ($was !== null ? ', was ' . \App\Services\CustomerPricing::percent($was) : '')
                    . ($note !== null ? ' - ' . $note : '') . '.',
            ['subject_type' => 'Customer', 'subject_id' => (int)$id, 'customer_id' => (int)$id]
        );

        Session::flash('success', $percent === null
            ? 'Account-wide discount removed.'
            : \App\Services\CustomerPricing::percent($percent) . ' off retail, on everything.');

        return $response->redirect($back);
    }

    /** POST /customers/{id}/pricing/{priceId}/delete — stop honouring an agreed price. */
    public function deletePrice(Request $request, Response $response, string $id = '0', string $priceId = '0'): Response
    {
        $repo  = new CustomerPriceRepository();
        $price = $repo->find((int)$priceId);

        if (!$price || (int)$price['customer_id'] !== (int)$id) {
            // Checked against the customer in the URL, not just the id: without it a
            // guessed price id would delete another account's terms.
            Session::flash('error', 'That price does not belong to this customer.');
            return $response->redirect('/customers/' . (int)$id . '/pricing');
        }

        $repo->delete((int)$priceId);

        Activity::log(
            'customer.price_removed',
            'Agreed price removed for ' . $price['sku'] . ' (was '
                . ($price['unit_price'] !== null
                    ? money((float)$price['unit_price'])
                    : \App\Services\CustomerPricing::percent((float)$price['discount_percent']) . ' off retail')
                . '); this account now pays retail, or whatever percentage is agreed on the account.',
            ['subject_type' => 'Customer', 'subject_id' => (int)$id, 'customer_id' => (int)$id]
        );

        Session::flash('success', 'Agreed price removed.');
        return $response->redirect('/customers/' . (int)$id . '/pricing');
    }

    public function storeNote(Request $request, Response $response, string $id = '0'): Response
    {
        $body = trim($_POST['body'] ?? '');
        $type = $_POST['note_type'] ?? 'note';

        if ($body === '') {
            Session::flash('error', 'Note cannot be empty.');
            return $response->redirect('/customers/' . (int)$id . '#notes');
        }

        $allowedTypes = ['note', 'call', 'email', 'meeting'];
        if (!in_array($type, $allowedTypes)) {
            $type = 'note';
        }

        $repo = new CustomerRepository();
        $repo->addNote((int)$id, (int)Auth::user()['id'], $type, $body);

        return $response->redirect('/customers/' . (int)$id . '#notes');
    }

    // ── Contacts ────────────────────────────────────────────────────────────
    //
    // The people at a customer, as opposed to the single contact the account itself
    // carries. Thin on purpose: read input, call the repository, redirect back to the
    // tab the person was looking at.

    public function storeContact(Request $request, Response $response, string $id = '0'): Response
    {
        $customerId = (int)$id;

        if (trim((string)($_POST['first_name'] ?? '')) === '') {
            Session::flash('error', 'A contact needs at least a first name.');
            return $response->redirect('/customers/' . $customerId . '#contacts');
        }

        $contactId = (new CustomerContactRepository())->create($customerId, $_POST, (int)(Auth::user()['id'] ?? 0) ?: null);

        Activity::log(
            'customer.contact_added',
            'Added contact ' . trim((string)$_POST['first_name'] . ' ' . (string)($_POST['last_name'] ?? '')) . '.',
            ['subject_type' => 'Customer', 'subject_id' => $customerId, 'customer_id' => $customerId]
        );

        unset($contactId);

        return $response->redirect('/customers/' . $customerId . '#contacts');
    }

    public function updateContact(Request $request, Response $response, string $id = '0', string $contactId = '0'): Response
    {
        $customerId = (int)$id;
        $repo       = new CustomerContactRepository();
        $contact    = $repo->find((int)$contactId);

        // Scoped to this customer, so a contact id from another account cannot be
        // edited by changing the number in the address bar.
        if ($contact === null || (int)$contact['customer_id'] !== $customerId) {
            Session::flash('error', 'That contact is not on this customer.');
            return $response->redirect('/customers/' . $customerId . '#contacts');
        }

        if (trim((string)($_POST['first_name'] ?? '')) === '') {
            Session::flash('error', 'A contact needs at least a first name.');
            return $response->redirect('/customers/' . $customerId . '#contacts');
        }

        $repo->update((int)$contactId, $customerId, $_POST);

        return $response->redirect('/customers/' . $customerId . '#contacts');
    }

    /**
     * Mark a contact as gone, or bring them back. Not a delete: who was spoken to and
     * when is worth keeping after the person has left.
     */
    public function toggleContact(Request $request, Response $response, string $id = '0', string $contactId = '0'): Response
    {
        $customerId = (int)$id;
        $repo       = new CustomerContactRepository();
        $contact    = $repo->find((int)$contactId);

        if ($contact === null || (int)$contact['customer_id'] !== $customerId) {
            Session::flash('error', 'That contact is not on this customer.');
            return $response->redirect('/customers/' . $customerId . '#contacts');
        }

        $repo->setActive((int)$contactId, $customerId, !$contact['is_active']);

        return $response->redirect('/customers/' . $customerId . '#contacts');
    }

    /**
     * The application profile: what they mark, with what, and when they buy.
     *
     * One save for the whole panel. The repository drops any option it does not
     * recognise, so a hand-posted value cannot put junk in the JSON.
     */
    public function saveProfile(Request $request, Response $response, string $id = '0'): Response
    {
        $customerId = (int)$id;

        (new CustomerProfileRepository())->save(
            $customerId,
            $_POST,
            (int)(Auth::user()['id'] ?? 0) ?: null
        );

        Activity::log(
            'customer.profile_saved',
            'Updated the application profile.',
            ['subject_type' => 'Customer', 'subject_id' => $customerId, 'customer_id' => $customerId]
        );

        Session::flash('success', 'Profile saved.');

        return $response->redirect('/customers/' . $customerId . '#profile');
    }
    // ── Ship-to locations ───────────────────────────────────────────────────
    //
    // The other places a customer takes delivery. The account's own ship-to stays on
    // the customer record and is not one of these.

    public function storeLocation(Request $request, Response $response, string $id = '0'): Response
    {
        $customerId = (int)$id;

        if (trim((string)($_POST['label'] ?? '')) === '') {
            Session::flash('error', 'A location needs a name — it is what people pick from the list.');
            return $response->redirect('/customers/' . $customerId . '#locations');
        }

        (new CustomerLocationRepository())->create($customerId, $_POST, (int)(Auth::user()['id'] ?? 0) ?: null);

        Activity::log(
            'customer.location_added',
            'Added ship-to location: ' . trim((string)$_POST['label']) . '.',
            ['subject_type' => 'Customer', 'subject_id' => $customerId, 'customer_id' => $customerId]
        );

        return $response->redirect('/customers/' . $customerId . '#locations');
    }

    public function updateLocation(Request $request, Response $response, string $id = '0', string $locationId = '0'): Response
    {
        $customerId = (int)$id;
        $repo       = new CustomerLocationRepository();
        $location   = $repo->find((int)$locationId);

        // Scoped to this customer, so an id from another account cannot be edited by
        // changing the number in the address bar.
        if ($location === null || (int)$location['customer_id'] !== $customerId) {
            Session::flash('error', 'That location is not on this customer.');
            return $response->redirect('/customers/' . $customerId . '#locations');
        }

        if (trim((string)($_POST['label'] ?? '')) === '') {
            Session::flash('error', 'A location needs a name.');
            return $response->redirect('/customers/' . $customerId . '#locations');
        }

        $repo->update((int)$locationId, $customerId, $_POST);

        return $response->redirect('/customers/' . $customerId . '#locations');
    }

    public function toggleLocation(Request $request, Response $response, string $id = '0', string $locationId = '0'): Response
    {
        $customerId = (int)$id;
        $repo       = new CustomerLocationRepository();
        $location   = $repo->find((int)$locationId);

        if ($location === null || (int)$location['customer_id'] !== $customerId) {
            Session::flash('error', 'That location is not on this customer.');
            return $response->redirect('/customers/' . $customerId . '#locations');
        }

        $repo->setActive((int)$locationId, $customerId, !$location['is_active']);

        return $response->redirect('/customers/' . $customerId . '#locations');
    }
}
