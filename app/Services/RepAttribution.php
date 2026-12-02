<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Which rep gets credit for an invoice — defined once, used by every query that asks.
 *
 * There are two columns and both are real:
 *
 *   invoices.sales_rep_id   who was credited AT THE TIME of the sale, from QuickBooks.
 *   customers.sales_rep_id  who owns the account NOW.
 *
 * Neither works alone. The QuickBooks "Sales by Rep" export covered 2026 only, so
 * invoices.sales_rep_id is set on 9,334 of 34,737 invoices — using it by itself reports
 * three quarters of the history as unattributed. Using the customer's current rep by
 * itself credits a 2024 sale to whoever inherited the account in 2026, which is wrong the
 * moment an account changes hands, and accounts change hands.
 *
 * So: the credit recorded at the time, falling back to the account's present owner where
 * the import never carried one. It is not perfect — a reassigned account's older invoices
 * follow the new rep — but it is one answer rather than two, and it stops being a
 * compromise as the fuller history is imported.
 *
 * AND A PLACEHOLDER IS NOT A CREDIT (added 2 Dec 2026).
 *
 * sales_reps holds four rows that are not people: "No sales rep" (rep_type 'none'),
 * "House Account", "Website Order" and "Turf Tank". When the office keys an invoice for
 * a rep's customer without naming anybody — the customer rang in directly, which happens
 * constantly — QuickBooks records it against "No sales rep", which is a real id and not
 * NULL. The COALESCE above therefore saw a credit and never fell through.
 *
 * The result: 345 invoices worth $1.78M on Chris Danis's own accounts credited to nobody
 * instead of to him. The rule at USSC is that a rep keeps the credit for their customer
 * however the order arrives, so 'none' now means what it says and falls through to the
 * account's owner.
 *
 * Only 'none'. House Account, Website Order and Turf Tank are deliberate non-rep
 * channels, and across the whole book exactly one invoice worth $1,308 would have moved
 * if they were included — the figures were checked before deciding, not after.
 *
 * WHY THIS CLASS EXISTS AT ALL. The rep dashboard counted by the customer's rep while the
 * goals screen counted by the invoice's rep. Same question, two answers, on two screens a
 * rep reads in the same minute — and a rep who is told 81% of target on one and something
 * else on the other stops trusting both. One expression, one meaning.
 *
 * Every query using this must join invoices as `i` and customers as `c`.
 */
final class RepAttribution
{
    /**
     * The placeholder rep types that mean "nobody was credited".
     *
     * Kept as a type rather than an id: the ids came from an import and another
     * "no rep" row could appear with a different one, while the type is what the row
     * means.
     */
    private const NOT_A_PERSON = "'none'";

    /**
     * SQL for the attributed rep. Requires the invoices `i` / customers `c` aliases.
     *
     * A placeholder credit is turned back into no credit, so the COALESCE falls through
     * to the account owner exactly as it does for an invoice the import never attributed
     * at all. Written as IN rather than NULLIF because there may be more than one such
     * row, and NULLIF only neutralises the first.
     */
    public const EXPR = "COALESCE(
        CASE WHEN i.sales_rep_id IN (SELECT ph.id FROM sales_reps ph WHERE ph.rep_type IN (" . self::NOT_A_PERSON . "))
             THEN NULL ELSE i.sales_rep_id END,
        c.sales_rep_id
    )";

    /** `… WHERE <this> = ?`, for a single rep. */
    public static function whereRep(): string
    {
        return self::EXPR . ' = ?';
    }

    /**
     * NOT who keyed the order.
     *
     * invoices.processed_by records who typed it in, which is a different question and has
     * its own report (Sales by Employee). Mixing them pays commission to the office.
     */
    public static function note(): string
    {
        return 'Credit at the time of sale, falling back to the account owner.';
    }
}
