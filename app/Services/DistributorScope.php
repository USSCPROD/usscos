<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;

/**
 * What a distributor login may open, and which account it is.
 *
 * A distributor is not a rep and not a member of staff. They buy from USSC and sell on,
 * so the only thing in this system that is theirs is the set of orders where THEY are
 * the customer. Chip, 4 Dec 2026: "They only will see their orders. They can search for
 * ship to for the customers they shipped to. Their customers will not be in our
 * database."
 *
 * That last sentence is what keeps this small. There is no second tier of identity to
 * solve: the people a distributor sells to exist as the ship-to fields on an order and
 * nowhere else - no customer record, no login, they never sign in. One login, one
 * customer record, and a search box over addresses we already hold.
 *
 * An ALLOW-LIST, for the same reason WarehouseScope is one: a deny-list has to be
 * updated every time a section is added, and forgetting silently hands a new section to
 * an outside company. This fails the other way - a new section is closed until somebody
 * decides otherwise.
 */
class DistributorScope
{
    private const ROLES = ['distributor'];

    /**
     * Everything a distributor login may reach.
     *
     * Logout and the password page are on it because an account that cannot sign out or
     * change its own password is worse than one with a slightly wider reach. Two-step
     * sign-in is on it because this is the one login that belongs to somebody outside
     * the building, and they should be able to turn it on.
     */
    private const ALLOWED = [
        '/portal',
        '/logout',
        '/settings/profile',
        '/settings/two-factor',

        /*
         * '/companies' is here to break a redirect loop, not because a distributor has
         * any business picking a company. CompanyMiddleware runs BEFORE this one and
         * sends anyone whose active company is not 'ussc' to /companies. Leaving that
         * path off this list means /companies is refused back to /portal, which is
         * refused back to /companies, forever - a browser error page, with nothing in
         * the log that looks like a fault. WarehouseScope carries it for the same
         * reason.
         */
        '/companies',
    ];

    private static ?array $cache = null;

    public static function isDistributor(): bool
    {
        $user = Auth::user();

        return $user !== null && in_array($user['role'] ?? '', self::ROLES, true);
    }

    /**
     * The customer record this login IS, or null when it is not linked to one.
     *
     * Null is a misconfiguration, not a permission: every caller must treat it as "no
     * orders", never as "all orders". Cached per request - every portal query asks.
     */
    public static function customerId(): ?int
    {
        if (self::$cache !== null) {
            return self::$cache['customer_id'];
        }

        $user = Auth::user();

        $id = self::isDistributor() && !empty($user['customer_id'])
            ? (int)$user['customer_id']
            : null;

        self::$cache = ['customer_id' => $id];

        return $id;
    }

    /** True when the path is one a distributor may open. */
    public static function isAllowed(string $uri): bool
    {
        $path = '/' . ltrim(parse_url($uri, PHP_URL_PATH) ?: '/', '/');

        foreach (self::ALLOWED as $allowed) {
            if ($path === $allowed || str_starts_with($path, $allowed . '/')) {
                return true;
            }
        }

        return false;
    }
}
