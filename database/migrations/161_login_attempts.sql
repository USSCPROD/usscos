-- Failed logins, so that guessing a password gets slower instead of staying free.
--
-- Built 4 December 2026. config/auth.php has carried a throttle block - max_attempts 5,
-- decay_minutes 15 - since the beginning, and NOTHING HAS EVER READ IT. A setting that
-- appears to control something and does not is worse than a missing one, because it gets
-- changed in the belief that it will help. This makes it real.
--
-- COUNTED PER IDENTIFIER AND IP TOGETHER, which is the whole design:
--
--   * by IP alone would lock out the shipping station. It is one shared computer and the
--     whole warehouse crew signs in from it, so one person fumbling a password would shut
--     out everybody standing behind them.
--   * by identifier alone is a denial of service that needs no password - anybody who
--     knows a username can lock that person out from anywhere, repeatedly.
--
-- So the pair is the unit, with a looser per-IP ceiling above it to blunt somebody trying
-- one password against many accounts from one address.
--
-- Successes are recorded too. "Five failures then a success from the same place" and
-- "five failures and nothing since" are different stories, and only the second one is
-- worth being woken up for.
--
-- NOTE no semicolons in these comments. See the note in 054.

CREATE TABLE IF NOT EXISTS login_attempts (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    -- What was typed into the box - an email or a warehouse username. Stored lower-cased
    -- and NEVER with the password beside it. A failed attempt is very often a correct
    -- password against the wrong account.
    identifier  VARCHAR(190) NOT NULL,

    ip          VARCHAR(45)  NULL,
    user_agent  VARCHAR(255) NULL,

    succeeded   TINYINT(1)   NOT NULL DEFAULT 0,

    created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_login_attempt_pair (identifier, ip, created_at),
    INDEX idx_login_attempt_ip (ip, created_at),
    INDEX idx_login_attempt_when (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
