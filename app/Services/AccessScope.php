<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;

/**
 * What the signed-in user is allowed to see.
 *
 * Reps are limited to their own customers, and to the invoices and sales orders
 * belonging to those customers. Everyone else sees everything.
 *
 * Distributors are NOT handled here - see DistributorScope. They are an outside company
 * rather than somebody who sells for USSC, and what is theirs is the orders they placed,
 * not a set of accounts. The two were conflated until 4 Dec 2026, which left a
 * distributor login scoped by a rep id it would never have.
 *
 * The link is `customers.sales_rep_id` -> `sales_reps.id`, and the rep's login is joined
 * through `sales_reps.user_id`. `customers.rep_id` is the older column from migration 027
 * and is deliberately not used here — the QuickBooks import populates `sales_rep_id`,
 * which is what "the account is flagged as that rep's customer" actually means.
 *
 * Scoping is expressed as SQL fragments applied inside repositories rather than hidden in
 * views, so a guessed URL or an unfiltered list can't leak another rep's customers.
 *
 * A restricted user whose login isn't linked to any rep record sees NOTHING rather than
 * everything. Failing closed matters: an unlinked account is a misconfiguration, and the
 * safe reading of "no rep record" is "no customers", not "all customers".
 */
class AccessScope
{
    /**
     * Who is limited to their own customers, through the rep join.
     *
     * NOT 'distributor' any more, 4 Dec 2026. A distributor owns no accounts, so
     * `customers.sales_rep_id = <their rep id>` matched nothing and every scoped list
     * came back empty. It failed closed rather than leaking, which is the right
     * direction to fail, but it was answering the wrong question: a distributor is a
     * customer, and what is theirs is the orders where they are the customer. That
     * lives in DistributorScope, and the portal is the only thing they can open.
     */
    private const RESTRICTED_ROLES = ['rep'];

    /**
     * Who sees only the work assigned to them: leads, opportunities and tasks.
     *
     * Chip, 2 Dec 2026: "sales reps and employees only see their leads. Everything above
     * sales reps and employees can see all leads, pipelines and tasks."
     *
     * Deliberately a SECOND list rather than adding 'employee' to RESTRICTED_ROLES.
     * That one governs customers, invoices and sales orders, and it is keyed on
     * `customers.sales_rep_id` — an employee owns no accounts, so restricting them that
     * way would show them an empty customer list and stop them keying an order at all.
     * The two questions are different: "whose accounts are these" and "whose work is
     * this".
     */
    private const ASSIGNED_ONLY_ROLES = ['rep', 'distributor', 'employee'];

    private static ?array $cache = null;

    /**
     * True when the current user sees only the leads, deals and tasks assigned to them.
     *
     * Everyone above — owner, admin, manager, bookkeeper — sees all of it, which is the
     * point: somebody has to be able to find a lead nobody has picked up.
     */
    public static function seesOnlyAssignedWork(): bool
    {
        $user = Auth::user();

        return $user !== null && in_array($user['role'] ?? '', self::ASSIGNED_ONLY_ROLES, true);
    }

    /** True when the current user only sees their own customers. */
    public static function isRestricted(): bool
    {
        $user = Auth::user();

        return $user !== null && in_array($user['role'] ?? '', self::RESTRICTED_ROLES, true);
    }

    /**
     * The sales_reps.id tied to the current login, or null if there isn't one.
     *
     * Cached per request — this is consulted by nearly every list query.
     */
    public static function repId(): ?int
    {
        if (self::$cache !== null) {
            return self::$cache['rep_id'];
        }

        $userId = Auth::id();
        $repId  = null;

        if ($userId !== null) {
            $row = Database::selectOne(
                'SELECT id FROM sales_reps WHERE user_id = ? AND is_active = 1 LIMIT 1',
                [$userId]
            );

            $repId = $row === false ? null : (int)$row['id'];
        }

        self::$cache = ['rep_id' => $repId];

        return $repId;
    }

    /**
     * A condition restricting a customers query, as [sql, params].
     *
     * Returns ['', []] for unrestricted users so callers can append unconditionally.
     *
     * @param string $alias table alias for `customers`
     */
    public static function customerCondition(string $alias = 'c'): array
    {
        if (!self::isRestricted()) {
            return ['', []];
        }

        $repId = self::repId();

        if ($repId === null) {
            return ['1=0', []];      // fail closed
        }

        return ["{$alias}.sales_rep_id = ?", [$repId]];
    }


    /**
     * As customerCondition(), but with a named placeholder.
     *
     * The reorder, at-risk and issue queues bind by name, and PDO will not mix the two
     * styles in one statement.
     *
     * @return array{0:string,1:array<string,int>}
     */
    public static function customerConditionNamed(string $alias = 'c', string $key = ':scope_rep'): array
    {
        if (!self::isRestricted()) {
            return ['', []];
        }

        $repId = self::repId();

        if ($repId === null) {
            return ['1=0', []];      // fail closed
        }

        return ["{$alias}.sales_rep_id = {$key}", [$key => $repId]];
    }

    /**
     * A condition restricting a query on any table with a `customer_id`.
     *
     * Used for invoices and sales orders — a rep sees a document because they own the
     * customer, not because their name is on the document.
     *
     * @param string $alias table alias for the document table
     */
    public static function customerOwnedCondition(string $alias): array
    {
        if (!self::isRestricted()) {
            return ['', []];
        }

        $repId = self::repId();

        if ($repId === null) {
            return ['1=0', []];
        }

        return [
            "{$alias}.customer_id IN (SELECT id FROM customers WHERE sales_rep_id = ?)",
            [$repId],
        ];
    }

    /**
     * As customerOwnedCondition(), but with a named placeholder.
     *
     * Some repositories bind by name and PDO won't mix the two styles in one statement.
     *
     * @return array{0:string,1:array<string,int>}
     */
    public static function customerOwnedConditionNamed(string $alias, string $key = ':scope_rep'): array
    {
        if (!self::isRestricted()) {
            return ['', []];
        }

        $repId = self::repId();

        if ($repId === null) {
            return ['1=0', []];
        }

        return [
            "{$alias}.customer_id IN (SELECT id FROM customers WHERE sales_rep_id = {$key})",
            [$key => $repId],
        ];
    }

    /**
     * A condition on a column holding a USERS.id — who a thing is assigned to.
     *
     * This is the other kind of ownership, and it is not interchangeable with the one
     * above. A customer is owned through sales_reps.id; a task, an opportunity or a note
     * is assigned through users.id. Passing one where the other is expected silently
     * matches the wrong person's rows, which is worse than matching none.
     *
     * Fails closed: a restricted user with no login id sees nothing.
     *
     * @return array{0:string,1:array<string,int>}
     */
    public static function assignedCondition(string $expr, string $key = ':scope_user'): array
    {
        if (!self::seesOnlyAssignedWork()) {
            return ['', []];
        }

        $userId = Auth::id();

        if ($userId === null) {
            return ['1=0', []];
        }

        return ["{$expr} = {$key}", [$key => $userId]];
    }

    /** True if the current user may see this customer. */
    public static function canSeeCustomer(?int $customerId): bool
    {
        if (!self::isRestricted()) {
            return true;
        }

        if ($customerId === null) {
            return false;
        }

        $repId = self::repId();

        if ($repId === null) {
            return false;
        }

        $row = Database::selectOne(
            'SELECT 1 AS ok FROM customers WHERE id = ? AND sales_rep_id = ?',
            [$customerId, $repId]
        );

        return $row !== false;
    }

    /** Whether the company-wide financial reporting is available to this user. */
    public static function canSeeCompanyFinancials(): bool
    {
        return !self::isRestricted();
    }

    /** Test seam — forget the cached rep lookup. */
    public static function reset(): void
    {
        self::$cache = null;
    }
}
