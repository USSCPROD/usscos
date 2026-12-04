<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\TwoFactor;

/**
 * The roles that cannot work without a second factor are sent to set one up.
 *
 * Not a wall that refuses them: a wall with no way through it is the morning nobody can
 * work and nobody can tell a configuration fault from a forgotten phone. They land on
 * the enrolment page, with the reason on it, and finish in about a minute.
 *
 * Which roles is `auth.two_factor.required_roles` in config. Emptying that array turns
 * this off entirely without touching code — the lever to pull if an enrolment morning
 * goes wrong, and the reason the list is not written into this file.
 */
class TwoFactorMiddleware
{
    /**
     * Paths that stay open to somebody who has not enrolled yet.
     *
     * Signing out has to be among them. Otherwise a person without their phone is held
     * on the enrolment page with no way even to leave, which turns a small problem into
     * a support call.
     */
    private const ALWAYS_OPEN = [
        '/settings/two-factor',
        '/settings/profile',
        '/logout',
        '/login',
    ];

    public function handle(Request $request, Response $response, callable $next): Response
    {
        $user = Auth::user();

        if ($user === null || !$this->mustEnrol($user)) {
            return $next();
        }

        if (self::isOpen($request->uri())) {
            return $next();
        }

        // An AJAX call gets a status it can act on rather than a page of HTML it will
        // try to render into a table.
        if ($request->isAjax()) {
            return $response->json(['error' => 'Two-step sign-in must be set up first.'], 403);
        }

        Session::flash(
            'error',
            'Your role needs two-step sign-in before you can carry on. It takes about a minute and you will need your phone.'
        );

        return $response->redirect('/settings/two-factor');
    }

    private function mustEnrol(array $user): bool
    {
        return self::requires($user, (array)Config::get('auth.two_factor.required_roles', []));
    }

    /**
     * Does this user have to enrol before working? Pure, so it can be proved.
     *
     * A user already enrolled never has to again, whatever their role, and an empty role
     * list switches the whole thing off.
     */
    public static function requires(array $user, array $roles): bool
    {
        if ($roles === [] || !in_array((string)($user['role'] ?? ''), $roles, true)) {
            return false;
        }

        return !(new TwoFactor())->isOn($user);
    }

    /** A path somebody mid-enrolment may still reach. Also pure. */
    public static function isOpen(string $uri): bool
    {
        $path = rtrim($uri, '/') ?: '/';

        foreach (self::ALWAYS_OPEN as $open) {
            if ($path === $open || str_starts_with($path, $open . '/')) {
                return true;
            }
        }

        return false;
    }
}
