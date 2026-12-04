<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\DistributorPortalRepository;
use App\Services\DistributorScope;

/**
 * The distributor portal: their orders, and a search over where those orders went.
 *
 * Deliberately its own controller rather than a filtered view of the internal sales
 * order screens. Those carry cost, margin, internal notes, the pick and pack state and
 * every other customer's work; keeping an outside company out of them by subtraction
 * means every future addition to those screens has to be reviewed by somebody who
 * remembers this. A separate, smaller screen has nothing to subtract.
 */
class PortalController extends Controller
{
    private DistributorPortalRepository $repo;

    /*
     * A plain constructor calling parent::__construct(). A promoted-property
     * constructor here would replace Controller::__construct(), which is what sets
     * $this->request and $this->response - and the first view() call 500s with nothing
     * to point at. See tests/ControllerConstructorTest.php.
     */
    public function __construct()
    {
        parent::__construct();
        $this->repo = new DistributorPortalRepository();
    }

    public function index(Request $request, Response $response): Response
    {
        $customerId = DistributorScope::customerId();

        if ($customerId === null) {
            return $this->unlinked($response);
        }

        $search = trim((string)($request->query('q') ?? ''));
        $page   = max(1, (int)($request->query('page') ?? 1));
        $per    = 50;

        $result = $this->repo->orders($customerId, $search, $per, ($page - 1) * $per);

        return $this->view('portal.index', [
            'title'  => 'My Orders',
            'orders' => $result['rows'],
            'total'  => $result['total'],
            'search' => $search,
            'page'   => $page,
            'per'    => $per,
        ]);
    }

    public function show(Request $request, Response $response, string $id): Response
    {
        $customerId = DistributorScope::customerId();

        if ($customerId === null) {
            return $this->unlinked($response);
        }

        $order = $this->repo->order($customerId, (int)$id);

        if ($order === null) {
            /*
             * The same answer whether the order does not exist or belongs to somebody
             * else. Saying "not yours" would confirm that it exists, and the id is a
             * number anybody can count up through.
             */
            return $this->view('errors.404', ['title' => 'Not Found'], 404);
        }

        return $this->view('portal.show', [
            'title'    => 'Order ' . ($order['so_number'] ?? $id),
            'order'    => $order,
            'lines'    => $this->repo->lines((int)$order['id']),
            'tracking' => $this->repo->tracking((int)$order['id']),

            /*
             * The invoice raised from this order, where there is one. Usually there is
             * not: almost every invoice a distributor holds came across from QuickBooks
             * with no order behind it, which is why there is a separate invoice list.
             */
            'invoice'  => $this->repo->invoiceForOrder($customerId, (int)$order['id']),
        ]);
    }

    public function invoices(Request $request, Response $response): Response
    {
        $customerId = DistributorScope::customerId();

        if ($customerId === null) {
            return $this->unlinked($response);
        }

        $search = trim((string)($request->query('q') ?? ''));
        $page   = max(1, (int)($request->query('page') ?? 1));
        $per    = 50;

        $result = $this->repo->invoices($customerId, $search, $per, ($page - 1) * $per);

        return $this->view('portal.invoices', [
            'title'    => 'My Invoices',
            'invoices' => $result['rows'],
            'total'    => $result['total'],
            'owing'    => $result['owing'],
            'search'   => $search,
            'page'     => $page,
            'per'      => $per,
        ]);
    }

    public function invoice(Request $request, Response $response, string $id): Response
    {
        $customerId = DistributorScope::customerId();

        if ($customerId === null) {
            return $this->unlinked($response);
        }

        $invoice = $this->repo->invoice($customerId, (int)$id);

        if ($invoice === null) {
            return $this->view('errors.404', ['title' => 'Not Found'], 404);
        }

        return $this->view('portal.invoice', [
            'title'   => 'Invoice ' . ($invoice['invoice_number'] ?? $id),
            'invoice' => $invoice,
            'lines'   => $this->repo->invoiceLines((int)$invoice['id']),
        ]);
    }

    /**
     * A distributor login with no customer record behind it.
     *
     * This is a misconfiguration, and it is shown as one. The alternative - an empty
     * order list - reads as "you have never ordered from us", which is a thing an
     * outside company might well believe and then ring up about.
     */
    private function unlinked(Response $response): Response
    {
        return $this->view('portal.unlinked', ['title' => 'My Orders'], 200);
    }
}
