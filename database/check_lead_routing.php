<?php

declare(strict_types=1);

/**
 * Where would a lead actually go?
 *
 * Territory routing is the kind of feature that looks right on screen and routes wrongly:
 * the state arrives spelled three different ways, the rota advances when it should not,
 * and nobody notices until a rep says they stopped getting leads.
 *
 * This asks the real service the real question, without posting a form or creating a
 * lead. Read only — nothing is written and the rota's index is left exactly where it was.
 *
 *   php database/check_lead_routing.php
 */

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/vendor/autoload.php';

(Dotenv\Dotenv::createImmutable(BASE_PATH))->load();
App\Core\Config::load(BASE_PATH . '/config');

use App\Core\Database;
use App\Services\UsStates;
use App\Services\WebsiteLeadService;

$problems = 0;

function who(?int $userId): string
{
    if ($userId === null) {
        return '(nobody)';
    }

    $row = Database::selectOne('SELECT first_name, last_name FROM users WHERE id = ?', [$userId]);

    return $row === false
        ? "user {$userId} (MISSING)"
        : trim((string)$row['first_name'] . ' ' . (string)$row['last_name']);
}

echo "Territories\n";
echo str_repeat('=', 70), "\n";

$territories = Database::select(
    'SELECT t.state_code, t.user_id, u.is_active
       FROM lead_territories t
       JOIN users u ON u.id = t.user_id
   ORDER BY t.state_code'
);

if ($territories === []) {
    echo "  None set. Every paint lead goes through the round robin.\n";
}

foreach ($territories as $t) {
    printf(
        "  %-18s -> %-22s %s\n",
        UsStates::name((string)$t['state_code']),
        who((int)$t['user_id']),
        (int)$t['is_active'] === 1 ? '' : '  <-- THAT LOGIN IS INACTIVE'
    );

    /*
     * A territory pointing at somebody who has left routes leads into a login nobody
     * opens. repForState() already steps over it, so the leads reach the rota rather than
     * vanishing — but the row is still wrong and somebody should take the state back.
     */
    if ((int)$t['is_active'] !== 1) {
        $problems++;
    }
}

echo "\nWhat each spelling resolves to\n";
echo str_repeat('=', 70), "\n";

/*
 * The spellings that actually occur. The public form offers full names, the leads already
 * in the system hold two-letter codes, and people type whatever they type — so all three
 * have to land on the same rep or the same town routes three different ways.
 */
$spellings = ['Michigan', 'michigan', 'MI', 'mi ', ' Mich.', 'Georgia', 'GA',
              'Ontario', 'United Kingdom', '', null];

foreach ($spellings as $spelling) {
    $code  = UsStates::code($spelling);
    $owner = WebsiteLeadService::repForState($spelling);

    printf(
        "  %-16s -> %-6s %s\n",
        $spelling === null ? 'null' : '"' . $spelling . '"',
        $code ?? '—',
        $owner === null ? 'round robin' : 'goes to ' . who($owner)
    );
}

/*
 * The three spellings of one state must agree. This is the whole reason UsStates exists,
 * and it is cheap to assert rather than assume.
 */
foreach (['Michigan' => ['michigan', 'MI', 'mi '], 'Georgia' => ['georgia', 'GA']] as $full => $others) {
    $expected = WebsiteLeadService::repForState($full);

    foreach ($others as $other) {
        if (WebsiteLeadService::repForState($other) !== $expected) {
            printf("\n  <-- CHECK: \"%s\" and \"%s\" route to different people.\n", $full, $other);
            $problems++;
        }
    }
}

echo "\nThe round robin\n";
echo str_repeat('=', 70), "\n";

$routing = (new WebsiteLeadService())->routing();
$pool    = array_values(array_filter(explode(',', (string)($routing['paint_pool'] ?? ''))));
$index   = (int)($routing['paint_next_index'] ?? 0);

if ($pool === []) {
    echo "  Nobody is in the pool, so an unplaced lead is assigned to nobody at all.\n";
    echo "  <-- CHECK: that is where every lead with no state ends up.\n";
    $problems++;
} else {
    foreach ($pool as $i => $userId) {
        printf("  %s %s\n", $i === $index % count($pool) ? '->' : '  ', who((int)$userId));
    }
    printf("\n  Next unplaced lead goes to %s.\n", who((int)$pool[$index % count($pool)]));
}

/*
 * And the thing most likely to be got wrong: a territorial lead must NOT consume a turn
 * in the rota. nextPaintRep() advances the stored index as a side effect of being called,
 * so routing a Michigan lead through it would push everybody else down the list.
 */
echo "\nDoes a territorial lead use up a rota turn?\n";
echo str_repeat('=', 70), "\n";

$territorialState = $territories !== [] ? (string)$territories[0]['state_code'] : null;

if ($territorialState === null) {
    echo "  No territories set, so there is nothing to check.\n";
} else {
    $before = (int)((new WebsiteLeadService())->routing()['paint_next_index'] ?? 0);
    (new WebsiteLeadService())->assigneeFor($routing, $territorialState);
    $after  = (int)((new WebsiteLeadService())->routing()['paint_next_index'] ?? 0);

    if ($before === $after) {
        printf("  No — a %s lead left the rota where it was.\n", UsStates::name($territorialState));
    } else {
        printf(
            "  <-- CHECK: a %s lead moved the rota from %d to %d. Everyone else just "
            . "lost a turn.\n",
            UsStates::name($territorialState),
            $before,
            $after
        );
        $problems++;
    }
}

echo "\n", str_repeat('=', 70), "\n";
echo $problems === 0 ? "No problems found.\n" : "{$problems} thing(s) to look at.\n";

exit($problems === 0 ? 0 : 1);
