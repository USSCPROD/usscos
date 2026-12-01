<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AccountRiskRepository;

/**
 * Accounts we are losing, and in which of the three ways.
 *
 * "Declining" gets used for three different things that want three different
 * conversations, so they are kept apart here:
 *
 *   GONE QUIET   — they have not ordered in far longer than they used to go between
 *                  orders. Nothing is wrong with the orders they did place; there just
 *                  are not any. Ring them.
 *   SLOWING      — still buying, but the gaps are stretching. The early version of
 *                  going quiet, and the one worth catching.
 *   SPENDING LESS— buying as often as ever, for less money. Usually means a competitor
 *                  has part of the business, which is a different conversation again.
 *
 * An account can be more than one of these, and the worst case is all three.
 */
final class AccountRiskService
{
    /** Gone quiet: silent for this many times their own normal gap. */
    private const QUIET_MULTIPLE = 2.0;

    /** Slowing: silent for this many times their normal gap, but not yet quiet. */
    private const SLOWING_MULTIPLE = 1.4;

    /** With no established cadence, this many days of silence is the fallback. */
    private const QUIET_FALLBACK_DAYS = 365;

    /**
     * No account is "gone quiet" sooner than this, whatever its cadence says.
     *
     * BSN Sports has 7,000-odd invoices, so its computed gap rounds to zero days —
     * and twice zero is zero, which made every account of that shape permanently
     * quiet the moment it stopped ordering for an afternoon. A floor is the honest
     * answer: a continuous account that has been silent a fortnight is not news.
     */
    private const QUIET_MIN_DAYS = 30;

    /** Spending less: this year below this share of last year. */
    private const SHRINK_RATIO = 0.6;

    /**
     * Below this, a fall in revenue is not worth anybody's afternoon.
     *
     * Without a floor the list fills with accounts that spent $180 last year and $60
     * this year — a 67% collapse, and completely uninteresting.
     */
    private const SHRINK_FLOOR = 750.0;

    /** Fewest orders before a cadence means anything. Same reasoning as reorders. */
    private const MIN_ORDERS = 3;

    public function __construct(
        private readonly AccountRiskRepository $repo = new AccountRiskRepository(),
    ) {
    }

    /**
     * @return array{anchor:string, items:array, counts:array}
     */
    public function atRisk(?int $repId = null, string $search = '', string $only = 'all'): array
    {
        $anchor     = $this->repo->anchorDate();
        $anchorDate = new \DateTimeImmutable($anchor);

        $items  = [];
        $counts = ['quiet' => 0, 'slowing' => 0, 'shrinking' => 0, 'revenue' => 0.0];

        foreach ($this->repo->trends($anchor, $repId, $search) as $row) {
            $assessed = $this->assess($row, $anchorDate);

            if ($assessed === null) {
                continue;
            }

            foreach ($assessed['reasons'] as $reason) {
                $counts[$reason] = ($counts[$reason] ?? 0) + 1;
            }

            $counts['revenue'] += $assessed['revenue_at_risk'];

            if ($only !== 'all' && !in_array($only, $assessed['reasons'], true)) {
                continue;
            }

            $items[] = $assessed;
        }

        /*
         * Ranked by what is at stake, not by how bad the percentage looks. A 40% fall
         * on a $90,000 account matters more than a 90% fall on a $900 one, and a list
         * sorted by percentage puts them the other way round.
         */
        usort($items, static fn ($a, $b) => $b['revenue_at_risk'] <=> $a['revenue_at_risk']);

        return [
            'anchor' => $anchor,
            'items'  => $items,
            'counts' => $counts,
        ];
    }

    private function assess(array $row, \DateTimeImmutable $anchor): ?array
    {
        $orderCount = (int)$row['order_count'];
        $lastOrder  = $row['last_order_date'] ?? null;

        if ($orderCount < self::MIN_ORDERS || $lastOrder === null) {
            // Too little history to say anything has changed.
            return null;
        }

        $recent = (float)$row['revenue_recent'];
        $prior  = (float)$row['revenue_prior'];

        // Their own normal gap, from the whole relationship.
        $span     = (new \DateTimeImmutable((string)$row['first_order_date']))
            ->diff(new \DateTimeImmutable((string)$lastOrder))->days;
        $interval = $span > 0 ? (int)round($span / max(1, $orderCount - 1)) : null;

        /*
         * Signed, not absolute. A handful of accounts have orders raised in USSCOS
         * itself AFTER the anchor date, and %a gives the distance without the
         * direction — so an account that had ordered more recently than the anchor was
         * reported as 135 days silent, and duly flagged as gone quiet. Having ordered
         * since the anchor means silent for zero days.
         */
        $silentDays = max(0, (int)(new \DateTimeImmutable((string)$lastOrder))->diff($anchor)->format('%r%a'));

        $reasons = [];

        // Gone quiet, measured against their own habit rather than a flat 90 days: a
        // contractor silent for six weeks is late, a school silent for six weeks is
        // normal, and one number cannot describe both.
        $quietAt = $interval !== null
            ? max($interval * self::QUIET_MULTIPLE, self::QUIET_MIN_DAYS)
            : self::QUIET_FALLBACK_DAYS;

        $slowingAt = $interval !== null
            ? max($interval * self::SLOWING_MULTIPLE, self::QUIET_MIN_DAYS * 0.7)
            : self::QUIET_FALLBACK_DAYS * 0.7;

        if ($silentDays >= $quietAt) {
            $reasons[] = 'quiet';
        } elseif ($silentDays >= $slowingAt) {
            $reasons[] = 'slowing';
        }

        // Spending less: only where there was something to lose.
        if ($prior >= self::SHRINK_FLOOR && $recent < $prior * self::SHRINK_RATIO) {
            $reasons[] = 'shrinking';
        }

        if ($reasons === []) {
            return null;
        }

        return [
            'customer_id'     => (int)$row['customer_id'],
            'company_name'    => (string)$row['company_name'],
            'rep_name'        => trim((string)($row['rep_first'] ?? '') . ' ' . (string)($row['rep_last'] ?? '')),
            'last_order_date' => $lastOrder,
            'silent_days'     => $silentDays,
            'interval_days'   => $interval,
            'order_count'     => $orderCount,
            'orders_recent'   => (int)$row['orders_recent'],
            'revenue_recent'  => $recent,
            'revenue_prior'   => $prior,
            'change_pct'      => $prior > 0 ? (($recent - $prior) / $prior) * 100 : null,
            'reasons'         => $reasons,
            /*
             * What is actually at stake: last year's revenue, less whatever they are
             * still spending. For an account that has gone silent entirely this is the
             * whole of their prior year.
             */
            'revenue_at_risk' => max(0.0, $prior - $recent),
        ];
    }

    /** How a reason reads on screen, and why it is worth a call. */
    public static function reasonLabel(string $reason): array
    {
        return match ($reason) {
            'quiet'     => ['Gone quiet',    'badge--danger',  'No order in far longer than they used to go'],
            'slowing'   => ['Slowing down',  'badge--warning', 'Still buying, but the gaps are stretching'],
            'shrinking' => ['Spending less', 'badge--info',    'Ordering as often, for less money'],
            default     => [$reason, 'badge--neutral', ''],
        };
    }
}
