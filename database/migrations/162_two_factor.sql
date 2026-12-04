-- Two-factor sign-in, for the people whose accounts can move money and change prices.
--
-- Built 4 December 2026. A password is the only thing standing between a leaked or
-- guessed credential and the whole system - customers, prices, invoices, the lot. The
-- throttle in migration 161 makes guessing slow. It does nothing at all about a password
-- that has been reused somewhere that was breached, which is the way these actually go.
--
-- OPT IN FIRST, NOT ENFORCED. Turning it on for everybody at once, on a system people
-- are still learning, produces a morning where nobody can log in and no way to tell a
-- configuration fault from a forgotten phone. Enforcement by role is a later decision
-- once there are real enrolments. The capability is what gets built now.
--
-- RECOVERY CODES ARE NOT OPTIONAL. A lost or wiped phone without them is an owner locked
-- out of their own business with no way back in except a shell on the server. Ten codes,
-- stored hashed, each usable once. There is also database/two_factor_off.php for the case
-- where the codes are gone too.
--
-- The secret is stored as base32, which is what the authenticator apps exchange. It is
-- NOT hashed - verifying a code requires the secret itself, so hashing is not available
-- here the way it is for a password. Anyone who can read this column can mint codes, so
-- it is treated like the password column it sits beside.
--
-- NOTE no semicolons in these comments. See the note in 054.

ALTER TABLE users
    ADD COLUMN totp_secret VARCHAR(64) NULL COMMENT 'base32 shared secret - treat like a credential' AFTER password,
    ADD COLUMN totp_confirmed_at DATETIME NULL COMMENT 'Set only once a code from the app has been checked - an unconfirmed secret is not in force' AFTER totp_secret;


-- Single-use codes for the day the phone is gone.
--
-- Hashed, because a readable list of them is a second password column. Kept after use
-- rather than deleted so that "this was the code that got used, and when" survives - the
-- same reason the audit log is not editable.
CREATE TABLE IF NOT EXISTS two_factor_recovery_codes (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    code_hash   VARCHAR(255) NOT NULL,
    used_at     DATETIME     NULL,
    used_ip     VARCHAR(45)  NULL,
    created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_recovery_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    INDEX idx_recovery_user (user_id, used_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
