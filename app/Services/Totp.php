<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Time-based one-time passwords — RFC 6238, on top of HOTP — RFC 4226.
 *
 * Hand-rolled rather than pulled in, which needs a word of justification because
 * hand-rolling cryptography is usually the wrong answer. This is not cryptography: it is
 * an HMAC from PHP's own extension, a truncation rule and a base32 decoder, about eighty
 * lines in total. The project has no framework by policy, and a dependency that must be
 * kept patched for the life of the system is a worse trade than eighty lines with the
 * RFC's own test vectors sitting beside them in tests/TwoFactorTest.php.
 *
 * It is compatible with Google Authenticator, Authy, 1Password and Microsoft
 * Authenticator, which all implement the same two RFCs.
 */
class Totp
{
    public const PERIOD = 30;
    public const DIGITS = 6;

    /**
     * How many 30-second steps either side of now are accepted.
     *
     * One. That is thirty seconds of slack for a phone clock that drifts and for the
     * seconds between reading the code and the form arriving — and no more, because every
     * extra step widens the window in which a code somebody shoulder-surfed still works.
     */
    public const DRIFT = 1;

    /** A new shared secret, as base32 — the form every authenticator app expects. */
    public static function secret(int $bytes = 20): string
    {
        return self::base32encode(random_bytes($bytes));
    }

    /**
     * Is this the code for that secret, now?
     *
     * Deliberately takes the time as an argument so the behaviour at a given instant can
     * be proved rather than hoped for. Nothing in production passes it.
     */
    public static function verify(string $secret, string $code, ?int $at = null): bool
    {
        $code = preg_replace('/\D/', '', $code) ?? '';

        if (strlen($code) !== self::DIGITS) {
            return false;
        }

        $at   = $at ?? time();
        $step = (int)floor($at / self::PERIOD);

        for ($i = -self::DRIFT; $i <= self::DRIFT; $i++) {
            // hash_equals, not ===. A timing difference on a six-digit comparison is a
            // slow way to read the expected code, and it costs nothing to avoid.
            if (hash_equals(self::at($secret, $step + $i), $code)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The code showing at a given moment — a unix time, not a step.
     *
     * at() counts steps and verify() takes a timestamp, which is a good way to write a
     * test that passes against the wrong number. This is the one to reach for.
     */
    public static function current(string $secret, ?int $at = null): string
    {
        return self::at($secret, (int)floor(($at ?? time()) / self::PERIOD));
    }

    /** The code for one 30-second step. */
    public static function at(string $secret, int $step): string
    {
        $key = self::base32decode($secret);

        if ($key === '') {
            return str_repeat('0', self::DIGITS);
        }

        // The counter is eight bytes, big-endian. pack('J') is 64-bit big-endian and is
        // the whole of it — the manual 32-bit halves this is usually written with exist
        // only to support PHP builds that have not shipped for a decade.
        $hash   = hash_hmac('sha1', pack('J', $step), $key, true);
        $offset = ord($hash[strlen($hash) - 1]) & 0x0F;

        $binary = ((ord($hash[$offset]) & 0x7F) << 24)
                | ((ord($hash[$offset + 1]) & 0xFF) << 16)
                | ((ord($hash[$offset + 2]) & 0xFF) << 8)
                | (ord($hash[$offset + 3]) & 0xFF);

        return str_pad((string)($binary % (10 ** self::DIGITS)), self::DIGITS, '0', STR_PAD_LEFT);
    }

    /**
     * The otpauth:// URI an authenticator app reads from a QR code.
     *
     * The issuer appears twice on purpose — once in the label and once as a parameter.
     * Apps disagree about which they read, and an account that shows up in somebody's
     * phone as a bare email address with no idea what it unlocks is one they delete.
     */
    public static function uri(string $secret, string $account, string $issuer = 'USSCOS'): string
    {
        return 'otpauth://totp/' . rawurlencode($issuer) . ':' . rawurlencode($account)
            . '?' . http_build_query([
                'secret' => $secret,
                'issuer' => $issuer,
                'digits' => self::DIGITS,
                'period' => self::PERIOD,
                'algorithm' => 'SHA1',
            ]);
    }

    /** Readable in groups of four, for anybody typing it in by hand. */
    public static function spaced(string $secret): string
    {
        return trim(chunk_split($secret, 4, ' '));
    }

    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function base32encode(string $bytes): string
    {
        $bits = '';

        for ($i = 0, $n = strlen($bytes); $i < $n; $i++) {
            $bits .= str_pad(decbin(ord($bytes[$i])), 8, '0', STR_PAD_LEFT);
        }

        $out = '';

        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0', STR_PAD_RIGHT))];
        }

        // No '=' padding: every authenticator app accepts it without, and a secret
        // somebody has to retype is better without characters that look like noise.
        return $out;
    }

    public static function base32decode(string $secret): string
    {
        $secret = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $secret) ?? '');

        if ($secret === '') {
            return '';
        }

        $bits = '';

        for ($i = 0, $n = strlen($secret); $i < $n; $i++) {
            $bits .= str_pad(decbin((int)strpos(self::ALPHABET, $secret[$i])), 5, '0', STR_PAD_LEFT);
        }

        $out = '';

        // Trailing bits that do not make a whole byte are padding, and are dropped.
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }

        return $out;
    }
}
