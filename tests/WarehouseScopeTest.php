<?php

declare(strict_types=1);

/**
 * What a shared tablet in the warehouse may open.
 *
 * This is an allow-list, and the point of the test is the two ways it goes wrong:
 *
 *   - too narrow, and somebody at the bench cannot reach a page the job needs. That is
 *     how the packing slip — the document that goes IN the box — had a button on every
 *     row of the shipping queue that bounced them back to the queue.
 *   - too wide, and a login on a shared tablet in an open area can read the company's
 *     orders, invoices and prices. One careless prefix does that silently.
 *
 * So both directions are asserted, and the wide direction is asserted hardest.
 */

$root = dirname(__DIR__);

spl_autoload_register(static function (string $class) use ($root): void {
    if (!str_starts_with($class, 'App\\')) {
        return;
    }
    foreach (['/app/', '/'] as $base) {
        $file = $root . $base . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) {
            require $file;
            return;
        }
    }
});

$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        echo "FAIL: $message\n";
        throw new RuntimeException($message);
    }
    echo "PASS: $message\n";
};

use App\Services\WarehouseScope as Scope;

// ---------------------------------------------------------------------------
// The job itself.
// ---------------------------------------------------------------------------

foreach ([
    '/shipping'                  => 'the queue',
    '/shipping/12/pick'          => 'picking',
    '/shipping/12/pack'          => 'packing',
    '/shipping/12/label'         => 'the FedEx label',
    '/shipping/12/labels.pdf'    => 'the printed labels',
    '/shipping/12/collect'       => 'a customer collection',
    '/shipping/pull'             => 'the pull list',
    '/receiving'                 => 'receiving',
    '/logout'                    => 'signing out of a shared tablet',
    '/settings/profile'          => 'their own password',
] as $path => $what) {
    $check(Scope::isAllowed($path), "$what is reachable ($path)");
}

// The packing slip: outside /shipping, and the one piece of paper the job requires.
$check(Scope::isAllowed('/sales-orders/12/packing-slip'), 'the packing slip is reachable');
$check(Scope::isAllowed('/sales-orders/12/packing-slip?copies=2'), 'and still is with a query string on it');

// ---------------------------------------------------------------------------
// Everything else. A tablet in an open area must not be a way into the books.
// ---------------------------------------------------------------------------

foreach ([
    '/sales-orders'                   => 'every order in the company',
    '/sales-orders/12'                => 'one order, with its prices',
    '/sales-orders/12/packing-slip/x' => 'a path that merely starts like the packing slip',
    '/sales-ordersXpacking-slip'      => 'a path that only looks similar',
    '/invoices/12'                    => 'an invoice',
    '/invoices/review'                => 'the invoice review queue',
    '/customers'                      => 'the customer list',
    '/customers/12/pricing'           => 'what a customer pays',
    '/accounting'                     => 'the books',
    '/admin/users'                    => 'other people\'s logins',
    '/admin/freight-carriers'         => 'admin settings',
    '/products'                       => 'the catalogue with its costs',
    '/dashboard'                      => 'the company dashboard',
    '/settings'                       => 'settings as a whole, not just their own profile',
    '/settings/two-factor'            => 'a settings page that is not the profile',
] as $path => $what) {
    $check(!Scope::isAllowed($path), "$what stays closed ($path)");
}

// The id in an allowed page is a number and nothing else: without that, the pattern
// would be a way to smuggle something past the allow-list.
foreach (['abc', '12/../..', '%2e%2e', ''] as $notAnId) {
    $check(
        !Scope::isAllowed("/sales-orders/{$notAnId}/packing-slip"),
        "a packing-slip path with '{$notAnId}' where the order number goes is refused"
    );
}

// ---------------------------------------------------------------------------
// Who this applies to. Hannah runs the shipping department, enters orders and adjusts
// inventory — putting her role on this list once locked her out of her own job.
// ---------------------------------------------------------------------------

$roles = (new ReflectionClass(Scope::class))->getConstant('ROLES');

$check(in_array('warehouse', $roles, true), "the 'warehouse' role is scoped to the warehouse");
$check(!in_array('shipping', $roles, true), "the 'shipping' role is NOT — that is the department manager");

echo "\nAll warehouse scope checks passed.\n";
