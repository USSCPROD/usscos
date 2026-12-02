<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Repositories\CustomerIssueRepository;
use App\Repositories\TaskRepository;

/**
 * What one person needs to deal with today, from everywhere it already lives.
 *
 * Nothing here is new information. Quotes waiting on a reply, reorders coming round,
 * accounts going quiet, promises made to customers and tasks due — all of it exists on
 * its own screen. The problem is that nobody opens five screens every morning, so the
 * work that matters is spread across pages a rep visits when they already suspect
 * something.
 *
 * ONE RANKED LIST, not six boxes. "What needs my attention" is a single question, and
 * splitting the answer by which table it came from makes the reader do the ranking.
 * Each row says WHAT, WHY it is here, and offers the one action that exists for it.
 *
 * TWO DIFFERENT REP IDS, and mixing them up is the trap in this file:
 *   - tasks, issues, quotes and leads hang off users.id
 *   - customer ownership hangs off customers.sales_rep_id, via AccessScope::repId()
 * Both are taken separately and never substituted for one another.
 */
final class AttentionService
{
    /** A quote with no answer after this long is worth chasing. */
    private const QUOTE_SILENT_DAYS = 5;

    /** How far ahead "this week" reaches. */
    private const SOON_DAYS = 7;

    /** Most at-risk accounts to surface. The list is a prompt, not a backlog. */
    private const AT_RISK_SHOWN = 5;

    /**
     * Most reorders to surface, and why there is a cap at all.
     *
     * A rep with a big book has dozens of accounts nominally due, and the first run of
     * this screen was thirteen identical REORDER rows with nothing else visible. One
     * source flooding the list defeats the whole point of merging them: the reader goes
     * back to ignoring it, exactly as they ignored the five screens it replaced.
     *
     * The cap takes the most VALUABLE, not the most overdue — see reorders() — and the
     * page says how many were left out and where to see them.
     */
    private const REORDERS_SHOWN = 6;

    /** How many reorders the cap left out, for the line that says so. */
    private int $reordersHidden = 0;

    public function __construct(
        private readonly ReorderService $reorders = new ReorderService(),
        private readonly AccountRiskService $risk = new AccountRiskService(),
    ) {
    }

    /**
     * @return array{items:array, counts:array}
     */
    public function forUser(int $userId, ?int $salesRepId): array
    {
        $items = array_merge(
            $this->promises($userId),
            $this->tasks($userId),
            $this->quotes($userId),
            $this->leads($userId),
            $salesRepId !== null ? $this->reorders($salesRepId) : [],
            $salesRepId !== null ? $this->atRisk($salesRepId)   : [],
        );

        /*
         * Overdue first, then today, then soon — and within each, the oldest. A rep
         * reads from the top and stops when they run out of morning, so the top has to
         * be the thing that has been waiting longest.
         */
        usort($items, static fn ($a, $b) => [$a['band_order'], $a['days']] <=> [$b['band_order'], $b['days']]);

        $items = $this->mergeDuplicateAccounts($items);

        $counts = ['overdue' => 0, 'today' => 0, 'soon' => 0];

        foreach ($items as $item) {
            $counts[$item['band']]++;
        }

        return [
            'items'           => $items,
            'counts'          => $counts,
            'reorders_hidden' => $this->reordersHidden,
        ];
    }

    /**
     * Promises on issues this person owns.
     *
     * First because it is the only kind of item where somebody outside the company is
     * already expecting something on a date we named.
     */
    private function promises(int $userId): array
    {
        $rows = (new CustomerIssueRepository())->queue(['status' => 'open', 'assigned_to' => $userId], 100);
        $out  = [];

        foreach ($rows as $row) {
            if (empty($row['promised_by_date'])) {
                continue;
            }

            $days = $this->daysFromToday((string)$row['promised_by_date']);

            if ($days > self::SOON_DAYS) {
                continue;
            }

            $out[] = $this->item(
                'promise',
                'Promise',
                (string)$row['company_name'],
                (string)$row['summary'],
                $days < 0
                    ? 'We promised this ' . abs($days) . ' days ago and it is still open'
                    : ($days === 0 ? 'We promised this today' : 'We promised this in ' . $days . ' days'),
                '/issues/' . (int)$row['id'],
                $days
            );
        }

        return $out;
    }

    /** Tasks assigned to this person that are due, or were. */
    private function tasks(int $userId): array
    {
        $out = [];

        foreach ((new TaskRepository())->getForUser($userId) as $row) {
            if (empty($row['due_date'])) {
                continue;
            }

            $days = $this->daysFromToday((string)$row['due_date']);

            if ($days > self::SOON_DAYS) {
                continue;
            }

            $who = (string)($row['customer_name'] ?? $row['lead_name'] ?? '');

            $out[] = $this->item(
                'task',
                'Task',
                $who !== '' ? $who : 'No customer',
                (string)$row['title'],
                $days < 0 ? 'Due ' . abs($days) . ' days ago' : ($days === 0 ? 'Due today' : 'Due in ' . $days . ' days'),
                $row['customer_id'] ? '/customers/' . (int)$row['customer_id'] . '#tasks' : '/tasks',
                $days
            );
        }

        return $out;
    }

    /**
     * Quotes sent and not answered.
     *
     * Only `sent`: a draft is not waiting on the customer, and an accepted or declined
     * one has had its answer.
     */
    private function quotes(int $userId): array
    {
        $rows = Database::select(
            "SELECT q.id, q.quote_number, q.quote_date, q.total_amount, q.emailed_at,
                    COALESCE(c.company_name, l.company_name) AS company_name
               FROM quotes q
          LEFT JOIN customers c ON c.id = q.customer_id
          LEFT JOIN leads l     ON l.id = q.lead_id
              WHERE q.rep_id = ?
                AND q.status = 'sent'
                AND q.sales_order_id IS NULL
           ORDER BY q.quote_date",
            [$userId]
        );

        $out = [];

        foreach ($rows as $row) {
            // Measured from when it actually went out, where we know; the quote date is
            // the fallback, and it is never later than the send.
            $sent = (string)($row['emailed_at'] ?: $row['quote_date']);
            $age  = -$this->daysFromToday($sent);

            if ($age < self::QUOTE_SILENT_DAYS) {
                continue;
            }

            $out[] = $this->item(
                'quote',
                'Quote',
                (string)($row['company_name'] ?? 'Unknown'),
                'Quote ' . $row['quote_number'] . ' — ' . money((float)$row['total_amount']),
                'Sent ' . $age . ' days ago, no answer',
                '/quotes/' . (int)$row['id'],
                -$age
            );
        }

        return $out;
    }

    /** Leads assigned to this person that nobody has answered. */
    private function leads(int $userId): array
    {
        $rows = Database::select(
            "SELECT id, company_name, first_name, last_name, created_at, source_detail
               FROM leads
              WHERE rep_id = ? AND status = 'new'
           ORDER BY created_at",
            [$userId]
        );

        $out = [];

        foreach ($rows as $row) {
            $age = -$this->daysFromToday((string)$row['created_at']);

            $out[] = $this->item(
                'lead',
                'New lead',
                (string)$row['company_name'],
                trim((string)$row['first_name'] . ' ' . (string)$row['last_name'])
                    . ' — ' . (string)($row['source_detail'] ?? 'Website'),
                $age <= 0 ? 'Came in today' : 'Came in ' . $age . ' days ago, not yet contacted',
                '/leads/' . (int)$row['id'],
                -$age
            );
        }

        return $out;
    }

    /** Accounts due to reorder. Snoozeable, because that screen supports it. */
    private function reorders(int $salesRepId): array
    {
        $queue = $this->reorders->queue($salesRepId);
        $out   = [];

        $candidates = [];

        foreach (array_merge($queue['due'], $queue['soon']) as $row) {
            if ((int)$row['days_away'] > self::SOON_DAYS) {
                continue;
            }

            $candidates[] = $row;
        }

        /*
         * Ranked by what the account is worth, not by how late it is. An account that
         * spends $4,000 a time and is a fortnight late is a better call than one that
         * spends $200 and is three months late — and sorting by lateness puts them the
         * other way round, which is how a rep learns to distrust the list.
         *
         * A date the CUSTOMER gave us always comes first, whatever the value: they told
         * us when to ring, and not ringing is a different kind of failure.
         */
        usort($candidates, static function ($a, $b) {
            $confirmed = (int)($b['source'] === 'customer') <=> (int)($a['source'] === 'customer');

            return $confirmed !== 0
                ? $confirmed
                : (float)($b['avg_order_value'] ?? 0) <=> (float)($a['avg_order_value'] ?? 0);
        });

        $this->reordersHidden = max(0, count($candidates) - self::REORDERS_SHOWN);

        foreach (array_slice($candidates, 0, self::REORDERS_SHOWN) as $row) {
            $days  = (int)$row['days_away'];
            $worth = (float)($row['avg_order_value'] ?? 0);

            $out[] = $this->item(
                'reorder',
                'Reorder',
                (string)$row['company_name'],
                ($row['source'] === 'customer'
                    ? 'They said they would order about now'
                    : 'Usually orders every ' . (int)($row['interval_days'] ?? 0) . ' days')
                    . ($worth > 0 ? ' — about ' . money($worth) . ' a time' : ''),
                $days < 0 ? 'Expected ' . abs($days) . ' days ago' : ($days === 0 ? 'Expected today' : 'Expected in ' . $days . ' days'),
                '/customers/' . (int)$row['customer_id'],
                $days,
                (int)$row['customer_id'],
                (int)$row['customer_id']
            );
        }

        return $out;
    }

    /**
     * The biggest accounts slipping away.
     *
     * These have no date on them, so they sit in "this week" rather than claiming to be
     * due today — they are a prompt, not a deadline, and dressing them as overdue would
     * push real deadlines down the page.
     */
    private function atRisk(int $salesRepId): array
    {
        $risk = $this->risk->atRisk($salesRepId);
        $out  = [];

        foreach (array_slice($risk['items'], 0, self::AT_RISK_SHOWN) as $row) {
            $reasons = array_map(
                static fn ($r) => AccountRiskService::reasonLabel($r)[0],
                $row['reasons']
            );

            $out[] = $this->item(
                'at_risk',
                'At risk',
                (string)$row['company_name'],
                implode(' · ', $reasons) . ' — ' . money((float)$row['revenue_at_risk']) . ' of last year not repeating',
                'Last ordered ' . (int)$row['silent_days'] . ' days ago',
                '/customers/' . (int)$row['customer_id'],
                self::SOON_DAYS,
                null,
                (int)$row['customer_id']
            );
        }

        return $out;
    }


    /**
     * One account, one row.
     *
     * A customer due to reorder AND going quiet appeared twice — once under Overdue as
     * a reorder, once under This week as at-risk. Two rows, one phone call. Worse, the
     * second row pushed somebody else's genuine item off the top of the list.
     *
     * The earlier row wins, because the list is already sorted by urgency, and the
     * loser's reason is folded into it rather than thrown away: "also spending less" is
     * worth knowing before you dial, and it is the whole value of merging these sources
     * in the first place.
     */
    private function mergeDuplicateAccounts(array $items): array
    {
        $seen = [];
        $out  = [];

        foreach ($items as $item) {
            $customerId = $item['customer_id'] ?? null;

            // Only the two sources that are both "this account needs a call" are
            // merged. A task and a reorder on one customer are different work and both
            // belong on the list.
            $mergeable = in_array($item['kind'], ['reorder', 'at_risk'], true);

            if ($customerId === null || !$mergeable) {
                $out[] = $item;
                continue;
            }

            if (!isset($seen[$customerId])) {
                $seen[$customerId] = count($out);
                $out[] = $item;
                continue;
            }

            $at = $seen[$customerId];

            // Fold the dropped row's point into the one that stays.
            $extra = $item['kind'] === 'at_risk'
                ? strtolower(explode(' — ', (string)$item['what'])[0])
                : 'also due to reorder';

            $out[$at]['what'] .= ' · ' . $extra;
        }

        return array_values($out);
    }

    /** One row, in the shape the page renders. */
    private function item(
        string $kind,
        string $label,
        string $who,
        string $what,
        string $why,
        string $href,
        int $days,
        ?int $snoozeCustomerId = null,
        ?int $customerId = null
    ): array {
        [$band, $order] = match (true) {
            $days <  0 => ['overdue', 0],
            $days === 0 => ['today',  1],
            default     => ['soon',   2],
        };

        return [
            'kind'       => $kind,
            'label'      => $label,
            'who'        => $who,
            'what'       => $what,
            'why'        => $why,
            'href'       => $href,
            'days'       => $days,
            'band'       => $band,
            'band_order' => $order,
            // Only where the underlying feature actually supports it. A snooze button
            // that quietly does nothing is worse than no button.
            'snooze_customer_id' => $snoozeCustomerId,
            'customer_id'        => $customerId,
        ];
    }

    /** Negative for the past, 0 today, positive for the future. */
    private function daysFromToday(string $date): int
    {
        $then = new \DateTimeImmutable(substr($date, 0, 10));

        return (int)(new \DateTimeImmutable('today'))->diff($then)->format('%r%a');
    }

    public static function kindColour(string $kind): string
    {
        return match ($kind) {
            'promise' => '#b91c1c',
            'task'    => '#0891b2',
            'quote'   => '#d97706',
            'lead'    => '#7c3aed',
            'reorder' => '#0A3D91',
            'at_risk' => '#be123c',
            default   => '#6b7280',
        };
    }
}
