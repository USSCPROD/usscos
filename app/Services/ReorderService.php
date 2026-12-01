<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\ReorderRepository;

/**
 * When to expect a customer to buy again.
 *
 * Everything here is a judgement about numbers, which is why it is in a service and not
 * in the repository.
 *
 * The honest framing, which the screen repeats: a derived date is a guess made from the
 * orders we happen to hold. USSCOS's history is a partial extract until cutover, so for
 * some accounts the guess is made from a fraction of what they actually bought. A date
 * somebody here set, or one the customer confirmed, always wins over the maths.
 */
final class ReorderService
{
    /**
     * The fewest orders worth guessing a rhythm from.
     *
     * Two orders give one gap, and one gap is not a rhythm — a customer who bought in
     * January and again in March is not thereby a two-monthly customer. Three orders
     * give two gaps, which is the least that can disagree with itself and so the least
     * that means anything.
     */
    private const MIN_ORDERS = 3;

    /** Past this, a gap says the relationship lapsed rather than that it is slow. */
    private const MAX_INTERVAL_DAYS = 550;

    /**
     * Below this, there is no reorder to remind anybody about.
     *
     * The first run surfaced BSN SPORTS with 7,077 orders and a computed gap of zero
     * days, and TRUMARK ordering "every 3 days". Those are not customers with a
     * rhythm — they are continuous accounts, and the arithmetic on them produces an
     * expected date of "the day they last ordered", which is noise dressed as a
     * prompt. Somebody buying weekly does not need reminding; they need looking at
     * when they STOP, which is the at-risk list's job.
     */
    private const MIN_INTERVAL_DAYS = 14;

    /** How far ahead the queue looks when showing what is coming. */
    public const HORIZON_DAYS = 30;

    /**
     * How far PAST the expected date something is still a reorder prompt.
     *
     * A customer who is a fortnight late is due a call. A customer who is two years
     * past their expected date did not forget to reorder — they stopped buying, and
     * that is a different problem with a different answer. Without this the queue fills
     * with every account that ever lapsed and says "due now" against all of them, which
     * is how a reminder list becomes a list nobody opens.
     *
     * The grace is one whole buying cycle, floored at 30 days so a weekly buyer is not
     * written off after a week. Anything older is counted as lapsed and reported as
     * such, not listed as due.
     */
    private const MIN_GRACE_DAYS = 30;

    public function __construct(
        private readonly ReorderRepository $repo = new ReorderRepository(),
    ) {
    }

    /**
     * The reorder queue.
     *
     * @return array{due: array, soon: array, counts: array}
     */
    public function queue(?int $repId = null, string $search = ''): array
    {
        $due    = [];
        $soon   = [];
        $lapsed = 0;
        $today  = new \DateTimeImmutable('today');

        foreach ($this->repo->historyForAll($repId, $search) as $row) {
            $item = $this->assess($row);

            if ($item === null) {
                continue;
            }

            $when = new \DateTimeImmutable($item['expected_date']);
            $days = (int)$today->diff($when)->format('%r%a');

            $item['days_away'] = $days;

            // One whole cycle past the expected date and it is a lapsed account, not a
            // reorder. A date somebody set or the customer gave us is exempt: if they
            // said March and March has gone, that is still the answer to chase.
            $grace = max(self::MIN_GRACE_DAYS, (int)($item['interval_days'] ?? 0));

            if ($days <= 0) {
                if ($item['source'] === 'auto' && abs($days) > $grace) {
                    $lapsed++;
                    continue;
                }
                $due[] = $item;
            } elseif ($days <= self::HORIZON_DAYS) {
                $soon[] = $item;
            }
        }

        // Most overdue first in both lists: the account that should have bought two
        // months ago is the one worth a call before the one due on Friday.
        usort($due,  static fn ($a, $b) => $a['days_away'] <=> $b['days_away']);
        usort($soon, static fn ($a, $b) => $a['days_away'] <=> $b['days_away']);

        return [
            'due'    => $due,
            'soon'   => $soon,
            'counts' => [
                'due'       => count($due),
                'soon'      => count($soon),
                // Reported rather than hidden: a thousand accounts that stopped buying
                // is a finding, and burying it would make this page look emptier than
                // the book really is.
                'lapsed'    => $lapsed,
                'confirmed' => count(array_filter($due, static fn ($i) => $i['source'] === 'customer')),
            ],
        ];
    }

    /** One customer's reorder position, for the panel on their page. */
    public function forCustomer(int $customerId): ?array
    {
        $row = $this->repo->historyFor($customerId);

        return $row === null ? null : $this->assess($row, true);
    }

    /**
     * Work out whether and when this customer is expected to order again.
     *
     * Returns null when there is nothing worth saying — which is most accounts, and is
     * the point. A reminder list that includes everybody is a list nobody reads.
     */
    private function assess(array $row, bool $includeQuiet = false): ?array
    {
        $today = new \DateTimeImmutable('today');

        $muted   = !empty($row['is_muted']);
        $snoozed = !empty($row['snoozed_until'])
                   && new \DateTimeImmutable((string)$row['snoozed_until']) > $today;

        if (!$includeQuiet && ($muted || $snoozed)) {
            return null;
        }

        $orderCount = (int)($row['order_count'] ?? 0);
        $lastOrder  = $row['last_order_date'] ?? null;
        $firstOrder = $row['first_order_date'] ?? null;

        // The mean gap between orders. Only computed with enough orders to mean
        // something, and only used when nobody has said otherwise.
        $interval = null;
        if ($orderCount >= self::MIN_ORDERS && $firstOrder && $lastOrder) {
            $span = (new \DateTimeImmutable((string)$firstOrder))
                ->diff(new \DateTimeImmutable((string)$lastOrder))->days;

            if ($span > 0) {
                $candidate = (int)round($span / ($orderCount - 1));

                // Zero is what a high-volume account computes to, and it would make
                // the expected date equal to the last order date.
                $interval = $candidate >= self::MIN_INTERVAL_DAYS ? $candidate : null;
            }
        }

        // A cadence somebody here set beats the arithmetic.
        if (!empty($row['interval_days'])) {
            $interval = (int)$row['interval_days'];
        }

        $source   = 'auto';
        $expected = null;

        if (!empty($row['expected_date'])) {
            // Somebody set a date, or the customer confirmed one.
            $expected = (string)$row['expected_date'];
            $source   = in_array($row['source'] ?? '', ['rep', 'customer'], true)
                ? (string)$row['source']
                : 'rep';
        } elseif ($interval !== null
                  && $lastOrder !== null
                  && $interval >= self::MIN_INTERVAL_DAYS
                  && $interval <= self::MAX_INTERVAL_DAYS) {
            $expected = (new \DateTimeImmutable((string)$lastOrder))
                ->modify('+' . $interval . ' days')
                ->format('Y-m-d');
        }

        if ($expected === null) {
            return $includeQuiet ? [
                'customer_id'   => (int)$row['customer_id'],
                'company_name'  => (string)($row['company_name'] ?? ''),
                'expected_date' => null,
                'source'        => null,
                'order_count'   => $orderCount,
                'interval_days' => $interval,
                'last_order_date' => $lastOrder,
                'why_not'       => match (true) {
                    $orderCount < self::MIN_ORDERS => 'Only ' . $orderCount . ' order'
                        . ($orderCount === 1 ? '' : 's') . ' on record — not a rhythm yet',
                    $interval !== null && $interval < self::MIN_INTERVAL_DAYS =>
                        'Orders continuously — nothing to remind anybody about',
                    default => 'No pattern in the orders we hold',
                },
                'is_muted'      => $muted,
                'snoozed_until' => $row['snoozed_until'] ?? null,
                'notes'         => $row['notes'] ?? null,
            ] : null;
        }

        return [
            'customer_id'     => (int)$row['customer_id'],
            'company_name'    => (string)($row['company_name'] ?? ''),
            'rep_name'        => trim((string)($row['rep_first'] ?? '') . ' ' . (string)($row['rep_last'] ?? '')),
            'expected_date'   => $expected,
            'source'          => $source,
            'order_count'     => $orderCount,
            'interval_days'   => $interval,
            'last_order_date' => $lastOrder,
            'avg_order_value' => (float)($row['avg_order_value'] ?? 0),
            'confirmed_with'  => $row['confirmed_with'] ?? null,
            'confirmed_at'    => $row['confirmed_at'] ?? null,
            'is_muted'        => $muted,
            'snoozed_until'   => $row['snoozed_until'] ?? null,
            'notes'           => $row['notes'] ?? null,
            /*
             * Said on screen, not buried: a date derived from three orders is a
             * different claim from one the customer gave us, and showing them
             * identically would make the weaker one look like the stronger.
             */
            'confidence'      => match (true) {
                $source === 'customer' => 'They told us',
                $source === 'rep'      => 'Set by us',
                $orderCount >= 6       => 'From ' . $orderCount . ' orders',
                default                => 'From only ' . $orderCount . ' orders',
            },
        ];
    }

    /** How the source reads on screen. */
    public static function sourceLabel(?string $source): string
    {
        return match ($source) {
            'customer' => 'Customer confirmed',
            'rep'      => 'Set by us',
            'auto'     => 'From order history',
            default    => '—',
        };
    }
}
