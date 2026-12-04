<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;

/**
 * Making a guessed password cost something.
 *
 * `config/auth.php` has carried `throttle.max_attempts` and `throttle.decay_minutes`
 * since the beginning and nothing read either of them. This is the code that makes those
 * two settings mean what they say.
 *
 * THE UNIT IS THE IDENTIFIER AND THE IP TOGETHER. Both of the obvious alternatives are
 * worse, and in opposite directions:
 *
 *   - **By IP alone** locks out the shipping station. It is one shared computer that the
 *     whole warehouse crew signs in from; one person fumbling a password would shut out
 *     everybody waiting behind them, in the middle of a shift.
 *   - **By identifier alone** is a denial of service that needs no password at all.
 *     Anybody who knows a username can lock that person out from anywhere, as often as
 *     they like — and the person being locked out is the one who gets blamed.
 *
 * Above the pair there is a looser per-IP ceiling, which is the only thing that notices
 * somebody trying one password against many accounts from one address. It is set well
 * clear of what a shared station does in normal use.
 */
class LoginThrottle
{
    /** How many failures from one address, across all accounts, before it is held off. */
    private const IP_CEILING = 20;

    public function __construct(
        private ?int $maxAttempts = null,
        private ?int $decayMinutes = null,
    ) {
        $this->maxAttempts  ??= max(1, (int)(Config::get('auth.throttle.max_attempts') ?: 5));
        $this->decayMinutes ??= max(1, (int)(Config::get('auth.throttle.decay_minutes') ?: 15));
    }

    /**
     * Seconds to wait, or 0 to go ahead.
     *
     * Returning the wait rather than a bare yes/no so the page can say *when* to try
     * again. "Try later" with no number is the kind of message that turns into a phone
     * call, which is the same failure as every other silent one in this system.
     */
    public function retryAfter(string $identifier, ?string $ip): int
    {
        $plain = $this->normalise($identifier);
        $since = $this->windowStart();

        $pair = Database::selectOne('
            SELECT COUNT(*) AS failures, MAX(created_at) AS last_at
              FROM login_attempts
             WHERE succeeded = 0 AND identifier = ? AND ip = ? AND created_at >= ?
        ', [$plain, $this->ipKey($ip), $since]);

        if ($pair !== false && (int)$pair['failures'] >= $this->maxAttempts) {
            return $this->secondsLeft((string)$pair['last_at']);
        }

        if ($ip === null || trim($ip) === '') {
            return 0;
        }

        $fromIp = Database::selectOne('
            SELECT COUNT(*) AS failures, MAX(created_at) AS last_at
              FROM login_attempts
             WHERE succeeded = 0 AND ip = ? AND created_at >= ?
        ', [$this->ipKey($ip), $since]);

        if ($fromIp !== false && (int)$fromIp['failures'] >= self::IP_CEILING) {
            return $this->secondsLeft((string)$fromIp['last_at']);
        }

        return 0;
    }

    public function record(string $identifier, ?string $ip, bool $succeeded, ?string $userAgent = null): void
    {
        Database::statement('
            INSERT INTO login_attempts (identifier, ip, user_agent, succeeded) VALUES (?, ?, ?, ?)
        ', [
            $this->normalise($identifier),
            $this->ipKey($ip),
            $userAgent === null ? null : mb_substr($userAgent, 0, 255),
            $succeeded ? 1 : 0,
        ]);
    }

    /**
     * Signing in successfully puts the counter back to nothing for that pair.
     *
     * Without this, five fumbles followed by the right password would still leave the
     * person one slip away from a lockout for the rest of the window — punished for
     * having got it right.
     */
    public function clear(string $identifier, ?string $ip): void
    {
        Database::statement(
            'DELETE FROM login_attempts WHERE succeeded = 0 AND identifier = ? AND ip = ?',
            [$this->normalise($identifier), $this->ipKey($ip)]
        );
    }

    /**
     * What to tell somebody who is locked out.
     *
     * Says nothing about whether the account exists. The message is the same whether the
     * identifier is real or invented, because a throttle that only triggers on real
     * accounts is a way of discovering which ones they are.
     */
    public static function words(int $seconds): string
    {
        $minutes = (int)ceil($seconds / 60);

        return 'Too many sign-in attempts from here. Try again in '
            . ($minutes <= 1 ? 'a minute' : $minutes . ' minutes') . '.';
    }

    /** Old rows are noise after the window; kept a while for the record, then dropped. */
    public function prune(int $keepDays = 30): int
    {
        Database::statement(
            'DELETE FROM login_attempts WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)',
            [max(1, $keepDays)]
        );

        return 0;
    }

    private function secondsLeft(string $lastAt): int
    {
        $until = strtotime($lastAt) + ($this->decayMinutes * 60);
        $left  = $until - time();

        // Measured from the LAST failure rather than the first, so a slow drip of guesses
        // cannot walk the window forward a minute at a time.
        //
        // Note what this does NOT do: an attempt made while locked out is refused before
        // it is recorded, so hammering the box does not extend the lockout — the clock
        // keeps running down. That is deliberate. Extending it on every refusal would let
        // anybody hold an account shut indefinitely, which is the denial of service this
        // whole design is built to avoid.
        return max(1, $left);
    }

    private function windowStart(): string
    {
        return date('Y-m-d H:i:s', time() - ($this->decayMinutes * 60));
    }

    /**
     * The address, or a stand-in when there is not one.
     *
     * Written rather than left NULL so that `ip = ?` works everywhere and means the same
     * thing. A NULL would need null-safe equality, which is a MySQL-only spelling — the
     * sort of dependency that passes every test on the server and cannot be proved
     * anywhere else.
     */
    private function ipKey(?string $ip): string
    {
        $plain = trim((string)$ip);

        return $plain === '' ? 'unknown' : mb_substr($plain, 0, 45);
    }

    private function normalise(string $identifier): string
    {
        return mb_substr(strtolower(trim($identifier)), 0, 190);
    }
}
