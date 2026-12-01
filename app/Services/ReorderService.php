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
     * How far ahead of a season a seasonal account is worth raising.
     *
     * A school that buys in March is no use to anybody on 1 March — the order has been
     * placed by then, somewhere. Six weeks is enough to have the conversation, quote
     * it, and still be in the field before the season starts.
     */
    public const SEASON_LEAD_DAYS = 45;

    /** How far ahead the season overview looks. */
    public const SEASON_HORIZON_MONTHS = 6;

    /** A seasonal pattern has to repeat, so it needs at least this many years of it. */
    private const SEASON_MIN_YEARS = 2;

    /** And this many orders, or two coincidences look like a season. */
    private const SEASON_MIN_ORDERS = 4;

    /**
     * A season is a FEW months, not most of them.
     *
     * Up to three: spring sports, fall sports and a maintenance buy is a real shape.
     * Four or more and "seasonal" stops meaning anything — a customer buying in six
     * months of the year is just a customer.
     */
    private const SEASON_MAX_MONTHS = 3;

    /** The season months must account for this much of what they buy. */
    private const SEASON_COVERAGE = 0.80;

    /**
     * A month counts as one of their buying months at this share or more.
     *
     * Below it, it is a stray order rather than part of the pattern — the one time in
     * five years somebody rang up in June.
     */
    private const SEASON_MONTH_SHARE = 0.10;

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

        // One query for the whole book, read per customer below.
        $histogram = $this->repo->monthHistogram($repId, $search);
        $seasonal  = [];

        foreach ($this->repo->historyForAll($repId, $search) as $row) {
            $item = $this->assess($row, false, $histogram[(int)$row['customer_id']] ?? []);

            if ($item === null) {
                continue;
            }

            $when = new \DateTimeImmutable($item['expected_date']);
            $days = (int)$today->diff($when)->format('%r%a');

            $item['days_away'] = $days;

            // Every seasonal account, however far off, so the season overview can group
            // them by the month they buy in.
            if ($item['source'] === 'season' && $days >= 0) {
                $seasonal[] = $item;
            }

            // One whole cycle past the expected date and it is a lapsed account, not a
            // reorder. A date somebody set or the customer gave us is exempt: if they
            // said March and March has gone, that is still the answer to chase.
            $grace = max(self::MIN_GRACE_DAYS, (int)($item['interval_days'] ?? 0));

            if ($days <= 0) {
                if (in_array($item['source'], ['auto', 'season'], true) && abs($days) > $grace) {
                    $lapsed++;
                    continue;
                }
                $due[] = $item;
            } elseif ($days <= self::HORIZON_DAYS) {
                $soon[] = $item;
            } elseif ($item['source'] === 'season' && $days <= self::SEASON_LEAD_DAYS) {
                // A season is worth raising before it arrives: on the day itself the
                // order has already been placed, somewhere.
                $soon[] = $item;
            }
        }

        // Most overdue first in both lists: the account that should have bought two
        // months ago is the one worth a call before the one due on Friday.
        usort($due,  static fn ($a, $b) => $a['days_away'] <=> $b['days_away']);
        usort($soon, static fn ($a, $b) => $a['days_away'] <=> $b['days_away']);

        usort($seasonal, static fn ($a, $b) => $a['days_away'] <=> $b['days_away']);

        return [
            'due'      => $due,
            'soon'     => $soon,
            'seasonal' => $this->groupByMonth($seasonal),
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


    /**
     * Is this customer seasonal, and if so, when do they buy?
     *
     * @param array<int,array{orders:int,typical_day:int,years:int}> $months month => stats
     * @return array{months:int[], typical_day:int[], coverage:float}|null
     */
    private function detectSeason(array $months): ?array
    {
        $total = array_sum(array_column($months, 'orders'));
        $years = max(array_column($months, 'years') ?: [0]);

        if ($total < self::SEASON_MIN_ORDERS || $years < self::SEASON_MIN_YEARS) {
            return null;
        }

        /*
         * Which months they genuinely buy in — every month holding a tenth or more of
         * their orders. NOT "the busiest three": taking the top three of a quarterly
         * buyer's four months reaches 75% by arithmetic alone, and the first version
         * of this filed the quarterly test account as seasonal on exactly that basis.
         * A season is months they buy in while the rest of the year is empty, so the
         * test is how many months they use, not how much the busiest ones add up to.
         */
        $chosen  = [];
        $days    = [];
        $covered = 0;

        foreach ($months as $month => $stats) {
            if ($stats['orders'] / $total < self::SEASON_MONTH_SHARE) {
                continue;
            }

            $chosen[]          = (int)$month;
            $days[(int)$month] = (int)$stats['typical_day'];
            $covered          += $stats['orders'];
        }

        /*
         * Two or three months is a season. One is an annual order, which the mean gap
         * already handles correctly at 365 days. Four or more and "seasonal" stops
         * meaning anything — a quarterly buyer is not seasonal, they are regular.
         */
        if (count($chosen) < 2 || count($chosen) > self::SEASON_MAX_MONTHS) {
            return null;
        }

        if ($covered / $total < self::SEASON_COVERAGE) {
            return null;
        }

        /*
         * Every one of those months has to have happened in at least two different
         * years. This is the test that separates a season from a coincidence, and
         * leaving it out let four orders across January, November and December be
         * reported as a seasonal pattern — which is not a pattern, it is four orders.
         *
         * A season is a thing that came round again. If March only ever happened once,
         * there is no evidence it will happen next March.
         */
        foreach ($chosen as $month) {
            if (($months[$month]['years'] ?? 0) < self::SEASON_MIN_YEARS) {
                return null;
            }
        }

        sort($chosen);

        return [
            'months'      => $chosen,
            'typical_day' => $days,
            'coverage'    => $covered / $total,
        ];
    }

    /** The next date this customer's season comes round, from today. */
    private function nextSeasonDate(array $season): string
    {
        $today = new \DateTimeImmutable('today');
        $best  = null;

        // This year and next, so a December customer looked at in December finds
        // January rather than reporting a date eleven months in the past.
        foreach ([(int)$today->format('Y'), (int)$today->format('Y') + 1] as $year) {
            foreach ($season['months'] as $month) {
                $day  = $season['typical_day'][$month] ?? 12;
                $date = (new \DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day)));

                if ($date >= $today && ($best === null || $date < $best)) {
                    $best = $date;
                }
            }
        }

        return ($best ?? $today)->format('Y-m-d');
    }

    /** "March and August", for saying it on screen. */
    public static function describeMonths(array $monthNumbers): string
    {
        $names = array_map(
            static fn (int $m) => date('F', mktime(0, 0, 0, $m, 1)),
            $monthNumbers
        );

        if (count($names) === 1) {
            return $names[0];
        }

        $last = array_pop($names);

        return implode(', ', $names) . ' and ' . $last;
    }

    /** One customer's reorder position, for the panel on their page. */
    public function forCustomer(int $customerId): ?array
    {
        $row = $this->repo->historyFor($customerId);

        if ($row === null) {
            return null;
        }

        $histogram = $this->repo->monthHistogram(null, '');

        return $this->assess($row, true, $histogram[$customerId] ?? []);
    }

    /**
     * Seasonal accounts grouped by the month their season lands in.
     *
     * The point of the grouping: "you have 14 accounts that buy in March" is a plan for
     * February. A flat list sorted by date is not.
     *
     * @return array<string,array{label:string,month:int,items:array}>
     */
    private function groupByMonth(array $items): array
    {
        $out   = [];
        $limit = (new \DateTimeImmutable('today'))
            ->modify('+' . self::SEASON_HORIZON_MONTHS . ' months');

        foreach ($items as $item) {
            $when = new \DateTimeImmutable($item['expected_date']);

            if ($when > $limit) {
                continue;
            }

            $key = $when->format('Y-m');

            $out[$key] ??= [
                'label' => $when->format('F Y'),
                'month' => (int)$when->format('n'),
                'items' => [],
            ];

            $out[$key]['items'][] = $item;
        }

        ksort($out);

        return $out;
    }

    /**
     * Work out whether and when this customer is expected to order again.
     *
     * Returns null when there is nothing worth saying — which is most accounts, and is
     * the point. A reminder list that includes everybody is a list nobody reads.
     */
    private function assess(array $row, bool $includeQuiet = false, array $months = []): ?array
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

        /*
         * Seasonality is checked BEFORE the mean gap, because for a customer who buys
         * twice a year the mean is not a worse answer — it is a wrong one. The school
         * in the test fixture buys in March and August; the gaps are 153 and 212 days
         * and their average predicts February, when it never buys at all.
         */
        $season = $this->detectSeason($months);

        $source   = 'auto';
        $expected = null;

        if (!empty($row['expected_date'])) {
            // Somebody set a date, or the customer confirmed one.
            $expected = (string)$row['expected_date'];
            $source   = in_array($row['source'] ?? '', ['rep', 'customer'], true)
                ? (string)$row['source']
                : 'rep';
        } elseif ($season !== null) {
            $expected = $this->nextSeasonDate($season);
            $source   = 'season';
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
            'season_months'   => $season['months'] ?? null,
            'confidence'      => match (true) {
                $source === 'customer' => 'They told us',
                $source === 'rep'      => 'Set by us',
                $source === 'season'   => 'Buys in ' . self::describeMonths($season['months']),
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
            'season'   => 'Seasonal',
            'auto'     => 'From order history',
            default    => '—',
        };
    }
}
