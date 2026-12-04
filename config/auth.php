<?php

declare(strict_types=1);

return [
    'guard'    => 'session',
    'provider' => 'users',

    'session' => [
        'key'        => 'auth_user',
        'lifetime'   => (int) ($_ENV['SESSION_LIFETIME'] ?? 120),
    ],

    'password' => [
        'algo'       => PASSWORD_BCRYPT,
        'cost'       => 12,
        'min_length' => 8,
    ],

    'remember' => [
        'enabled'  => true,
        'lifetime' => 60 * 24 * 30, // 30 days in minutes
        'cookie'   => 'remember_token',
    ],

    /*
     * Two-step sign-in.
     *
     * required_roles are the accounts that cannot work without it: the ones that can move
     * money, change prices and see everything. Chose by Chip, 4 December 2026. Everyone
     * else may still turn it on from their own settings — it is simply not demanded.
     *
     * Warehouse and shipping are deliberately NOT here. A shared station in the warehouse
     * gated by one person's phone stops a shift the first morning that person is off.
     *
     * Emptying this array turns enforcement off entirely without touching any code, which
     * is the lever to pull if an enrolment morning goes wrong.
     */
    'two_factor' => [
        /*
         * EMPTY ON PURPOSE. Nobody is made to use two-step sign-in.
         *
         * It was briefly required for owner, admin and bookkeeper on 4 December 2026.
         * Chip, the same day: "I don't want to use 2FA but it keeps saying I must use
         * it." A security control that gets in the way of the person who owns the
         * business is one that gets switched off in anger later, usually along with the
         * thing it was protecting.
         *
         * The capability is still there and still works - anyone can turn it on for
         * themselves at /settings/two-factor, and an owner or admin can turn it off for
         * somebody who has lost their phone. This list is only about who is COMPELLED.
         *
         * Putting roles back in here is all it takes to enforce it again.
         */
        'required_roles' => [],
    ],

    'throttle' => [
        'max_attempts' => 5,
        'decay_minutes' => 15,
    ],
];
