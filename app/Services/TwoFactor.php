<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Turning two-factor on, off, and checking it at sign-in.
 *
 * The rules that matter, and why:
 *
 *   - **A secret is not in force until a code from the app has been checked.** Storing it
 *     at the moment it is generated would lock somebody out of their own account the
 *     first time a QR code failed to scan — enrolment would be the thing that breaks you.
 *     `totp_confirmed_at` is the switch, not `totp_secret`.
 *   - **Recovery codes are issued at the same moment, or not at all.** A lost phone with
 *     no codes is an owner locked out of their own business with nothing but a shell on
 *     the server to get back in.
 *   - **A used recovery code is kept, not deleted.** "This is the code that was used, and
 *     when" is exactly what a later question needs, and it is the same reason the audit
 *     log cannot be edited.
 */
class TwoFactor
{
    public const RECOVERY_CODES = 10;

    /** Begin enrolment: a secret to show, not yet in force. */
    public function begin(int $userId): string
    {
        $secret = Totp::secret();

        // Replaces any half-finished attempt. An abandoned enrolment leaving a secret
        // behind would mean the QR somebody photographed last week still works.
        Database::statement(
            'UPDATE users SET totp_secret = ?, totp_confirmed_at = NULL WHERE id = ?',
            [$secret, $userId]
        );

        return $secret;
    }

    /**
     * Finish enrolment by proving the app works.
     *
     * @return list<string> the recovery codes, shown once and never again
     * @throws \RuntimeException with a message for the user
     */
    public function confirm(int $userId, string $code): array
    {
        $user = Database::selectOne('SELECT totp_secret FROM users WHERE id = ?', [$userId]);

        if ($user === false || empty($user['totp_secret'])) {
            throw new \RuntimeException('Start again — there is no set-up in progress.');
        }

        if (!Totp::verify((string)$user['totp_secret'], $code)) {
            throw new \RuntimeException('That code was not right. Check the clock on your phone and try the next one.');
        }

        Database::statement('UPDATE users SET totp_confirmed_at = NOW() WHERE id = ?', [$userId]);

        return $this->issueRecoveryCodes($userId);
    }

    /** Off, and everything that went with it cleared out. */
    public function disable(int $userId): void
    {
        Database::statement(
            'UPDATE users SET totp_secret = NULL, totp_confirmed_at = NULL WHERE id = ?',
            [$userId]
        );
        Database::statement('DELETE FROM two_factor_recovery_codes WHERE user_id = ?', [$userId]);
    }

    public function isOn(array $user): bool
    {
        return !empty($user['totp_confirmed_at']) && !empty($user['totp_secret']);
    }

    /**
     * Check a code at sign-in — either from the app, or one of the recovery codes.
     *
     * Both are accepted here rather than on separate forms: somebody holding a recovery
     * code on a bad day should not have to find the right box to type it into.
     */
    public function check(array $user, string $code, ?string $ip = null): bool
    {
        if (!$this->isOn($user)) {
            return false;
        }

        if (Totp::verify((string)$user['totp_secret'], $code)) {
            return true;
        }

        return $this->useRecoveryCode((int)$user['id'], $code, $ip);
    }

    /** How many are left, for the warning on the settings page. */
    public function recoveryCodesLeft(int $userId): int
    {
        $row = Database::selectOne(
            'SELECT COUNT(*) AS n FROM two_factor_recovery_codes WHERE user_id = ? AND used_at IS NULL',
            [$userId]
        );

        return $row === false ? 0 : (int)$row['n'];
    }

    /** @return list<string> */
    public function issueRecoveryCodes(int $userId): array
    {
        Database::statement('DELETE FROM two_factor_recovery_codes WHERE user_id = ?', [$userId]);

        $codes = [];

        for ($i = 0; $i < self::RECOVERY_CODES; $i++) {
            // Ten hex characters in two groups. Not words: a code read aloud over the
            // phone and mistyped is worse than one that is obviously a code.
            $code    = strtoupper(bin2hex(random_bytes(5)));
            $codes[] = substr($code, 0, 5) . '-' . substr($code, 5);

            Database::statement(
                'INSERT INTO two_factor_recovery_codes (user_id, code_hash) VALUES (?, ?)',
                [$userId, password_hash(end($codes), PASSWORD_BCRYPT)]
            );
        }

        return $codes;
    }

    /**
     * Spend a recovery code.
     *
     * Every unused code has to be compared, because they are hashed and there is nothing
     * to look one up by. Ten bcrypt comparisons is slow on purpose and happens only on a
     * day somebody has lost their phone.
     */
    private function useRecoveryCode(int $userId, string $code, ?string $ip): bool
    {
        $given = strtoupper(trim($code));

        if ($given === '') {
            return false;
        }

        $rows = Database::select(
            'SELECT id, code_hash FROM two_factor_recovery_codes WHERE user_id = ? AND used_at IS NULL',
            [$userId]
        );

        foreach ($rows as $row) {
            if (password_verify($given, (string)$row['code_hash'])) {
                // Marked used, not deleted: which code was used, and when, is the part
                // that matters afterwards.
                Database::statement(
                    'UPDATE two_factor_recovery_codes SET used_at = NOW(), used_ip = ? WHERE id = ?',
                    [$ip, (int)$row['id']]
                );

                return true;
            }
        }

        return false;
    }
}
