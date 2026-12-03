<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * How an order is being paid for, and whether that lets it go to the warehouse.
 *
 * Chip, 2 Dec 2026: "Sales Orders that are credit card can not go to shipping until paid."
 * Chip, 3 Dec 2026: "We want to delete terms and add under payment types ACH, Check,
 * Net 30, Net 60, Net 90, 50% Down 50% Due on Completion, Samples, Prepaid, Cash."
 *
 * So there is one question on the order, not two. This used to be an enum of payment
 * methods sitting under a separate Terms dropdown, which is a distinction that reads well
 * on paper and falls apart at the keyboard: the person taking the order has one answer,
 * and asking twice gets it recorded two different ways rather than twice as precisely.
 *
 * The single list is the payment_terms table, because that is the one an admin can edit
 * without a deployment. Admin > Payment Type is the same screen under its true name.
 *
 * The ship gate hangs off that table's is_credit_card flag, which predates all of this.
 * Nothing here guesses: an order with no payment type recorded is NOT treated as a card.
 * Most of the imported orders have no answer, and blocking them all would stop the
 * business rather than protect it.
 */
final class PaymentType
{
    /** Rounding slack, so a cent of float does not hold a shipment. */
    private const EPSILON = 0.005;

    /** One payment type row, active or not. Null when the id is not a real one. */
    public static function find(?int $id): ?array
    {
        if ($id === null || $id <= 0) {
            return null;
        }

        $row = Database::selectOne('SELECT * FROM payment_terms WHERE id = ?', [$id]);

        return $row === false ? null : $row;
    }

    /**
     * The id to store, or a refusal when nobody chose one.
     *
     * Chip, 2 Dec 2026: the field is required. The forms mark it required, which stops
     * every ordinary save; this is the backstop for the ways round that — a stale tab
     * open since before the change, a browser that ignores the attribute, anything
     * posting directly.
     *
     * An inactive type is accepted, deliberately. Editing an order placed on a type that
     * has since been retired must not fail on a question nobody is being asked; the
     * dropdown only offers the active ones, so this can only come up on an old order.
     *
     * Existing orders are not touched. Nothing goes looking for the ones with no payment
     * type: they are asked the next time somebody saves one, which is the only moment
     * there is a person present who knows the answer.
     *
     * @throws \RuntimeException when nothing usable was chosen.
     */
    public static function require_(mixed $value): int
    {
        $id = (int)$value;

        if ($id > 0 && self::find($id) !== null) {
            return $id;
        }

        throw new \RuntimeException(
            'Choose a payment type before saving — it is how this order gets paid for, '
            . 'and shipping needs it to know whether the goods can leave.'
        );
    }

    /** What to show. Says so plainly when nobody has recorded one. */
    public static function label(?int $id): string
    {
        $row = self::find($id);

        return $row === null ? 'Not recorded' : (string)$row['name'];
    }

    /** Whether this type is one that has to be paid before the goods move. */
    public static function isCard(?int $id): bool
    {
        $row = self::find($id);

        return $row !== null && (int)$row['is_credit_card'] === 1;
    }

    /**
     * What has actually been received against this order.
     *
     * Read from the payments table, never from sales_orders.payment_amount. Both are
     * written by collectPayment() and adding them would double every payment; the
     * payments table is also the only one that can hold more than one.
     */
    public static function paidOn(int $salesOrderId): float
    {
        $row = Database::selectOne(
            'SELECT COALESCE(SUM(amount), 0) AS paid FROM payments WHERE sales_order_id = ?',
            [$salesOrderId]
        );

        return $row === false ? 0.0 : (float)$row['paid'];
    }

    /**
     * Why this order may not go to the warehouse yet, or null when it may.
     *
     * Returns the sentence rather than a bool: every caller has to tell somebody why, and
     * a bool makes each of them write its own wording.
     */
    public static function releaseBlock(int $salesOrderId): ?string
    {
        $order = Database::selectOne(
            'SELECT so.total_amount, pt.name, pt.is_credit_card
               FROM sales_orders so
          LEFT JOIN payment_terms pt ON pt.id = so.payment_term_id
              WHERE so.id = ?',
            [$salesOrderId]
        );

        if ($order === false || (int)($order['is_credit_card'] ?? 0) !== 1) {
            return null;
        }

        $total = (float)$order['total_amount'];
        $paid  = self::paidOn($salesOrderId);

        if ($paid + self::EPSILON >= $total) {
            return null;
        }

        /*
         * Says the figures, not just "unpaid". Somebody looking at this has to decide
         * whether to chase the card or change the payment type, and both answers depend
         * on how much is outstanding — a part payment reads very differently from none.
         */
        return $paid > 0
            ? sprintf(
                'This is a credit card order and only %s of %s has been taken. '
                . 'Collect the balance before releasing it to the warehouse.',
                money($paid),
                money($total)
            )
            : sprintf(
                'This is a credit card order and the %s has not been taken yet. '
                . 'Collect payment before releasing it to the warehouse.',
                money($total)
            );
    }

    /**
     * The same question for a whole list, keyed by order id.
     *
     * One query rather than two per row, for the approval queue. Only orders that are
     * actually blocked come back, so a missing key means "fine".
     *
     * @param  list<int> $orderIds
     * @return array<int,true>
     */
    public static function blockedForRelease(array $orderIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $orderIds))));

        if ($ids === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $rows = Database::select(
            "SELECT so.id
               FROM sales_orders so
               JOIN payment_terms pt ON pt.id = so.payment_term_id AND pt.is_credit_card = 1
          LEFT JOIN (
                     SELECT sales_order_id, SUM(amount) AS paid
                       FROM payments
                      WHERE sales_order_id IS NOT NULL
                   GROUP BY sales_order_id
                    ) p ON p.sales_order_id = so.id
              WHERE so.id IN ({$placeholders})
                AND COALESCE(p.paid, 0) + " . self::EPSILON . " < so.total_amount",
            $ids
        );

        return array_fill_keys(array_map('intval', array_column($rows, 'id')), true);
    }
}
