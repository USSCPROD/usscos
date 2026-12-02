<?php

declare(strict_types=1);

/**
 * What each page's LIST and its CARDS return, per user.
 *
 * The bug this exists to catch: a list correctly scoped to one rep's customers, with
 * the summary cards above it counting the whole company. Chris Danis saw "43 open
 * orders, 11 drafts" above a list holding three of his own. The page was both leaking
 * and arguing with itself, and no test could see it because both halves were "working".
 *
 * A rep's figures must be <= everyone's, and must match their own list.
 *
 *   php database/check_rep_scoping.php
 */

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/vendor/autoload.php';

(Dotenv\Dotenv::createImmutable(BASE_PATH))->load();
App\Core\Config::load(BASE_PATH . '/config');

use App\Core\Auth;
use App\Core\Database;
use App\Repositories\InvoiceRepository;
use App\Repositories\LeadRepository;
use App\Repositories\QuoteRepository;
use App\Repositories\CustomerIssueRepository;
use App\Repositories\OpportunityRepository;
use App\Repositories\SalesOrderRepository;
use App\Repositories\TaskRepository;
use App\Services\AccessScope;

/** Pretend to be this user for the duration of one check. */
function actAs(?array $user): void
{
    (new ReflectionProperty(Auth::class, 'user'))->setValue(null, $user);
    AccessScope::reset();
}

$users = Database::select(
    "SELECT id, first_name, last_name, role FROM users
      WHERE is_active = 1 AND role IN ('owner','rep','employee','manager')
   ORDER BY FIELD(role,'owner','manager','employee','rep'), last_name"
);

$checks = [
    'sales orders' => fn () => [
        'list'  => count((new SalesOrderRepository())->paginate(1, 500, '', 'all', '')['data'] ?? []),
        'cards' => (int)((new SalesOrderRepository())->getSummaryStats()['total_orders'] ?? 0),
    ],
    'invoices' => fn () => [
        'list'  => count((new InvoiceRepository())->paginate(1, 500, '', 'all', '')['data'] ?? []),
        'cards' => (int)((new InvoiceRepository())->getSummaryStats()['total_invoices'] ?? 0),
    ],
    'quotes' => fn () => [
        'list'  => count((new QuoteRepository())->paginate(1, 500, '', 'all', '')['data'] ?? []),
        'cards' => (int)((new QuoteRepository())->getSummaryStats()['total_quotes'] ?? 0),
    ],
    'leads' => fn () => [
        'list'  => count((new LeadRepository())->paginate(1, 500, '', 'all')['data'] ?? []),
        'cards' => (int)((new LeadRepository())->getStats()['total'] ?? 0),
    ],
    /*
     * Tasks and pipeline were added 2 Dec 2026 and both leaked. The task list took an
     * assigned_to filter FROM THE QUERY STRING and nothing else, so a rep who cleared it
     * read the whole company's work; the pipeline board had no scoping at all.
     */
    'tasks' => fn () => [
        'list'  => count((new TaskRepository())->paginate(1, 500, [])['data'] ?? []),
        'cards' => array_sum(array_map('intval', array_slice(
            (new TaskRepository())->getStats(), 0, 3
        ))),
    ],
    'pipeline' => function () {
        $opps   = new OpportunityRepository();
        $stages = $opps->allByStage();

        return [
            'list'  => array_sum(array_map('count', $stages)),
            'cards' => (int)($opps->getPipelineStats()['open_count'] ?? 0),
        ];
    },
    'issues' => fn () => [
        'list'  => count((new CustomerIssueRepository())->queue(['status' => 'open'], 500)),
        'cards' => (int)((new CustomerIssueRepository())->counts()['open_count'] ?? 0),
    ],
];

$problems = 0;

foreach ($users as $u) {
    actAs($u);

    printf("\n  %s (%s)\n", trim($u['first_name'] . ' ' . $u['last_name']), $u['role']);

    foreach ($checks as $page => $run) {
        try {
            $r = $run();

            /*
             * The cards count everything; the list is one page. So cards > list is only
             * a fault when the list was NOT truncated — otherwise this flags Chris's
             * 2,077 invoices against a 500-row page, which is correct behaviour.
             */
            $truncated = $r['list'] >= 500;

            /*
             * Which scope governs depends on the page. Customers, orders, invoices and
             * quotes go by whose ACCOUNT it is; leads, tasks and the pipeline go by
             * whose WORK it is, and an employee is scoped on the second only.
             * Chip, 2 Dec 2026.
             */
            $scoped = in_array($page, ['leads', 'tasks', 'pipeline'], true)
                ? AccessScope::seesOnlyAssignedWork()
                : AccessScope::isRestricted();

            $mismatch  = $scoped && !$truncated && $r['cards'] > $r['list'];

            if ($mismatch) {
                $problems++;
            }

            printf(
                "    %-14s list %-6d cards %-6d %s\n",
                $page, $r['list'], $r['cards'],
                $mismatch ? '  <-- CARDS SHOW MORE THAN THEY CAN SEE' : ''
            );
        } catch (Throwable $e) {
            $problems++;
            printf("    %-14s FAILED — %s\n", $page, substr($e->getMessage(), 0, 90));
        }
    }
}

actAs(null);

echo $problems === 0
    ? "\nEvery page's cards agree with the list beneath them.\n"
    : "\n{$problems} problem(s).\n";

exit($problems === 0 ? 0 : 1);
