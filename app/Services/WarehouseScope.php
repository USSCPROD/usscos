<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;

/**
 * What a warehouse login may open.
 *
 * Shipping staff work from a shared tablet at the bench. They need the pull list, the
 * shipping queue and receiving, and nothing else — not customers, not pricing, not
 * accounting, not the cost of what they are holding.
 *
 * This is an ALLOW-LIST, the opposite of InternalOnlyMiddleware's deny-list, and the
 * difference is deliberate. A deny-list has to be updated every time a section is
 * added, and the failure mode of forgetting is that warehouse staff silently gain
 * access to the new section. An allow-list fails the other way: a new section is
 * closed to them until somebody decides otherwise, which is the safe direction for a
 * login that lives on a tablet in a shared space.
 */
class WarehouseScope
{
    /**
     * Roles that see only the warehouse.
     *
     * NOT 'shipping'. That role is the shipping department - it carries inventory
     * adjustment rights and belongs to the manager, who also enters orders and needs
     * most of the application. Putting it here locked her out of her own job.
     */
    private const ROLES = ['warehouse'];

    /**
     * Everything a warehouse login may reach.
     *
     * Logout is on the list because an account that cannot sign out of a shared tablet
     * is worse than one with a slightly wider reach.
     */
    private const ALLOWED = [
        '/shipping',
        '/receiving',
        '/logout',
        '/companies',
        // The real route, not '/profile' — that path does not exist, so the entry
        // looked like it granted a password change and granted nothing. This is also
        // why the list stops at /settings/profile and does not say /settings: prefix
        // matching would otherwise hand over every settings page in the application.
        '/settings/profile',
    ];

    public static function isWarehouse(): bool
    {
        $user = Auth::user();

        return $user !== null && in_array($user['role'] ?? '', self::ROLES, true);
    }

    /**
     * Single pages outside the allowed sections, matched exactly rather than by prefix.
     *
     * The packing slip is the document that goes IN the box. The shipping queue puts a
     * button for it on every row, and for a warehouse login that button bounced them back
     * to the queue with "that section isn't available" — on the one piece of paper the
     * job actually requires. It lives under /sales-orders, which they must not have, so
     * a prefix entry would hand them every order in the company.
     *
     * {id} stands for a number and nothing else.
     */
    private const ALLOWED_PAGES = [
        '/sales-orders/{id}/packing-slip',
    ];

    /** True when this path is one a warehouse login may open. */
    public static function isAllowed(string $uri): bool
    {
        $path = '/' . ltrim(parse_url($uri, PHP_URL_PATH) ?: '/', '/');

        foreach (self::ALLOWED as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                return true;
            }
        }

        foreach (self::ALLOWED_PAGES as $page) {
            $pattern = '#^' . str_replace('\{id\}', '\d+', preg_quote($page, '#')) . '$#';

            if (preg_match($pattern, $path) === 1) {
                return true;
            }
        }

        return false;
    }
}
