<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * How an order is being paid for, and whether that lets it go to the warehouse.
 *
 * Chip, 2 Dec 2026: "Sales Orders that are credit card can not go to shipping until paid."
 *
 * The rule is narrow on purpose. A trade customer on account ships and is billed — that
 * is the whole point of having an account. A card is different: the money is supposed to
 * be there before the goods leave, and an unpaid card order that reaches the floor is one
 * that ships and then has to be chased.
 *
 * Nothing here guesses. An order with no payment type recorded is NOT treated as a card,
 * because 80 of the orders in the system have no answer and blocking them all would stop
 * the business rather than protect it.
 */
final class PaymentType
{
    /** What a person reads, in the order they would scan a list. */
    public const LABELS = [
        'terms'       => 'On account (terms)',
        'credit_card' => 'Credit card',
        'check'       => 'Check',
        'ach'         => 'ACH / bank transfer',
        'wire'        => 'Wire',
        'cash'        => 'Cash',
        'other'       => 'Other',
    ];

    /** The one type that has to be paid before the goods move. */
    public const CARD = 'credit_card';

    /** Rounding slack, so a cent of float does not hold a shipment. */
    private const EPSILON = 0.005;

    /** A valid stored value, or null. Anything unrecognised becomes null, not a default. */
    public static function clean(?string $value): ?string
    {
        $value = trim((string)$value);

        return isset(self::LABELS[$value]) ? $value : null;
    }

    /**
     * The value to store, or a refusal when nobody chose one.
     *
     * Chip, 2 Dec 2026: the field is required. The forms mark it required, which stops
     * every ordinary save, and this is the backstop for the ways round that — a stale
     * tab open since before the change, a browser that ignores the attribute, anything
     * posting directly.
     *
     * Existing orders are not touched. 80 of them have no payment type and nothing here
     * goes looking for them; they are asked the question the next time somebody saves
     * one, which is the only moment there is a person present who knows the answer.
     *
     * @throws \RuntimeException when nothing usable was chosen.
     */
    public static function require_(?string $value): string
    {
        $clean = self::clean($value);

        if ($clean === null) {
            throw new \RuntimeException(
                'Choose a payment type before saving — it is how this order gets paid for, '
                . 'and shipping needs it to know whether the goods can leave.'
            );
        }

        return $clean;
    }

    /** What to show. Says so plainly when nobody has recorded one. */
    public static function label(?string $value): string
    {
        return self::LABELS[(string)$value] ?? 'Not recorded';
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
            'SELECT payment_type, total_amount FROM sales_orders WHERE id = ?',
            [$salesOrderId]
        );

        if ($order === false || $order['payment_type'] !== self::CARD) {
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
          LEFT JOIN (
                     SELECT sales_order_id, SUM(amount) AS paid
                       FROM payments
                      WHERE sales_order_id IS NOT NULL
                   GROUP BY sales_order_id
                    ) p ON p.sales_order_id = so.id
              WHERE so.id IN ({$placeholders})
                AND so.payment_type = '" . self::CARD . "'
                AND COALESCE(p.paid, 0) + " . self::EPSILON . " < so.total_amount",
            $ids
        );

        return array_fill_keys(array_map('intval', array_column($rows, 'id')), true);
    }
}
