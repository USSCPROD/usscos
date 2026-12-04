<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\EmailEventRepository;
use App\Repositories\UnreachableAddressRepository;

/**
 * Mail that did not arrive, across everything USSCOS sends.
 *
 * `/proofs` answers this for proof links only, and that is the right place for a rep
 * chasing one job. This screen is the other question: is anything we send quietly
 * failing? It was built because the answer turned out to be yes and had been for a week
 * — hpi@usscproducts.com, the owner of the company, refused by his own mailbox since
 * 26 November with nothing anywhere saying so. See docs/EMAIL_EVENTS.md.
 *
 * Addresses first, messages second. One address failing eleven times is one thing to fix,
 * not eleven things to read.
 *
 * Access is owners, admins and the bookkeeper, gated in CompanyMiddleware: this is every
 * recipient the business writes to, including other people's customers.
 */
class MailFailureController extends Controller
{
    public function index(Request $request, Response $response): Response
    {
        $events    = new EmailEventRepository();
        $addresses = $events->failingAddresses();
        $recent    = $events->recentFailures(100);

        $whose = $events->whoseAddresses(
            array_map(static fn (array $r): string => (string)$r['recipient'], $addresses)
        );

        foreach ($addresses as &$row) {
            $row['whose'] = $whose[strtolower((string)$row['recipient'])] ?? null;
        }
        unset($row);

        return $this->view('mail.failures', [
            'title'       => 'Undelivered mail',
            'addresses'   => $addresses,
            'recent'      => $recent,
            // What somebody KNOWS, kept apart from what the provider TOLD us. Different
            // strengths of claim, and the screen says which is which.
            'unreachable' => (new UnreachableAddressRepository())->open(),
            'fallback'    => (new \App\Services\MailReachability())->fallback(),
        ]);
    }
}
