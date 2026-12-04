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
        'required_roles' => ['owner', 'admin', 'bookkeeper'],
    ],

    'throttle' => [
        'max_attempts' => 5,
        'decay_minutes' => 15,
    ],
];
